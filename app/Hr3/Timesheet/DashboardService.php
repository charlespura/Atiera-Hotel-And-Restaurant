<?php

namespace Atiera\Hr3\Timesheet;

/**
 * Dashboard page data that is not in app/Support/shared/dashboard.php: the department filter and the greeting.
 */
final class DashboardService
{
    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** The signed-in person's first and preferred name and department, for the greeting. */
    public function employee(string $employeeId): ?array
    {
        return hr_one(
            'SELECT e.first_name, e.preferred_name, d.name department FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.employee_id = ?',
            [$employeeId]
        );
    }
}
