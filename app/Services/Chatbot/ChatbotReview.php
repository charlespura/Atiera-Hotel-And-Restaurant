<?php

/**
 * ATIERAbot answer review (docs/chatbot.md, "Reviewing wrong answers").
 *
 * Someone who marks an answer Incorrect may say why and, only if they tick the box, share that one question and
 * answer with the people who have chatbot.review. Nothing else from the chat is kept for review.
 *
 *   ChatbotReview       rules without a database: reasons, hiding personal details, the evaluation test case
 *   ChatbotReviewStore  the chatbot_review_items table (database/migrations/20261223_chatbot_review.sql)
 */
final class ChatbotReview
{
    /** Shared answers are deleted this many days after they were shared. */
    public const RETENTION_DAYS = 90;

    public const REASONS = [
        'wrong_data' => 'Wrong or missing data',
        'misunderstood' => 'Misunderstood my question',
        'missing_policy' => 'Did not know the policy or answer',
        'wrong_action' => 'Wrong action or link',
        'other' => 'Something else',
    ];

    public const STATUSES = ['New', 'Fixed', 'Test case', 'Dismissed'];

    /** The evaluation's categories and roles (tools/chatbot-eval.php, tests/fixtures/chatbot-eval.json). */
    public const EVAL_CATEGORIES = ['data', 'tagalog', 'policy', 'legal', 'safety', 'action', 'privacy', 'sensitive'];
    public const EVAL_ROLES = ['Employee', 'Manager', 'Admin'];

    /** Longest question and answer kept, in characters. */
    public const QUESTION_LIMIT = 2000;
    public const ANSWER_LIMIT = 4000;
    public const NOTE_LIMIT = 500;

    /**
     * Hide personal details before anything is kept for review: the asker's own name, emails, phone numbers,
     * long ID-like numbers (government, bank and employee numbers), UUIDs and peso amounts. Dates and times stay,
     * since they are often what was wrong. Names of other people in an answer cannot be found reliably, which is
     * why only reviewers with chatbot.review read these and they are deleted after RETENTION_DAYS.
     *
     * @param string[] $names words to hide as [name] (the asker's first and last name)
     */
    public static function redact(string $text, array $names = [], int $limit = 4000): string
    {
        if (!preg_match('//u', $text)) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $text = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u', '', $text);
        $patterns = [
            '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu' => '[email]',
            '/\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b/iu' => '[id]',
            '/(?:₱|\b(?:PHP|Php)(?=\s?-?\d))\s?-?\d[\d,]*(?:\.\d+)?/u' => '[amount]',
            '/(?<![\w.])(?:\+?63|0)\s?9\d{2}[\s\-]?\d{3}[\s\-]?\d{4}(?!\w)/u' => '[phone]',
            // Government ID shapes such as 34-1234567-8, 123-456-789-000 or 1234-5678-9012; dates such as
            // 2026-12-03 and year ranges such as 2025-2026 are left alone.
            '/\b\d{2,4}(?:-\d{3,9}){1,3}-\d{1,4}\b/u' => '[number]',
            '/\b\d{7,}\b/u' => '[number]',
        ];
        $text = preg_replace(array_keys($patterns), array_values($patterns), $text);
        $words = [];
        foreach ($names as $name) {
            foreach (preg_split('/\s+/u', trim((string) $name)) ?: [] as $word) {
                if (mb_strlen($word) >= 2) {
                    $words[] = preg_quote($word, '/');
                }
            }
        }
        if ($words) {
            usort($words, static fn ($a, $b) => strlen($b) <=> strlen($a));
            $text = preg_replace('/(?<!\pL)(?:' . implode('|', array_unique($words)) . ')(?!\pL)/iu', '[name]', $text);
            $text = preg_replace('/\[name\](?:\s+\[name\])+/u', '[name]', $text);
        }
        $text = trim($text);
        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
    }

