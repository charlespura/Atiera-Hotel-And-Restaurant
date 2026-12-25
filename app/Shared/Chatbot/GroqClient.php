<?php

declare(strict_types=1);

namespace App\Shared\Chatbot;

use JsonException;
use RuntimeException;
use stdClass;
use Throwable;

/** Server-side Groq adapter: budget, fallback model and response checks around one chat completion (sent with Laravel AI). */
final class GroqClient
{
    private const ENDPOINT = 'https://api.groq.com/openai/v1/chat/completions';

    private const MAX_RESPONSE_BYTES = 1048576;

    private string $apiKey;

    private string $model;

    private int $retryAt;

    private string $retrySource;

    private ?ChatbotProviderBudget $budget;

    /** @var array<string, array<mixed>> Prompt token samples per model. */
    private array $promptSamples = [];

    /** @var array<string, int> */
    private array $metrics = ['api_calls' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'fallback_calls' => 0, 'cached_tokens' => 0];

    private string $fallbackModel = '';

    private ?ChatbotProviderBudget $fallbackBudget = null;

    private int $fallbackRetryAt = 0;

    /** Whether the last failure was the provider's (limits, outages), so another model may succeed. */
    private bool $lastFailureRetryable = false;

    /** @var callable|null Receives the request payload and returns status/body. */
    private $transport;

    public function __construct(string $apiKey, string $model = 'openai/gpt-oss-120b', ?callable $transport = null, int $retryAt = 0, ?ChatbotProviderBudget $budget = null, string $retrySource = 'provider')
    {
        $this->apiKey = trim($apiKey);
        $this->model = trim($model);
        // By default the request goes through Laravel AI's Groq driver (LaravelAiGroqTransport); GROQ_TRANSPORT=curl
        // uses the direct request below instead. Tests pass their own offline transport.
        $this->transport = $transport ?? (self::viaLaravelAi() ? new LaravelAi\LaravelAiGroqTransport($this->apiKey) : null);
        $this->retryAt = $retryAt;
        $this->retrySource = in_array($retrySource, ['provider', 'budget', 'queue'], true) ? $retrySource : 'provider';
        $this->budget = $budget;
        if ($this->apiKey === '' || preg_match('/[\r\n]/', $this->apiKey)) {
            throw new RuntimeException('The chatbot Groq API key is missing or invalid. Ask an administrator to configure GROQ_API_CHATBOT.', 503);
        }
        if ($this->model === '' || strlen($this->model) > 200 || preg_match('/[\r\n]/', $this->model)) {
            throw new RuntimeException('The chatbot Groq model is not configured correctly.', 503);
        }
    }

    /**
     * Use a second model when the primary model is rate limited, overloaded or
     * unavailable. Key and request-format errors are not retried.
     */
    public function withFallback(string $model, ?ChatbotProviderBudget $budget = null): self
    {
        $model = trim($model);
        if ($model === '' || $model === $this->model) {
            return $this;
        }
        if (strlen($model) > 200 || preg_match('/[\r\n]/', $model)) {
            throw new RuntimeException('The chatbot fallback model is not configured correctly.', 503);
        }
        $this->fallbackModel = $model;
        $this->fallbackBudget = $budget;

        return $this;
    }

    /**
     * The primary model's provider cooldown, so later requests can skip straight to the fallback.
     *
     * @return array<string, int|string>
     */
    public function primaryCooldown(): array
    {
        return ['retry_at' => $this->retryAt, 'source' => $this->retrySource];
    }

    /**
     * @param list<array<mixed>> $messages  OpenAI-compatible conversation messages.
     * @param array<mixed> $tools  Explicitly allowed function definitions.
     * @return array<string, mixed> The assistant message, including any validated tool calls.
     */
    public function complete(array $messages, array $tools = [], string $toolChoice = 'auto'): array
    {
        try {
            return $this->completeOnce($messages, $tools, $toolChoice);
        } catch (RuntimeException $error) {
            // Groq sometimes rejects an otherwise valid request (for example a malformed tool call); a second try usually works.
            if ($error->getCode() !== 503 || ! str_contains($error->getMessage(), 'could not process')) {
                throw $error;
            }

            return $this->completeOnce($messages, $tools, $toolChoice);
        }
    }

