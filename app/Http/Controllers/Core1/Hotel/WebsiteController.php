<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\RoomTypePhotos;
use App\Core1\Hotel\WebsiteService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Website: guest website (/booking/) details and hero/events photos. */
final class WebsiteController
{
    public function __construct(
        private WebsiteService $website,
        private RoomTypePhotos $photos,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.website.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(): Response
    {
        return Inertia::render('core1/hotel/website', [
            'info' => $this->website->info(),
            'slots' => [
                'hero' => $this->photos->forOwner('site', 'hero'),
                'events' => $this->photos->forOwner('site', 'events'),
            ],
            'photoLimit' => RoomTypePhotos::LIMIT,
            'outlets' => $this->website->outlets(),
            'waiting' => $this->website->waiting(),
            'canManageTables' => Gate::allows('table.manage'),
            'canManageMenu' => Gate::allows('menu.manage'),
        ]);
    }

    public function saveDetails(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'tagline' => ['required', 'string', 'max:80'],
            'intro' => ['nullable', 'string', 'max:255'],
            'highlights' => ['nullable', 'string', 'max:500'],
            'events_text' => ['nullable', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:200'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'string', 'max:128'],
            'max_party' => ['nullable', 'integer', 'min:1', 'max:40'],
        ]);
        $this->website->saveDetails($input);

        return redirect()->route('core1.website.index')
            ->with('success', __('Website details saved. They show on the guest website now.'));
    }

    public function uploadPhoto(Request $request, string $slot): RedirectResponse
    {
        $this->requireSlot($slot);
        $input = $request->validate([
            'photo' => ['required', 'file'],
            'caption' => ['nullable', 'string', 'max:160'],
        ]);
        $this->photos->uploadFor('site', $slot, $input['photo'], $input['caption'] ?? null, (string) User::signedIn($request)->user_id);

        return redirect()->route('core1.website.index')
            ->with('success', __('Photo added. It shows on the website now.'));
    }

    public function showFirst(string $slot, string $photo): RedirectResponse
    {
        $this->requireSlot($slot);
        $this->photos->firstFor('site', $slot, $photo);

        return redirect()->route('core1.website.index')
            ->with('success', __('That photo is shown first now.'));
    }

    public function removePhoto(string $slot, string $photo): RedirectResponse
    {
        $this->requireSlot($slot);
        $this->photos->removeFor('site', $slot, $photo);

        return redirect()->route('core1.website.index')
            ->with('info', __('Photo removed from the website.'));
    }

    private function requireSlot(string $slot): void
    {
        if (! isset(WebsiteService::SLOTS[$slot])) {
            throw new RuleViolation(__('Choose where the photo goes.'));
        }
    }
}
