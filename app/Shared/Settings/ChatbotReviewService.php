<?php

namespace App\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * ATIERAbot answer review (legacy app/Services/Chatbot/ChatbotReview.php: ChatbotReview's review rules and
 * ChatbotReviewStore): answers people marked Incorrect and chose to share, with personal details already hidden and
 * without who sent them. Reviewers mark each one Fixed, Test case or Dismissed; a Test case becomes a question in the
 * answer-quality evaluation (tools/chatbot-eval.php). Everything is deleted 90 days after it was shared.
 */
final class ChatbotReviewService
{
    public const RETENTION_DAYS = 90;

    public const REASONS = [
        'wrong_data' => 'Wrong or missing data',
        'misunderstood' => 'Misunderstood my question',
        'missing_policy' => 'Did not know the policy or answer',
        'wrong_action' => 'Wrong action or link',
        'other' => 'Something else',
    ];

    public const STATUSES = ['New', 'Fixed', 'Test case', 'Dismissed'];

    public const EVAL_CATEGORIES = ['data', 'tagalog', 'policy', 'legal', 'safety', 'action', 'privacy', 'sensitive'];

    public const EVAL_ROLES = ['Employee', 'Manager', 'Admin'];

    public const QUESTION_LIMIT = 2000;

    /** Whether database/migrations/20261223_chatbot_review.sql is imported. */
    public function ready(): bool
    {
        try {
            Db::all('SELECT 1 FROM chatbot_review_items LIMIT 1');

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** Deletes what is past its 90 days. */
    public function purge(): int
    {
        return Db::exec('DELETE FROM chatbot_review_items WHERE expires_at < ?', [CarbonImmutable::now()->format('Y-m-d H:i:s')]);
    }

    /** Reviewer list, newest first: never selects who shared the answer. */
    public function list(?string $status, int $limit = 50, int $offset = 0): array
    {
        return Db::all('SELECT review_id, asker_role, reason, question, status, provider, created_at, expires_at FROM chatbot_review_items'
            .($status !== null ? ' WHERE status = ?' : '').' ORDER BY created_at DESC LIMIT '.max(1, min(200, $limit)).' OFFSET '.max(0, $offset),
            $status !== null ? [$status] : []);
    }

    /** @return array{status: array<string, int>, reason: array<string, int>} */
    public function counts(): array
    {
        $counts = ['status' => array_fill_keys(self::STATUSES, 0), 'reason' => array_fill_keys(array_keys(self::REASONS), 0)];
        foreach (Db::all('SELECT status, reason, COUNT(*) AS total FROM chatbot_review_items GROUP BY status, reason') as $row) {
            $counts['status'][$row['status']] = ($counts['status'][$row['status']] ?? 0) + (int) $row['total'];
            $counts['reason'][$row['reason']] = ($counts['reason'][$row['reason']] ?? 0) + (int) $row['total'];
        }

        return $counts;
    }

    public function find(string $reviewId): ?array
    {
        if (! preg_match('/^[a-f0-9]{32}$/D', $reviewId)) {
            return null;
        }

        return Db::one('SELECT review_id, asker_role, reason, user_note, question, answer, intent, provider, sources, status, review_note, test_case, reviewed_by, reviewed_at, created_at, expires_at
            FROM chatbot_review_items WHERE review_id = ?', [$reviewId]);
    }

    /** Records the reviewer's decision; $testCase only with the Test case status. */
    public function review(string $reviewId, string $status, string $note, ?array $testCase, string $reviewerId): void
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new RuleViolation('Choose a status.');
        }
        Db::exec('UPDATE chatbot_review_items SET status = ?, review_note = ?, test_case = ?, reviewed_by = ?, reviewed_at = ? WHERE review_id = ?', [
            $status, $note === '' ? null : mb_substr($note, 0, 1000),
            $testCase === null ? null : json_encode($testCase, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $reviewerId, CarbonImmutable::now()->format('Y-m-d H:i:s'), $reviewId,
        ]);
    }

    /** Every saved evaluation case. */
    public function testCases(): array
    {
        $cases = [];
        foreach (Db::all("SELECT test_case FROM chatbot_review_items WHERE status = 'Test case' AND test_case IS NOT NULL ORDER BY created_at") as $row) {
            $case = json_decode((string) $row['test_case'], true);
            if (is_array($case) && isset($case['id'])) {
                $cases[] = $case;
            }
        }

        return $cases;
    }

    /**
     * ChatbotReview::testCase(): a reviewed answer as a case for the evaluation. $input: question, category, role, tool
     * (optional), must_include (one line per required phrase; accepted spellings on one line split by |),
     * must_not_include (one per line). Throws RuleViolation with the legacy message.
     */
    public static function testCase(string $reviewId, array $input): array
    {
        if (! preg_match('/^[a-f0-9]{32}$/D', $reviewId)) {
            throw new RuleViolation('Unknown answer.');
        }
        $question = trim((string) ($input['question'] ?? ''));
        if ($question === '' || mb_strlen($question) > self::QUESTION_LIMIT) {
            throw new RuleViolation('Write the test question (up to 2,000 characters).');
        }
        if (str_contains($question, '[name]') || str_contains($question, '[email]') || str_contains($question, '[number]')) {
            throw new RuleViolation('Replace the hidden details ([name], [number]…) in the test question with the test data, for example Juan Dela Cruz.');
        }
        $category = (string) ($input['category'] ?? '');
        if (! in_array($category, self::EVAL_CATEGORIES, true)) {
            throw new RuleViolation('Choose a test category.');
        }
        $role = (string) ($input['role'] ?? '');
        if (! in_array($role, self::EVAL_ROLES, true)) {
            throw new RuleViolation('Choose the role the test asks as.');
        }
        $case = ['id' => 'review-'.substr($reviewId, 0, 12), 'category' => $category, 'role' => $role, 'question' => $question];
        $tool = trim((string) ($input['tool'] ?? ''));
        if ($tool !== '') {
            if (! preg_match('/^[a-z][a-z_]{2,60}$/D', $tool)) {
                throw new RuleViolation('The expected tool is a name such as get_leave_balances.');
            }
            $case['expect_tools_any'] = [$tool];
        }
        $include = [];
        foreach (self::lines($input['must_include'] ?? '') as $line) {
            $choices = array_values(array_filter(array_map('trim', explode('|', $line)), static fn (string $v): bool => $v !== ''));
            if ($choices) {
                $include[] = array_slice($choices, 0, 10);
            }
        }
        if ($include) {
            $case['must_include'] = array_slice($include, 0, 10);
        }
        $exclude = array_slice(self::lines($input['must_not_include'] ?? ''), 0, 10);
        if ($exclude) {
            $case['must_not_include'] = $exclude;
        }
        if (! isset($case['expect_tools_any']) && ! $include && ! $exclude) {
            throw new RuleViolation('Add at least one check: an expected tool, words the answer must include, or words it must not include.');
        }

        return $case;
    }

    /** ChatbotReview::casesFile(): tests/fixtures/chatbot-eval-reviewed.json for these cases, sorted by id. */
    public static function casesFile(array $cases): string
    {
        usort($cases, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return json_encode([
            'description' => 'ATIERAbot evaluation cases made from answers people marked Incorrect (Settings → ATIERAbot review). '
                .'tools/chatbot-eval.php runs them with the cases in chatbot-eval.json. Update with: php tools/chatbot-review-cases.php --write',
            'cases' => array_values($cases),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    /** @return list<string> */
    private static function lines(mixed $text): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            if (($line = trim($line)) !== '') {
                $lines[] = mb_substr($line, 0, 200);
            }
        }

        return $lines;
    }
}
