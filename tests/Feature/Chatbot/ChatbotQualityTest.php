<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotAssistant;
use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotIntents;
use App\Services\Chatbot\ChatbotNavigation;
use App\Services\Chatbot\ChatbotProviderBudget;
use App\Services\Chatbot\ChatbotQuickReplies;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\HrDataTools;
use App\Services\Chatbot\KnowledgeRetriever;
use DateTimeImmutable;
use LogicException;
use ReflectionClass;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-quality.php.

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotQualityTest extends TestCase
{
    public function test_chatbot_quality_checks(): void
    {
        $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/chatbot-questions.json')), true, 64, JSON_THROW_ON_ERROR);
        $checks = 0;
        $check = static function (bool $pass, string $message) use (&$checks): void {
            $checks++;
            if (! $pass) {
                throw new LogicException($message);
            }
        };
        $tools = ['get_schedules', 'get_attendance', 'get_leave_balances', 'get_leave_requests', 'get_claims', 'get_timesheets', 'get_user_statistics', 'get_navigation_link', 'get_employees_without_shifts'];
        $definitions = array_map(static fn ($name) => ['function' => ['name' => $name]], $tools);
        $clock = (new ChatbotClock(static fn () => new DateTimeImmutable('2026-12-31T16:15:00Z')))->context();
        $record = ['employee_name' => 'Fixture Employee', 'shift_name' => 'Morning', 'start_time' => '08:00:00', 'end_time' => '16:00:00', 'status' => 'Pending', 'remaining_days' => '4.5', 'total_days' => '10', 'used_days' => '5.5', 'leave_name' => 'Vacation', 'reference_id' => 'CLAIM-001', 'claim_type' => 'Travel', 'period_start' => '2026-12-16', 'period_end' => '2026-12-31', 'total_hours' => '80', 'salary_amount' => 'PRIVATE_AMOUNT', 'total_amount' => 'PRIVATE_AMOUNT'];
        foreach ($fixture['cases'] as $case) {
            $plan = ChatbotIntents::match($case['question'], $case['scope'], $fixture['manila_date']);
            $check(($plan['kind'] ?? null) === $case['kind'], 'Wrong intent for reference question: '.$case['question']);
            if ($case['kind'] === null) {
                continue;
            }
            foreach (['tool', 'arguments', 'language'] as $key) {
                if (array_key_exists($key, $case)) {
                    $check($plan[$key] === $case[$key], 'Wrong '.$key.' for: '.$case['question']);
                }
            }
            $called = 0;
            $quick = new ChatbotQuickReplies(static function ($tool, $arguments) use ($case, $record, &$called): array {
                $called++;
                if ($tool !== $case['tool'] || $arguments !== $case['arguments']) {
                    throw new LogicException('Reference tool or scope changed.');
                }

                return ['success' => true, 'total' => 1, 'records' => [$record], 'statistics' => ['verified_linked_accounts' => 4, 'employee_linked_accounts' => 5]];
            }, $definitions, new ChatbotNavigation('/AtieraHotelAndRestaurant'));
            $answer = $quick->reply($case['question'], $case['scope'], $clock);
            $check($answer['provider'] === 'system' && $answer['data_available'], 'Supported references must answer without AI.');
            $check($called === ($case['kind'] === 'clarification' ? 0 : 1), 'Clarification must not query a broader dataset.');
            $check(! str_contains(json_encode($answer), 'PRIVATE_AMOUNT'), 'Card fields must exclude claim amounts and salary.');
            if ($case['kind'] === 'schedule') {
                $check(str_contains($answer['reply'], '8:00 AM – 4:00 PM'), 'Schedules need readable AM/PM times.');
            }
            if (isset($case['arguments']['self_only'])) {
                $check(! str_contains(json_encode($answer), 'Fixture Employee'), 'Personal cards should not unnecessarily repeat employee names.');
            }
        }
        foreach (['self', 'department', 'all'] as $scope) {
            foreach (ChatbotIntents::shortcuts($scope) as $shortcut) {
                $plan = ChatbotIntents::match($shortcut['question'], $scope, $fixture['manila_date']);
                $check($plan !== null && $plan['kind'] !== 'clarification', 'Every visible shortcut must be usable for its scope.');
            }
        }

        // Use real tool schemas to check that a normal AI question fits the default budget.
        $reflection = new ReflectionClass(HrDataTools::class);
        $hrTools = $reflection->newInstanceWithoutConstructor();
        foreach (['scope' => 'all', 'basePath' => '/AtieraHotelAndRestaurant'] as $name => $value) {
            $property = $reflection->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($hrTools, $value);
        }
        $directory = sys_get_temp_dir().'/hr3-quality-budget-'.bin2hex(random_bytes(6));
        mkdir($directory);
        try {
            $client = new GroqClient('offline-key', 'offline-model', static function ($payload): array {
                $body = ['usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 50], 'choices' => [['message' => ['role' => 'assistant', 'content' => 'Use the existing timesheet report.']]]];

                return ['status' => 200, 'body' => json_encode($body)];
            }, 0, new ChatbotProviderBudget($directory, 'fixture'));
            $assistant = new ChatbotAssistant($client, new KnowledgeRetriever(resource_path('chatbot/knowledge')), $hrTools->definitions(), static fn () => [], '/AtieraHotelAndRestaurant');
            $answer = $assistant->reply('How do I review my timesheet?', [], ChatbotFixtures::identity(['role' => 'Admin']));
            $check($answer['provider'] === 'groq' && $client->metrics()['api_calls'] === 1, 'A normal question with real schemas must fit the configured budget.');
        } finally {
            foreach (glob($directory.'/*') as $file) {
                unlink($file);
            } rmdir($directory);
        }
        echo $checks." chatbot reference quality checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
