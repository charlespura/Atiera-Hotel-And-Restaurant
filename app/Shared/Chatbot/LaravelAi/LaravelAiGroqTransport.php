<?php

declare(strict_types=1);

namespace App\Shared\Chatbot\LaravelAi;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Ai;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Providers\GroqProvider;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\ToolChoice;
use LogicException;
use Throwable;

/**
 * GroqClient's transport through Laravel AI (laravel/ai): one chat completion step with Laravel AI's Groq driver.
 *
 * GroqClient keeps everything around the call (token budget, fallback model, response checks), and ChatbotAssistant
 * keeps the tool loop and permission checks. This class only turns GroqClient's OpenAI-style payload into Laravel AI
 * messages and tools, runs a single step (tools are offered, never run here), and returns the result in the
 * {status, body, headers, timeout} shape GroqClient already validates.
 */
final class LaravelAiGroqTransport
{
    /** @var array<string, mixed> Groq's rate-limit headers of the last response, for ChatbotProviderBudget. */
    private static array $headers = [];

    private static bool $listening = false;

    public function __construct(private readonly string $apiKey) {}

    /**
     * @param  array<string, mixed>  $payload  GroqClient's chat completion request
     * @return array<string, mixed>
     */
    public function __invoke(array $payload): array
    {
        self::listen();
        self::$headers = [];
        [$instructions, $messages] = self::messages($payload['messages'] ?? []);
        $tools = ChatbotTool::fromDefinitions($payload['tools'] ?? []);
        $options = new TextGenerationOptions(
            maxTokens: (int) ($payload['max_completion_tokens'] ?? 1200),
            temperature: (float) ($payload['temperature'] ?? 0.2),
            toolChoice: $tools !== [] ? new ToolChoice((string) ($payload['tool_choice'] ?? 'auto')) : null,
            providerOptions: $tools !== [] ? ['parallel_tool_calls' => (bool) ($payload['parallel_tool_calls'] ?? true)] : null,
        );

        try {
            $provider = $this->provider();
            $step = (new SingleAttemptGroqGateway(app(Dispatcher::class)))->generateTextStep(
                $provider, (string) $payload['model'], $instructions, $messages, $tools, null, $options, 25, new StepContext,
            );
        } catch (Throwable $error) {
            return self::failure($error);
        }

        $message = ['role' => 'assistant', 'content' => $step->text !== '' ? $step->text : null];
        if ($step->toolCalls !== []) {
            $message['tool_calls'] = array_map(static fn (ToolCall $call): array => [
                'id' => $call->resultId ?? $call->id,
                'type' => 'function',
                'function' => ['name' => $call->name, 'arguments' => json_encode($call->arguments ?: (object) [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
            ], $step->toolCalls);
        }

        return [
            'status' => 200,
            'body' => json_encode([
                'choices' => [['message' => $message]],
                'usage' => ['prompt_tokens' => $step->usage->inputTokens, 'completion_tokens' => $step->usage->outputTokens, 'prompt_tokens_details' => ['cached_tokens' => $step->usage->cacheReadInputTokens ?? 0]],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'headers' => self::$headers,
        ];
    }

    private function provider(): GroqProvider
    {
        // The configured provider when the key matches config/ai.php, otherwise one built for this key.
        $provider = $this->apiKey === trim((string) config('ai.providers.groq.key'))
            ? Ai::textProvider('groq')
            : Ai::build(['driver' => 'groq', 'key' => $this->apiKey]);
        if (! $provider instanceof GroqProvider) {
            throw new LogicException('config/ai.php must use the groq driver for the chatbot.');
        }

        return $provider;
    }

    /**
     * OpenAI-style messages → Laravel AI messages. System messages become the instructions; consecutive tool
     * results become one ToolResultMessage answering the assistant's tool calls.
     *
     * @param array<mixed> $messages
     * @return array{0: ?string, 1: list<mixed>}
     */
    private static function messages(array $messages): array
    {
        $system = [];
        $out = [];
        $calls = [];
        $results = [];
        foreach ($messages as $message) {
            $role = $message['role'] ?? '';
            if ($role !== 'tool' && $results !== []) {
                $out[] = new ToolResultMessage(new Collection($results));
                $results = [];
            }
            if ($role === 'system') {
                $system[] = (string) ($message['content'] ?? '');
            } elseif ($role === 'user') {
                $out[] = new UserMessage((string) ($message['content'] ?? ''));
            } elseif ($role === 'assistant') {
                $toolCalls = [];
                foreach ($message['tool_calls'] ?? [] as $call) {
                    $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                    $toolCall = new ToolCall((string) $call['id'], (string) $call['function']['name'], is_array($arguments) ? $arguments : []);
                    $toolCalls[] = $toolCall;
                    $calls[$toolCall->id] = $toolCall;
                }
                $out[] = new AssistantMessage((string) ($message['content'] ?? ''), new Collection($toolCalls));
            } elseif ($role === 'tool') {
                $id = (string) ($message['tool_call_id'] ?? '');
                $call = $calls[$id] ?? null;
                $results[] = new ToolResult($id, $call->name ?? '', $call->arguments ?? [], (string) ($message['content'] ?? ''));
            }
        }
        if ($results !== []) {
            $out[] = new ToolResultMessage(new Collection($results));
        }

        return [$system !== [] ? implode("\n\n", $system) : null, $out];
    }

    /**
     * A Laravel AI / HTTP failure as GroqClient's response shape (status, body, headers), never the exception text.
     *
     * @return array<string, mixed>
     */
    private static function failure(Throwable $error): array
    {
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof RequestException) {
                $headers = [];
                foreach (['retry-after', 'x-ratelimit-remaining-requests', 'x-ratelimit-remaining-tokens', 'x-ratelimit-reset-requests', 'x-ratelimit-reset-tokens'] as $name) {
                    $value = $cause->response->header($name);
                    if ($value !== '') {
                        $headers[$name] = substr($value, 0, 80);
                    }
                }

                return ['status' => $cause->response->status(), 'body' => substr($cause->response->body(), 0, 1048576), 'headers' => $headers];
            }
            if ($cause instanceof ConnectionException) {
                return ['status' => 0, 'body' => '', 'timeout' => str_contains(strtolower($cause->getMessage()), 'timed out'), 'headers' => []];
            }
        }

        // Anything else (an unexpected reply, a library error) is treated as an invalid response.
        return ['status' => 502, 'body' => '', 'headers' => []];
    }

    /** Keep Groq's rate-limit headers of each successful reply (Laravel AI does not return them). */
    private static function listen(): void
    {
        if (self::$listening) {
            return;
        }
        self::$listening = true;
        Event::listen(ResponseReceived::class, static function (ResponseReceived $event): void {
            if (! str_contains($event->request->url(), 'api.groq.com')) {
                return;
            }
            foreach (['retry-after', 'x-ratelimit-remaining-requests', 'x-ratelimit-remaining-tokens', 'x-ratelimit-reset-requests', 'x-ratelimit-reset-tokens'] as $name) {
                $value = $event->response->header($name);
                if ($value !== '') {
                    self::$headers[$name] = substr($value, 0, 80);
                }
            }
        });
    }
}
