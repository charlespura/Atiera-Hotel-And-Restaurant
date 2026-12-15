<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\GroqRateLimitException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-groq-client.php.

// All provider calls use local callbacks. No .env, real credential or network is loaded.
function groq_check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new LogicException($message);
    }
}

function groq_response(array $message): array
{
    return ['status' => 200, 'body' => json_encode(['choices' => [['message' => $message]]], JSON_THROW_ON_ERROR)];
}

function groq_expect_failure(callable $action, int $code, ?string $contains = null): void
{
    ob_start();
    try {
        $action();
        throw new LogicException('An invalid Groq request/response was accepted.');
    } catch (RuntimeException $error) {
        groq_check($error->getCode() === $code, 'A Groq failure used an incorrect HTTP-equivalent code.');
        groq_check(strpos($error->getMessage(), 'private-provider-detail') === false, 'A provider error leaked private details.');
        groq_check(strpos($error->getMessage(), 'offline-placeholder-key') === false, 'A provider error leaked the key.');
        if ($contains !== null) {
            groq_check(strpos($error->getMessage(), $contains) !== false, 'A Groq error did not explain the recovery action.');
        }
    } finally {
        groq_check(ob_get_clean() === '', 'A Groq request leaked PHP output.');
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotGroqClientTest extends TestCase
{
    public function test_chatbot_groq_client_checks(): void
    {
        $messages = [['role' => 'user', 'content' => 'How many approved claims do I have?']];
        $captured = null;
        $client = new GroqClient('offline-placeholder-key', 'offline-model', static function (array $payload) use (&$captured): array {
            $captured = $payload;

            return groq_response(['role' => 'assistant', 'content' => 'You have two approved claims.']);
        });
        groq_check($client->complete($messages) === ['role' => 'assistant', 'content' => 'You have two approved claims.'], 'Valid assistant text changed.');
        groq_check($captured['model'] === 'offline-model' && $captured['messages'] === $messages, 'Model or conversation was not forwarded correctly.');
        groq_check($captured['max_completion_tokens'] === 1200 && $captured['temperature'] === 0.2, 'Completion limits changed.');
        groq_check(! isset($captured['tools']) && ! isset($captured['tool_choice']), 'A text-only request should not include tool configuration.');
        groq_check(strpos(json_encode($captured), 'offline-placeholder-key') === false, 'The key should never be part of the request payload.');

        $tools = [['type' => 'function', 'function' => [
            'name' => 'attendance',
            'description' => 'Read authorized attendance.',
            'parameters' => ['type' => 'object', 'properties' => ['date' => ['type' => 'string']]],
        ]]];
        $toolCall = ['id' => 'offline-call-1', 'type' => 'function', 'function' => [
            'name' => 'attendance', 'arguments' => '{"date":"2026-11-08"}',
        ]];
        $client = new GroqClient('offline-placeholder-key', 'offline-model', static function (array $payload) use (&$captured, $toolCall): array {
            $captured = $payload;

            return groq_response(['role' => 'assistant', 'content' => null, 'tool_calls' => [$toolCall]]);
        });
        $result = $client->complete($messages, $tools);
        groq_check($result['tool_calls'] === [$toolCall] && $result['content'] === null, 'A valid tool call was not preserved.');
        groq_check($captured['tools'] === $tools && $captured['tool_choice'] === 'auto' && $captured['parallel_tool_calls'] === true, 'Tool configuration changed.');
        $client->complete($messages, $tools, 'none');
        groq_check($captured['tool_choice'] === 'none', 'A final-answer tool choice was not respected.');

        foreach (['', '  ', "invalid\nheader"] as $key) {
            groq_expect_failure(static fn () => new GroqClient($key), 503, 'GROQ_API_CHATBOT');
        }
        groq_expect_failure(static fn () => new GroqClient('offline-placeholder-key', ''), 503, 'model');
        groq_expect_failure(static fn () => $client->complete([]), 400);
        groq_expect_failure(static fn () => $client->complete($messages, $tools, 'unexpected'), 500);

        foreach ([401 => 503, 403 => 503, 429 => 429, 408 => 504, 504 => 504, 400 => 503, 404 => 503, 422 => 503, 302 => 502, 500 => 502, 0 => 502] as $status => $expected) {
            $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => ['status' => $status, 'body' => 'private-provider-detail']);
            $action = $status === 401 || $status === 403 ? 'GROQ_API_CHATBOT' : ($status === 429 ? 'capacity' : null);
            groq_expect_failure(static fn () => $failedClient->complete($messages), $expected, $action);
        }
        $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => ['status' => 0, 'body' => '', 'timeout' => true]);
        groq_expect_failure(static fn () => $failedClient->complete($messages), 504);
        $rateCalls = 0;
        $limited = new GroqClient('offline-placeholder-key', 'offline-model', static function () use (&$rateCalls): array {
            $rateCalls++;

            return ['status' => 429, 'body' => 'private-provider-detail', 'headers' => ['retry-after' => '23']];
        });
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $limited->complete($messages);
                throw new LogicException('Rate-limited calls must fail explicitly.');
            } catch (GroqRateLimitException $error) {
                groq_check($error->retryAfter >= 22 && $error->retryAfter <= 23, 'Retry-After must be preserved safely.');
            }
        }
        groq_check($rateCalls === 1, 'Cooldown must prevent a repeated provider call.');
        $deferred = new GroqClient('offline-placeholder-key', 'offline-model', static function () {
            throw new LogicException('Session cooldown must never contact the provider.');
        }, time() + 30);
        groq_expect_failure(static fn () => $deferred->complete($messages), 429, 'countdown');
        $deferred = new GroqClient('offline-placeholder-key', 'offline-model', static function () {
            throw new LogicException('A local cooldown must never contact Groq.');
        }, time() + 30, null, 'budget');
        try {
            $deferred->complete($messages);
            throw new LogicException('A local cooldown was ignored.');
        } catch (GroqRateLimitException $error) {
            groq_check($error->limitSource === 'budget' && str_contains($error->getMessage(), 'local'), 'A local cooldown must retain its source.');
            groq_check(! str_contains($error->getMessage(), 'Groq') && ! str_contains($error->getMessage(), 'quota'), 'A local cooldown must not imply provider quota exhaustion.');
        }
        foreach (['private-provider-detail', "20\r\nInjected: secret", '-1', '99999999'] as $unsafeRetry) {
            $limited = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => ['status' => 429, 'headers' => ['retry-after' => $unsafeRetry]]);
            try {
                $limited->complete($messages);
            } catch (GroqRateLimitException $error) {
                groq_check($error->retryAfter === 60, 'Malformed retry headers must use a safe default.');
            }
        }
        $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static function () {
            throw new RuntimeException('private-provider-detail offline-placeholder-key');
        });
        groq_expect_failure(static fn () => $failedClient->complete($messages), 502);

        foreach ([
            null,
            ['status' => '200', 'body' => '{}'],
            ['status' => 200, 'body' => false],
            ['status' => 200, 'body' => '<html>private-provider-detail</html>'],
            ['status' => 200, 'body' => '{}'],
            ['status' => 200, 'body' => 'null'],
            ['status' => 200, 'body' => str_repeat('a', 1048577)],
            groq_response(['role' => 'system', 'content' => 'untrusted']),
            groq_response(['role' => 'assistant', 'content' => ['unexpected']]),
            groq_response(['role' => 'assistant', 'content' => '']),
            groq_response(['role' => 'assistant', 'content' => null]),
            groq_response(['role' => 'assistant', 'content' => 'text', 'tool_calls' => 'unexpected']),
        ] as $response) {
            $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => $response);
            groq_expect_failure(static fn () => $failedClient->complete($messages), 502);
        }

        foreach ([
            ['id' => '', 'type' => 'function', 'function' => ['name' => 'attendance', 'arguments' => '{}']],
            ['id' => 'call', 'type' => 'other', 'function' => ['name' => 'attendance', 'arguments' => '{}']],
            ['id' => 'call', 'type' => 'function', 'function' => ['name' => 'unapproved_tool', 'arguments' => '{}']],
            ['id' => 'call', 'type' => 'function', 'function' => ['name' => 'attendance', 'arguments' => []]],
            ['id' => 'call', 'type' => 'function', 'function' => ['name' => 'attendance', 'arguments' => 'not-json']],
            ['id' => 'call', 'type' => 'function', 'function' => ['name' => 'attendance', 'arguments' => '[]']],
            ['id' => 'call', 'type' => 'function', 'function' => ['name' => 'attendance', 'arguments' => 'null']],
        ] as $invalidTool) {
            $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => groq_response(['role' => 'assistant', 'content' => null, 'tool_calls' => [$invalidTool]]));
            groq_expect_failure(static fn () => $failedClient->complete($messages, $tools), 502);
        }
        $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => groq_response(['role' => 'assistant', 'content' => null, 'tool_calls' => [$toolCall, $toolCall]]));
        groq_expect_failure(static fn () => $failedClient->complete($messages, $tools), 502);
        $failedClient = new GroqClient('offline-placeholder-key', 'offline-model', static fn () => groq_response(['role' => 'assistant', 'content' => null, 'tool_calls' => [$toolCall]]));
        groq_expect_failure(static fn () => $failedClient->complete($messages), 502);

        // Fallback model: a rate-limited or failing primary hands the same request to the second model.
        $models = [];
        $scripted = static function (array $byModel) use (&$models): callable {
            return static function (array $payload) use ($byModel, &$models): array {
                $models[] = $payload['model'];

                return $byModel[$payload['model']];
            };
        };
        $answer = groq_response(['role' => 'assistant', 'content' => 'Fallback answer']);
        $limited = ['status' => 429, 'body' => '{}', 'headers' => ['retry-after' => '40']];
        $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => $limited, 'fallback-model' => $answer])))->withFallback('fallback-model');
        groq_check($client->complete($messages)['content'] === 'Fallback answer', 'A rate-limited primary must fall back to the second model.');
        groq_check($models === ['primary-model', 'fallback-model'] && $client->metrics()['fallback_calls'] === 1, 'Fallback use must be counted.');
        groq_check($client->primaryCooldown()['retry_at'] >= time() + 39, 'The primary cooldown must be kept for later requests.');
        $models = [];
        $client->complete($messages);
        groq_check($models === ['fallback-model'], 'A cooling primary must be skipped instead of called again.');

        foreach ([['status' => 503, 'body' => ''], ['status' => 0, 'body' => '', 'timeout' => true], ['status' => 404, 'body' => '{}'], ['status' => 200, 'body' => 'not-json']] as $failure) {
            $models = [];
            $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => $failure, 'fallback-model' => $answer])))->withFallback('fallback-model');
            groq_check($client->complete($messages)['content'] === 'Fallback answer' && $models === ['primary-model', 'fallback-model'], 'Provider outages and invalid output must fall back.');
        }

        $models = [];
        $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => ['status' => 401, 'body' => ''], 'fallback-model' => $answer])))->withFallback('fallback-model');
        groq_expect_failure(static fn () => $client->complete($messages), 503, 'GROQ_API_CHATBOT');
        groq_check($models === ['primary-model'], 'A rejected API key must not be retried on another model.');

        $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => $limited, 'fallback-model' => ['status' => 429, 'body' => '{}', 'headers' => ['retry-after' => '90']]])))->withFallback('fallback-model');
        try {
            $client->complete($messages);
            throw new LogicException('Two rate-limited models must not produce an answer.');
        } catch (GroqRateLimitException $error) {
            groq_check($error->retryAfter === 40, 'When both models are limited, retry when the sooner one is ready.');
        }

        $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => $limited, 'missing-model' => ['status' => 404, 'body' => '{}']])))->withFallback('missing-model');
        try {
            $client->complete($messages);
            throw new LogicException('A missing fallback model must not produce an answer.');
        } catch (GroqRateLimitException $error) {
            groq_check($error->retryAfter === 40, 'A broken fallback must keep the primary rate-limit countdown.');
        }

        $client = (new GroqClient('offline-placeholder-key', 'primary-model', $scripted(['primary-model' => $limited])))->withFallback('primary-model');
        groq_expect_failure(static fn () => $client->complete($messages), 429);

        echo "Offline Groq client checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
