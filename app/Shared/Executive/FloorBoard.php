<?php

namespace App\Shared\Executive;

use App\Support\Db;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the Live Office shows of the hotel itself: which rooms are taken or wait for cleaning, which tables have an open
 * order, which vehicles are out, and how many items run low in the storeroom. States only: no guest names and no
 * amounts. A part that cannot be read is left empty, so the floor and its people still show.
 */
final class FloorBoard
{
    private const TABLES = 12; // the restaurant floor has room for this many

    private const VEHICLES = 2; // parking places in the garage

    /**
     * @return array{
     *     rooms: list<array{no: string, floor: int, type: string, state: string}>,
     *     tables: list<array{name: string, seats: int, state: string}>,
     *     vehicles: list<array{name: string, type: string, state: string}>,
     *     stock: array{items: int, low: int}|null
     * }
     */
    public function now(): array
    {
        return [
            'rooms' => $this->read('rooms', $this->rooms(...)) ?? [],
            'tables' => $this->read('tables', $this->tables(...)) ?? [],
            'vehicles' => $this->read('vehicles', $this->vehicles(...)) ?? [],
            'stock' => $this->read('stock', $this->stock(...)),
        ];
    }

    /** @return list<array{no: string, floor: int, type: string, state: string}> */
    private function rooms(): array
    {
        $rows = Db::all("SELECT r.room_no, r.floor, t.name AS type, r.housekeeping_status,
                EXISTS (SELECT 1 FROM hotel_reservations s WHERE s.room_id = r.room_id AND s.status = 'Checked in') AS taken
            FROM hotel_rooms r
            JOIN hotel_room_types t ON t.type_id = r.type_id
            WHERE r.is_active = 1
            ORDER BY r.floor, r.room_no");

        return array_map(fn (array $room): array => [
            'no' => (string) $room['room_no'],
            'floor' => (int) $room['floor'],
            'type' => (string) $room['type'],
            'state' => match (true) {
                (bool) $room['taken'] => 'stay',
                $room['housekeeping_status'] === 'Out of order' => 'closed',
                $room['housekeeping_status'] === 'Dirty' => 'dirty',
                default => 'empty',
            },
        ], array_values($rows));
    }

    /** @return list<array{name: string, seats: int, state: string}> */
    private function tables(): array
    {
        $rows = Db::all("SELECT t.name, t.seats,
                EXISTS (SELECT 1 FROM rest_orders o WHERE o.table_id = t.table_id AND o.status = 'Open') AS busy
            FROM rest_tables t
            JOIN rest_outlets u ON u.outlet_id = t.outlet_id
            WHERE t.is_active = 1 AND u.is_active = 1
            ORDER BY u.name = 'Main restaurant' DESC, u.name, LENGTH(t.name), t.name
            LIMIT ".self::TABLES);

        return array_map(fn (array $table): array => [
            'name' => (string) $table['name'],
            'seats' => (int) $table['seats'],
            'state' => $table['busy'] ? 'busy' : 'free',
        ], array_values($rows));
    }

    /** @return list<array{name: string, type: string, state: string}> */
    private function vehicles(): array
    {
        $rows = Db::all('SELECT name, type, status FROM fleet_vehicles ORDER BY name, vehicle_id LIMIT '.self::VEHICLES);

        return array_map(fn (array $vehicle): array => [
            'name' => (string) $vehicle['name'],
            'type' => (string) $vehicle['type'],
            'state' => match ($vehicle['status']) {
                'On trip' => 'trip',
                'Under maintenance', 'Out of service' => 'repair',
                default => 'ready',
            },
        ], array_values($rows));
    }

    /**
     * Items with a reorder level, and how many of them are at or under it.
     *
     * @return array{items: int, low: int}
     */
    private function stock(): array
    {
        $row = Db::one('SELECT COUNT(*) AS items, SUM(CASE WHEN COALESCE(s.on_hand, 0) <= i.reorder_level THEN 1 ELSE 0 END) AS low
            FROM inventory_items i
            LEFT JOIN (SELECT item_id, SUM(qty) AS on_hand FROM inventory_stock GROUP BY item_id) s ON s.item_id = i.item_id
            WHERE i.is_active = 1 AND i.reorder_level > 0') ?? [];

        return ['items' => (int) ($row['items'] ?? 0), 'low' => (int) ($row['low'] ?? 0)];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $part
     * @return T|null
     */
    private function read(string $name, Closure $part): mixed
    {
        try {
            return $part();
        } catch (Throwable $error) {
            Log::warning("Live Office board: $name could not be read: ".$error->getMessage());

            return null;
        }
    }
}
