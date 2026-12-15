<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\LaravelAi\LaravelAiGroqTransport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** GroqClient's Laravel AI transport, against a faked Groq API (no key, no network). */
final class ChatbotLaravelAiTransportTest extends TestCase
{
    private const KEY = 'offline-placeholder-key';

    private function tool(): array
    {
        return ['type' => 'function', 'function' => [
            'name' => 'get_attendance',
            'description' => 'Attendance records.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'start_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                    'self_only' => ['type' => 'boolean'],
                ],
                'required' => ['start_date'],
                'additionalProperties' => false,
            ],
        ]];
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'model' => 'openai/gpt-oss-120b',
            'temperature' => 0.2,
            'max_completion_tokens' => 900,
            'messages' => [
                ['role' => 'system', 'content' => 'You are ATIERAbot.'],
                ['role' => 'user', 'content' => 'Who is absent today?'],
                ['role' => 'assistant', 'content' => null, 'tool_calls' => [
                    ['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'get_attendance', 'arguments' => '{"start_date":"2026-12-13"}']],
                ]],
                ['role' => 'tool', 'tool_call_id' => 'call_1', 'content' => '{"success":true,"rows":[]}'],
            ],
            'tools' => [$this->tool()],
            'tool_choice' => 'auto',
            'parallel_tool_calls' => false,
        ];
    }

    private static function completion(array $message): array
    {
        return [
            'id' => 'x', 'object' => 'chat.completion', 'model' => 'openai/gpt-oss-120b',
            'choices' => [['index' => 0, 'finish_reason' => isset($message['tool_calls']) ? 'tool_calls' : 'stop', 'message' => ['role' => 'assistant'] + $message]],
            'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 7],
        ];
    }

    public function test_request_keeps_messages_tools_and_settings(): void
    {
        $sent = null;
        Http::fake(function ($request) use (&$sent) {
            $sent = json_decode($request->body(), true);

            return Http::response(self::completion(['content' => 'Nobody is absent.']), 200, ['x-ratelimit-remaining-tokens' => '7000']);
        });

        $out = (new LaravelAiGroqTransport(self::KEY))($this->payload());

        $this->assertSame('openai/gpt-oss-120b', $sent['model']);
        $this->assertEquals(0.2, $sent['temperature']);
        $this->assertSame(900, $sent['max_completion_tokens']);
        $this->assertSame('auto', $sent['tool_choice']);
        $this->assertFalse($sent['parallel_tool_calls']);
        $this->assertSame(
            ['system', 'user', 'assistant', 'tool'],
            array_column($sent['messages'], 'role'),
        );
        $this->assertSame('call_1', $sent['messages'][3]['tool_call_id']);
        $this->assertSame('get_attendance', $sent['messages'][2]['tool_calls'][0]['function']['name']);

        // Same schema as the original definition (key order aside).
        $original = $this->tool()['function']['parameters'];
        $schema = $sent['tools'][0]['function']['parameters'];
        $this->assertSame('get_attendance', $sent['tools'][0]['function']['name']);
        $this->assertSame('Attendance records.', $sent['tools'][0]['function']['description']);
        $this->assertSame($original['required'], $schema['required']);
        $this->assertFalse($schema['additionalProperties']);
        foreach ($original['properties'] as $name => $property) {
            $sentProperty = $schema['properties'][$name];
            ksort($property);
            ksort($sentProperty);
            $this->assertSame($property, $sentProperty, "Property $name changed.");
        }

        $this->assertSame(200, $out['status']);
        $this->assertSame(['x-ratelimit-remaining-tokens' => '7000'], $out['headers']);
        $body = json_decode($out['body'], true);
        $this->assertSame('Nobody is absent.', $body['choices'][0]['message']['content']);
        $this->assertSame(['prompt_tokens' => 120, 'completion_tokens' => 7, 'prompt_tokens_details' => ['cached_tokens' => 0]], $body['usage']);
    }

    public function test_tool_calls_come_back_in_openai_shape(): void
    {
        Http::fake(fn () => Http::response(self::completion(['content' => null, 'tool_calls' => [
            ['id' => 'call_2', 'type' => 'function', 'function' => ['name' => 'get_attendance', 'arguments' => '{"start_date":"2026-12-07","self_only":true}']],
        ]])));

        $out = (new LaravelAiGroqTransport(self::KEY))($this->payload());
        $message = json_decode($out['body'], true)['choices'][0]['message'];

        $this->assertNull($message['content']);
        $this->assertSame('call_2', $message['tool_calls'][0]['id']);
        $this->assertSame('function', $message['tool_calls'][0]['type']);
        $this->assertSame('get_attendance', $message['tool_calls'][0]['function']['name']);
        $this->assertSame(['start_date' => '2026-12-07', 'self_only' => true], json_decode($message['tool_calls'][0]['function']['arguments'], true));
    }

    public function test_rate_limit_keeps_status_and_retry_headers(): void
    {
        Http::fake(fn () => Http::response(['error' => ['message' => 'private-provider-detail']], 429, ['retry-after' => '12', 'x-ratelimit-remaining-tokens' => '0']));

        $out = (new LaravelAiGroqTransport(self::KEY))($this->payload());

        $this->assertSame(429, $out['status']);
        $this->assertSame('12', $out['headers']['retry-after']);
        $this->assertSame('0', $out['headers']['x-ratelimit-remaining-tokens']);
    }

    public function test_connection_failure_is_status_zero(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $out = (new LaravelAiGroqTransport(self::KEY))($this->payload(['tools' => []]));

        $this->assertSame(0, $out['status']);
        $this->assertTrue($out['timeout']);
    }

    public function test_groq_client_uses_laravel_ai_unless_curl_is_chosen(): void
    {
        Http::fake(fn () => Http::response(self::completion(['content' => 'Hello HR team!'])));

        $reply = (new GroqClient(self::KEY, 'openai/gpt-oss-120b'))->complete([['role' => 'user', 'content' => 'Say hello.']]);
        $this->assertSame('Hello HR team!', $reply['content']);
        Http::assertSentCount(1);

        config(['services.groq.transport' => 'curl']);
        $transport = (new \ReflectionProperty(GroqClient::class, 'transport'))->getValue(new GroqClient(self::KEY, 'openai/gpt-oss-120b'));
        $this->assertNull($transport);
    }
}
