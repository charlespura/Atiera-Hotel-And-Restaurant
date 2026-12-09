<?php

use Atiera\Shared\Helpdesk\SlaService;
use Atiera\Shared\Helpdesk\TicketService;

require_once APP_ROOT . '/app/System/hr.php';
hr_require('helpdesk.admin');
$helpdesk = new TicketService();
if (hr_is_post()) {
    hr_csrf_check();
    try {
        if (hr_in('action') === 'category') {
            $helpdesk->saveCategory(hr_in('category_id') ?: null, hr_in('department_id'), hr_in('name'), hr_in('is_active') === '1');
            hr_flash('success', 'Category saved.');
        } elseif (hr_in('action') === 'sla') {
            $helpdesk->saveSla(hr_in('priority'), (int) hr_in('response_hours'), (int) hr_in('resolve_hours'));
            hr_flash('success', 'SLA rule saved.');
        } else {
            throw new RuntimeException('Choose a valid helpdesk setting.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}
$departments = $helpdesk->departments();
$categories = $helpdesk->categories(null, false);
$rules = (new SlaService())->rules();
require APP_ROOT . '/resources/views/shared/helpdesk/admin.php';
