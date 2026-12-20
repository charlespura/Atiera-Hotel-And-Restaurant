<?php

namespace Tests\Feature\Chatbot;

use App\Shared\Chatbot\ChatbotAccess;
use App\Shared\Chatbot\ChatbotAssistant;
use App\Shared\Chatbot\ChatbotClock;
use App\Shared\Chatbot\ChatbotConversation;
use App\Shared\Chatbot\ChatbotModuleTopics;
use App\Shared\Chatbot\ChatbotNavigation;
use App\Shared\Chatbot\ChatbotQuickReplies;
use App\Shared\Chatbot\GroqClient;
use App\Shared\Chatbot\GroqRateLimitException;
use App\Shared\Chatbot\HrDataTools;
use App\Shared\Chatbot\HrModuleDataTools;
use App\Shared\Chatbot\KnowledgeRetriever;
use DateTimeImmutable;
use Tests\TestCase;

final class ChatbotSystemConversationTest extends TestCase
{
    private function definition(array $identity): array
    {
        return (new HrModuleDataTools(null, $identity, ChatbotAccess::fromIdentity($identity)))->definition();
    }

    public function test_direct_queries_cover_all_modules_without_any_provider_calls(): void
    {
        $identity = ChatbotFixtures::identity(['role' => 'Admin', 'employee_id' => 'E1']);
        $examples = [
            'Show job openings' => 'job_openings', 'Show courses' => 'courses',
            'Show overtime requests' => 'overtime_requests', 'Show payroll periods' => 'payroll_periods',
            'Show facilities' => 'facilities', 'Show low stock' => 'stock_levels',
            'Show budgets' => 'budgets', 'Show hotel rooms' => 'hotel_rooms',
            'Show restaurant sales today' => 'restaurant_sales', 'Show vehicles' => 'vehicles',
        ];
        foreach ($examples as $question => $dataset) {
            $calls = 0;
            $assistant = new ChatbotAssistant(new GroqClient('offline', 'offline', function () {
                $this->fail('Direct queries must work without the provider.');
            }), new KnowledgeRetriever(resource_path('chatbot/knowledge')), [$this->definition($identity)],
                function ($tool, $arguments) use ($dataset, &$calls): array {
                    $calls++;
                    $this->assertSame('get_module_records', $tool);
                    $this->assertSame($dataset, $arguments['dataset']);
                    if ($dataset === 'stock_levels') {
                        $this->assertSame('Low', $arguments['status']);
                    }

                    return ['success' => true, 'scope' => 'all', 'total' => 12, 'records' => [['name' => 'Example', 'status' => 'Open']], 'note' => 'Verified module note.'];
                });
            $answer = $assistant->reply($question, [], $identity);
            $this->assertSame('system', $answer['provider']);
            $this->assertSame(1, $calls);
            $this->assertStringContainsString('12 matching records', $answer['reply']);
            $this->assertStringContainsString('Showing 1 of 12', $answer['reply']);
            $this->assertStringContainsString('Verified module note', $answer['reply']);
        }
    }

    public function test_date_followups_keep_filters_but_reload_records(): void
    {
        $identity = ['role' => 'Front Desk', 'permissions' => ['reservation.manage' => 'all']];
        $clock = (new ChatbotClock(fn () => new DateTimeImmutable('2026-12-15T09:00:00+08:00')))->context();
        $history = [['role' => 'user', 'content' => 'Hotel reservations today', 'lookup_context' => ChatbotConversation::lookup('get_module_records', [
            'dataset' => 'reservations', 'start_date' => '2026-12-15', 'end_date' => '2026-12-15', 'status' => 'Confirmed',
        ])]];
        $plan = ChatbotModuleTopics::followup('Paano naman bukas?', $history, $clock['date']);
        $this->assertSame('2026-12-16', $plan['arguments']['start_date']);
        $this->assertSame('Confirmed', $plan['arguments']['status']);
        $calls = 0;
        $quick = new ChatbotQuickReplies(function ($tool, $arguments) use (&$calls): array {
            $calls++;
            $this->assertSame('2026-12-16', $arguments['end_date']);

            return ['success' => true, 'scope' => 'all', 'total' => 0, 'records' => [], 'date_range' => ['start_date' => $arguments['start_date'], 'end_date' => $arguments['end_date']]];
        }, [$this->definition($identity)], new ChatbotNavigation, ChatbotAccess::fromIdentity($identity));
        $answer = $quick->reply('Paano naman bukas?', 'self', $clock, $plan);
        $this->assertSame(1, $calls);
        $this->assertStringContainsString('2026-12-16', $answer['reply']);
        $this->assertNull(ChatbotModuleTopics::followup('Cancel that reservation', $history, $clock['date']));
        $this->assertNull(ChatbotModuleTopics::match('hotel rooms tomorrow', $clock['date']), 'Current room records must not pretend to be future availability.');
        $this->assertNull(ChatbotModuleTopics::match('restaurant sales 2026-02-31', $clock['date']));
        $this->assertNull(ChatbotModuleTopics::match('show budgets and supplier bills', $clock['date']));
        $this->assertNull(ChatbotModuleTopics::match('our hotel reservations', $clock['date']));
        $this->assertNull(ChatbotModuleTopics::match('my hotel rooms', $clock['date']));
        $this->assertSame('course_enrollments', ChatbotModuleTopics::match('my courses', $clock['date'])['arguments']['dataset']);
    }

