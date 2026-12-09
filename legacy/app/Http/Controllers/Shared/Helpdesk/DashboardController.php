<?php

use Atiera\Shared\Helpdesk\HelpdeskReportService;

require_once APP_ROOT . '/app/System/hr.php';
$report = (new HelpdeskReportService())->dashboard();
$departments = $report['departments'];
$summary = $report['summary'];
$categories = $report['categories'];
$handlers = $report['handlers'];
require APP_ROOT . '/resources/views/shared/helpdesk/dashboard.php';
