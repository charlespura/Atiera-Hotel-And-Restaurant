<?php
/**
 * Timesheet and cut-off tabs for the older HR3 pages: the same permission-based tabs as the newer pages
 * (hr_module_tabs_config()['timesheet'] in app/Support/hr.php), in the order of the HR3 flow.
 */
require_once dirname(__DIR__, 2) . '/app/Support/hr.php';
hr_module_tabs('timesheet');
