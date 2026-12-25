<?php

namespace App\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Settings > Dropdown types (legacy app/Shared/Settings/ConfigurableTypeService.php with hr_configurable_type_groups()
 * and hr_configurable_type_usage()): the options of each configurable dropdown (hr_configurable_types). Renaming an
 * option also renames it where it is used; a group with a mirror table (shift request types, claim event types) keeps
 * that table in step. Built-in options keep their name, used options keep their classification.
 */
final class ConfigurableTypeService
{
    /**
     * Navigation only. These editors own their validation, storage and workflow permissions. Every type here and in
     * GROUPS has one lucide icon (resources/js/components/shell/tab-icon.tsx), shown in the Configurable Types menu
     * and on the type's module tab, so a page has the same icon wherever it is listed.
     */
    public const EDITORS = [
        'shift_status' => ['label' => 'Status types', 'icon' => 'badge-check', 'path' => '/hr3/shift/status-type', 'permission' => 'schedule.manage', 'minimum_scope' => 'department'],
        'shifts' => ['label' => 'Shifts', 'icon' => 'plus-circle', 'path' => '/hr3/shift/add-shift', 'permission' => 'schedule.manage', 'minimum_scope' => 'department'],
        'holiday_types' => ['label' => 'Holiday types', 'icon' => 'calendar-heart', 'path' => '/hr3/shift/holiday?tab=types', 'permission' => 'schedule.manage', 'minimum_scope' => 'department'],
        'leave_types' => ['label' => 'Leave types', 'icon' => 'calendar-plus', 'path' => '/hr3/leave/leave-type', 'permission' => 'leave.approve', 'minimum_scope' => 'department'],
        'expense_types' => ['label' => 'Claim expense types', 'icon' => 'receipt', 'path' => '/hr3/claims/expenses-type', 'permission' => 'claims.approve', 'minimum_scope' => 'department'],
        'department_types' => ['label' => 'Department types', 'icon' => 'building', 'path' => '/shared/employee/department-type', 'permission' => 'employee.edit'],
        'position_types' => ['label' => 'Position types', 'icon' => 'briefcase', 'path' => '/shared/employee/position-type', 'permission' => 'employee.edit'],
        'employment_types' => ['label' => 'Employment types', 'icon' => 'file-text', 'path' => '/shared/employee/contract-type', 'permission' => 'employee.edit'],
        'benefit_types' => ['label' => 'Benefit types', 'icon' => 'heart-handshake', 'path' => '/hr4/benefits/types', 'permission' => 'benefits.manage'],
        'loan_types' => ['label' => 'Loan types', 'icon' => 'hand-coins', 'path' => '/hr4/loans/types', 'permission' => 'loan.manage'],
        'separation_types' => ['label' => 'Separation types', 'icon' => 'log-out', 'path' => '/hr4/separation/types', 'permission' => 'separation.approve'],
        'room_types' => ['label' => 'Room types and rooms', 'icon' => 'bed-double', 'path' => '/core1/hotel/rooms?tab=types', 'permission' => 'room.manage', 'minimum_scope' => 'own'],
    ];

