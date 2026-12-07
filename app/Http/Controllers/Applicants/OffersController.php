<?php

/**
 * HR1 Job offers (public/applicants/offers.php, which signs the user in first): every offer, or the department's
 * for department-scoped recruiters and approvers. The list is in app/Recruitment/PipelineService.php; the page is
 * resources/views/applicants/offers.php.
 */

use Atiera\Recruitment\PipelineService;

require_once APP_ROOT . '/app/Support/hr1.php';
hr_require_any('recruitment.offer.create', 'recruitment.offer.approve');

$me = hr_me();
$scope = hr_scope('recruitment.offer.approve') === 'all' || hr_scope('recruitment.offer.create') === 'all' ? 'all' : 'department';
$status = hr_get('status');
$offers = (new PipelineService())->offers($scope === 'all' ? null : (string) ($me['department_id'] ?? ''), $status);

require APP_ROOT . '/resources/views/applicants/offers.php';
