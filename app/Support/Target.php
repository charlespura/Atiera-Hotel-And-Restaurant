<?php

namespace App\Support;

final class Target
{
    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function of(array|object $row): array
    {
        $row = (array) $row;

        return [
            'employee_id' => $row['employee_id'] ?? null,
            'department_id' => $row['department_id'] ?? null,
            'assigned_employee_ids' => $row['assigned_employee_ids'] ?? [],
        ];
    }
}
