<?php

require_once dirname(__DIR__, 4) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/navigation.php';

ob_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Manila');

function app_chatbot_json(array $body, int $status = 200): void
{
    if (!empty($GLOBALS['hr3_chatbot_streaming'])) {
        // Headers were sent with the first progress event; the status travels in the final event.
        echo json_encode(['type' => 'final', 'status' => $status, 'body' => $body], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        exit;
    }
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/**
 * Switch to newline-delimited JSON so the browser can show what the assistant is
 * doing (for example "Checking leave balances…") while an AI answer is prepared.
 */
function app_chatbot_stream_start(): void
{
    // The session is reopened after output starts, so it must not try to send
    // cookie or cache headers then. The existing session ID is reused.
    ini_set('session.use_cookies', '0');
    session_cache_limiter('');
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/x-ndjson; charset=utf-8');
    header('X-Accel-Buffering: no');
    if (function_exists('apache_setenv')) {
        @apache_setenv('no-gzip', '1');
    }
    @ini_set('zlib.output_compression', '0');
    $GLOBALS['hr3_chatbot_streaming'] = true;
}

function app_chatbot_progress(string $text): void
{
    echo json_encode(['type' => 'progress', 'text' => $text], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    flush();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    app_chatbot_json(['success' => false, 'error' => 'Use POST to send a chatbot message.'], 405);
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['user_id']) || empty($_SESSION['employee_id'])) {
    app_chatbot_json(['success' => false, 'error' => 'Please log in to use the chatbot.'], 401);
}
// The Super Admin's idle timeout (app/Support/system/session-timeout.php), the same rule as every page. A timed-out
// session is ended here, so a chatbot message cannot bring it back by refreshing last_activity below.
require_once APP_ROOT . '/app/Support/system/session-timeout.php';
if (app_idle_expired()) {
    app_idle_end_session();
    app_chatbot_json(['success' => false, 'error' => 'Your session has expired. Please log in again.'], 401);
}
// Forced 2FA (security.2fa.required): until it is set up, only the setup page works (bootstrap/app.php). The chatbot
// reads HR data and confirms changes, so it waits too.
if (!empty($_SESSION['must_change_password'])) {
    app_chatbot_json(['success' => false, 'error' => 'Set your own password first (Change password), then use the chatbot.'], 403);
}
if (!empty($_SESSION['must_setup_2fa'])) {
    app_chatbot_json(['success' => false, 'error' => 'Set up two-factor authentication first (Sign-in & security), then use the chatbot.'], 403);
}

$input = $_POST;
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        app_chatbot_json(['success' => false, 'error' => 'Invalid JSON request.'], 400);
    }
}
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '';
if (!is_string($csrf) || empty($_SESSION['chatbot_csrf']) || !hash_equals($_SESSION['chatbot_csrf'], $csrf)) {
    app_chatbot_json(['success' => false, 'error' => 'Please refresh the page before sending another message.'], 403);
}
if (in_array($input['action'] ?? '', ['feedback', 'feedback_detail'], true)) {
    require __DIR__ . '/FeedbackController.php';
    exit;
}
$confirming = ($input['action'] ?? '') === 'confirm_hr_action';
$streaming = !$confirming && stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/x-ndjson') !== false;
$actionToken = $input['action_token'] ?? '';
if ($confirming && (!is_string($actionToken) || !preg_match('/^[a-f0-9]{32}$/D', $actionToken))) {
    app_chatbot_json(['success' => false, 'error' => 'A valid action preview is required.'], 422);
}
$message = $confirming ? 'Confirm prepared HR action' : ($input['message'] ?? '');
if (!is_string($message) || trim($message) === '' || strlen($message) > 4000 || !preg_match('//u', $message)) {
    app_chatbot_json(['success' => false, 'error' => 'Enter a message of up to 4,000 characters.'], 422);
}
$message = trim($message);
$now = time();
$requests = array_values(array_filter($_SESSION['chatbot_requests'] ?? [], static fn ($stamp) => is_int($stamp) && $stamp > $now - 60));
if (count($requests) >= 15) {
    header('Retry-After: 60');
    app_chatbot_json(['success' => false, 'error' => 'Please wait a minute before sending more messages.'], 429);
}
$requests[] = $now;
$_SESSION['chatbot_requests'] = $requests;
$_SESSION['last_activity'] = $now;
$userId = (string) $_SESSION['user_id'];
$employeeId = (string) $_SESSION['employee_id'];
$history = $_SESSION['chatbot_turns'] ?? [];
$groqRetryAt = (int) ($_SESSION['chatbot_groq_retry_at'] ?? 0);
$groqRetrySource = (string) ($_SESSION['chatbot_groq_retry_source'] ?? 'provider');
// Local capacity changes as other workers finish or configuration changes.
// Recheck the shared coordinator instead of replaying a stale session denial.
if ($groqRetrySource !== 'provider') {
    $groqRetryAt = 0;
}
$started = microtime(true);
$responseId = bin2hex(random_bytes(16));
$telemetry = null;
$client = null;
// Release the session lock during database lookups and network requests.
session_write_close();

