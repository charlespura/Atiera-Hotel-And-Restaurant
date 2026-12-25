<?php

declare(strict_types=1);

namespace App\Http\Controllers\Shared;

use App\Models\User;
use App\Shared\Chatbot\ChatbotActionSession;
use App\Shared\Chatbot\ChatbotAssistant;
use App\Shared\Chatbot\ChatbotIdentity;
use App\Shared\Chatbot\ChatbotProviderBudget;
use App\Shared\Chatbot\ChatbotTelemetry;
use App\Shared\Chatbot\ChatbotWidget;
use App\Shared\Chatbot\ChatHistory;
use App\Shared\Chatbot\DbHrActionStore;
use App\Shared\Chatbot\GroqClient;
use App\Shared\Chatbot\GroqRateLimitException;
use App\Shared\Chatbot\HrActionTools;
use App\Shared\Chatbot\HrDataTools;
use App\Shared\Chatbot\KnowledgeRetriever;
use App\Shared\Settings\ChatbotReviewService;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ATIERAbot (legacy app/Http/Controllers/Chat/*). POST /api/chatbot.php answers one message as JSON, or as
 * newline-delimited JSON progress events ending with {"type":"final"} when the browser asks for
 * application/x-ndjson. The same address confirms a previewed HR change (action=confirm_hr_action) and records
 * feedback. Sign-in, idle timeout, forced password/2FA and CSRF are the shared web middleware.
 */
final class ChatbotController
{
    public function message(Request $request): JsonResponse|StreamedResponse
    {
        $input = $request->all();
        if (in_array($input['action'] ?? '', ['feedback', 'feedback_detail'], true)) {
            return $this->feedback($request, $input);
        }
        $confirming = ($input['action'] ?? '') === 'confirm_hr_action';
        $streaming = ! $confirming && stripos((string) $request->header('Accept'), 'application/x-ndjson') !== false;
        $token = $input['action_token'] ?? '';
        if ($confirming && (! is_string($token) || ! preg_match('/^[a-f0-9]{32}$/D', $token))) {
            return $this->json(['success' => false, 'error' => 'A valid action preview is required.'], 422);
        }
        $message = $confirming ? 'Confirm prepared HR action' : ($input['message'] ?? '');
        if (! is_string($message) || trim($message) === '' || strlen($message) > 4000 || ! preg_match('//u', $message)) {
            return $this->json(['success' => false, 'error' => 'Enter a message of up to 4,000 characters.'], 422);
        }
        $session = $request->session();
        $now = time();
        $requests = array_values(array_filter((array) $session->get('chatbot_requests', []), static fn ($stamp) => is_int($stamp) && $stamp > $now - 60));
        if (count($requests) >= 15) {
            return $this->json(['success' => false, 'error' => 'Please wait a minute before sending more messages.'], 429, ['Retry-After' => '60']);
        }
        $requests[] = $now;
        $session->put('chatbot_requests', $requests);

        $identity = ChatbotIdentity::for(User::signedIn($request));
        if (! $identity) {
            return $this->json(['success' => false, 'error' => 'Your employee profile could not be verified. Please log in again.'], 401);
        }
        $apiKey = trim((string) config('services.groq.key'));
        if ($apiKey === '' && ! $confirming) {
            return $this->json(['success' => false, 'error' => 'Groq is not configured. Add GROQ_API_CHATBOT to the system .env file.'], 503);
        }
        if ($confirming) {
            [$body, $status] = $this->confirm($request, $identity, $token);

            return $this->json($body, $status);
        }
        if (! $streaming) {
            [$body, $status, $headers] = $this->answer($request, $identity, trim($message), $apiKey, null);

            return $this->json($body, $status, $headers);
        }

        return response()->stream(function () use ($request, $identity, $message, $apiKey): void {
            $progress = static function (string $text): void {
                echo json_encode(['type' => 'progress', 'text' => $text], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
                @ob_flush();
                flush();
            };
            [$body, $status] = $this->answer($request, $identity, trim($message), $apiKey, $progress);
            // The session middleware saved before this body ran: save what the answer added.
            $request->session()->save();
            echo json_encode(['type' => 'final', 'status' => $status, 'body' => $body], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        }, 200, ['Content-Type' => 'application/x-ndjson; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Accel-Buffering' => 'no']);
    }

    /** Older address of the widget (api/chatbot-api.php): only its two chatbot actions remain. */
    public function legacyApi(Request $request): JsonResponse|StreamedResponse
    {
        if (in_array($request->input('action'), ['chatbot', 'confirm_hr_action'], true) && $request->isMethod('post')) {
            return $this->message($request);
        }

        return $this->json(['success' => false, 'error' => 'This API was retired with the mobile app. Use the ATIERA web app.'], 410);
    }

    public function history(Request $request, ChatHistory $chats): JsonResponse
    {
        $identity = ChatbotIdentity::for(User::signedIn($request));
        if (! $identity) {
            return response()->json([]);
        }

        $rows = $chats->forEmployee((string) $identity['employee_id']);
        foreach ($rows as &$row) {
            if ($row['sender'] !== 'bot') {
                continue;
            }
            $answer = json_decode($row['message'], true);
            $responseId = is_array($answer) ? ($answer['response_id'] ?? '') : '';
            if (! is_string($responseId) || ! preg_match('/^[a-f0-9]{32}$/D', $responseId)) {
                continue;
            }
            // Derive feedback state from this user's session, never the saved client envelope.
            $issued = $request->session()->get('chatbot_responses.'.$responseId);
            $owned = is_array($issued) && ($issued['user_id'] ?? '') === (string) $identity['user_id']
                && ($issued['employee_id'] ?? '') === (string) $identity['employee_id'];
            $row['feedback'] = [
                'available' => $owned && ($issued['expires'] ?? 0) >= time(),
                'rating' => $owned ? ($issued['rating'] ?? null) : null,
                'detail_submitted' => $owned && isset($issued['detail']),
            ];
        }
        unset($row);

        return response()->json($rows);
    }

    public function saveHistory(Request $request, ChatHistory $chats): JsonResponse
    {
        $identity = ChatbotIdentity::for(User::signedIn($request));
        if (! $identity) {
            return response()->json(['success' => false, 'error' => 'Not logged in']);
        }
        $sender = $request->input('sender', '');
        $message = $request->input('message', '');
        if ($sender === '' || $message === '' || $sender === null || $message === null) {
            return response()->json(['success' => false, 'error' => 'Missing data']);
        }
        // Only the two kinds the widget saves, and a sane size (a saved answer with its links is well under 20,000 characters).
        if (! in_array($sender, ['user', 'bot'], true) || ! is_string($message) || strlen($message) > 20000) {
            return response()->json(['success' => false, 'error' => 'Invalid data']);
        }
        $chats->add((string) $identity['employee_id'], $sender, $message);

        return response()->json(['success' => true]);
    }

    /** The standalone address /chatbot.php: the chat panel on its own page. */
    public function page(Request $request): Response
    {
        return response()->view('chatbot.page', ['chatbot' => ChatbotWidget::data($request)]);
    }

    /**
     * @param array<string, mixed> $identity
     * @return array{0: array, 1: int}
     * @return array{array<mixed>, int}
     */
    private function confirm(Request $request, array $identity, string $token): array
    {
        $actions = new HrActionTools(new DbHrActionStore, $identity);
        $session = $request->session();
        try {
            $sessionData = ['chatbot_actions' => $session->get('chatbot_actions', [])];
            $result = $actions->confirm(ChatbotActionSession::proposal($sessionData, $identity, $token), $token);
        } catch (InvalidArgumentException $error) {
            return [['success' => false, 'error' => $error->getMessage()], 409];
        } catch (Throwable $error) {
            Log::warning('ATIERAbot confirmation failed.', ['exception' => $error]);

            return [['success' => false, 'error' => 'The change could not be saved. Retry this confirmation or request a fresh preview.'], 503];
        }
        $response = $result + ['sources' => [], 'links' => [], 'provider' => 'system', 'intent' => 'action_completed', 'checked_at' => self::checkedAt()];
        $this->remember($request, 'Confirmed HR action.', (string) $response['reply']);

        return [['success' => true] + $response, 200];
    }

    /**
     * One question answered by the assistant (live records + guides + Groq).
     *
     * @param array<string, mixed> $identity
     * @return array{0: array, 1: int, 2: array<string, string>}
     * @return array{array<string, mixed>, int, array<string, string>}
     */
    private function answer(Request $request, array $identity, string $message, string $apiKey, ?callable $progress): array
    {
        $session = $request->session();
        $started = microtime(true);
        $responseId = bin2hex(random_bytes(16));
        $retryAt = (int) $session->get('chatbot_groq_retry_at', 0);
        $retrySource = (string) $session->get('chatbot_groq_retry_source', 'provider');
        // Local capacity changes as other workers finish: recheck the shared coordinator instead of a stale denial.
        if ($retrySource !== 'provider') {
            $retryAt = 0;
        }
        $telemetry = null;
        $client = null;
        set_error_handler(static function ($severity, $text, $file, $line) {
            if (! (error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException('Chatbot service warning.', 0, $severity, $file, $line);
        });
        try {
            $model = trim((string) config('services.groq.chatbot_model')) ?: 'openai/gpt-oss-120b';
            $telemetry = new ChatbotTelemetry;
            $actions = new HrActionTools(new DbHrActionStore, $identity);
            $tools = new HrDataTools(null, null, $identity, '');
            $client = new GroqClient($apiKey, $model, null, $retryAt, ChatbotProviderBudget::configured($model), $retrySource);
            // A second model keeps AI answers available while the primary is rate limited or down ("none" turns it off).
            $fallback = trim((string) config('services.groq.fallback_model'));
            if ($fallback !== '' && strtolower($fallback) !== 'none') {
                $client->withFallback($fallback, ChatbotProviderBudget::configured($fallback));
            }
            $actionDefinitions = $actions->definitions();
            $actionNames = array_column(array_column($actionDefinitions, 'function'), 'name');
            $assistant = new ChatbotAssistant(
                $client,
                new KnowledgeRetriever(resource_path('chatbot/knowledge')),
                array_merge($tools->definitions(), $actionDefinitions),
                static fn ($name, $arguments): array => in_array($name, $actionNames, true) ? $actions->execute($name, $arguments) : $tools->execute($name, $arguments),
                ''
            );
            if ($progress) {
                $assistant->onProgress($progress);
            }
            $history = (array) $session->get('chatbot_turns', []);
            $response = $assistant->reply($message, $history, $identity);
            $response['response_id'] = $responseId;

            // Remember a rate-limited primary model so the next question goes straight to the fallback.
            $cooldown = $client->primaryCooldown();
            if ($cooldown['retry_at'] > time()) {
                $session->put('chatbot_groq_retry_at', $cooldown['retry_at']);
                $session->put('chatbot_groq_retry_source', $cooldown['source']);
            }
            if ($actions->pending() !== null && ($response['intent'] ?? '') === 'action_preview') {
                $sessionData = ['chatbot_actions' => $session->get('chatbot_actions', [])];
                $response['pending_action'] = ChatbotActionSession::issue($sessionData, $identity, $actions->pending());
                $session->put('chatbot_actions', $sessionData['chatbot_actions']);
            }
            $this->remember($request, $message, (string) $response['reply'], $assistant->conversationContext());
            $this->issue($request, $identity, $responseId, $message, $response);
            $telemetry->record(['event' => 'response', 'response_id' => $responseId, 'status' => 200, 'provider' => $response['provider'], 'intent' => $response['intent'] ?? 'ai',
                'outcome' => ($response['data_available'] ?? true) ? 'answered' : 'unavailable', 'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + $client->metrics());

            return [['success' => true] + $response, 200, []];
        } catch (GroqRateLimitException $error) {
            $telemetry?->record(['event' => 'response', 'response_id' => $responseId, 'status' => 429, 'limit_source' => $error->limitSource,
                'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + ($client?->metrics() ?? []));
            $session->put('chatbot_groq_retry_at', time() + $error->retryAfter);
            $session->put('chatbot_groq_retry_source', $error->limitSource);

            return [['success' => false, 'error' => $error->getMessage(), 'retry_after' => $error->retryAfter, 'limit_source' => $error->limitSource, 'retryable' => $error->retryable], 429, ['Retry-After' => (string) $error->retryAfter]];
        } catch (Throwable $error) {
            $status = 503;
            $public = 'The chatbot service is temporarily unavailable. Please try again later.';
            // Only provider/application errors deliberately carrying a public HTTP code are shown.
            if (get_class($error) === RuntimeException::class && in_array($error->getCode(), [422, 429, 502, 503, 504], true)) {
                $status = $error->getCode();
                $public = $error->getMessage();
            }
            Log::warning('ATIERAbot failure: '.get_class($error).' code='.$error->getCode(), ['exception' => $error]);
            $telemetry?->record(['event' => 'response', 'response_id' => $responseId, 'status' => $status, 'latency_ms' => (int) round((microtime(true) - $started) * 1000)] + ($client?->metrics() ?? []));

            return [['success' => false, 'error' => $public], $status, []];
        } finally {
            restore_error_handler();
        }
    }

    /**
     * The last five questions and answers, so follow-up questions have context.
     *
     * @param  array<string, mixed>  $context
     */
    private function remember(Request $request, string $question, string $reply, array $context = []): void
    {
        $history = (array) $request->session()->get('chatbot_turns', []);
        $history[] = ['role' => 'user', 'content' => $question, 'lookup_context' => $context];
        $history[] = ['role' => 'assistant', 'content' => $reply];
        $request->session()->put('chatbot_turns', array_slice($history, -10));
    }

    /**
     * The answer can be rated for an hour. Its question and answer stay in this person's own session, with their
     * name, emails, phone, ID-like numbers and peso amounts hidden, so they can choose to share it after marking it
     * Incorrect. Nothing is saved for review unless they do.
     *
     * @param array<string, mixed> $identity
     * @param array<string, mixed> $response
     */
    private function issue(Request $request, array $identity, string $responseId, string $message, array $response): void
    {
        $issued = array_filter((array) $request->session()->get('chatbot_responses', []), static fn ($entry) => ($entry['expires'] ?? 0) >= time());
        $names = [(string) ($identity['employee']['first_name'] ?? ''), (string) ($identity['employee']['last_name'] ?? '')];
        $issued[$responseId] = ['user_id' => $identity['user_id'], 'employee_id' => $identity['employee_id'], 'expires' => time() + 3600,
            'review' => ['question' => ChatbotReviewService::redact($message, $names, ChatbotReviewService::QUESTION_LIMIT),
                'answer' => ChatbotReviewService::redact((string) $response['reply'], $names, ChatbotReviewService::ANSWER_LIMIT),
                'intent' => (string) ($response['intent'] ?? 'ai'), 'provider' => (string) ($response['provider'] ?? ''),
                'sources' => ChatbotReviewService::sourceTitles($response['sources'] ?? []), 'role' => mb_substr($identity['role'], 0, 100)]];
        $issued = array_slice($issued, -50, null, true);
        // Keep the text of the newest 20 answers only, so the session stays small; older ones can still be rated.
        foreach (array_slice(array_keys($issued), 0, -20) as $old) {
            unset($issued[$old]['review']);
        }
        $request->session()->put('chatbot_responses', $issued);
    }

    /**
     *   action=feedback          Helpful or Incorrect (operational metadata only)
     *   action=feedback_detail   after Incorrect: why it was wrong, an optional note and, only when share=1, that one
     *                            question and answer saved for review (Settings → ATIERAbot review)
     *
     * @param array<mixed> $input
     */
    private function feedback(Request $request, array $input): JsonResponse
    {
        $session = $request->session();
        $responseId = $input['response_id'] ?? '';
        $detail = ($input['action'] ?? '') === 'feedback_detail';
        $rating = $detail ? 'incorrect' : ($input['rating'] ?? '');
        if (! is_string($responseId) || ! preg_match('/^[a-f0-9]{32}$/D', $responseId) || ! in_array($rating, ['helpful', 'incorrect'], true)) {
            return $this->json(['success' => false, 'error' => 'Choose Helpful or Incorrect for a valid answer.'], 422);
        }
        $issued = $session->get('chatbot_responses.'.$responseId);
        $userId = (string) User::signedIn($request)->user_id;
        if (! is_array($issued) || ($issued['user_id'] ?? '') !== $userId || ($issued['expires'] ?? 0) < time()) {
            return $this->json(['success' => false, 'error' => 'This answer is no longer available for feedback in your session.'], 404);
        }
        $telemetry = new ChatbotTelemetry;

        if ($detail) {
            $reason = $input['reason'] ?? '';
            $note = $input['note'] ?? '';
            $share = (string) ($input['share'] ?? '0');
            if (! is_string($reason) || ! array_key_exists($reason, ChatbotReviewService::REASONS) || ! is_string($note) || strlen($note) > 2000 || ! preg_match('//u', $note)
                || ! in_array($share, ['0', '1'], true)) {
                return $this->json(['success' => false, 'error' => 'Choose what went wrong. A note can be up to 500 characters.'], 422);
            }
            if (($issued['rating'] ?? '') !== 'incorrect') {
                return $this->json(['success' => false, 'error' => 'Mark the answer Incorrect first.'], 409);
            }
            if (isset($issued['detail'])) {
                return $this->json(['success' => false, 'error' => 'You already told us about this answer.'], 409);
            }
            if ($share === '1' && ! is_array($issued['review'] ?? null)) {
                return $this->json(['success' => false, 'error' => 'This answer is too old to share. Send it without sharing, or ask again.'], 410);
            }
            try {
                if ($share === '1') {
                    $review = $issued['review'];
                    // The question and answer were cleaned when the answer was given; the note is cleaned now.
                    app(ChatbotReviewService::class)->add([
                        'review_id' => $responseId, 'user_id' => $userId, 'asker_role' => $review['role'] ?? null,
                        'reason' => $reason, 'user_note' => trim($note) === '' ? null : ChatbotReviewService::redact($note, [], ChatbotReviewService::NOTE_LIMIT),
                        'question' => (string) ($review['question'] ?? ''), 'answer' => (string) ($review['answer'] ?? ''),
                        'intent' => $review['intent'] ?? null, 'provider' => $review['provider'] ?? null, 'sources' => $review['sources'] ?? [],
                    ]);
                }
                $telemetry->record(['event' => 'feedback_reason', 'response_id' => $responseId, 'reason' => $reason, 'outcome' => $share === '1' ? 'shared' : 'not_shared']);
            } catch (Throwable $error) {
                Log::warning('ATIERAbot review save failed: '.get_class($error));

                return $this->json(['success' => false, 'error' => $share === '1' ? 'Could not share this answer. Try again, or send it without sharing.' : 'Could not save. Please try again.'], 503);
            }
            $issued['detail'] = $share === '1' ? 'shared' : 'reason';
            // Once decided, the text is not needed in the session any more.
            unset($issued['review']);
            $session->put('chatbot_responses.'.$responseId, $issued);

            return $this->json(['success' => true]);
        }

        if (isset($issued['rating'])) {
            return $issued['rating'] !== $rating
                ? $this->json(['success' => false, 'error' => 'Feedback has already been recorded for this answer.'], 409)
                : $this->json(['success' => true]);
        }
        if (! $telemetry->record(['event' => 'feedback', 'response_id' => $responseId, 'rating' => $rating])) {
            return $this->json(['success' => false, 'error' => 'Feedback could not be saved. Please try again.'], 503);
        }
        $issued['rating'] = $rating;
        // A Helpful answer will never be shared, so its text leaves the session now.
        if ($rating === 'helpful') {
            unset($issued['review']);
        }
        $session->put('chatbot_responses.'.$responseId, $issued);

        return $this->json(['success' => true]);
    }

    private static function checkedAt(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format(DateTimeInterface::ATOM);
    }

    /**
     * @param array<string, string> $headers
     * @param array<mixed> $body
     */
    private function json(array $body, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json($body, $status, $headers + ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
