<?php

/**
 * Announcements and policies with "I have read this" acknowledgment.
 *   Everyone signed in reads what is addressed to them (everyone, or their department).
 *   announcement.manage: HR (all scope) posts to everyone or any department; managers (department
 *   scope) post to their own department. Posters see who has and has not acknowledged.
 * (/shared/announcements/board.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Announcements/AnnouncementService.php; the page is resources/views/shared/announcements/board.php.
 */

use Atiera\Shared\Announcements\AnnouncementService;

require_once APP_ROOT . '/app/Support/system/hr.php';

$me = hr_me();
$myDept = (string) ($me['department_id'] ?? '');
$manageScope = hr_scope('announcement.manage'); // null, 'department' or 'all'

$announcements = new AnnouncementService($myDept, $manageScope);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'post') {
        hr_require('announcement.manage');
        try {
            $sent = $announcements->post([
                'title' => hr_in('title'), 'body' => (string) ($_POST['body'] ?? ''), 'category' => hr_in('category'), 'department_id' => hr_in('department_id'),
                'requires_ack' => hr_in('requires_ack'), 'expires_on' => hr_date_in('expires_on'),
            ], $_FILES['attachment'] ?? null, $me);
        } catch (RuntimeException $error) {
            hr_flash('danger', $error->getMessage());
            hr_redirect(hr_self());
        }
        hr_flash('success', "Posted. $sent people were notified.");
    }

    if ($action === 'ack') {
        if ($announcements->acknowledge(hr_in('announcement_id'), $me['employee_id'] ?? null)) {
            hr_flash('success', 'Thank you. Your acknowledgment was recorded.');
        } else {
            hr_flash('warning', 'This announcement is not addressed to you.');
        }
    }

    if ($action === 'archive') {
        $a = $announcements->find(hr_in('announcement_id'));
        if (!$a || !$announcements->manageable($a)) {
            hr_forbidden();
        }
        $announcements->archive($a);
        hr_flash('info', 'Archived. It no longer shows to employees.');
    }
    hr_redirect(hr_self());
}

// Attachment download (audience or managers only).
if (hr_get('file') !== '') {
    $a = $announcements->find(hr_get('file'));
    if (!$a || !$a['attachment_path'] || !$announcements->visible($a)) {
        hr_forbidden('Attachment not available.');
    }
    hr_send_private_file($a['attachment_path'], preg_replace('/\s+/', '-', $a['title']));
}

// Acknowledgment report for one announcement.
$report = null;
if (hr_get('report') !== '') {
    $report = $announcements->find(hr_get('report'));
    if (!$report || !$announcements->manageable($report)) {
        hr_forbidden();
    }
    $acks = $announcements->acknowledgments($report);
    $audience = $announcements->audience($report['department_id']);
}

$today = date('Y-m-d');
$feed = $announcements->feed($me['employee_id'] ?? null, $today);
$managed = $announcements->managed();
$departments = $announcements->departments();

require APP_ROOT . '/resources/views/shared/announcements/board.php';
