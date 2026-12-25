<?php

namespace App\Support;

use App\Models\User;

final class Me
{
    /** @return array<string, string|null> */
    public static function of(User $user): array
    {
        $employee = $user->employee;

        return [
            'user_id' => $user->user_id,
            'employee_id' => $employee?->employee_id,
            'department_id' => $employee?->department_id,
            'name' => $user->displayName(),
        ];
    }
}
