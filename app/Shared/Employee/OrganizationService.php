<?php

namespace Atiera\Shared\Employee;

/**
 * Departments and positions: the lists the employee pages offer, and adding, changing and deleting them (Department
 * Types and Position Types).
 */
final class OrganizationService
{
    /** Departments by name (department_id, code, name). */
    public function departments(): array
    {
        return hr_all('SELECT department_id, code, name FROM departments ORDER BY name');
    }

    /** Departments by name (department_id, name). */
    public function departmentNames(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** Positions by title (position_id, title, department_id). */
    public function positions(): array
    {
        return hr_all('SELECT position_id, title, department_id FROM positions ORDER BY title');
    }

    /** Positions by title (position_id, title). */
    public function positionTitles(): array
    {
        return hr_all('SELECT position_id, title FROM positions ORDER BY title');
    }

    /** Every department, newest first. */
    public function allDepartments(): array
    {
        return hr_all('SELECT * FROM `departments` ORDER BY `created_at` DESC');
    }

    /** Every position with its department's name, newest first. */
    public function allPositions(): array
    {
        return hr_all('SELECT p.*, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.created_at DESC');
    }

    public function addDepartment(string $code, string $name, string $description): void
    {
        $id = uniqid(); // simple unique ID (not full UUID)
        hr_exec('INSERT INTO departments (department_id, code, name, description, created_at) VALUES (?, ?, ?, ?, NOW())', [$id, $code, $name, $description]);
    }

    public function updateDepartment(string $id, string $code, string $name, string $description): void
    {
        hr_exec('UPDATE departments SET code=?, name=?, description=? WHERE department_id=?', [$code, $name, $description, $id]);
    }

    public function deleteDepartment(string $id): void
    {
        hr_exec('DELETE FROM departments WHERE department_id=?', [$id]);
    }

    /** $departmentId must be one of $departmentIds, otherwise the position is for every department (null). */
    public function addPosition(string $code, string $title, string $grade, float $hours, ?string $departmentId): void
    {
        $positionId = uniqid('', true);
        hr_exec('INSERT INTO positions (position_id, code, title, grade, default_hours_per_week, department_id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())', [$positionId, $code, $title, $grade, $hours, $departmentId]);
    }

    public function updatePosition(string $id, string $code, string $title, string $grade, float $hours, ?string $departmentId): void
    {
        hr_exec('UPDATE positions SET code=?, title=?, grade=?, default_hours_per_week=?, department_id=? WHERE position_id=?', [$code, $title, $grade, $hours, $departmentId, $id]);
    }

    public function deletePosition(string $id): void
    {
        hr_exec('DELETE FROM positions WHERE position_id=?', [$id]);
    }
}