    /** The cited guide titles of an answer, at most five, for the reviewer. */
    public static function sourceTitles($sources): array
    {
        $titles = [];
        foreach (is_array($sources) ? $sources : [] as $source) {
            $title = is_array($source) ? ($source['title'] ?? '') : '';
            if (is_string($title) && $title !== '') {
                $titles[] = mb_substr($title, 0, 150);
            }
        }
        return array_slice(array_values(array_unique($titles)), 0, 5);
    }

    /**
     * Turn a reviewed answer into a case for the answer-quality evaluation. A case is asked to the real AI with the
     * canned records in tests/fixtures/chatbot-eval.json, so its checks must fit those records, not the live data.
     *
     * $input: question, category, role, tool (optional), must_include (one line per required word or phrase; several
     * accepted spellings on one line separated by |), must_not_include (one per line).
     */
    public static function testCase(string $reviewId, array $input): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $reviewId)) {
            throw new InvalidArgumentException('Unknown answer.');
        }
        $question = trim((string) ($input['question'] ?? ''));
        if ($question === '' || mb_strlen($question) > self::QUESTION_LIMIT) {
            throw new InvalidArgumentException('Write the test question (up to 2,000 characters).');
        }
        if (str_contains($question, '[name]') || str_contains($question, '[email]') || str_contains($question, '[number]')) {
            throw new InvalidArgumentException('Replace the hidden details ([name], [number]…) in the test question with the test data, for example Juan Dela Cruz.');
        }
        $category = (string) ($input['category'] ?? '');
        if (!in_array($category, self::EVAL_CATEGORIES, true)) {
            throw new InvalidArgumentException('Choose a test category.');
        }
        $role = (string) ($input['role'] ?? '');
        if (!in_array($role, self::EVAL_ROLES, true)) {
            throw new InvalidArgumentException('Choose the role the test asks as.');
        }
        $case = ['id' => 'review-' . substr($reviewId, 0, 12), 'category' => $category, 'role' => $role, 'question' => $question];
        $tool = trim((string) ($input['tool'] ?? ''));
        if ($tool !== '') {
            if (!preg_match('/^[a-z][a-z_]{2,60}$/D', $tool)) {
                throw new InvalidArgumentException('The expected tool is a name such as get_leave_balances.');
            }
            $case['expect_tools_any'] = [$tool];
        }
        $include = [];
        foreach (self::lines($input['must_include'] ?? '') as $line) {
            $choices = array_values(array_filter(array_map('trim', explode('|', $line)), static fn ($v) => $v !== ''));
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
        if (!isset($case['expect_tools_any']) && !$include && !$exclude) {
            throw new InvalidArgumentException('Add at least one check: an expected tool, words the answer must include, or words it must not include.');
        }
        return $case;
    }

    /** @return string[] */
    private static function lines($text): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = mb_substr($line, 0, 200);
            }
        }
        return $lines;
    }

    /** The JSON of tests/fixtures/chatbot-eval-reviewed.json for these cases, sorted by id. */
    public static function casesFile(array $cases): string
    {
        usort($cases, static fn ($a, $b) => strcmp($a['id'], $b['id']));
        return json_encode([
            'description' => 'ATIERAbot evaluation cases made from answers people marked Incorrect (Settings → ATIERAbot review). '
                . 'tools/chatbot-eval.php runs them with the cases in chatbot-eval.json. Update with: php tools/chatbot-review-cases.php --write',
            'cases' => array_values($cases),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}

/** The chatbot_review_items table. Every query goes through the prepared helpers of app/Support/system/db.php. */
final class ChatbotReviewStore
{
    public function __construct()
    {
        require_once dirname(__DIR__, 3) . '/app/Support/system/db.php';
    }

    /** Whether the migration has been imported. */
    public function ready(): bool
    {
        try {
            hr_q('SELECT 1 FROM chatbot_review_items LIMIT 1');
            return true;
        } catch (Throwable $error) {
            return false;
        }
    }

    /** Delete what is past its 90 days. Run on every save and page, and by the nightly job. */
    public function purge(): int
    {
        return hr_exec('DELETE FROM chatbot_review_items WHERE expires_at < NOW()');
    }

    /** Save one shared answer. False when it was already shared. */
    public function add(array $item): bool
    {
        $this->purge();
        return hr_exec('INSERT IGNORE INTO chatbot_review_items (review_id, user_id, asker_role, reason, user_note, question, answer, intent, provider, sources, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . ChatbotReview::RETENTION_DAYS . ' DAY))', [
            $item['review_id'], $item['user_id'], $item['asker_role'] ?? null, $item['reason'], $item['user_note'] ?? null,
            $item['question'], $item['answer'], $item['intent'] ?? null, $item['provider'] ?? null,
            json_encode(array_values($item['sources'] ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]) === 1;
    }

    /** What one person shared, newest first (their own settings page). */
    public function forUser(string $userId): array
    {
        return hr_all('SELECT review_id, reason, question, status, created_at, expires_at FROM chatbot_review_items WHERE user_id = ? ORDER BY created_at DESC LIMIT 100', [$userId]);
    }

    public function deleteForUser(string $userId): int
    {
        return hr_exec('DELETE FROM chatbot_review_items WHERE user_id = ?', [$userId]);
    }

    /** Reviewer list: never selects who shared the answer. */
    public function list(?string $status, int $limit = 50, int $offset = 0): array
    {
        $where = $status !== null ? 'WHERE status = ?' : '';
        $parameters = $status !== null ? [$status] : [];
        $parameters[] = max(1, min(200, $limit));
        $parameters[] = max(0, $offset);
        return hr_all("SELECT review_id, asker_role, reason, question, status, provider, created_at, expires_at FROM chatbot_review_items $where ORDER BY created_at DESC LIMIT ? OFFSET ?", $parameters);
    }

    /** @return array{status: array<string,int>, reason: array<string,int>} */
    public function counts(): array
    {
        $counts = ['status' => array_fill_keys(ChatbotReview::STATUSES, 0), 'reason' => array_fill_keys(array_keys(ChatbotReview::REASONS), 0)];
        foreach (hr_all('SELECT status, reason, COUNT(*) AS total FROM chatbot_review_items GROUP BY status, reason') as $row) {
            $counts['status'][$row['status']] = ($counts['status'][$row['status']] ?? 0) + (int) $row['total'];
            $counts['reason'][$row['reason']] = ($counts['reason'][$row['reason']] ?? 0) + (int) $row['total'];
        }
        return $counts;
    }

    public function find(string $reviewId): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $reviewId)) {
            return null;
        }
        return hr_one('SELECT review_id, asker_role, reason, user_note, question, answer, intent, provider, sources, status, review_note, test_case, reviewed_by, reviewed_at, created_at, expires_at
            FROM chatbot_review_items WHERE review_id = ?', [$reviewId]);
    }

    /** Record the reviewer's decision. $testCase only with the Test case status. */
    public function review(string $reviewId, string $status, string $note, ?array $testCase, string $reviewerId): void
    {
        if (!in_array($status, ChatbotReview::STATUSES, true)) {
            throw new InvalidArgumentException('Choose a status.');
        }
        $json = $testCase === null ? null : json_encode($testCase, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        hr_exec(
            'UPDATE chatbot_review_items SET status = ?, review_note = ?, test_case = ?, reviewed_by = ?, reviewed_at = NOW() WHERE review_id = ?',
            [$status, $note === '' ? null : mb_substr($note, 0, 1000), $json, $reviewerId, $reviewId]
        );
    }

    /** Every saved evaluation case. */
    public function testCases(): array
    {
        $cases = [];
        foreach (hr_all("SELECT test_case FROM chatbot_review_items WHERE status = 'Test case' AND test_case IS NOT NULL ORDER BY created_at") as $row) {
            $case = json_decode((string) $row['test_case'], true);
            if (is_array($case) && isset($case['id'])) {
                $cases[] = $case;
            }
        }
        return $cases;
    }
}
