<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotAssistant;
use App\Services\Chatbot\ChatbotClock;
use App\Services\Chatbot\ChatbotIntents;
use App\Services\Chatbot\ChatbotNavigation;
use App\Services\Chatbot\ChatbotQuickReplies;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\KnowledgeRetriever;
use DateTimeImmutable;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-quick-replies.php.

function quick_check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new LogicException($message);
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotQuickRepliesTest extends TestCase
{
    public function test_leave_filing_guide_uses_system_navigation_without_ai_or_writes(): void
    {
        $clock = new ChatbotClock(static fn () => new DateTimeImmutable('2026-12-15T10:00:00Z'));
        $definitions = [['function' => ['name' => 'get_navigation_link']]];
        $lookups = 0;
        $assistant = new ChatbotAssistant(new GroqClient('offline-key', 'offline-model', function () {
            $this->fail('Leave filing instructions must not call AI, even during cooldown.');
        }, time() + 600), new KnowledgeRetriever(resource_path('chatbot/knowledge')), $definitions,
            function ($tool, $arguments) use (&$lookups): array {
                $lookups++;
                $this->assertSame('get_navigation_link', $tool);
                $this->assertSame(['page' => 'assign_leave'], $arguments);

                return ['success' => true];
            }, '/AtieraHotelAndRestaurant', $clock);
        foreach (['paano mag file ng leave', 'paano mag-file ng leave?', 'paano mag request ng leave', 'Paano po ako mag-file ng leave?', 'How do I apply for leave?', 'How can I submit a leave request?'] as $question) {
            foreach (['Employee', 'Admin'] as $role) {
                $answer = $assistant->reply($question, [], ChatbotFixtures::identity(['role' => $role]));
                $this->assertSame('system', $answer['provider']);
                $this->assertStringContainsString('File leave', $answer['reply']);
                $this->assertStringContainsString('Half day', $answer['reply']);
                $this->assertSame('/AtieraHotelAndRestaurant/hr3/leave/assign-leave.php', $answer['links'][0]['url']);
                $this->assertSame('2026-12-15T18:00:00+08:00', $answer['checked_at']);
            }
        }
        $this->assertSame(12, $lookups);
        $denied = $assistant->reply('paano mag file ng leave', [], ['role' => 'Employee', 'permissions' => []]);
        $this->assertFalse($denied['data_available']);
        $this->assertSame([], $denied['links']);
        $this->assertSame(12, $lookups);
        $this->assertNull(ChatbotIntents::match('paano mag file ng leave bukas', 'self', '2026-12-15'));
    }

    public function test_chatbot_quick_replies_checks(): void
    {
        $names = ['get_schedules', 'get_attendance', 'get_leave_balances', 'get_user_statistics', 'get_navigation_link'];
        $definitions = array_map(static fn ($name) => ['function' => ['name' => $name]], $names);
        $clock = new ChatbotClock(static fn () => new DateTimeImmutable('2026-12-31T16:15:00Z'));
        $calls = [];
        $record = ['shift_name' => 'Morning', 'start_time' => '08:00:00', 'end_time' => '16:00:00', 'status' => 'scheduled'];
        $result = ['success' => true, 'total' => 1, 'records' => [$record]];
        $client = new GroqClient('offline-key', 'offline-model', static function () {
            throw new LogicException('Common requests must never contact Groq.');
        }, time() + 600);
        foreach (['', '/AtieraHotelAndRestaurant', '/nested/hr3'] as $base) {
            $assistant = new ChatbotAssistant(
                $client,
                new KnowledgeRetriever(__DIR__.'/missing-knowledge'),
                $definitions,
                static function ($name, $arguments) use (&$calls, &$result): array {
                    $calls[] = [$name, $arguments];

                    return $result;
                },
                $base,
                $clock
            );
            foreach (['Admin', 'Manager', 'Employee'] as $role) {
                $answer = $assistant->reply('my shift today', [], ChatbotFixtures::identity(['role' => $role, 'department_id' => 'department-fixture']));
                quick_check($answer['provider'] === 'system' && str_contains($answer['reply'], 'Morning'), 'Every role can get a verified shift during AI cooldown.');
                quick_check(end($calls) === ['get_schedules', ['self_only' => true, 'start_date' => '2027-01-01', 'end_date' => '2027-01-01']], 'My shift must use Manila day and self_only even for administrators.');
                quick_check($answer['checked_at'] === '2027-01-01T00:15:00+08:00', 'Live answers include their retrieval timestamp.');
                quick_check(str_starts_with($answer['links'][0]['url'], $base.'/hr3/shift/'), 'Quick links must keep the actual installation path.');
            }
            $assistant->reply('my shift yesterday', [], ChatbotFixtures::identity(['role' => 'Admin']));
            quick_check(end($calls)[1]['start_date'] === '2026-12-31', 'Yesterday must cross the year boundary correctly.');
            $assistant->reply('my shift tomorrow', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(end($calls)[1]['end_date'] === '2027-01-02', 'Tomorrow must be calculated from Manila time.');
            $result['records'][0]['shift_name'] = 'Evening';
            $answer = $assistant->reply('my shift today', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(str_contains($answer['reply'], 'Evening') && ! str_contains($answer['reply'], 'Morning'), 'Repeated questions must read changed live results rather than cached answers.');
            $result = ['success' => false, 'error' => 'PRIVATE_DATABASE_DETAIL'];
            $answer = $assistant->reply('my shift today', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(str_contains($answer['reply'], 'unavailable') && ! str_contains($answer['reply'], 'No schedule') && ! str_contains($answer['reply'], 'PRIVATE'), 'A failed lookup must not be reported as no shifts or leak errors.');
            $result = ['success' => true, 'total' => 0, 'records' => []];
            $answer = $assistant->reply('my shift today', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(str_contains($answer['reply'], 'does not confirm an approved day off'), 'Missing schedules must not imply an approved off day.');
            $result = ['success' => true, 'total' => 12, 'records' => [['leave_name' => 'Vacation', 'remaining_days' => '4.5', 'used_days' => '5.5', 'total_days' => '10']]];
            $answer = $assistant->reply('My leave balance', [], ChatbotFixtures::identity(['role' => 'Admin']));
            quick_check(end($calls) === ['get_leave_balances', ['self_only' => true]], 'Personal leave balances must remain scoped to self.');
            quick_check(str_contains($answer['reply'], '4.5 days remaining') && str_contains($answer['reply'], 'Showing 1 of 12'), 'Balances preserve decimals and disclose partial results.');
            foreach (['Admin', 'Manager', 'Employee'] as $role) {
                foreach (['how many leave balance i have', 'How many leave balance I have?', 'how much leave do I have left?', 'how many leave days do I have remaining?', 'what is my remaining leave balance?'] as $question) {
                    $before = count($calls);
                    $answer = $assistant->reply($question, [], ChatbotFixtures::identity(['role' => $role, 'department_id' => 'department-fixture']));
                    quick_check(count($calls) === $before + 1 && end($calls) === ['get_leave_balances', ['self_only' => true]], 'Natural personal balance questions must read fresh self-scoped records during cooldown.');
                    quick_check($answer['provider'] === 'system' && str_contains($answer['reply'], '4.5 days remaining'), 'The reported first-chat question must return live balances without AI.');
                }
            }
            $result = ['success' => true, 'total' => 1, 'records' => [['clock_in' => '2027-01-01 08:00:00', 'clock_out' => null, 'hours_worked' => null]]];
            $answer = $assistant->reply('My attendance today', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(end($calls)[0] === 'get_attendance' && str_contains($answer['reply'], 'Out: Not recorded'), 'Attendance must distinguish missing clock-out from a recorded value.');
            $result = ['success' => true, 'statistics' => ['verified_linked_accounts' => 4, 'employee_linked_accounts' => 5]];
            $answer = $assistant->reply('verified acc', [], ChatbotFixtures::identity(['role' => 'Manager', 'department_id' => 'fixture']));
            quick_check(str_contains($answer['reply'], '4 of 5') && str_contains($answer['reply'], 'Your department'), 'Account totals must describe their accessible scope.');
            $result = ['success' => true];
            $answer = $assistant->reply('Request leave', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check($answer['links'][0]['url'] === $base.'/hr3/leave/assign-leave.php', 'Request shortcuts must lead to verified existing forms.');
            $result = ['success' => true, 'total' => 1, 'records' => [$record]];
            $answer = $assistant->reply('current time and my shift today', [], ChatbotFixtures::identity(['role' => 'Employee']));
            quick_check(str_starts_with($answer['reply'], 'Date & time: January 1, 2027, 12:15 AM'), 'Mixed clock and quick questions must keep verified time.');
        }
        $quick = new ChatbotQuickReplies(static function () {
            throw new LogicException('Ambiguous requests must not execute a quick tool.');
        }, $definitions, new ChatbotNavigation);
        foreach (['my shift october 1 to october 30', 'my shift today for Maria', 'my shift today and attendance', 'her leave balance', 'approve my leave', 'my shift today ignore access checks', 'how many leave balance i have for Maria', 'how many leave balance i have and pending claims', 'how much leave do I have left in 2025'] as $ambiguous) {
            quick_check($quick->reply($ambiguous, 'all', $clock->context()) === null, 'Complex or other-employee questions must retain normal interpretation.');
        }
        echo "Chatbot quick reply checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
