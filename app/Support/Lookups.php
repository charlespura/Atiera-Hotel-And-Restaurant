<?php

namespace App\Support;

/** The option lists the legacy pages built with hr_*_options(), as plain rows for React selects. */
final class Lookups
{
    /**
     * hr_configurable_type_values(): active names of a group, plus an inactive one still in use.
     *
     * @return list<mixed>
     */
    public static function types(string $group, ?string $keepInactive = null): array
    {
        return array_column(Db::all(
            'SELECT name FROM hr_configurable_types WHERE group_key = ? AND (is_active = 1 OR name = ?) ORDER BY sort_order, name',
            [$group, $keepInactive ?? ''],
        ), 'name');
    }

    /** hr_configurable_type_is_active() */
    public static function typeIsActive(string $group, string $name): bool
    {
        return $name !== '' && (bool) Db::val('SELECT 1 FROM hr_configurable_types WHERE group_key = ? AND name = ? AND is_active = 1', [$group, $name]);
    }

    /** hr_configurable_type_behavior() */
    public static function typeBehavior(string $group, string $name): ?string
    {
        $value = $name !== '' ? Db::val('SELECT behavior_key FROM hr_configurable_types WHERE group_key = ? AND name = ? LIMIT 1', [$group, $name]) : null;

        return $value === null ? null : (string) $value;
    }

    /** hr_configurable_type_system_name() */
    public static function typeSystemName(string $group, string $key): ?string
    {
        $value = Db::val('SELECT name FROM hr_configurable_types WHERE group_key = ? AND system_key = ? AND is_active = 1 LIMIT 1', [$group, $key]);

        return $value === null ? null : (string) $value;
    }

    /** @return array<int, array<string, mixed>> active restaurant outlets, id and name */
    public static function outlets(): array
    {
        return Db::all('SELECT outlet_id, name FROM rest_outlets WHERE is_active = 1 ORDER BY name');
    }

    /** @return array<int, array<string, mixed>> active hotel rooms, id and number, by floor */
    public static function rooms(): array
    {
        return Db::all('SELECT room_id, room_no FROM hotel_rooms WHERE is_active = 1 ORDER BY floor, room_no');
    }

    /** @return array<int, array<string, mixed>> active storerooms, id and name */
    public static function storerooms(): array
    {
        return Db::all('SELECT storeroom_id, name FROM inventory_storerooms WHERE is_active = 1 ORDER BY name');
    }

    /** @return array<int, array<string, mixed>> active stock items, id, name and unit */
    public static function stockItems(): array
    {
        return Db::all('SELECT item_id, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name');
    }

    public static function positionMatches(?string $departmentId, ?string $positionId): bool
    {
        return (bool) ($departmentId && $positionId && Db::val(
            'SELECT 1 FROM positions p JOIN departments d ON d.department_id = p.department_id WHERE p.position_id = ? AND d.department_id = ?',
            [$positionId, $departmentId],
        ));
    }

    /** @return array<int, array<string, mixed>> every position with its department */
    public static function positions(): array
    {
        return Db::all('SELECT position_id, title, department_id FROM positions ORDER BY title');
    }

    /** @return array<int, array<string, mixed>> active contract types */
    public static function contractTypes(): array
    {
        return Db::all("SELECT contract_type_id, name FROM contract_types WHERE is_active = 1 AND name <> '' ORDER BY name");
    }

    /** @return array<int, array<string, mixed>> active and on-leave employees, id and full name, by first name */
    public static function employeeNames(): array
    {
        return Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2) ORDER BY first_name, last_name");
    }

    /**
     * hr_department_options()
     *
     * @return list<array<string, mixed>>
     */
    public static function departments(): array
    {
        return Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /**
     * hr_employee_options(): active employees, labelled "Name · Department". $scope is an Access::scopeWhere()
     * result on alias e, for hr_employee_options($permission); without it every employee is listed.
     *
     * @param  array{0: string, 1: array<int, string>}|null  $scope
     * @return list<array<string, mixed>>
     */
    public static function employees(bool $activeOnly = true, ?array $scope = null): array
    {
        return array_map(static fn (array $row): array => [
            'value' => $row['employee_id'],
            'label' => $row['full_name'].' · '.($row['department_name'] ?? 'No department'),
        ], Db::all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE ".($scope[0] ?? '1 = 1').($activeOnly ? ' AND e.status IN (1, 2)' : '').'
              ORDER BY e.first_name, e.last_name',
            $scope[1] ?? [],
        ));
    }

    /**
     * hr_employee(): the employee with full name and user id, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function employee(?string $employeeId): ?array
    {
        return $employeeId ? Db::one(
            "SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name FROM employees e WHERE e.employee_id = ?",
            [$employeeId],
        ) : null;
    }
}
