<?php

namespace App\Shared\Employee;

use App\Support\Db;

/** Lookups the employee pages share (legacy hr_employee(), hr_position_options()). */
final class EmployeeRecords
{
    /** @return array<string, mixed>|null hr_employee(): the employee with department, position, contract, status and login */
    public static function find(?string $employeeId): ?array
    {
        return $employeeId ? Db::one("SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name,
                                             p.title AS position_title, p.grade AS position_grade, c.name AS contract_name, s.name AS status_name,
                                             u.email AS user_email, u.is_active AS user_active
                                        FROM employees e
                                        LEFT JOIN departments d ON d.department_id = e.department_id
                                        LEFT JOIN positions p ON p.position_id = e.position_id
                                        LEFT JOIN contract_types c ON c.contract_type_id = e.contract_type_id
                                        LEFT JOIN employee_statuses s ON s.status_id = e.status
                                        LEFT JOIN users u ON u.user_id = e.user_id
                                       WHERE e.employee_id = ?", [$employeeId]) : null;
    }

    /** @return list<array{value: string, label: string}> hr_position_options(): "Title · Department" */
    public static function positionOptions(): array
    {
        return array_map(static fn (array $r): array => ['value' => (string) $r['position_id'], 'label' => (string) $r['label'], 'department' => (string) ($r['department_id'] ?? '')],
            Db::all("SELECT p.position_id, p.department_id, CONCAT(p.title, COALESCE(CONCAT(' · ', d.name), '')) AS label
                       FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title"));
    }

    /** @return array<string, mixed>|null an employee document with the employee's department, for the access check */
    public static function document(string $docId): ?array
    {
        return Db::one('SELECT d.*, e.department_id FROM employee_documents d JOIN employees e ON e.employee_id = d.employee_id WHERE d.doc_id = ?', [$docId]);
    }
}