    /**
     * @param array<mixed> $tools
     * @param array<mixed> $messages
     * @return array<string, mixed>
     */
    private function completeOnce(array $messages, array $tools, string $toolChoice): array
    {
        if ($messages === []) {
            throw new RuntimeException('A chatbot message is required.', 400);
        }
        $primaryWait = $this->retryAt > time() ? $this->retryAt - time() : 0;
        $primaryLimit = $primaryWait > 0 ? new GroqRateLimitException($primaryWait, $this->retrySource) : null;
        if ($primaryWait === 0) {
            try {
                return $this->completeWith($this->model, $this->budget, $messages, $tools, $toolChoice);
            } catch (GroqRateLimitException $error) {
                if ($this->fallbackModel === '') {
                    throw $error;
                }
                $primaryWait = $error->retryAfter;
                $primaryLimit = $error;
            } catch (RuntimeException $error) {
                if ($this->fallbackModel === '' || ! $this->lastFailureRetryable) {
                    throw $error;
                }
            }
        } elseif ($this->fallbackModel === '') {
            throw new GroqRateLimitException($primaryWait, $this->retrySource);
        }
        if ($this->fallbackRetryAt > time()) {
            // Both models are cooling down: retry when the sooner one is ready.
            $wait = $this->fallbackRetryAt - time();
            throw new GroqRateLimitException($primaryWait > 0 ? min($primaryWait, $wait) : $wait);
        }
        $this->metrics['fallback_calls']++;
        try {
            return $this->completeWith($this->fallbackModel, $this->fallbackBudget, $messages, $tools, $toolChoice);
        } catch (GroqRateLimitException $error) {
            if ($error->limitSource === 'provider') {
                $this->fallbackRetryAt = time() + $error->retryAfter;
            }
            throw $primaryWait > 0 && $primaryWait < $error->retryAfter ? ($primaryLimit ?? new GroqRateLimitException($primaryWait)) : $error;
        } catch (RuntimeException $error) {
            // A misconfigured or failing fallback must not hide the primary's retry countdown.
            throw $primaryLimit ?? $error;
        }
    }

