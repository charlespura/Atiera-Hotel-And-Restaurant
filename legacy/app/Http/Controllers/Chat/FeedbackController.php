<?php

// Included only after the assistant endpoint's method, login, expiry and CSRF guards.
//   action=feedback          Helpful or Incorrect (operational metadata only)
//   action=feedback_detail   after Incorrect: why it was wrong, an optional note and, only when share=1, that one
//                            question and answer saved for review (app/Services/Chatbot/ChatbotReview.php)
$responseId = $input['response_id'] ?? '';
$detail = ($input['action'] ?? '') === 'feedback_detail';
$rating = $detail ? 'incorrect' : ($input['rating'] ?? '');
if (!is_string($responseId) || !preg_match('/^[a-f0-9]{32}$/D', $responseId) || !in_array($rating, ['helpful', 'incorrect'], true)) {
    app_chatbot_json(['success' => false, 'error' => 'Choose Helpful or Incorrect for a valid answer.'], 422);
}
$issued = $_SESSION['chatbot_responses'][$responseId] ?? null;
if (!is_array($issued) || ($issued['user_id'] ?? '') !== (string) $_SESSION['user_id'] || ($issued['employee_id'] ?? '') !== (string) $_SESSION['employee_id'] || ($issued['expires'] ?? 0) < time()) {
    app_chatbot_json(['success' => false, 'error' => 'This answer is no longer available for feedback in your session.'], 404);
}

if ($detail) {
    $reasons = ['wrong_data', 'misunderstood', 'missing_policy', 'wrong_action', 'other'];
    $reason = $input['reason'] ?? '';
    $note = $input['note'] ?? '';
    $share = $input['share'] ?? '0';
    if (!is_string($reason) || !in_array($reason, $reasons, true) || !is_string($note) || strlen($note) > 2000 || !preg_match('//u', $note)
        || !in_array($share, ['0', '1'], true)) {
        app_chatbot_json(['success' => false, 'error' => 'Choose what went wrong. A note can be up to 500 characters.'], 422);
    }
    if (($issued['rating'] ?? '') !== 'incorrect') {
        app_chatbot_json(['success' => false, 'error' => 'Mark the answer Incorrect first.'], 409);
    }
    if (isset($issued['detail'])) {
        app_chatbot_json(['success' => false, 'error' => 'You already told us about this answer.'], 409);
    }
    if ($share === '1' && !is_array($issued['review'] ?? null)) {
        app_chatbot_json(['success' => false, 'error' => 'This answer is too old to share. Send it without sharing, or ask again.'], 410);
    }
    try {
        require_once APP_ROOT . '/vendor/autoload.php';
        Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();
        require_once APP_ROOT . '/app/Services/Chatbot/ChatbotTelemetry.php';
        if ($share === '1') {
            require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $review = $issued['review'];
            // The question and answer were cleaned when the answer was given; the note is cleaned now.
            (new ChatbotReviewStore())->add([
                'review_id' => $responseId, 'user_id' => (string) $_SESSION['user_id'], 'asker_role' => $review['role'] ?? null,
                'reason' => $reason, 'user_note' => trim($note) === '' ? null : ChatbotReview::redact($note, [], ChatbotReview::NOTE_LIMIT),
                'question' => (string) ($review['question'] ?? ''), 'answer' => (string) ($review['answer'] ?? ''),
                'intent' => $review['intent'] ?? null, 'provider' => $review['provider'] ?? null, 'sources' => $review['sources'] ?? [],
            ]);
        }
        (new ChatbotTelemetry())->record(['event' => 'feedback_reason', 'response_id' => $responseId, 'reason' => $reason, 'outcome' => $share === '1' ? 'shared' : 'not_shared']);
        $_SESSION['chatbot_responses'][$responseId]['detail'] = $share === '1' ? 'shared' : 'reason';
        // Once decided, the text is not needed in the session any more.
        unset($_SESSION['chatbot_responses'][$responseId]['review']);
        session_write_close();
        app_chatbot_json(['success' => true]);
    } catch (Throwable $error) {
        error_log('HR3 chatbot review save failed: ' . get_class($error));
        app_chatbot_json(['success' => false, 'error' => $share === '1' ? 'Could not share this answer. Try again, or send it without sharing.' : 'Could not save. Please try again.'], 503);
    }
}

if (isset($issued['rating'])) {
    if ($issued['rating'] !== $rating) {
        app_chatbot_json(['success' => false, 'error' => 'Feedback has already been recorded for this answer.'], 409);
    }
    app_chatbot_json(['success' => true]);
}
try {
    require_once APP_ROOT . '/vendor/autoload.php';
    Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotTelemetry.php';
    if (!(new ChatbotTelemetry())->record(['event' => 'feedback', 'response_id' => $responseId, 'rating' => $rating])) {
        app_chatbot_json(['success' => false, 'error' => 'Feedback could not be saved. Please try again.'], 503);
    }
    $_SESSION['chatbot_responses'][$responseId]['rating'] = $rating;
    // A Helpful answer will never be shared, so its text leaves the session now.
    if ($rating === 'helpful') {
        unset($_SESSION['chatbot_responses'][$responseId]['review']);
    }
    session_write_close();
    app_chatbot_json(['success' => true]);
} catch (Throwable $error) {
    app_chatbot_json(['success' => false, 'error' => 'Feedback could not be saved. Please try again.'], 503);
}
