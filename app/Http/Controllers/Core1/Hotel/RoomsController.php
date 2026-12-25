<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\RoomService;
use App\Core1\Hotel\RoomTypePhotos;
use App\Models\User;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class RoomsController
{
    public function __construct(private RoomService $rooms, private RoomTypePhotos $photos) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.rooms.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $canManage = Gate::allows('room.manage');
        $tabs = ['board' => 'Room status'];
        if ($canManage) {
            $tabs += ['types' => 'Room types and rooms', 'rates' => 'Seasonal rates'];
        }

        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'board';
        $today = date('Y-m-d');
        $data = match ($tab) {
            'types' => $this->typeData($request),
            'rates' => ['types' => $this->rooms->types(), 'rates' => $this->rooms->rates($today)],
            default => ['board' => $this->rooms->board($today), 'canOpenFolio' => Gate::allows('frontdesk.manage')],
        };

        return Inertia::render('core1/hotel/rooms', [
            'tabs' => $tabs, 'tab' => $tab, 'today' => $today, 'data' => $data,
        ]);
    }

    public function saveType(Request $request, ?string $type = null): RedirectResponse
    {
        Gate::authorize('room.manage');
        $input = $request->validate([
            'code' => ['nullable', 'string', 'max:12'],
            'name' => ['nullable', 'string', 'max:80'],
            'base_rate' => ['nullable', 'numeric', 'max:9999999999.99'],
            'extra_person_rate' => ['nullable', 'numeric', 'max:9999999999.99'],
            'max_guests' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer', 'between:-32768,32767'],
            'amenities' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $name = $this->rooms->saveType($type, $input);

        return $this->backTo('types')->with('success', __('Room type :value1 saved.', ['value1' => $name]));
    }

    public function saveRoom(Request $request, ?string $room = null): RedirectResponse
    {
        Gate::authorize('room.manage');
        $input = $request->validate([
            'room_no' => ['nullable', 'string', 'max:10'],
            'type_id' => ['nullable', 'string', 'max:36'],
            'floor' => ['nullable', 'integer', 'max:99'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $number = $this->rooms->saveRoom($room, $input);

        return $this->backTo('types')->with('success', __('Room :value1 saved.', ['value1' => $number]));
    }

    public function saveRate(Request $request): RedirectResponse
    {
        Gate::authorize('room.manage');
        $input = $request->validate([
            'type_id' => ['nullable', 'string', 'max:36'],
            'name' => ['nullable', 'string', 'max:80'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'rate' => ['nullable', 'numeric', 'max:9999999999.99'],
        ]);
        $name = $this->rooms->addRate($input);

        return $this->backTo('rates')->with('success', __('Seasonal rate :value1 saved.', ['value1' => $name]));
    }

    public function removeRate(string $rate): RedirectResponse
    {
        Gate::authorize('room.manage');
        $this->rooms->deleteRate($rate);

        return $this->backTo('rates')->with('info', __('Seasonal rate removed. Reservations already made keep their agreed rate.'));
    }

    public function revenueDepartment(Request $request): RedirectResponse
    {
        Gate::authorize('room.manage');
        $input = $request->validate(['department_id' => ['nullable', 'string', 'max:36']]);
        $this->rooms->setRevenueDepartment($input['department_id'] ?? '');

        return $this->backTo('types')->with('success', __('Room revenue now goes to the chosen department in FIN.'));
    }

    public function uploadPhoto(Request $request, string $type): RedirectResponse
    {
        Gate::authorize('room.manage');
        $input = $request->validate(['photo' => ['required', 'file'], 'caption' => ['nullable', 'string', 'max:160']]);
        $this->photos->upload($type, $input['photo'], $input['caption'] ?? null, User::signedIn($request)->user_id);

        return $this->backTo('types', $type)->with('success', __('Photo added. It shows on the website now.'));
    }

    public function showFirst(string $type, string $photo): RedirectResponse
    {
        Gate::authorize('room.manage');
        $this->photos->first($type, $photo);

        return $this->backTo('types', $type)->with('success', __('That photo is shown first now.'));
    }

    public function removePhoto(string $type, string $photo): RedirectResponse
    {
        Gate::authorize('room.manage');
        $this->photos->remove($type, $photo);

        return $this->backTo('types', $type)->with('info', __('Photo removed from the website.'));
    }

    /** @return array<string, mixed> */
    private function typeData(Request $request): array
    {
        $types = $this->rooms->types();
        $rooms = $this->rooms->rooms();
        $type = $request->string('type')->toString();
        $room = $request->string('room')->toString();

        return [
            'types' => $types, 'rooms' => $rooms, 'galleries' => $this->photos->forTypes($types), 'photoLimit' => RoomTypePhotos::LIMIT,
            'editingType' => collect($types)->firstWhere('type_id', $type),
            'editingRoom' => collect($rooms)->firstWhere('room_id', $room),
            'createRoom' => $room === 'new',
            'departments' => Lookups::departments(),
            'revenueDepartment' => $this->rooms->revenueDepartment(),
        ];
    }

    private function backTo(string $tab, ?string $type = null): RedirectResponse
    {
        return to_route('core1.rooms.index', array_filter(['tab' => $tab, 'type' => $type]));
    }
}
