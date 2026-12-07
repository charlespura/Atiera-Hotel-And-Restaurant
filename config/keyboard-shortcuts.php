<?php

require_once __DIR__ . '/../app/Support/system/navigation.php';

/**
 * Keyboard shortcuts for every department. The pages come from the sidebar
 * (resources/views/layouts/navigation.php), so each person only gets shortcuts to pages they can open.
 *
 * Press G, then the department key: opens that department's first page.
 * Press G, the department key, then a number: opens that page (its position in the sidebar).
 */

/** Department key per sidebar heading, matched against the start of the heading. */
function keyboard_shortcut_sections(): array
{
    return [
        'Workspace' => 'W',
        'HR1' => '1',
        'HR2' => '2',
        'HR3' => '3',
        'HR4' => '4',
        'ADM' => 'A',
        'CORE1' => 'H',
        'CORE2' => 'R',
        'LOG1' => 'L',
        'LOG2' => 'V',
        'FIN' => 'F',
        'Administration' => 'U',
    ];
}

/** Direct jumps (G then a letter), shown under Quick actions when the person can open the page. */
function keyboard_shortcut_jumps(): array
{
    return [
        ['title' => 'Dashboard', 'description' => 'Open your dashboard', 'key' => 'D', 'url' => app_url('/hr3/timesheet/dashboard.php')],
        ['title' => 'My Approvals', 'description' => 'Requests waiting for you', 'key' => 'I', 'url' => app_url('/shared/approvals/inbox.php')],
        ['title' => 'Notifications', 'description' => 'Your notifications', 'key' => 'N', 'url' => app_url('/shared/settings/view-notification.php')],
        ['title' => 'My Profile', 'description' => 'Your account and security', 'key' => 'P', 'url' => app_url('/shared/user/profile.php')],
    ];
}