set_error_handler(static function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException('Chatbot service warning.', 0, $severity, $file, $line);
});

try {
    require_once APP_ROOT . '/vendor/autoload.php';
    Dotenv\Dotenv::createImmutable(APP_ROOT)->safeLoad();
    $apiKey = trim((string) ($_ENV['GROQ_API_CHATBOT'] ?? getenv('GROQ_API_CHATBOT') ?: ''));
    if ($apiKey === '' && !$confirming) {
        app_chatbot_json(['success' => false, 'error' => 'Groq is not configured. Add GROQ_API_CHATBOT to the system .env file.'], 503);
    }
    $model = trim((string) ($_ENV['GROQ_CHATBOT_MODEL'] ?? getenv('GROQ_CHATBOT_MODEL') ?: 'openai/gpt-oss-120b'));
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require_once APP_ROOT . '/app/Support/system/db.php';
    $mainConn = $empConn = hr_db();
    ini_set('display_errors', '0');

    $stmt = $mainConn->prepare('SELECT is_active FROM users WHERE user_id = ? LIMIT 1');
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user || !(int) $user['is_active']) {
        app_chatbot_json(['success' => false, 'error' => 'Your account is unavailable. Please log in again.'], 401);
    }
    // Signed out from another browser, by "Wasn't me" or a password change (app/Support/system/login-security.php).
    // Checked here, with the first database query, so cheap guards above still run before any database work.
    require_once APP_ROOT . '/app/Support/system/login-security.php';
    if (app_auth_ready($mainConn) && app_auth_one(
        $mainConn,
        'SELECT 1 AS x FROM user_sessions WHERE session_hash = ? AND (ended_at IS NOT NULL OR user_id <> ?)',
        [app_auth_session_hash(), $userId]
    ) !== null) {
        app_chatbot_json(['success' => false, 'error' => 'This browser was signed out. Please log in again.'], 401);
    }
    $stmt = $empConn->prepare('SELECT e.employee_id, e.user_id, e.first_name, e.last_name, e.department_id, d.name AS department_name, p.title AS position_title FROM employees e LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id WHERE e.user_id = ? AND e.employee_id = ? LIMIT 1');
    $stmt->bind_param('ss', $userId, $employeeId);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$employee) {
        app_chatbot_json(['success' => false, 'error' => 'Your employee profile could not be verified. Please log in again.'], 401);
    }
    // Same RBAC as every page: roles -> permissions with own/department/all scope,
    // read fresh from the database so role changes apply on the next message.
    require_once APP_ROOT . '/app/Support/system/rbac.php';
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotAccess.php';
    $permissions = null;
    try {
        $access = hr_load_access($mainConn, $userId);
        $roles = $access['roles'];
        $permissions = $access['permissions'];
    } catch (mysqli_sql_exception $error) {
        // RBAC tables missing (older database): permissions stay null, so the chatbot reaches only this person's own
        // records (ChatbotAccess). The role names below are only shown in the chat header.
        $stmt = $mainConn->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON ur.role_id = r.role_id WHERE ur.user_id = ?');
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $roles = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'name');
        $stmt->close();
    }
    $role = hr_display_role($roles ?: ['Employee']);
    $identity = ['user_id' => $userId, 'employee_id' => $employeeId, 'role' => $role, 'roles' => $roles ?: ['Employee'],
        'permissions' => $permissions, 'department_id' => $employee['department_id'], 'employee' => $employee];
    // Page links (ChatbotNavigation) read the session's permissions; use the fresh ones
    // for this request. The session itself was already closed, so nothing is saved.
    $_SESSION['rbac_loaded'] = $permissions !== null;
    $_SESSION['permissions'] = $permissions ?? [];
    $basePath = app_navigation_base_path($_SERVER, APP_ROOT);
    require_once APP_ROOT . '/app/Services/Chatbot/HrActionTools.php';
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotActionSession.php';
    $actions = new HrActionTools(new MysqlHrActionStore($mainConn, $empConn), $identity);
    if ($confirming) {
        // Hold the session lock through confirmation, including concurrent
        // clicks. Database audit IDs also protect retries after a lost response.
        session_start();
        if ((string) ($_SESSION['user_id'] ?? '') !== $userId || (string) ($_SESSION['employee_id'] ?? '') !== $employeeId) {
            app_chatbot_json(['success' => false, 'error' => 'Your login changed. Please refresh the page.'], 401);
        }
        try {
            $proposal = ChatbotActionSession::proposal($_SESSION, $identity, $actionToken);
            $result = $actions->confirm($proposal, $actionToken);
        } catch (InvalidArgumentException $error) {
            session_write_close();
            app_chatbot_json(['success' => false, 'error' => $error->getMessage()], 409);
        } catch (Throwable $error) {
            session_write_close();
            app_chatbot_json(['success' => false, 'error' => 'The change could not be saved. Retry this confirmation or request a fresh preview.'], 503);
        }
        $checkedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format(DateTimeInterface::ATOM);
        $response = $result + ['sources' => [], 'links' => [], 'provider' => 'system', 'intent' => 'action_completed', 'checked_at' => $checkedAt];
        $history = $_SESSION['chatbot_turns'] ?? [];
        $history[] = ['role' => 'user', 'content' => 'Confirmed HR action.'];
        $history[] = ['role' => 'assistant', 'content' => $response['reply']];
        $_SESSION['chatbot_turns'] = array_slice($history, -10);
        session_write_close();
        app_chatbot_json(['success' => true] + $response);
    }
    require_once APP_ROOT . '/app/Services/Chatbot/GroqClient.php';
    require_once APP_ROOT . '/app/Services/Chatbot/HrDataTools.php';
    require_once APP_ROOT . '/app/Services/Chatbot/KnowledgeRetriever.php';
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotAssistant.php';
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotTelemetry.php';
    $telemetry = new ChatbotTelemetry();
    $tools = new HrDataTools($mainConn, $empConn, $identity, $basePath);
    $client = new GroqClient($apiKey, $model, null, $groqRetryAt, ChatbotProviderBudget::configured($model), $groqRetrySource);
    // A second model keeps AI answers available while the primary is rate limited or down.
    // Set GROQ_CHATBOT_FALLBACK_MODEL=none to disable it.
    $fallbackModel = trim((string) ($_ENV['GROQ_CHATBOT_FALLBACK_MODEL'] ?? getenv('GROQ_CHATBOT_FALLBACK_MODEL') ?: 'openai/gpt-oss-20b'));
    if ($fallbackModel !== '' && strtolower($fallbackModel) !== 'none') {
        $client->withFallback($fallbackModel, ChatbotProviderBudget::configured($fallbackModel));
    }
    $actionDefinitions = $actions->definitions();
    $actionNames = array_column(array_column($actionDefinitions, 'function'), 'name');
    $assistant = new ChatbotAssistant(
        $client,
        new KnowledgeRetriever(APP_ROOT . '/resources/chatbot/knowledge'),
        array_merge($tools->definitions(), $actionDefinitions),
        static function ($name, $arguments) use ($actions, $actionNames, $tools): array {
            return in_array($name, $actionNames, true) ? $actions->execute($name, $arguments) : $tools->execute($name, $arguments);
        },
        $basePath
    );
    if ($streaming) {
        app_chatbot_stream_start();
        $assistant->onProgress('app_chatbot_progress');
    }
    $response = $assistant->reply($message, is_array($history) ? $history : [], $identity);
    $response['response_id'] = $responseId;

    session_start();
    // A logout or login in another tab must not put one user's chat in another session.
    if ((string) ($_SESSION['user_id'] ?? '') !== $userId || (string) ($_SESSION['employee_id'] ?? '') !== $employeeId) {
        app_chatbot_json(['success' => false, 'error' => 'Your login changed. Please refresh the page.'], 401);
    }
    // Remember a rate-limited primary model so the next question goes straight to the fallback.
    $cooldown = $client->primaryCooldown();
    if ($cooldown['retry_at'] > time()) {
        $_SESSION['chatbot_groq_retry_at'] = $cooldown['retry_at'];
        $_SESSION['chatbot_groq_retry_source'] = $cooldown['source'];
    }
    if ($actions->pending() !== null && ($response['intent'] ?? '') === 'action_preview') {
        $response['pending_action'] = ChatbotActionSession::issue($_SESSION, $identity, $actions->pending());
    }
    $history[] = ['role' => 'user', 'content' => $message];
    $history[] = ['role' => 'assistant', 'content' => $response['reply']];
    $_SESSION['chatbot_turns'] = array_slice($history, -10);
    $issued = array_filter($_SESSION['chatbot_responses'] ?? [], static fn ($entry) => ($entry['expires'] ?? 0) >= time());
    // The question and answer stay in this person's own session (like the chat turns above), with their name, emails,
    // phone, ID-like numbers and peso amounts already hidden, so they can choose to share it after marking it
    // Incorrect. Nothing is saved for review unless they do (FeedbackController.php).
    require_once APP_ROOT . '/app/Services/Chatbot/ChatbotReview.php';
    $names = [(string) ($employee['first_name'] ?? ''), (string) ($employee['last_name'] ?? '')];
    $issued[$responseId] = ['user_id' => $userId, 'employee_id' => $employeeId, 'expires' => time() + 3600,
        'review' => ['question' => ChatbotReview::redact($message, $names, ChatbotReview::QUESTION_LIMIT),
            'answer' => ChatbotReview::redact((string) $response['reply'], $names, ChatbotReview::ANSWER_LIMIT),
            'intent' => (string) ($response['intent'] ?? 'ai'), 'provider' => (string) ($response['provider'] ?? ''),
            'sources' => ChatbotReview::sourceTitles($response['sources'] ?? []), 'role' => mb_substr($role, 0, 100)]];
    $issued = array_slice($issued, -50, null, true);
    // Keep the text of the newest 20 answers only, so the session stays small; older ones can still be rated.
    foreach (array_slice(array_keys($issued), 0, -20) as $old) {
        unset($issued[$old]['review']);
    }
    $_SESSION['chatbot_responses'] = $issued;
    session_write_close();
    $telemetry->record(['event' => 'response', 'response_id' => $responseId, 'status' => 200, 'provider' => $response['provider'], 'intent' => $response['intent'] ?? 'ai', 'outcome' => ($response['data_available'] ?? true) ? 'answered' : 'unavailable', 'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + $client->metrics());
    app_chatbot_json(['success' => true] + $response);
} catch (Throwable $error) {
    ini_set('display_errors', '0');
    if ($error instanceof GroqRateLimitException) {
        if ($telemetry !== null) {
            $telemetry->record(['event' => 'response', 'response_id' => $responseId, 'status' => 429, 'limit_source' => $error->limitSource, 'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + ($client !== null ? $client->metrics() : []));
        }
        session_start();
        if ((string) ($_SESSION['user_id'] ?? '') === $userId && (string) ($_SESSION['employee_id'] ?? '') === $employeeId) {
            $_SESSION['chatbot_groq_retry_at'] = time() + $error->retryAfter;
            $_SESSION['chatbot_groq_retry_source'] = $error->limitSource;
        }
        session_write_close();
        if (!headers_sent()) {
            header('Retry-After: ' . $error->retryAfter);
        }
        app_chatbot_json(['success' => false, 'error' => $error->getMessage(), 'retry_after' => $error->retryAfter, 'limit_source' => $error->limitSource], 429);
    }
    $status = 503;
    $publicError = 'The chatbot service is temporarily unavailable. Please try again later.';
    // Only provider/application errors deliberately carrying a public HTTP code are shown.
    if (get_class($error) === RuntimeException::class && in_array($error->getCode(), [422, 429, 502, 503, 504], true)) {
        $status = $error->getCode();
        $publicError = $error->getMessage();
    }
    error_log('HR3 chatbot failure: ' . get_class($error) . ' code=' . $error->getCode());
    if ($telemetry !== null) {
        $telemetry->record(['event' => 'response', 'response_id' => $responseId, 'status' => $status, 'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + ($client !== null ? $client->metrics() : []));
    }
    app_chatbot_json(['success' => false, 'error' => $publicError], $status);
}
