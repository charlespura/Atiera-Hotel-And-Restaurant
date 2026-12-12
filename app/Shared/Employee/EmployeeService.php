<?php

namespace App\Shared\Employee;

use App\Support\Db;

/** Employee master records (legacy app/Shared/Employee/EmployeeService.php): the staff list in the viewer's scope. */
final class EmployeeService
{
    public function departmentOf(string $employeeId): ?string
    {
        $id = Db::val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);

        return $id !== null ? (string) $id : null;
    }

    /**
     * The staff list. $scope is the viewer's employee.view scope ('all', 'department' or 'own'); a department viewer
     * needs $departmentId (none = nothing). Filters: name (first, last or preferred), department (all scope only), position.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $scope, ?string $departmentId, string $name, string $filterDepartmentId, string $positionId): array
    {
        $where = [];
        $params = [];
        if ($scope === 'department') {
            if (empty($departmentId)) {
                $where[] = '1=0'; // a manager without a department sees nothing
            } else {
                $where[] = 'e.department_id = ?';
                $params[] = $departmentId;
            }
        }
        if ($name !== '') {
            $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.preferred_name LIKE ?)';
            array_push($params, '%'.$name.'%', '%'.$name.'%', '%'.$name.'%');
        }
        if ($scope === 'all' && $filterDepartmentId !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $filterDepartmentId;
        }
        if ($positionId !== '') {
            $where[] = 'e.position_id = ?';
            $params[] = $positionId;
        }

        return Db::all('SELECT e.employee_id, e.employee_code, e.first_name, e.last_name, d.name AS department, p.title AS position
                          FROM employees e LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY e.first_name, e.last_name', $params);
    }
}
