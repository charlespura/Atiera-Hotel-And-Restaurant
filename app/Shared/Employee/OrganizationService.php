<?php

namespace App\Shared\Employee;

use App\Support\Db;

/**
 * Departments and positions (legacy app/Shared/Employee/OrganizationService.php): the lists the employee pages offer,
 * and adding, changing and deleting them (Department Types and Position Types).
 */
final class OrganizationService
{
    /** @return list<array<string, mixed>> departments by name (department_id, name) */
    public function departmentNames(): array
    {
        return Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** @return list<array<string, mixed>> every department, newest first */
    public function allDepartments(): array
    {
        return Db::all('SELECT * FROM departments ORDER BY created_at DESC');
    }

    /** @return list<array<string, mixed>> every position with its department's name, newest first */
    public function allPositions(): array
    {
        return Db::all('SELECT p.*, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.created_at DESC');
    }

    public function addDepartment(string $code, string $name, string $description): void
    {
        Db::exec('INSERT INTO departments (department_id, code, name, description, created_at) VALUES (?, ?, ?, ?, ?)',
            [uniqid(), $code, $name, $description, now()->format('Y-m-d H:i:s')]);
    }

    public function updateDepartment(string $id, string $code, string $name, string $description): void
    {
        Db::exec('UPDATE departments SET code = ?, name = ?, description = ? WHERE department_id = ?', [$code, $name, $description, $id]);
    }

    public function deleteDepartment(string $id): void
    {
        Db::exec('DELETE FROM departments WHERE department_id = ?', [$id]);
    }

    /** $departmentId null: the position is for every department. */
    public function addPosition(string $code, string $title, string $grade, float $hours, ?string $departmentId): void
    {
        Db::exec('INSERT INTO positions (position_id, code, title, grade, default_hours_per_week, department_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [uniqid('', true), $code, $title, $grade, $hours, $departmentId, now()->format('Y-m-d H:i:s')]);
    }

    public function updatePosition(string $id, string $code, string $title, string $grade, float $hours, ?string $departmentId): void
    {
        Db::exec('UPDATE positions SET code = ?, title = ?, grade = ?, default_hours_per_week = ?, department_id = ? WHERE position_id = ?',
            [$code, $title, $grade, $hours, $departmentId, $id]);
    }

    public function deletePosition(string $id): void
    {
        Db::exec('DELETE FROM positions WHERE position_id = ?', [$id]);
    }
}