    /** hr_configurable_type_groups(): table and column names here are the only ones the SQL below interpolates. */
    public const GROUPS = [
        'appraisal_cycle' => [
            'path' => '/hr1/performance/cycle-types', 'module' => 'performance',
            'label' => 'Appraisal cycle types', 'icon' => 'clipboard-check', 'permission' => 'performance.manage', 'uses' => [['appraisal_cycles', 'cycle_type']]],
        'recognition_badge' => [
            'path' => '/hr1/recognition/badges', 'module' => 'recognition',
            'label' => 'Recognition badges', 'icon' => 'award', 'permission' => 'recognition.moderate', 'uses' => [['recognitions', 'badge']]],
        'legal_type' => [
            'path' => '/adm/administrative/legal-types', 'module' => 'adm_legal',
            'label' => 'Legal item types', 'icon' => 'scroll-text', 'permission' => 'legal.manage', 'uses' => [['legal_matters', 'type']], 'behaviors' => ['document' => 'Contract, permit or license', 'case' => 'Legal case']],
        'restaurant_category' => [
            'path' => '/core2/restaurant/menu-categories', 'module' => 'core2_menu',
            'label' => 'Menu categories', 'icon' => 'utensils', 'permission' => 'menu.manage', 'uses' => [['rest_menu_items', 'category']], 'behaviors' => ['Food' => 'Food', 'Beverage' => 'Beverage']],
        'vehicle_type' => [
            'path' => '/log2/fleet/vehicle-types', 'module' => 'log2_vehicles',
            'label' => 'Vehicle types', 'icon' => 'car', 'permission' => 'vehicle.manage', 'uses' => [['fleet_vehicles', 'type']]],
        'vehicle_fuel' => [
            'path' => '/log2/fleet/fuel-types', 'module' => 'log2_vehicles',
            'label' => 'Vehicle fuel types', 'icon' => 'fuel', 'permission' => 'vehicle.manage', 'uses' => [['fleet_vehicles', 'fuel_type']]],
        'fleet_trip_type' => [
            'path' => '/log2/fleet/trip-types', 'module' => 'log2_trips',
            'label' => 'Fleet trip types', 'icon' => 'route', 'permission' => 'vehicle.manage', 'uses' => [['fleet_trips', 'trip_type']], 'behaviors' => ['standard' => 'Standard trip', 'guest_transfer' => 'Guest transfer (adds charge to guest folio)']],
        'record_category' => [
            'path' => '/adm/administrative/record-categories', 'module' => 'adm_records',
            'label' => 'Records categories', 'icon' => 'folder-open', 'permission' => 'records.manage', 'uses' => [['records_documents', 'category']]],
        'facility_type' => [
            'path' => '/adm/administrative/facility-types', 'module' => 'adm_facilities',
            'label' => 'Facility types', 'icon' => 'building-2', 'permission' => 'facility.manage', 'uses' => [['facilities', 'type']]],
        'visitor_id_type' => [
            'path' => '/adm/administrative/visitor-id-types', 'module' => 'adm_visitors',
            'label' => 'Visitor ID types', 'icon' => 'id-card', 'permission' => 'visitor.manage', 'uses' => [['visitors', 'id_type']]],
        'supplier_category' => [
            'path' => '/log1/logistics/supplier-categories', 'module' => 'logistics',
            'label' => 'Supplier categories', 'icon' => 'store', 'permission' => 'supplier.manage', 'uses' => [['suppliers', 'category']]],
        'asset_category' => [
            'path' => '/log1/logistics/asset-categories', 'module' => 'log1_assets',
            'label' => 'Asset categories', 'icon' => 'boxes', 'permission' => 'asset.manage', 'uses' => [['assets', 'category']]],
        'banquet_event_type' => [
            'path' => '/core2/restaurant/banquet-event-types', 'module' => 'core2_banquets',
            'label' => 'Banquet event types', 'icon' => 'party-popper', 'permission' => 'banquet.manage', 'uses' => [['rest_events', 'event_type']], 'behaviors' => ['Individual' => 'Individual customer', 'Corporate' => 'Corporate customer']],
        'competency_category' => [
            'path' => '/hr2/competency/categories', 'module' => 'competency',
            'label' => 'Competency categories', 'icon' => 'target', 'permission' => 'competency.manage', 'uses' => [['competencies', 'category']]],
        'customer_type' => [
            'path' => '/fin/financials/customer-types', 'module' => 'fin_receivables',
            'label' => 'Customer types', 'icon' => 'users', 'permission' => 'receivables.manage', 'uses' => [['fin_customers', 'type']]],
        'announcement_category' => [
            'path' => '/shared/announcements/types', 'module' => 'announcements',
            'label' => 'Announcement types', 'icon' => 'megaphone', 'permission' => 'announcement.manage', 'uses' => [['announcements', 'category']]],
        'lost_item_category' => [
            'path' => '/core1/hotel/lost-item-categories', 'module' => 'core1_lostfound',
            'label' => 'Lost & Found item categories', 'icon' => 'package', 'permission' => 'lostfound.manage', 'uses' => [['lost_items', 'category'], ['lost_inquiries', 'category']],
            'behaviors' => ['standard' => 'Standard (shelf)', 'valuable' => 'Valuable (safe, seal number, two people)', 'cash' => 'Cash (turned over to FIN)', 'perishable' => 'Perishable (kept 1 day)']],
        'housekeeping_task' => [
            'path' => '/core1/hotel/housekeeping-task-types', 'module' => 'core1_housekeeping',
            'label' => 'Housekeeping task types', 'icon' => 'sparkles', 'permission' => 'housekeeping.manage', 'uses' => [['hotel_hk_tasks', 'kind']],
            'behaviors' => ['standard' => 'Standard cleaning task', 'deep_clean' => 'Deep clean (marks room dirty)', 'turndown' => 'Turndown (does not mark room clean)']],
        'shift_request_type' => [
            'path' => '/hr3/shift/request-types', 'module' => 'shift',
            'label' => 'Shift request types', 'icon' => 'repeat', 'permission' => 'schedule.manage', 'minimum_scope' => 'department',
            'uses' => [],
            'max_length' => 32, 'description' => true,
            'mirror' => ['table' => 'request_types', 'id' => 'type_id', 'name' => 'type_name', 'description' => 'description', 'behavior' => 'behavior_key', 'active' => 'is_active', 'updated_at' => 'updated_at'],
            'usage_refs' => [['table' => 'employee_shift_requests', 'column' => 'request_type_id']],
            'behaviors' => [
                'extra_shift' => 'Work an extra shift',
                'day_off' => 'Change of rest day',
                'swap' => 'Swap shifts with a co-worker',
                'half_day' => 'Half-day leave (redirect to leave request)',
            ],
            'inactive_behaviors' => ['half_day'],
        ],
        'claim_event_type' => [
            'path' => '/hr3/claims/event-types', 'module' => 'claims',
            'label' => 'Claim event types', 'icon' => 'calendar-check', 'permission' => 'claims.approve', 'minimum_scope' => 'department',
            'uses' => [],
            'description' => true,
            'mirror' => ['table' => 'claim_event_types', 'id' => 'event_type_id', 'name' => 'event_name', 'description' => 'description', 'active' => 'is_active'],
            'usage_refs' => [['table' => 'claims', 'column' => 'event_type_id']],
        ],
    ];

    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, mixed> */
    public static function spec(string $group): array
    {
        return self::GROUPS[$group] ?? throw new RuleViolation(__('Unknown dropdown type group.'));
    }

