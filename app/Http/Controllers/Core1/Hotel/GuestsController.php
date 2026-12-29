<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\LoyaltyMembers;
use App\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class GuestsController
{
    public function __construct(private GuestService $guests, private LoyaltyMembers $members) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.guests.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        Gate::authorize('guest.manage');
        $tabs = ['guests' => 'Guests', 'feedback' => 'Feedback'];
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'guests';
        $id = $request->string('id')->trim()->toString();
        $guest = $id !== '' ? $this->guests->find($id) : null;
        $stays = $guest ? $this->guests->stays($id) : [];
        $list = ListPage::from($request);

        return Inertia::render('core1/hotel/guests', [
            'tabs' => $tabs,
            'tab' => $tab,
            'guests' => $guest === null && $tab === 'guests' ? $this->guests->listing($list) : null,
            'guest' => $guest ? $this->guests->profile($guest) : null,
            'stays' => $stays,
            'stats' => $guest ? $this->guests->statistics($stays) : null,
            'customers' => $guest ? $this->guests->customers() : [],
            'feedback' => $guest === null && $tab === 'feedback' ? $this->guests->feedback($list) : null,
            'feedbackTotals' => $guest === null && $tab === 'feedback' ? $this->guests->feedbackTotals() : null,
            'loyalty' => ($member = $guest ? $this->members->ofGuest($id) : null) ? $this->members->card($member) : null,
            'canOpenLoyalty' => Gate::any(['loyalty.enroll', 'loyalty.manage']),
        ]);
    }

    public function update(Request $request, string $guest): RedirectResponse
    {
        Gate::authorize('guest.manage');
        $profile = $this->guests->find($guest);
        abort_if($profile === null, 404, 'Guest not found.');
        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'max:128'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'vip' => ['nullable', 'boolean'],
            'blacklisted' => ['nullable', 'boolean'],
            'blacklist_reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'customer_id' => ['nullable', 'string', 'max:36'],
        ]);
        $this->guests->save($profile, $data);

        return to_route('core1.guests.index', ['id' => $guest])->with('success', __('Guest profile saved.'));
    }

    public function feedback(Request $request, string $guest): RedirectResponse
    {
        Gate::authorize('guest.manage');
        $data = $request->validate([
            'reservation_id' => ['nullable', 'string', 'max:36'],
            'rating' => ['nullable', 'integer'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->guests->saveFeedback(
            $guest,
            $data['reservation_id'] ?? null,
            (int) ($data['rating'] ?? 0),
            $data['comments'] ?? null,
        );

        return to_route('core1.guests.index', ['id' => $guest])->with('success', __('Feedback saved.'));
    }
}
