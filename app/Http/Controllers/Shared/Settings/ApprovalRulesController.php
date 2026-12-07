<?php

/**
 * Settings > Approval rules: the payment amount that needs a second FIN approver and the discounts that need a
 * manager's PIN (restaurant and hotel). (/shared/settings/approval-rules.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Settings/ApprovalRuleService.php; the page is resources/views/shared/settings/approval-rules.php.
 */

use Atiera\Shared\Settings\ApprovalRuleService;

require_once APP_ROOT . '/app/Support/fin/fin.php';
hr_require('system.settings.manage');

$rules = ApprovalRuleService::RULES;
$groups = ApprovalRuleService::GROUPS;

if (hr_is_post()) {
    hr_csrf_check();
    try {
        hr_step_up_require('change payment and manager approval limits');
        (new ApprovalRuleService())->save(array_combine(array_keys($rules), array_map(static fn ($key) => hr_in($key), array_keys($rules))));
        hr_flash('success', 'Payment and manager approval limits saved.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

require APP_ROOT . '/resources/views/shared/settings/approval-rules.php';
