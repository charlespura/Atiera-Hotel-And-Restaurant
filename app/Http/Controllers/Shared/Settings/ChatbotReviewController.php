<?php

/**
 * Settings > ATIERAbot review (docs/chatbot.md, "Reviewing wrong answers").
 * Answers people marked Incorrect and chose to share, with their name, emails, phone, ID-like numbers and peso amounts
 * already hidden and without who sent them. Mark each one Fixed, Test case or Dismissed. A Test case becomes a
 * question in the answer-quality evaluation (tools/chatbot-eval.php): download them here, or run
 * php tools/chatbot-review-cases.php --write. Everything is deleted 90 days after it was shared.
 * Needs chatbot.review (database/migrations/20261223_chatbot_review.sql). Decisions are in the audit trail.
 * (/shared/settings/chatbot-review.php through public/router.php, which signs the user in first.)
 * The store is app/Services/Chatbot/ChatbotReview.php; the page is resources/views/shared/settings/chatbot-review.php.
 */
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';

if (!hr_can('chatbot.review')) {
    hr_forbidden('Only someone with the chatbot.review permission can review ATIERAbot answers.');
}

$store = new ChatbotReviewStore();
$ready = $store->ready();
if ($ready) {
    $store->purge();
}

if ($ready && hr_get('download') === 'cases') {
    $cases = $store->testCases();
    hr_audit('chatbot.review_cases_exported', ['cases' => count($cases)], null, ['description' => 'Downloaded ' . count($cases) . ' ATIERAbot test case(s)']);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="chatbot-eval-reviewed.json"');
    header('Cache-Control: no-store');
    echo ChatbotReview::casesFile($cases);
    exit;
}

if (hr_is_post()) {
    hr_csrf_check();
    $id = hr_in('review_id');
    $item = $ready ? $store->find($id) : null;
    if (!$item) {
        hr_flash('danger', 'That answer is no longer here. It may have been deleted by the person who shared it, or after 90 days.');
        hr_redirect(hr_self());
    }
    $status = hr_in('status');
    $note = trim(hr_in('review_note'));
    try {
        if (!in_array($status, ChatbotReview::STATUSES, true)) {
            throw new InvalidArgumentException('Choose a status.');
        }
        $case = $status === 'Test case' ? ChatbotReview::testCase($id, [
            'question' => hr_in('case_question'), 'category' => hr_in('case_category'), 'role' => hr_in('case_role'),
            'tool' => hr_in('case_tool'), 'must_include' => hr_in('case_must_include'), 'must_not_include' => hr_in('case_must_not_include'),
        ]) : null;
        $store->review($id, $status, $note, $case, (string) $_SESSION['user_id']);
        hr_audit(
            'chatbot.review_updated',
            ['review_id' => $id, 'from' => $item['status'], 'to' => $status],
            null,
            ['description' => 'Marked a shared ATIERAbot answer ' . $status]
        );
        hr_flash('success', $status === 'Test case' ? 'Saved as test case ' . $case['id'] . '. Download the test cases to add it to the evaluation.' : 'Marked ' . $status . '.');
        hr_redirect(hr_self(['status' => hr_in('back_status', 'New')]));
    } catch (InvalidArgumentException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(['id' => $id]));
    } catch (Throwable $error) {
        error_log('ATIERAbot review page: ' . get_class($error));
        hr_flash('danger', 'Could not save. Please try again.');
        hr_redirect(hr_self(['id' => $id]));
    }
}

$statusFilter = hr_get('status', 'New');
if ($statusFilter !== 'all' && !in_array($statusFilter, ChatbotReview::STATUSES, true)) {
    $statusFilter = 'New';
}
$page = max(1, (int) hr_get('page', '1'));
$item = $ready && hr_get('id') !== '' ? $store->find(hr_get('id')) : null;
$rows = $ready && !$item ? $store->list($statusFilter === 'all' ? null : $statusFilter, 51, ($page - 1) * 50) : [];
$more = count($rows) > 50;
$rows = array_slice($rows, 0, 50);
$counts = $ready ? $store->counts() : ['status' => array_fill_keys(ChatbotReview::STATUSES, 0), 'reason' => []];
$reasonLabel = static fn (?string $reason): string => ChatbotReview::REASONS[$reason] ?? (string) $reason;
$excerpt = static fn (string $text, int $length = 140): string => mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1) . '…' : $text;
$defaultRole = static function (?string $role): string {
    $role = (string) $role;
    if (stripos($role, 'admin') !== false) {
        return 'Admin';
    }
    return stripos($role, 'manager') !== false || stripos($role, 'head') !== false ? 'Manager' : 'Employee';
};

require APP_ROOT . '/resources/views/shared/settings/chatbot-review.php';
