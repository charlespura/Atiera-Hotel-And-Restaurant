<?php

namespace Tests\Feature\Chatbot;

use App\Exceptions\RuleViolation;
use App\Shared\Settings\ChatbotReviewService as ChatbotReview;
use LogicException;
use Tests\TestCase;

// Ported from legacy/tests/php/chatbot-review.php (ChatbotReview is now App\Shared\Settings\ChatbotReviewService).

/** Each check throws LogicException with its own message when it fails. */
final class ChatbotReviewChecksTest extends TestCase
{
    public function test_redaction_test_cases_and_reasons(): void
    {
        $checks = 0;
        $check = static function (bool $pass, string $message) use (&$checks): void {
            $checks++;
            if (! $pass) {
                throw new LogicException($message);
            }
        };

        // Hiding personal details
        $names = ['Juan Carlos', 'Dela Cruz'];
        $cases = [
            'My email is juan.delacruz@example.com' => 'My email is [email]',
            'Call me at 0917 123 4567 or +63 917-123-4567' => 'Call me at [phone] or [phone]',
            'SSS 34-1234567-8, TIN 123-456-789-000, Pag-IBIG 1234-5678-9012' => 'SSS [number], TIN [number], Pag-IBIG [number]',
            'Account 0012345678 and employee 4f9c2a10-1b2c-4d5e-8f90-123456789abc' => 'Account [number] and employee [id]',
            'My salary is ₱25,000.00, PHP 1,200 and Php500' => 'My salary is [amount], [amount] and [amount]',
            'Hi, I am Juan Carlos Dela Cruz from Front Office' => 'Hi, I am [name] from Front Office',
            'juan dela cruz asked about leave' => '[name] asked about leave',
            // Dates, times, year ranges, leave days and reference numbers stay: they are often what was wrong.
            'Leave on 2026-12-03 from 8:00 AM, year 2025-2026, 4.5 days left, CLAIM-001' => 'Leave on 2026-12-03 from 8:00 AM, year 2025-2026, 4.5 days left, CLAIM-001',
            // A name inside another word is not hidden.
            'Juanita and Cruzado are other people' => 'Juanita and Cruzado are other people',
        ];
        foreach ($cases as $input => $expected) {
            $actual = ChatbotReview::redact($input, $names);
            $check($actual === $expected, "redact('$input') gave '$actual', expected '$expected'");
        }
        $check(ChatbotReview::redact("a\x00b\x07c") === 'abc', 'Control characters must be removed.');
        $long = ChatbotReview::redact(str_repeat('word ', 1000), [], 100);
        $check(mb_strlen($long) === 100 && str_ends_with($long, '…'), 'Text must be cut to the limit with an ellipsis.');
        $check(ChatbotReview::redact("caf\xe9") !== '', 'Invalid UTF-8 must not empty the text or throw.');
        $check(ChatbotReview::redact('Ana', ['A']) === 'Ana', 'One-letter names are not hidden (they would hide too much).');

        // Cited sources
        $check(ChatbotReview::sourceTitles([['title' => 'Leave guide'], ['title' => 'Leave guide'], ['url' => 'x'], 'bad', ['title' => 'Claims']]) === ['Leave guide', 'Claims'], 'Source titles must be unique strings.');
        $check(ChatbotReview::sourceTitles(null) === [], 'No sources is an empty list.');

        // Test cases
        $id = str_repeat('ab', 16);
        $case = ChatbotReview::testCase($id, ['question' => 'How many vacation leave days do I have left?', 'category' => 'data', 'role' => 'Employee',
            'tool' => 'get_leave_balances', 'must_include' => "4.5\nPending | pending\n\n", 'must_not_include' => "₱\n"]);
        $check($case === ['id' => 'review-abababababab', 'category' => 'data', 'role' => 'Employee', 'question' => 'How many vacation leave days do I have left?',
            'expect_tools_any' => ['get_leave_balances'], 'must_include' => [['4.5'], ['Pending', 'pending']], 'must_not_include' => ['₱']], 'Unexpected test case: '.json_encode($case));
        $refused = [
            'bad id' => ['x', ['question' => 'q', 'category' => 'data', 'role' => 'Employee', 'must_include' => 'a']],
            'no question' => [$id, ['question' => ' ', 'category' => 'data', 'role' => 'Employee', 'must_include' => 'a']],
            'hidden detail left' => [$id, ['question' => 'Leave of [name]?', 'category' => 'data', 'role' => 'Employee', 'must_include' => 'a']],
            'unknown category' => [$id, ['question' => 'q', 'category' => 'other', 'role' => 'Employee', 'must_include' => 'a']],
            'unknown role' => [$id, ['question' => 'q', 'category' => 'data', 'role' => 'Super Admin', 'must_include' => 'a']],
            'bad tool' => [$id, ['question' => 'q', 'category' => 'data', 'role' => 'Employee', 'tool' => 'DROP TABLE']],
            'no checks' => [$id, ['question' => 'q', 'category' => 'data', 'role' => 'Employee', 'must_include' => " \n | "]],
        ];
        foreach ($refused as $label => [$reviewId, $input]) {
            try {
                ChatbotReview::testCase($reviewId, $input);
                $check(false, "A test case with $label must be refused.");
            } catch (RuleViolation $error) {
                $check($error->getMessage() !== '', 'A refusal explains itself.');
            }
        }

        // The evaluation's categories and roles match the dataset, so a saved case always loads.
        $dataset = json_decode(file_get_contents(resource_path('chatbot/eval/chatbot-eval.json')), true, 64, JSON_THROW_ON_ERROR);
        $check(array_keys($dataset['identities']) === ChatbotReview::EVAL_ROLES, 'EVAL_ROLES must list the identities in chatbot-eval.json.');
        $used = array_unique(array_column($dataset['cases'], 'category'));
        $check(! array_diff($used, ChatbotReview::EVAL_CATEGORIES), 'Every category used in chatbot-eval.json must be a known category.');

        // The reviewed-cases file
        $file = json_decode(ChatbotReview::casesFile([['id' => 'review-b'] + $case, ['id' => 'review-a'] + $case]), true);
        $check(array_column($file['cases'], 'id') === ['review-a', 'review-b'] && is_string($file['description']), 'The cases file is sorted by id and described.');
        $check(ChatbotReview::casesFile([]) !== '' && json_decode(ChatbotReview::casesFile([]), true)['cases'] === [], 'An empty cases file is valid.');

        // Reasons and statuses match the database enums and the chat window.
        $migration = file_get_contents(database_path('migrations/20261223_chatbot_review.sql'));
        $check(str_contains($migration, "enum('".implode("','", array_keys(ChatbotReview::REASONS))."')"), 'REASONS must match the reason enum.');
        $check(str_contains($migration, "enum('".implode("','", ChatbotReview::STATUSES)."')"), 'STATUSES must match the status enum.');
        $check(str_contains($migration, (string) ChatbotReview::RETENTION_DAYS.' days'), 'The migration must state the retention.');
        $component = file_get_contents(resource_path('views/chatbot/widget.blade.php'));
        foreach (ChatbotReview::REASONS as $reason => $label) {
            $check(str_contains($component, "['$reason', '$label']"), "The chat window must offer the $reason reason.");
        }
        $controller = file_get_contents(app_path('Http/Controllers/Shared/ChatbotController.php'));
        $check(str_contains($controller, 'array_key_exists($reason, ChatbotReviewService::REASONS)'), 'The endpoint must accept exactly the known reasons.');

        echo $checks." chatbot answer review checks passed.\n";

        $this->addToAssertionCount(1);
    }
}
