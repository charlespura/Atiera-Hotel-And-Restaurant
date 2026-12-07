<?php

/**
 * HR4 Separation (/hr4/separation/requests.php through public/router.php, which signs the user in first): record and approve a
 * separation, sign clearance, the exit interview, final pay deductions, completing it and the certificate of
 * employment. The rules are in app/Hr4/Separation/SeparationService.php; the page is
 * resources/views/hr4/separation/requests.php.
 */

use Atiera\Hr4\Separation\SeparationService;

require_once APP_ROOT . '/app/Support/hr4/hr4.php';
require_once APP_ROOT . '/app/Support/log1/log1.php'; // Logistics clearance (issued assets) and FIN final pay
hr_require_any('separation.clearance.sign', 'separation.approve');

const CLEARANCE_AREAS = SeparationService::AREAS;
$me = hr_me();
$canApprove = hr_can('separation.approve');
$separations = new SeparationService();
$separationTypes = $separations->types();
$resignationType = $separations->resignationType();

/** Whether the user signs this clearance area for this employee (see SeparationService::canSign). */
function separation_can_sign(string $area, array $employee): bool
{
    return SeparationService::canSign($area, $employee);
}

$separation = hr_in('id') !== '' ? $separations->find(hr_in('id')) : null;
$employee = $separation ? hr_employee($separation['employee_id']) : null;
if ($separation && !hr_can('separation.clearance.sign', hr_target($employee)) && !$canApprove) {
    hr_forbidden();
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'create') {
            hr_require('separation.approve');
            $id = $separations->create(hr_in('employee_id'), hr_in('type'), hr_date_in('last_day'), hr_in('reason'), $separationTypes, $me['user_id']);
            hr_flash('success', 'Separation recorded. Approve it to start clearance.');
            hr_redirect(hr_self(['id' => $id]));
        }
        if (!$separation) {
            throw new RuntimeException('Separation not found.');
        }
        switch ($action) {
            case 'approve':
                hr_require('separation.approve');
                $separations->approve($separation, $employee, $me['user_id']);
                hr_flash('success', 'Approved. Clearance items were created for each area.');
                break;
            case 'reject':
                hr_require('separation.approve');
                $separations->reject($separation['separation_id']);
                hr_flash('info', 'Separation rejected.');
                break;
            case 'sign':
                $area = hr_in('area');
                if (!in_array($area, CLEARANCE_AREAS, true) || !separation_can_sign($area, $employee)) {
                    hr_forbidden('You cannot sign the ' . $area . ' clearance.');
                }
                $separations->sign($separation['separation_id'], $area, $employee, hr_in('remarks'), $me['user_id']);
                hr_flash('success', "$area clearance signed.");
                break;
            case 'exit_interview':
                hr_require('separation.approve');
                $separations->saveExitInterview($separation['separation_id'], ['main_reason' => hr_in('main_reason'), 'rating_job' => hr_in('rating_job'),
                    'rating_manager' => hr_in('rating_manager'), 'rating_pay' => hr_in('rating_pay'), 'comments' => hr_in('comments')], isset($_POST['would_return']));
                hr_flash('success', 'Exit interview saved.');
                break;
            case 'deductions':
                hr_require('separation.approve');
                $separations->setDeductions($separation['separation_id'], hr_num('other_deductions'));
                hr_flash('success', 'Final pay deductions updated.');
                break;
            case 'complete':
                hr_require('separation.approve');
                hr_step_up_require('complete a separation and deactivate the employee account');
                $total = $separations->complete($separation, $employee);
                hr_flash('success', $employee['full_name'] . ' is separated. Final pay ' . hr_money($total) . '. Their account is deactivated, so they can no longer sign in or clock in.');
                break;
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($separation ? ['id' => $separation['separation_id']] : []));
}

// Certificate of Employment (printable) for completed separations.
$coe = $separation && $separation['status'] === 'Completed' && hr_get('coe') === '1';

$items = $separation ? $separations->items($separation['separation_id']) : [];
$exit = $separation ? $separations->exitInterview($separation['separation_id']) : null;
$finalPay = $separation ? $separations->finalPay($separation, $employee) : null;
$hr3Issues = $employee ? hr4_hr3_clearance_issues($employee) : [];
$openAssets = $employee ? log_employee_open_assets($employee['employee_id']) : [];
$finalPayVoucher = $separation && $separation['status'] === 'Completed' ? $separations->finalPayVoucher($separation['separation_id']) : null;

$list = $separations->list($canApprove && hr_scope('separation.approve') === 'all');

require APP_ROOT . '/resources/views/hr4/separation/requests.php';
