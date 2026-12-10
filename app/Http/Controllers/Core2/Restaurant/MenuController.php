<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core1\Hotel\RoomTypePhotos;
use App\Core2\Restaurant\MenuService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 Menu and recipes: dishes, VAT-inclusive prices, LOG1 stock recipes, and outlets. */
final class MenuController
{
    public function __construct(
        private MenuService $menu,
        private RoomTypePhotos $photos,
    ) {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core2.menu.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $tabs = ['menu' => 'Menu and recipes', 'outlets' => 'Outlets'];
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'menu';

        if ($tab === 'outlets') {
            $outlets = Db::all(
                'SELECT o.*, s.name AS storeroom_name, d.name AS department_name
                   FROM rest_outlets o
                   LEFT JOIN inventory_storerooms s ON s.storeroom_id = o.storeroom_id
                   LEFT JOIN departments d ON d.department_id = o.department_id
                  ORDER BY o.name',
            );
            $editingOutletId = $request->string('outlet')->toString();
            $data = [
                'outlets' => $outlets,
                'outletPhotos' => $this->menu->outletPhotos($outlets, $this->photos),
                'photoLimit' => RoomTypePhotos::LIMIT,
                'editingOutlet' => $editingOutletId === 'new'
                    ? []
                    : collect($outlets)->firstWhere('outlet_id', $editingOutletId),
                'storerooms' => Db::all('SELECT storeroom_id, name FROM inventory_storerooms WHERE is_active = 1 ORDER BY name'),
                'departments' => Lookups::departments(),
            ];
        } else {
            $items = $this->menu->items();
            $itemParam = $request->string('item')->toString();
            $editing = $itemParam !== ''
                ? ($itemParam === 'new' ? [] : $this->menu->item($itemParam))
                : null;
            $data = [
                'items' => $items,
                'photos' => $this->menu->menuPhotoUrls(array_column($items, 'menu_item_id')),
                'editing' => $editing,
                'editingPhotos' => $editing && !empty($editing['menu_item_id'])
                    ? $this->photos->forOwner('menu_item', (string) $editing['menu_item_id'])
                    : [],
                'recipeLines' => $editing && !empty($editing['menu_item_id'])
                    ? $this->menu->recipeLines((string) $editing['menu_item_id'])
                    : [],
                'categories' => Lookups::types('restaurant_category', $editing['category'] ?? null),
                'canManageCategories' => $access->scope($request->user(), 'menu.manage') === 'all',
                'stockItems' => Db::all('SELECT item_id, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name'),
                'photoLimit' => RoomTypePhotos::LIMIT,
            ];
        }

        return Inertia::render('core2/restaurant/menu', [
            'tabs' => $tabs,
            'tab' => $tab,
            'data' => $data,
        ]);
    }

    public function saveItem(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'menu_item_id' => ['nullable', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'category' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_available' => ['nullable', 'boolean'],
        ]);
        [$id, $name] = $this->menu->saveItem($input);

        return redirect()->route('core2.menu.index', ['tab' => 'menu', 'item' => $id])
            ->with('success', "$name saved. Add its recipe so stock and food cost are tracked.");
    }

    public function toggle(string $item): RedirectResponse
    {
        $this->menu->toggle($item);

        return redirect()->route('core2.menu.index', ['tab' => 'menu'])
            ->with('info', 'Availability changed.');
    }

    public function addRecipe(Request $request, string $item): RedirectResponse
    {
        $input = $request->validate([
            'item_id' => ['required', 'string', 'max:36'],
            'qty' => ['required', 'numeric', 'min:0.0001'],
        ]);
        $menuId = $this->menu->addRecipeLine($item, $input['item_id'], (float) $input['qty']);

        return redirect()->route('core2.menu.index', ['tab' => 'menu', 'item' => $menuId])
            ->with('success', 'Ingredient saved.');
    }

    public function removeRecipe(string $item, string $stockItem): RedirectResponse
    {
        $this->menu->removeRecipeLine($item, $stockItem);

        return redirect()->route('core2.menu.index', ['tab' => 'menu', 'item' => $item])
            ->with('info', 'Ingredient removed.');
    }

    public function saveOutlet(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'outlet_id' => ['nullable', 'string', 'max:36'],
            'name' => ['required', 'string', 'max:80'],
            'storeroom_id' => ['nullable', 'string', 'max:36'],
            'department_id' => ['nullable', 'string', 'max:36'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
            'opens_at' => ['nullable', 'string', 'max:10'],
            'closes_at' => ['nullable', 'string', 'max:10'],
            'show_online' => ['nullable', 'boolean'],
            'takes_bookings' => ['nullable', 'boolean'],
        ]);
        $name = $this->menu->saveOutlet($input);

        return redirect()->route('core2.menu.index', ['tab' => 'outlets'])
            ->with('success', "Outlet $name saved.");
    }

    public function uploadPhoto(Request $request, string $ownerType, string $ownerId): RedirectResponse
    {
        $id = $ownerType === 'menu_item' ? $this->menu->dishId($ownerId) : $this->menu->outletId($ownerId);
        $input = $request->validate(['photo' => ['required', 'file'], 'caption' => ['nullable', 'string', 'max:160']]);
        $this->photos->uploadFor($ownerType, $id, $input['photo'], $input['caption'] ?? null, (string) $request->user()->user_id);

        return $this->redirectAfterPhoto($ownerType, $id)->with('success', 'Photo added. It shows on the website now.');
    }

    public function showFirst(string $ownerType, string $ownerId, string $photo): RedirectResponse
    {
        $id = $ownerType === 'menu_item' ? $this->menu->dishId($ownerId) : $this->menu->outletId($ownerId);
        $this->photos->firstFor($ownerType, $id, $photo);

        return $this->redirectAfterPhoto($ownerType, $id)->with('success', 'That photo is shown first now.');
    }

    public function removePhoto(string $ownerType, string $ownerId, string $photo): RedirectResponse
    {
        $id = $ownerType === 'menu_item' ? $this->menu->dishId($ownerId) : $this->menu->outletId($ownerId);
        $this->photos->removeFor($ownerType, $id, $photo);

        return $this->redirectAfterPhoto($ownerType, $id)->with('info', 'Photo removed from the website.');
    }

    private function redirectAfterPhoto(string $ownerType, string $id): RedirectResponse
    {
        return $ownerType === 'menu_item'
            ? redirect()->route('core2.menu.index', ['tab' => 'menu', 'item' => $id])
            : redirect()->route('core2.menu.index', ['tab' => 'outlets', 'outlet' => $id]);
    }
}
