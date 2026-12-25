<?php

declare(strict_types=1);

namespace App\Shared\Chatbot;

use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;

/**
 * Who is asking, read fresh from the database on every message so role changes apply at once: the employee record,
 * the roles and the RBAC permissions with their scope (the same as every page). Never taken from the chat.
 */
final class ChatbotIdentity
{
    /**
     * Null when the account has no linked employee record (the chatbot needs one).
     *
     * @return array<string, mixed>|null
     */
    public static function for(User $user): ?array
    {
        $access = app(Access::class)->for($user);
        if (($access['employee_id'] ?? null) === null) {
            return null;
        }
        $employee = Db::one('SELECT e.employee_id, e.user_id, e.first_name, e.last_name, e.department_id, d.name AS department_name, p.title AS position_title
            FROM employees e LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id
            WHERE e.user_id = ? AND e.employee_id = ? LIMIT 1', [$user->user_id, $access['employee_id']]);
        if (! $employee) {
            return null;
        }
        $roles = $access['roles'] ?: ['Employee'];

        return [
            'user_id' => (string) $user->user_id,
            'employee_id' => (string) $employee['employee_id'],
            'role' => DashboardController::displayRole($roles),
            'roles' => $roles,
            'permissions' => $access['permissions'],
            'department_id' => $employee['department_id'],
            'employee' => $employee,
        ];
    }
}
