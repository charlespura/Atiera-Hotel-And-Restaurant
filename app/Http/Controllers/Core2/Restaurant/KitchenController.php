<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core2\Restaurant\KitchenService;
use App\Core2\Restaurant\MenuService;
use App\Support\Db;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 Kitchen display: dishes sent from the POS, grouped by order. */
final class KitchenController
{
    public function __construct(
        private KitchenService $kitchen,
        private MenuService $menu,
    ) {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core2.kitchen.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request): Response
    {
        $outletId = $request->string('outlet')->toString();
        $lines = $this->kitchen->lines($outletId);
        $photos = $this->menu->menuPhotoUrls(array_column($lines, 'menu_item_id'));

        $tickets = [];
        foreach ($lines as $line) {
            $id = (string) $line['order_id'];
            if (!isset($tickets[$id])) {
                $tickets[$id] = ['head' => $line, 'lines' => []];
            }
            $tickets[$id]['lines'][] = $line;
        }

        return Inertia::render('core2/restaurant/kitchen', [
            'outletId' => $outletId,
            'outlets' => Db::all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name'),
            'tickets' => array_values($tickets),
            'photos' => $photos,
        ]);
    }

    public function move(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'action' => ['required', 'string', 'in:preparing,ready,ready_all'],
            'line_id' => ['nullable', 'string', 'max:36'],
            'order_id' => ['nullable', 'string', 'max:36'],
            'outlet' => ['nullable', 'string', 'max:36'],
        ]);
        $this->kitchen->move(
            $input['action'],
            (string) ($input['line_id'] ?? ''),
            (string) ($input['order_id'] ?? ''),
        );

        return redirect()->route('core2.kitchen.index', array_filter(['outlet' => $input['outlet'] ?? '']));
    }
}
