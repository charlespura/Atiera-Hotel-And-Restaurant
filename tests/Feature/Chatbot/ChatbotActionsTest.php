<?php

namespace Tests\Feature\Chatbot;

use App\Services\Chatbot\ChatbotActionSession;
use App\Services\Chatbot\ChatbotAssistant;
use App\Services\Chatbot\GroqClient;
use App\Services\Chatbot\HrActionStore;
use App\Services\Chatbot\HrActionTools;
use App\Services\Chatbot\KnowledgeRetriever;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-actions.php.

function action_check(bool $value, string $message): void
{
    if (! $value) {
        throw new LogicException($message);
    }
}

function action_reject(callable $operation): void
{
    try {
        $operation();
    } catch (InvalidArgumentException $error) {
        return;
    }
    throw new LogicException('An invalid or unauthorized action was accepted.');
}

final class PreviewOnlyStore implements HrActionStore
{
    public function read(string $sql, array $parameters = [], bool $employees = false): array
    {
        return [];
    }

    public function write(string $sql, array $parameters = []): int
    {
        throw new LogicException('AI preparation must never write.');
    }

    public function transaction(callable $operation)
    {
        throw new LogicException('AI preparation must never commit.');
    }
}

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotActionsTest extends TestCase
{
    public function test_chatbot_actions_checks(): void
    {
        $admin = ChatbotFixtures::identity(['user_id' => 'admin-user', 'employee_id' => 'admin-employee', 'role' => 'Admin']);
        $store = new PreviewOnlyStore;
        $actions = new HrActionTools($store, $admin);
        $shift = ['shift_code' => 'D', 'name' => 'Day shift', 'start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 60, 'overnight' => false];
        $result = $actions->execute('prepare_shift', $shift);
        action_check($result['requires_confirmation'] === true && str_contains($result['summary'], '09:00–18:00'), 'A prepared shift must have a concrete preview, without writing.');
        foreach (['Employee', 'Finance', 'Manager'] as $role) {
            $restricted = new HrActionTools($store, array_merge($admin, ChatbotFixtures::identity(['role' => $role, 'department_id' => 'department'])));
            action_reject(static fn () => $restricted->execute('prepare_shift', $shift));
            action_reject(static fn () => $restricted->confirm($actions->pending(), str_repeat('a', 32)));
            $names = array_column(array_column($restricted->definitions(), 'function'), 'name');
            action_check(! in_array('prepare_shift', $names, true) && ! in_array('prepare_holidays', $names, true), 'Global mutation tools must be hidden from other roles.');
            if ($role !== 'Manager') {
                foreach (['prepare_leave_request', 'prepare_leave_cancellation', 'prepare_attendance_correction', 'prepare_claim_draft', 'generate_hr_report', 'prepare_onboarding_task'] as $selfAction) {
                    action_check(in_array($selfAction, $names, true), 'Linked employees must receive self-service tools.');
                }
                foreach (['prepare_leave_approval', 'prepare_shift_assignment', 'prepare_correction_review', 'prepare_onboarding'] as $privileged) {
                    action_check(! in_array($privileged, $names, true), 'Self-service identities must not receive administrative tools.');
                }
            }
        }
        foreach ([['start_time' => '25:00'], ['end_time' => '08:00'], ['break_minutes' => -1], ['break_minutes' => 540], ['overnight' => 'false'], ['name' => ''], ['start_time' => '09:00:59']] as $bad) {
            action_reject(static fn () => $actions->execute('prepare_shift', array_merge($shift, $bad)));
        }
        $session = [];
        $issued = ChatbotActionSession::issue($session, $admin, $actions->pending(), 1000);
        action_check(ChatbotActionSession::proposal($session, $admin, $issued['token'], 1001) === $actions->pending(), 'Tokens must reference the exact server-held preview.');
        action_reject(static fn () => ChatbotActionSession::proposal($session, $admin, $issued['token'], 1600));
        action_reject(static fn () => ChatbotActionSession::proposal($session, array_merge($admin, ['user_id' => 'another-user']), $issued['token'], 1001));
        action_reject(static fn () => ChatbotActionSession::proposal($session, array_merge($admin, ['employee_id' => 'another-employee']), $issued['token'], 1001));
        action_reject(static fn () => ChatbotActionSession::proposal($session, $admin, str_repeat('b', 32), 1001));
        for ($i = 0; $i < 15; $i++) {
            ChatbotActionSession::issue($session, $admin, $actions->pending(), 1001);
        }
        action_check(count($session['chatbot_actions']) === 10, 'Pending previews must be bounded.');

        // A successful preparation must return the server summary immediately; the
        // model must never turn that summary into a false claim of completion.
        $calls = 0;
        $client = new GroqClient('offline-key', 'offline-model', static function ($payload) use (&$calls, $shift): array {
            $calls++;

            return ['status' => 200, 'body' => json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Already added!', 'tool_calls' => [[
                'id' => 'prepare', 'type' => 'function', 'function' => ['name' => 'prepare_shift', 'arguments' => json_encode($shift)],
            ]]]]]])];
        });
        $assistant = new ChatbotAssistant($client, new KnowledgeRetriever(__DIR__.'/missing-knowledge'), $actions->definitions(), [$actions, 'execute']);
        $answer = $assistant->reply('Create Shift D, Day shift, 09:00 to 18:00, break 60 minutes, not overnight.', [], $admin);
        action_check($calls === 1 && $answer['intent'] === 'action_preview' && str_contains($answer['reply'], 'Review this change') && ! str_contains($answer['reply'], 'Already added'), 'AI preparation must end in a server preview, never an invented success message.');
        echo "Chatbot action authorization, session and AI preview checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
