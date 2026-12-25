<?php

namespace App\Http\Controllers\Adm\Administrative;

use App\Adm\Administrative\FacilityService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

final class FacilitiesController
{
    public function __construct(private FacilityService $facilities) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('adm.facilities.index', $request->query());
    }

    public function index(Request $request, Access $access): Response
    {
        $from = $request->query('from');
        $from = Validator::make(['from' => $from], ['from' => 'required|date_format:Y-m-d'])->passes()
            ? CarbonImmutable::parse($from) : CarbonImmutable::today();
        $canManage = Gate::allows('facility.manage');
        $canReserve = Gate::allows('facility.reserve');
        $calendar = $this->facilities->week($from->toDateString());
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $from->addDays($offset);
            $days[] = ['date' => $day->format('l, M j'), 'bookings' => $this->withSpans($calendar[$day->toDateString()] ?? [])];
        }

        return Inertia::render('adm/administrative/facilities', [
            'canManage' => $canManage,
            'canReserve' => $canReserve,
            'canManageTypes' => $access->scope(User::signedIn($request), 'facility.manage') === 'all',
            'facilities' => $this->facilities->facilities($canManage),
            'types' => $canManage ? $this->facilities->types() : [],
            'from' => $from->toDateString(),
            'today' => CarbonImmutable::today()->toDateString(),
            'tomorrow' => CarbonImmutable::tomorrow()->toDateString(),
            'days' => $days,
            'mine' => $canReserve ? $this->withSpans($this->facilities->mine(Me::of(User::signedIn($request))['employee_id'])) : [],
            'queue' => $canManage ? $this->withSpans($this->facilities->queue()) : [],
            'editing' => $canManage && is_string($edit = $request->query('edit')) ? $this->facilities->find($edit) : null,
        ]);
    }

    public function reserve(Request $request): RedirectResponse
    {
        Gate::authorize('facility.reserve');
        $input = $request->validate([
            'facility_id' => ['required', 'string', 'max:36'],
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'attendees' => ['nullable', 'integer', 'between:1,32767'],
            'purpose' => ['required', 'string', 'max:255'],
        ]);
        $message = $this->facilities->reserve(Me::of(User::signedIn($request)), Gate::allows('facility.manage'), $input);

        return back()->with('success', $message);
    }

    public function cancel(Request $request, string $booking): RedirectResponse
    {
        $this->facilities->cancel($booking, Me::of(User::signedIn($request))['employee_id'], Gate::allows('facility.manage'));

        return back()->with('info', __('Booking cancelled.'));
    }

    public function review(Request $request, string $booking): RedirectResponse
    {
        Gate::authorize('facility.manage');
        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $status = $this->facilities->review(
            $booking, $validated['decision'] === 'approve', $validated['note'] ?? null, User::signedIn($request)->user_id,
        );

        return back()->with('success', __('Booking :value1.', ['value1' => strtolower($status)]));
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('facility.manage');
        $values = $request->validate([
            'facility_id' => ['nullable', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:128'],
            'type' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:128'],
            'capacity' => ['nullable', 'integer', 'between:1,32767'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);
        $id = $values['facility_id'] ?? null;
        unset($values['facility_id']);
        $this->facilities->save($id, $values + ['location' => null, 'capacity' => null, 'description' => null]);

        $query = array_intersect_key($request->query(), ['from' => true]);

        return to_route('adm.facilities.index', $query)->with('success', __('Facility saved.'));
    }

    /**
     * @param array<mixed> $bookings
     * @return array<array-key, array<mixed>>
     */
    private function withSpans(array $bookings): array
    {
        return array_map(static fn (array $booking): array => $booking + [
            'span' => FacilityService::span($booking),
            'future' => CarbonImmutable::parse($booking['end_at'])->isFuture(),
        ], $bookings);
    }
}