    public function test_staff_roles_have_only_their_datasets_and_shortcuts(): void
    {
        $identity = ['role' => 'Restaurant Staff', 'permissions' => ['pos.use' => 'own']];
        $definition = $this->definition($identity);
        $datasets = $definition['function']['parameters']['properties']['dataset']['enum'];
        $this->assertContains('open_orders', $datasets);
        $this->assertNotContains('budgets', $datasets);
        $this->assertNotContains('hotel_rooms', $datasets);
        $names = array_column(ChatbotModuleTopics::shortcuts(ChatbotAccess::fromIdentity($identity)), 'label');
        $this->assertContains('Open orders', $names);
        $this->assertNotContains('Budgets', $names);
        $tools = new HrModuleDataTools(null, $identity, ChatbotAccess::fromIdentity($identity));
        $this->expectException(\InvalidArgumentException::class);
        $tools->execute(['dataset' => 'budgets']); // Fails before attempting a database query.
    }

    public function test_prompt_prefix_is_stable_and_followup_tools_use_the_previous_topic(): void
    {
        $identity = ChatbotFixtures::identity(['role' => 'Admin']);
        $definition = $this->definition($identity);
        $payloads = [];
        $assistant = new ChatbotAssistant(new GroqClient('offline', 'offline', function ($payload) use (&$payloads): array {
            $payloads[] = $payload;
            $names = $payload['tools'][0]['function']['parameters']['properties']['dataset']['enum'] ?? [];
            $this->assertContains('restaurant_sales', $names);
            $this->assertNotContains('budgets', $names);
            $this->assertCount(2, $payload['tools']); // module records and knowledge only (no HR catalog).
            $this->assertStringNotContainsString('Verified request context', $payload['messages'][0]['content']);

            return ['status' => 200, 'body' => json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Which outlet would you like to check?']]]])];
        }), new KnowledgeRetriever(resource_path('chatbot/knowledge')), [$definition], fn () => []);
        $history = [['role' => 'user', 'content' => 'Restaurant sales this week', 'lookup_context' => ChatbotConversation::lookup('get_module_records', ['dataset' => 'restaurant_sales'])]];
        $assistant->reply('What about tomorrow?', $history, $identity);
        $assistant->reply('What about yesterday?', $history, ['role' => 'Other user', 'permissions' => $identity['permissions']]);
        $this->assertSame($payloads[0]['messages'][0]['content'], $payloads[1]['messages'][0]['content']);
        $this->assertLessThan(3600, strlen($payloads[0]['messages'][0]['content']));
        $this->assertStringContainsString('restaurant_sales', implode(' ', array_column($payloads[0]['messages'], 'content')));
    }

    /** @return array{names: list<string>, choice: mixed, datasets: list<string>} */
    private function offeredTools(string $question, array $history = []): array
    {
        $identity = ChatbotFixtures::identity(['role' => 'Admin', 'user_id' => 'U1', 'employee_id' => 'E1']);
        $sent = null;
        $assistant = new ChatbotAssistant(new GroqClient('offline', 'offline', function ($payload) use (&$sent): array {
            $sent ??= $payload;
            $message = isset($payload['tools'])
                ? ['role' => 'assistant', 'content' => null, 'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => $payload['tools'][0]['function']['name'], 'arguments' => '{}']]]]
                : ['role' => 'assistant', 'content' => 'Done.'];

            return ['status' => 200, 'body' => json_encode(['choices' => [['message' => $message]]])];
        }), new KnowledgeRetriever(resource_path('chatbot/knowledge')), (new HrDataTools(null, null, $identity, ''))->definitions(), fn () => ['success' => true]);
        $assistant->reply($question, $history, $identity);
        $functions = array_column($sent['tools'], 'function');
        $datasets = [];
        foreach ($functions as $function) {
            if ($function['name'] === 'get_module_records') {
                $datasets = $function['parameters']['properties']['dataset']['enum'];
            }
        }

        return ['names' => array_column($functions, 'name'), 'choice' => $sent['tool_choice'] ?? null, 'datasets' => $datasets];
    }

    public function test_staff_check_in_questions_offer_attendance_and_guest_ones_offer_hotel_records(): void
    {
        foreach (['who checked in today', 'anyone check in today?', 'sino nag-check-in ngayon', 'who timed in today', 'sino nag time in', 'which hotel staff checked in today'] as $question) {
            $this->assertContains('get_attendance', $this->offeredTools($question)['names'], $question);
        }
        foreach (['which guests checked in today', 'room check-in today'] as $question) {
            $offered = $this->offeredTools($question);
            $this->assertNotContains('get_attendance', $offered['names'], $question);
            $this->assertContains('reservations', $offered['datasets'], $question);
        }
        $this->assertNotContains('get_attendance', $this->offeredTools('what time in the morning is breakfast')['names']);
    }

    public function test_repeated_confirmations_keep_the_last_real_question(): void
    {
        $history = [['role' => 'user', 'content' => 'who checked in today'], ['role' => 'assistant', 'content' => 'Could you confirm?']];
        foreach (['yes', 'sige po', 'ok', 'Opo!'] as $confirmation) {
            $this->assertStringContainsString('who checked in today', ChatbotConversation::routingQuestion($confirmation, $history));
            $offered = $this->offeredTools($confirmation, $history);
            $this->assertContains('get_attendance', $offered['names'], $confirmation);
            $this->assertSame('required', $offered['choice'], $confirmation);
            array_push($history, ['role' => 'user', 'content' => $confirmation], ['role' => 'assistant', 'content' => 'Could you confirm?']);
        }
        $this->assertSame('okra stock', ChatbotConversation::routingQuestion('okra stock', $history));
    }

    public function test_mixed_topics_keep_relevant_datasets_without_the_entire_catalog(): void
    {
        $identity = ChatbotFixtures::identity(['role' => 'Admin']);
        $tools = ChatbotModuleTopics::narrowDefinitions([$this->definition($identity)], 'Compare hotel rooms and stock levels');
        $datasets = $tools[0]['function']['parameters']['properties']['dataset']['enum'];
        $this->assertContains('hotel_rooms', $datasets);
        $this->assertContains('stock_levels', $datasets);
        $this->assertNotContains('payslips', $datasets);
        $this->assertNotContains('budgets', $datasets);
    }

    public function test_provider_daily_limits_are_not_automatically_retried(): void
    {
        $client = new GroqClient('offline', 'offline', fn () => ['status' => 429, 'headers' => ['retry-after' => '10'], 'body' => '{"error":{"message":"requests per day (RPD) limit exceeded"}}']);
        try {
            $client->complete([['role' => 'user', 'content' => 'Hello']]);
            $this->fail('A daily limit must fail explicitly.');
        } catch (GroqRateLimitException $error) {
            $this->assertFalse($error->retryable);
            $this->assertSame(10, $error->retryAfter);
        }
        $this->assertFalse((new GroqRateLimitException(3600))->retryable);
        $this->assertTrue((new GroqRateLimitException(10))->retryable);
    }

    public function test_cached_usage_is_reported_without_losing_total_input_usage(): void
    {
        $client = new GroqClient('offline', 'offline', fn () => ['status' => 200, 'body' => json_encode([
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Hello']]],
            'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 10, 'prompt_tokens_details' => ['cached_tokens' => 800]],
        ])]);
        $client->complete([['role' => 'user', 'content' => 'Hello']]);
        $this->assertSame(800, $client->metrics()['cached_tokens']);
        $this->assertSame(1000, $client->metrics()['input_tokens']);
    }
}
