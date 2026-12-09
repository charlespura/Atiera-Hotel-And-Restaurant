<?php

namespace Atiera\Shared\Rbac;

use mysqli_sql_exception;

/**
 * The role list on Settings > Role types: add, rename or describe, and delete a role nobody has.
 * Each change returns [message, "success" or "error"].
 */
final class RoleTypeService
{
    public function add(string $name, string $description): array
    {
        try {
            hr_exec('INSERT INTO roles (role_id, name, description, created_at) VALUES (?, ?, ?, NOW())', [self::uuid(), $name, $description]);

            return ['Role added successfully!', 'success'];
        } catch (mysqli_sql_exception $e) {
            // If duplicate entry, show error
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return ["Role name '$name' already exists. Please choose another name.", 'error'];
            }

            return ['Failed to add role: ' . $e->getMessage(), 'error'];
        }
    }

    public function update(string $roleId, string $name, string $description): array
    {
        try {
            hr_exec('UPDATE roles SET name=?, description=? WHERE role_id=?', [$name, $description, $roleId]);

            return ['Role updated successfully!', 'success'];
        } catch (mysqli_sql_exception $e) {
            return ['Failed to update role: ' . $e->getMessage(), 'error'];
        }
    }

    /** Deletes the role unless it is assigned to someone. */
    public function delete(string $roleId): array
    {
        try {
            $count = (int) hr_val('SELECT COUNT(*) FROM user_roles WHERE role_id = ?', [$roleId]);
            if ($count > 0) {
                return ["Cannot delete role. It is assigned to $count user(s).", 'error'];
            }
            hr_exec('DELETE FROM roles WHERE role_id=?', [$roleId]);

            return ['Role deleted successfully!', 'success'];
        } catch (mysqli_sql_exception $e) {
            return ['Failed to delete role: ' . $e->getMessage(), 'error'];
        }
    }

    /** Every role, newest first. */
    public function all(): array
    {
        return hr_all('SELECT * FROM roles ORDER BY created_at DESC');
    }

    /** A random version 4 UUID. */
    private static function uuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }
}
