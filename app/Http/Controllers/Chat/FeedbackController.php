<?php
// Included only after the assistant endpoint's method, login, expiry and CSRF guards.
$responseId = $input['response_id'] ?? '';
$rating = $input['rating'] ?? '';
if (!is_string($responseId) || !preg_match('/^[a-f0-9]{32}$/D', $responseId) || !in_array($rating, ['helpful', 'incorrect'], true)) {
    hr3_chatbot_json(['success' => false, 'error' => 'Choose Helpful or Incorrect for a valid answer.'], 422);
}
$issued = $_SESSION['chatbot_responses'][$responseId] ?? null;
if (!is_array($issued) || ($issued['user_id'] ?? '') !== (string) $_SESSION['user_id'] || ($issued['employee_id'] ?? '') !== (string) $_SESSION['employee_id'] || ($issued['expires'] ?? 0) < time()) {
    hr3_chatbot_json(['success' => false, 'error' => 'This answer is no longer available for feedback in your session.'], 404);
}
if (isset($issued['rating'])) {
    if ($issued['rating'] !== $rating) hr3_chatbot_json(['success' => false, 'error' => 'Feedback has already been recorded for this answer.'], 409);
    hr3_chatbot_json(['success' => true]);
}
try {
    require_once HR3_ROOT . '/vendor/autoload.php';
    Dotenv\Dotenv::createImmutable(HR3_ROOT)->safeLoad();
    require_once HR3_ROOT . '/app/Services/Chatbot/ChatbotTelemetry.php';
    if (!(new ChatbotTelemetry())->record(['event' => 'feedback', 'response_id' => $responseId, 'rating' => $rating])) {
        hr3_chatbot_json(['success' => false, 'error' => 'Feedback could not be saved. Please try again.'], 503);
    }
    $_SESSION['chatbot_responses'][$responseId]['rating'] = $rating;
    session_write_close();
    hr3_chatbot_json(['success' => true]);
} catch (Throwable $error) {
    hr3_chatbot_json(['success' => false, 'error' => 'Feedback could not be saved. Please try again.'], 503);
}
