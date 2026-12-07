<?php

/**
 * HR3 Employees with claims (/hr3/claims/employee-claims-list.php through public/router.php, which signs the user in first): every current
 * employee in the viewer's claims.approve scope, with their claim counts and total. A name opens the employee's
 * claims (employee-claims-detail.php). Used by the chatbot's "my claims" link. Data: app/Hr3/Claims/ClaimService.php;
 * page: resources/views/hr3/claims/employee-claims-list.php.
 */

use Atiera\Hr3\Claims\ClaimService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

$employeeId = $_SESSION['employee_id'] ?? null;
$accessScope = hr_view_scope('claims.approve'); // from permissions: 'all', 'department' or 'own'
$employees = (new ClaimService())->employeesWithClaims($accessScope, $employeeId);

require APP_ROOT . '/resources/views/hr3/claims/employee-claims-list.php';