    /** @return array<string, mixed>|null */
    public function find(string $group, string $id): ?array
    {
        return Db::one('SELECT * FROM hr_configurable_types WHERE group_key = ? AND type_id = ?', [$group, $id]);
    }

    /**
     * Every option of the group in its order, each with how many records use it.
     *
     * @return list<array<string, mixed>>
     */
    public function types(string $group): array
    {
        $types = Db::all('SELECT * FROM hr_configurable_types WHERE group_key = ? ORDER BY sort_order, name', [$group]);
        foreach ($types as &$type) {
            $type['used'] = $this->usage($group, (string) $type['name']);
        }

        return $types;
    }

    /** hr_configurable_type_usage(): records that use the option, by name and (for mirrored groups) by id. */
    public function usage(string $group, string $name): int
    {
        $spec = self::GROUPS[$group] ?? null;
        if (! $spec || $name === '') {
            return 0;
        }
        $count = 0;
        foreach ($spec['uses'] as [$table, $column]) {
            $count += (int) Db::val("SELECT COUNT(*) FROM $table WHERE $column = ?", [$name]);
        }
        if (! empty($spec['usage_refs'])) {
            $id = Db::val('SELECT type_id FROM hr_configurable_types WHERE group_key = ? AND name = ? LIMIT 1', [$group, $name]);
            if ($id !== null) {
                foreach ($spec['usage_refs'] as $ref) {
                    $count += (int) Db::val('SELECT COUNT(*) FROM '.$ref['table'].' WHERE '.$ref['column'].' = ?', [$id]);
                }
            }
        }

        return $count;
    }

