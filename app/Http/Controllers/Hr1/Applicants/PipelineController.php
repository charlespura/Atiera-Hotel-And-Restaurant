<?php

/**
 * HR1 Applicant pipeline (/hr1/applicants/pipeline.php through public/router.php, which signs the user in first): the applications in the
 * signed-in person's scope by stage. The list is in app/Hr1/Recruitment/PipelineService.php; the page is
 * resources/views/hr1/applicants/pipeline.php.
 */

use Atiera\Hr1\Recruitment\PipelineService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require('recruitment.application.view');

$pipeline = new PipelineService();
$postingId = hr_get('posting');
$search = hr_get('q');
$byStage = $pipeline->byStage($postingId, $search);
$rows = array_merge(...array_values($byStage));
$showClosed = hr_get('closed') === '1';
$postings = $pipeline->postings();

require APP_ROOT . '/resources/views/hr1/applicants/pipeline.php';
