<?php
/**
 * hr3/claims/employee-claims-list.php, drawn by app/Http/Controllers/Hr3/Claims/EmployeeClaimsListController.php.
 *
 * Values from the controller: $employees.
 */
?>


<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Employees with claims'); ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

        <section class="hr-card">
            <div class="hr-card-title">Employees with claims <small>Click a name to see their claims</small></div>
            <div class="ui-table-scroll">
                <table id="employeeClaimsTable" class="ui-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Department</th>
                            <th class="hr-num">Pending</th>
                            <th class="hr-num">Approved</th>
                            <th class="hr-num">Paid</th>
                            <th class="hr-num">Rejected</th>
                            <th class="hr-num">Total claims</th>
                            <th class="hr-num">Total amount</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($employees as $employee): ?>
                        <tr>
                            <td data-label="Employee"><a class="hr-link" href="employee-claims-detail.php?employee_id=<?= urlencode((string) $employee['employee_id']) ?>"><strong><?= hr_e($employee['employee_name']) ?></strong></a></td>
                            <td data-label="Department"><?= hr_e($employee['department_name'] ?? 'No Department') ?></td>
                            <td data-label="Pending" class="hr-num"><?= (int) $employee['pending_claims'] ?></td>
                            <td data-label="Approved" class="hr-num"><?= (int) $employee['approved_claims'] ?></td>
                            <td data-label="Paid" class="hr-num"><?= (int) $employee['paid_claims'] ?></td>
                            <td data-label="Rejected" class="hr-num"><?= (int) $employee['rejected_claims'] ?></td>
                            <td data-label="Total claims" class="hr-num"><?= (int) $employee['total_claims'] ?></td>
                            <td data-label="Total amount" class="hr-num" data-order="<?= hr_e((string) (float) $employee['total_amount']) ?>"><?= hr_money($employee['total_amount']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$employees) {
                        echo hr_empty(8, 'No employees with claims.');
                    } ?>
                    </tbody>
                </table>
            </div>
        </section>
<?php hr_shell_close(); ?>
</div>
</body>
</html>