    /**
     * @param array<mixed> $tools
     * @param array<mixed> $messages
     * @return array<string, mixed>
     */
    private function completeWith(string $model, ?ChatbotProviderBudget $budget, array $messages, array $tools, string $toolChoice): array
    {
        $this->lastFailureRetryable = false;
        $primary = $model === $this->model;
        $payload = [
            'model' => $model,
            'messages' => array_values($messages),
            'temperature' => 0.2,
            'max_completion_tokens' => 1200,
        ];
        if ($tools !== []) {
            if (! in_array($toolChoice, ['auto', 'none', 'required'], true)) {
                throw new RuntimeException('The chatbot tool configuration is invalid.', 500);
            }
            $payload['tools'] = array_values($tools);
            $payload['tool_choice'] = $toolChoice;
            $payload['parallel_tool_calls'] = true;
        }

        $prompt = [
            'bytes' => strlen(json_encode(['messages' => $payload['messages'], 'tools' => $tools], JSON_THROW_ON_ERROR)),
            'messages' => array_map(static fn ($message): string => hash('sha256', json_encode($message, JSON_THROW_ON_ERROR)), $payload['messages']),
            'tools' => hash('sha256', json_encode($tools, JSON_THROW_ON_ERROR)),
        ];
        $inputEstimate = (int) ceil($prompt['bytes'] / 3) + 200;
        $sample = $this->promptSamples[$model] ?? null;
        if ($sample !== null && $prompt['tools'] === $sample['tools'] &&
            array_slice($prompt['messages'], 0, count($sample['messages'])) === $sample['messages']) {
            // Groq has already counted the unchanged prompt and tool schemas.
            // Estimate only appended messages, with room for message framing.
            $inputEstimate = $sample['tokens'] + max(0, $prompt['bytes'] - $sample['bytes']) + 200;
        }
        $reservation = $budget !== null ? $budget->acquireCompletion($inputEstimate, $payload['max_completion_tokens']) : null;
        $lease = $reservation['lease'] ?? null;
        if ($reservation !== null) {
            $payload['max_completion_tokens'] = $reservation['max_completion_tokens'];
        }
        $response = [];
        $actual = null;
        try {
            $this->metrics['api_calls']++;
            $response = $this->transport !== null
                ? ($this->transport)($payload)
                : $this->request($payload);
            $body = is_array($response) ? ($response['body'] ?? null) : null;
            $usage = is_string($body) && strlen($body) <= self::MAX_RESPONSE_BYTES ? (json_decode($body, true)['usage'] ?? []) : [];
            if (is_int($usage['prompt_tokens'] ?? null) && is_int($usage['completion_tokens'] ?? null) && $usage['prompt_tokens'] >= 0 && $usage['completion_tokens'] >= 0) {
                $this->metrics['input_tokens'] += $usage['prompt_tokens'];
                $this->metrics['output_tokens'] += $usage['completion_tokens'];
                $cached = $usage['prompt_tokens_details']['cached_tokens'] ?? 0;
                $cached = is_int($cached) ? max(0, min($usage['prompt_tokens'], $cached)) : 0;
                $this->metrics['cached_tokens'] += $cached;
                $actual = $usage['prompt_tokens'] - $cached + $usage['completion_tokens'];
                if (($response['status'] ?? 0) === 200) {
                    $this->promptSamples[$model] = $prompt + ['tokens' => $usage['prompt_tokens']];
                }
            }
        } catch (Throwable $error) {
            // Provider/library exceptions may contain request data or credentials.
            $this->lastFailureRetryable = true;
            throw new RuntimeException('The AI service could not be reached. Please try again shortly.', 502);
        } finally {
            if ($lease !== null) {
                $budget->release($lease, is_array($response) ? $response : [], $actual);
            }
        }
        // Outages, timeouts, overload, invalid output and a missing/retired model
        // are the provider's problem; another model may answer. Key errors are not.
        $this->lastFailureRetryable = true;
        if (! is_array($response)) {
            throw $this->invalidResponse();
        }
        if (($response['timeout'] ?? false) === true) {
            throw new RuntimeException('The AI service took too long to respond. Please try again.', 504);
        }
        $status = $response['status'] ?? null;
        if (! is_int($status) || $status < 100 || $status > 599) {
            throw new RuntimeException('The AI service could not be reached. Please try again shortly.', 502);
        }
        if ($status === 401 || $status === 403) {
            $this->lastFailureRetryable = false;
        }
        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Groq rejected the configured chatbot API key. Ask an administrator to check GROQ_API_CHATBOT and its permissions.', 503);
        }
        if ($status === 429) {
            $retry = $response['headers']['retry-after'] ?? '';
            $seconds = is_string($retry) && preg_match('/^\d{1,6}$/D', $retry) ? (int) $retry : 60;
            if ($primary) {
                $this->retryAt = time() + max(1, min(86400, $seconds));
                $this->retrySource = 'provider';
            }
            $dailyLimit = preg_match('/requests per day|tokens per day|\bRPD\b|\bTPD\b|daily (?:request|token|limit|quota)/i', (string) $body) === 1;
            throw new GroqRateLimitException($seconds, 'provider', ! $dailyLimit);
        }
        if ($status === 408 || $status === 504) {
            throw new RuntimeException('The AI service took too long to respond. Please try again.', 504);
        }
        if ($status === 400 || $status === 404 || $status === 422) {
            throw new RuntimeException('The AI could not process that question. Please rephrase it, or use the quick buttons.', 503);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('The AI service is temporarily unavailable. Please try again shortly.', 502);
        }
        $body = $response['body'] ?? null;
        if (! is_string($body) || strlen($body) > self::MAX_RESPONSE_BYTES) {
            throw $this->invalidResponse();
        }
        try {
            $decoded = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw $this->invalidResponse();
        }
        $message = is_array($decoded) ? ($decoded['choices'][0]['message'] ?? null) : null;
        if (! is_array($message) || ($message['role'] ?? null) !== 'assistant') {
            throw $this->invalidResponse();
        }
        $content = $message['content'] ?? null;
        if ($content !== null && ! is_string($content)) {
            throw $this->invalidResponse();
        }
        $toolCalls = $message['tool_calls'] ?? [];
        if (! is_array($toolCalls) || count($toolCalls) > 8) {
            throw $this->invalidResponse();
        }
        if (($content === null || trim($content) === '') && $toolCalls === []) {
            throw $this->invalidResponse();
        }
        $allowedTools = [];
        foreach ($tools as $tool) {
            if (is_array($tool) && isset($tool['function']['name']) && is_string($tool['function']['name'])) {
                $allowedTools[] = $tool['function']['name'];
            }
        }
        $seenIds = [];
        foreach ($toolCalls as $index => $call) {
            if (! is_int($index) || ! is_array($call) || ($call['type'] ?? null) !== 'function' ||
                ! isset($call['id']) || ! is_string($call['id']) || $call['id'] === '' || strlen($call['id']) > 200 ||
                isset($seenIds[$call['id']]) || ! isset($call['function']) || ! is_array($call['function'])) {
                throw $this->invalidResponse();
            }
            $seenIds[$call['id']] = true;
            $name = $call['function']['name'] ?? null;
            $arguments = $call['function']['arguments'] ?? null;
            if (! is_string($name) || ! in_array($name, $allowedTools, true) || ! is_string($arguments)) {
                throw $this->invalidResponse();
            }
            try {
                $argumentObject = json_decode($arguments, false, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                throw $this->invalidResponse();
            }
            if (! $argumentObject instanceof stdClass) {
                throw $this->invalidResponse();
            }
        }
        // Only return fields that are meaningful to the next completion request.
        $result = ['role' => 'assistant', 'content' => $content];
        if ($toolCalls !== []) {
            $result['tool_calls'] = array_values($toolCalls);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function request(array $payload): array
    {
        if (! function_exists('curl_init')) {
            return ['status' => 503, 'body' => ''];
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $handle = curl_init(self::ENDPOINT);
        if ($handle === false) {
            return ['status' => 0, 'body' => ''];
        }
        $body = '';
        $headers = [];
        try {
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer '.$this->apiKey,
                ],
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_NOSIGNAL => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_MAXREDIRS => 0,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADER => false,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                    if (preg_match('/^(retry-after|x-ratelimit-(?:remaining|reset)-(?:requests|tokens)):\s*(.{0,80})\s*$/iD', trim($line), $match)) {
                        $headers[strtolower($match[1])] = trim($match[2]);
                    }

                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > self::MAX_RESPONSE_BYTES) {
                        return 0;
                    }
                    $body .= $chunk;

                    return strlen($chunk);
                },
            ]);
            $completed = @curl_exec($handle);
            $timedOut = curl_errno($handle) === CURLE_OPERATION_TIMEDOUT;
            $status = $completed === false ? 0 : (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);

            return ['status' => $status, 'body' => $body, 'timeout' => $timedOut, 'headers' => $headers];
        } finally {
            curl_close($handle);
        }
    }

    /** Laravel AI is used inside the booted app unless GROQ_TRANSPORT=curl; plain PHP scripts use the direct request. */
    private static function viaLaravelAi(): bool
    {
        try {
            return function_exists('app') && app()->bound('config') && config('services.groq.transport', 'laravel-ai') !== 'curl';
        } catch (Throwable) {
            return false;
        }
    }

    private function invalidResponse(): RuntimeException
    {
        return new RuntimeException('The AI service returned an invalid response. Please try again.', 502);
    }

    /** @return array<mixed> */
    public function metrics(): array
    {
        return $this->metrics;
    }
}