    /**
     * Adds an option ($id '') or updates one ($in: name, description, behavior_key, sort_order; $activeTicked). Throws
     * RuleViolation with the legacy message; returns the message to show after saving.
     *
     * @param array<string, string> $in
     */
    public function save(string $group, string $id, array $in, bool $activeTicked): string
    {
        $spec = self::spec($group);
        $maxLength = max(1, min(100, (int) ($spec['max_length'] ?? 100)));
        $name = trim(mb_substr((string) $in['name'], 0, $maxLength));
        $description = ! empty($spec['description']) ? mb_substr(trim((string) $in['description']), 0, 255) : null;
        $before = $id !== '' ? $this->find($group, $id) : null;
        $used = $before ? $this->usage($group, (string) $before['name']) : 0;
        $systemType = $before && ! empty($before['system_key']);
        $behaviorOptions = $spec['behaviors'] ?? [];
        $behavior = $behaviorOptions ? (string) $in['behavior_key'] : null;
        $behavior = $behaviorOptions && ! array_key_exists($behavior, $behaviorOptions) ? (string) array_key_first($behaviorOptions) : $behavior;
        $nameChanged = $before && $name !== $before['name'];
        $behaviorChanged = $before && ! $systemType && $before['behavior_key'] !== $behavior;

        if ($name === '') {
            throw new RuleViolation(__('Type name is required.'));
        } elseif ($id !== '' && ! $before) {
            throw new RuleViolation(__('Type not found.'));
        } elseif ($systemType && $nameChanged) {
            throw new RuleViolation(__('This built-in type is required by a system workflow and cannot be renamed or deactivated.'));
        } elseif ($used && $behaviorChanged) {
            throw new RuleViolation(__('This type is already used, so its workflow classification is locked.'));
        } elseif (Db::val('SELECT 1 FROM hr_configurable_types WHERE group_key = ? AND name = ? AND type_id <> ?', [$group, $name, $id])) {
            throw new RuleViolation(__('A type with that name already exists in this dropdown.'));
        }
        $inactiveBehavior = in_array((string) $behavior, $spec['inactive_behaviors'] ?? [], true);
        $sortOrder = max(0, min(9999, (int) $in['sort_order']));
        $now = now()->format('Y-m-d H:i:s');
        $mirror = $spec['mirror'] ?? null;

        try {
            if ($before) {
                $isActive = $systemType ? 1 : ($inactiveBehavior ? 0 : ($activeTicked ? 1 : 0));
                $savedBehavior = $systemType ? $before['behavior_key'] : $behavior;
                Db::tx(function () use ($spec, $before, $name, $description, $savedBehavior, $isActive, $sortOrder, $id, $group, $nameChanged, $mirror, $now): void {
                    if ($nameChanged) {
                        foreach ($spec['uses'] as [$table, $column]) {
                            Db::exec("UPDATE $table SET $column = ? WHERE $column = ?", [$name, $before['name']]);
                        }
                    }
                    Db::exec('UPDATE hr_configurable_types SET name = ?, description = ?, behavior_key = ?, is_active = ?, sort_order = ? WHERE type_id = ? AND group_key = ?',
                        [$name, $description, $savedBehavior, $isActive, $sortOrder, $id, $group]);
                    if ($mirror) {
                        $sets = [$mirror['name'].' = ?', $mirror['active'].' = ?'];
                        $values = [$name, $isActive];
                        foreach (['description' => $description, 'behavior' => $savedBehavior, 'updated_at' => $now] as $key => $value) {
                            if (isset($mirror[$key])) {
                                $sets[] = $mirror[$key].' = ?';
                                $values[] = $value;
                            }
                        }
                        Db::exec('UPDATE '.$mirror['table'].' SET '.implode(', ', $sets).' WHERE '.$mirror['id'].' = ?', [...$values, $id]);
                    }
                });
                $this->audit->log('configurable_type.update', ['group' => $group, 'type_id' => $id], [
                    'description' => 'Updated '.$spec['label'].' option '.$name,
                    'before' => $before,
                    'after' => ['name' => $name, 'description' => $description, 'behavior_key' => $behavior, 'is_active' => $isActive, 'sort_order' => $sortOrder],
                ]);

                return 'Dropdown type updated.';
            }
            $id = (string) Str::uuid();
            $sortOrder = $sortOrder ?: (int) Db::val('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM hr_configurable_types WHERE group_key = ?', [$group]);
            $isActive = $inactiveBehavior ? 0 : ($activeTicked ? 1 : 0);
            Db::tx(function () use ($id, $group, $name, $description, $behavior, $isActive, $sortOrder, $mirror, $now): void {
                Db::exec('INSERT INTO hr_configurable_types (type_id, group_key, name, description, behavior_key, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $group, $name, $description, $behavior, $isActive, $sortOrder]);
                if ($mirror) {
                    $columns = [$mirror['id'], $mirror['name'], $mirror['active']];
                    $values = [$id, $name, $isActive];
                    foreach (['description' => $description, 'behavior' => $behavior, 'updated_at' => $now, 'created_at' => $now] as $key => $value) {
                        if (isset($mirror[$key])) {
                            $columns[] = $mirror[$key];
                            $values[] = $value;
                        }
                    }
                    Db::exec('INSERT INTO '.$mirror['table'].' ('.implode(', ', $columns).') VALUES ('.implode(', ', array_fill(0, count($values), '?')).')', $values);
                }
            });
            $this->audit->log('configurable_type.create', ['group' => $group, 'type_id' => $id], ['description' => 'Added '.$spec['label'].' option '.$name]);

            return 'Dropdown type added.';
        } catch (UniqueConstraintViolationException) {
            throw new RuleViolation(__('A type with that name already exists in this dropdown.'));
        }
    }

    /**
     * Removes an option: a used one is only deactivated (kept in history), a built-in one stays.
     *
     * @return array{0: string, 1: string} [flash type, message]
     */
    public function remove(string $group, string $id): array
    {
        $spec = self::spec($group);
        $type = $this->find($group, $id);
        if (! $type) {
            return ['danger', 'Type not found.'];
        }
        if (! empty($type['system_key'])) {
            return ['danger', 'This built-in type is required by a system workflow and cannot be removed.'];
        }
        $mirror = $spec['mirror'] ?? null;
        if ($this->usage($group, (string) $type['name']) > 0) {
            Db::tx(function () use ($mirror, $id): void {
                Db::exec('UPDATE hr_configurable_types SET is_active = 0 WHERE type_id = ?', [$id]);
                if ($mirror) {
                    Db::exec('UPDATE '.$mirror['table'].' SET '.$mirror['active'].' = 0'.(isset($mirror['updated_at']) ? ', '.$mirror['updated_at'].' = ?' : '').' WHERE '.$mirror['id'].' = ?',
                        isset($mirror['updated_at']) ? [now()->format('Y-m-d H:i:s'), $id] : [$id]);
                }
            });
            $this->audit->log('configurable_type.deactivate', ['group' => $group, 'type_id' => $id], [
                'description' => 'Deactivated '.$spec['label'].' option '.$type['name'], 'before' => $type, 'after' => ['is_active' => 0],
            ]);

            return ['info', 'This type is in use, so it was deactivated and kept in history.'];
        }
        Db::tx(function () use ($mirror, $id): void {
            if ($mirror) {
                Db::exec('DELETE FROM '.$mirror['table'].' WHERE '.$mirror['id'].' = ?', [$id]);
            }
            Db::exec('DELETE FROM hr_configurable_types WHERE type_id = ?', [$id]);
        });
        $this->audit->log('configurable_type.delete', ['group' => $group, 'type_id' => $id], [
            'description' => 'Deleted unused '.$spec['label'].' option '.$type['name'], 'before' => $type, 'after' => ['deleted' => true],
        ]);

        return ['success', 'Unused type deleted.'];
    }
}
