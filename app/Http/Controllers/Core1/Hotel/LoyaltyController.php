<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\LoyaltyExpiry;
use App\Core1\Hotel\LoyaltyMembers;
use App\Core1\Hotel\LoyaltyReport;
use App\Core1\Hotel\LoyaltyRules;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Loyalty: members and their points history, enrolling guests, reports, and the program's rules (docs/loyalty.md). */
final class LoyaltyController
{
    public function __construct(private LoyaltyMembers $members, private LoyaltyRules $rules, private LoyaltyExpiry $expiry, private LoyaltyReport $report, private GuestService $guests) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect()->away(route('core1.loyalty.index', absolute: false).($query === null ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $canEnroll = Gate::allows('loyalty.enroll');
        $canManage = Gate::allows('loyalty.manage');
        $tabs = array_filter(['members' => true, 'enroll' => $canEnroll, 'reports' => $canManage, 'rules' => $canManage]);
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'members';
        $search = mb_substr($request->string('q')->trim()->toString(), 0, 80);
        $id = $request->string('id')->toString();
        $member = $id !== '' ? $this->members->find($id) : null;

        return Inertia::render('core1/hotel/loyalty', [
            'tab' => $tab,
            'enabled' => $this->rules->enabled(),
            'canEnroll' => $canEnroll,
            'canManage' => $canManage,
            'member' => $member ? $this->memberData($member) : null,
            'data' => $member ? [] : match ($tab) {
                'enroll' => $this->enrollData($request, $search),
                'reports' => $this->reportData($request),
                'rules' => ['rules' => $this->rules->all(), 'limits' => LoyaltyRules::FIELDS],
                default => ['members' => $this->members->listing(ListPage::from($request)), 'counts' => $this->members->counts(), 'pointValue' => $this->rules->get('loyalty_point_value')],
            },
        ]);
    }

    public function enroll(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'guest_id' => ['nullable', 'string', 'max:36'],
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'max:128'],
            'phone' => ['nullable', 'string', 'max:40'],
            'birth_month' => ['nullable', 'integer', 'between:1,12'],
            'birth_day' => ['nullable', 'integer', 'between:1,31'],
            'consent' => ['accepted'],
        ], ['consent.accepted' => __('Ask the guest to agree first.')]);
        $member = $this->members->enroll($input, (string) $request->user()->getAuthIdentifier());

        return to_route('core1.loyalty.index', ['id' => $member['member_id']])
            ->with('success', __(':name is now a member: :no.', ['name' => $member['guest_name'], 'no' => $member['member_no']]));
    }

    public function adjust(Request $request, string $member): RedirectResponse
    {
        $input = $request->validate([
            'points' => ['required', 'integer', 'between:-100000,100000'],
            'reason' => ['required', 'string', 'max:200'],
            'form_key' => ['required', 'uuid'],
            ...$this->managerFields(),
        ]);
        $this->members->adjust($member, (int) $input['points'], $input['reason'], $this->manager($input), (string) $request->user()->getAuthIdentifier(), $input['form_key']);

        return to_route('core1.loyalty.index', ['id' => $member])->with('success', __('Points changed.'));
    }

    public function changeEmail(Request $request, string $member): RedirectResponse
    {
        $input = $request->validate(['email' => ['required', 'string', 'max:128'], ...$this->managerFields()]);
        $this->members->changeEmail($member, $input['email'], $this->manager($input), (string) $request->user()->getAuthIdentifier());

        return to_route('core1.loyalty.index', ['id' => $member])->with('success', __('Membership email changed.'));
    }

    public function birthday(Request $request, string $member): RedirectResponse
    {
        $input = $request->validate(['birth_month' => ['nullable', 'integer', 'between:1,12'], 'birth_day' => ['nullable', 'integer', 'between:1,31']]);
        $this->members->setBirthday($member, $input['birth_month'] ?? null, $input['birth_day'] ?? null);

        return to_route('core1.loyalty.index', ['id' => $member])->with('success', __('Birthday saved.'));
    }

    public function status(Request $request, string $member): RedirectResponse
    {
        $input = $request->validate(['paused' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $this->members->setPaused($member, (bool) $input['paused'], (string) ($input['note'] ?? ''), (string) $request->user()->getAuthIdentifier());

        return to_route('core1.loyalty.index', ['id' => $member])->with('success', $input['paused'] ? __('Membership paused.') : __('Membership active again.'));
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $changed = $this->members->saveRules($request->only(['loyalty_enabled', ...array_keys(LoyaltyRules::FIELDS)]));

        return to_route('core1.loyalty.index', ['tab' => 'rules'])
            ->with($changed ? 'success' : 'info', $changed ? __('Loyalty rules saved. They apply from the next bill.') : __('Nothing changed.'));
    }

    /**
     * @param  array<string, mixed>  $member
     * @return array<string, mixed>
     */
    private function memberData(array $member): array
    {
        return $this->members->card($member) + [
            'email' => $member['email'], 'phone' => $member['phone'], 'birth_month' => $member['birth_month'], 'birth_day' => $member['birth_day'],
            'joined_at' => $member['joined_at'], 'join_source' => $member['join_source'], 'status_note' => $member['status_note'],
            'last_activity_at' => $member['last_activity_at'],
            'use_by' => $this->rules->enabled() ? $this->expiry->lastDay($member, (int) $member['balance']) : null,
            'next_level' => $this->rules->nextLevel((float) $this->members->card($member)['spent']),
            'history' => $this->members->history((string) $member['member_id']),
        ];
    }

    /** @return array<string, mixed> */
    private function enrollData(Request $request, string $search): array
    {
        $guestId = $request->string('guest')->toString();
        $guest = $guestId !== '' ? $this->guests->find($guestId) : null;

        return [
            'search' => $search,
            'matches' => $this->members->guestsToEnroll($search),
            'guest' => $guest ? array_intersect_key($guest, array_flip(['guest_id', 'first_name', 'last_name', 'email', 'phone'])) : null,
        ];
    }

    /** @return array<string, mixed> the last 12 months unless other days are chosen, at most five years */
    private function reportData(Request $request): array
    {
        $day = static function (string $value): ?Carbon {
            $parts = array_map(intval(...), explode('-', $value));

            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate($parts[1], $parts[2], $parts[0]) ? Carbon::parse($value) : null;
        };
        $to = $day($request->string('to')->toString()) ?? today();
        $to = $to->min(today());
        $from = $day($request->string('from')->toString()) ?? $to->copy()->startOfMonth()->subMonths(11);
        $from = $from->max($to->copy()->subYears(5))->min($to);

        return $this->report->build($from->toDateString(), $to->toDateString());
    }

    /** @return array<string, list<string>> */
    private function managerFields(): array
    {
        return ['manager_username' => ['required', 'string', 'max:80'], 'manager_pin' => ['required', 'string', 'max:6']];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{username: string, pin: string}
     */
    private function manager(array $input): array
    {
        return ['username' => (string) $input['manager_username'], 'pin' => (string) $input['manager_pin']];
    }
}
