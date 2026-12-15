<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotAssistant;
use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotProviderBudget;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\GroqRateLimitException;
use App\Services\Chatbot\HrDataTools;
use App\Services\Chatbot\KnowledgeRetriever;
use DateTimeImmutable;
use LogicException;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-budget-workflow.php.

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotBudgetWorkflowTest extends TestCase
{
    public function test_chatbot_budget_workflow_checks(): void
    {
        // Reproduce the full production tool catalog without a database, key or network.
        $reflection = new ReflectionClass(HrDataTools::class);
        $tools = $reflection->newInstanceWithoutConstructor();
        foreach (['basePath' => '/AtieraHotelAndRestaurant', 'scope' => 'all'] as $name => $value) {
            $property = $reflection->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($tools, $value);
        }
        $check = static function (bool $condition, string $message): void {
            if (! $condition) {
                throw new LogicException($message);
            }
        };
        $directory = sys_get_temp_dir().'/hr3-budget-workflow-'.bin2hex(random_bytes(6));
        mkdir($directory);
        try {
            $budget = new ChatbotProviderBudget($directory, 'directory');
            $toolCount = count($tools->definitions()) + 1; // Includes local knowledge search.
            $payloads = [];
            $client = new GroqClient('offline-key', 'offline-model', static function (array $payload) use (&$payloads, $check, $toolCount): array {
                $payloads[] = $payload;
                $names = array_column(array_column($payload['tools'] ?? [], 'function'), 'name');
                if (count($payloads) === 1) {
                    $check(count($names) < $toolCount && in_array('get_employee_directory', $names, true) && in_array('search_knowledge', $names, true), 'A people question must send only its relevant tools, not the full catalog.');
                } else {
                    $check($names === [], 'The final answer must not offer further lookups.');
                }
                if (count($payloads) === 1) {
                    $message = ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                        'id' => 'directory', 'type' => 'function', 'function' => [
                            'name' => 'get_employee_directory', 'arguments' => '{"employee_name":"Sample Person"}',
                        ],
                    ]]];
                    // The successful first call's usage from the reported failure.
                    $usage = ['prompt_tokens' => 2387, 'completion_tokens' => 102];
                } else {
                    $last = end($payload['messages']);
                    $check($last['role'] === 'tool' && $last['tool_call_id'] === 'directory', 'The answer must use the requested scoped lookup.');
                    $check($payload['max_completion_tokens'] >= 256 && $payload['max_completion_tokens'] <= 1200, 'The provider request must use the output granted by the remaining local budget.');
                    $message = ['role' => 'assistant', 'content' => 'Sample Person works in the HR department.'];
                    $usage = ['prompt_tokens' => 2550, 'completion_tokens' => 60];
                }

                return ['status' => 200, 'headers' => ['x-ratelimit-remaining-requests' => '999', 'x-ratelimit-remaining-tokens' => '5267'],
                    'body' => json_encode(['usage' => $usage, 'choices' => [['message' => $message]]])];
            }, 0, $budget);
            $assistant = new ChatbotAssistant(
                $client,
                new KnowledgeRetriever(resource_path('chatbot/knowledge')),
                $tools->definitions(),
                static function ($name, $arguments) use ($check): array {
                    $check($name === 'get_employee_directory' && $arguments === ['employee_name' => 'Sample Person'], 'The employee name must reach the existing authorized tool unchanged.');

                    return ['success' => true, 'scope' => 'all', 'total' => 1, 'returned' => 1, 'offset' => 0, 'truncated' => false,
                        'records' => [['employee_name' => 'Sample Person', 'department' => 'HR', 'position' => 'Administrator']]];
                },
                '/AtieraHotelAndRestaurant'
            );
            $answer = $assistant->reply('who is Sample Person', [], ChatbotFixtures::identity(['role' => 'Admin']));
            $check($answer['provider'] === 'groq' && count($payloads) === 2, 'A first question requiring a lookup must complete both calls.');
            $check($answer['reply'] === 'Sample Person works in the HR department.', 'The grounded answer must reach the caller.');
            $check($client->metrics() === ['api_calls' => 2, 'input_tokens' => 4937, 'output_tokens' => 162, 'fallback_calls' => 0, 'cached_tokens' => 0], 'Both calls must reconcile their actual usage.');
            $state = json_decode(file_get_contents(glob($directory.'/budget-*.json')[0]), true);
            $check(array_sum(array_column($state['requests'], 'tokens')) === 5099 && $state['active'] === [], 'Unused output reservations must be released without bypassing the 6000-token cap.');

            // Reproduce a free-form AI schedule lookup exceeding the old local cap.
            $scheduleCalls = 0;
            $scheduleClient = new GroqClient('offline-key', 'offline-model', static function ($payload) use (&$scheduleCalls, $check): array {
                if (++$scheduleCalls === 1) {
                    $check(end($payload['messages'])['content'] === 'is nov17 18 19have work', 'The original question must reach AI unchanged.');
                    $message = ['role' => 'assistant', 'content' => null, 'tool_calls' => [[
                        'id' => 'schedule', 'type' => 'function', 'function' => ['name' => 'get_schedules',
                            'arguments' => '{"self_only":true,"start_date":"2026-11-17","end_date":"2026-11-19"}'],
                    ]]];
                    $usage = ['prompt_tokens' => 2817, 'completion_tokens' => 88];
                } else {
                    $check(end($payload['messages'])['role'] === 'tool', 'AI must receive live schedule data before answering.');
                    $message = ['role' => 'assistant', 'content' => 'You have work on November 17, 18 and 19, 2026.'];
                    $usage = ['prompt_tokens' => 3500, 'completion_tokens' => 100];
                }

                return ['status' => 200, 'body' => json_encode(['usage' => $usage, 'choices' => [['message' => $message]]])];
            }, 0, new ChatbotProviderBudget($directory, 'schedule', ['tpm' => 0]));
            $scheduleAssistant = new ChatbotAssistant(
                $scheduleClient,
                new KnowledgeRetriever(resource_path('chatbot/knowledge')),
                $tools->definitions(),
                static function ($name, $arguments) use ($check): array {
                    $check($name === 'get_schedules' && $arguments === ['self_only' => true, 'start_date' => '2026-11-17', 'end_date' => '2026-11-19'], 'The schedule lookup must preserve dates and personal scope.');

                    return ['success' => true, 'total' => 3, 'records' => array_map(static fn ($day) => [
                        'date' => '2026-11-'.$day, 'shift_name' => 'Morning', 'start_time' => '08:00', 'end_time' => '17:00',
                    ], [17, 18, 19])];
                },
                '/AtieraHotelAndRestaurant',
                new ChatbotClock(static fn () => new DateTimeImmutable('2026-11-13T09:00:00Z'))
            );
            $scheduleAnswer = $scheduleAssistant->reply('is nov17 18 19have work', [], ChatbotFixtures::identity(['role' => 'Employee']));
            $check($scheduleCalls === 2 && $scheduleAnswer['provider'] === 'groq', 'The reported schedule question must complete through AI beyond the old cap.');
            $metrics = $scheduleClient->metrics();
            $check($metrics['input_tokens'] + $metrics['output_tokens'] > 6000, 'The regression must exceed the old local allowance.');

            // Calibration is valid only while messages are appended to the same prompt.
            foreach (['system', 'tools', 'history'] as $change) {
                $coordinator = new ChatbotProviderBudget($directory, 'changed-'.$change, ['tpm' => 3000]);
                $calls = 0;
                $transport = static function () use (&$calls): array {
                    $calls++;

                    return ['status' => 200, 'body' => json_encode(['usage' => ['prompt_tokens' => 10, 'completion_tokens' => 10],
                        'choices' => [['message' => ['role' => 'assistant', 'content' => 'Example']]]])];
                };
                $probe = new GroqClient('offline-key', 'offline-model', $transport, 0, $coordinator);
                $catalog = [['type' => 'function', 'function' => ['name' => 'example', 'parameters' => ['type' => 'object']]]];
                $messages = [['role' => 'system', 'content' => str_repeat('a', 6000)], ['role' => 'user', 'content' => 'Example']];
                $probe->complete($messages, $catalog);
                $otherWorker = $coordinator->acquire(1000);
                // Same-sized changes cannot borrow the previous prompt's token count.
                if ($change === 'system') {
                    $messages[0]['content'] = str_repeat('b', 6000);
                } elseif ($change === 'tools') {
                    $catalog[0]['function']['name'] = 'another';
                } else {
                    $messages = array_reverse($messages);
                }
                try {
                    $probe->complete($messages, $catalog);
                    throw new LogicException('A changed prompt reused an incompatible token sample.');
                } catch (RuntimeException $error) {
                    $check($error instanceof GroqRateLimitException && $error->limitSource === 'budget' && $calls === 1, 'Changed prompt/schema estimates must be checked before another provider call.');
                }
                $coordinator->release($otherWorker);
            }
            echo "Chatbot first-question token-budget checks passed.\n";
        } finally {
            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            }
            rmdir($directory);
        }

        $this->addToAssertionCount(1);
    }
}
