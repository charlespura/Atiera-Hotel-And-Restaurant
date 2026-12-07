<?php

/**
 * HR1 Recognition wall (/hr1/recognition/wall.php through public/router.php, which signs the user in first): thank a co-worker with a
 * badge; moderators hide or show posts. The rules are in app/Hr1/Recognition/RecognitionService.php; the page is
 * resources/views/hr1/recognition/wall.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Recognition\RecognitionService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('recognition.post');

$me = hr_me();
$canModerate = hr_can('recognition.moderate');
$recognition = new RecognitionService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'post') {
        try {
            $recognition->post($me, hr_in('to_employee_id'), hr_in('badge'), hr_in('message'));
            hr_flash('success', 'Recognition posted. Thank you for appreciating your co-worker!');
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }
    if (in_array($action, ['hide', 'show'], true) && $canModerate) {
        $recognition->setHidden(hr_in('id'), $action === 'hide');
        hr_flash('info', $action === 'hide' ? 'Post hidden.' : 'Post visible again.');
    }
    hr_redirect(hr_self());
}

$posts = $recognition->posts($canModerate);
$leaders = $recognition->leaders();

require APP_ROOT . '/resources/views/hr1/recognition/wall.php';
