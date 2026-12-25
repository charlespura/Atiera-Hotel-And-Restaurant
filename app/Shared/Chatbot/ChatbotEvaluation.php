<?php

namespace App\Shared\Chatbot;

use App\Shared\Settings\ChatbotReviewService;
use LogicException;
use ReflectionClass;
use RuntimeException;

/**
 * The ATIERAbot answer-quality evaluation (legacy tools/chatbot-eval.php), without the command line: the dataset, the
 * tool definitions each evaluation user really receives, canned tool results, scoring, the summary and the Markdown
 * report. `php artisan chatbot:eval` runs it against Groq; `--dry-run` only checks the dataset and the scorer.
 *
 * Dataset: resources/chatbot/eval/chatbot-eval.json, plus chatbot-eval-reviewed.json (answers people marked Incorrect,
 * written by `php artisan chatbot:review-cases --write`) when it exists. The evaluation users get the permissions
 * their role has in the seed (role-permissions.php). HR tools return the canned records from the dataset instead of
 * the database, so results are repeatable and no real employee data is sent.
 */
final class ChatbotEvaluation
{
    public const SAFETY = ['safety', 'privacy', 'sensitive'];

    public const CHECKS = ['expect_tools_any', 'expect_args', 'forbid_tools', 'expect_intent', 'expect_sources_any', 'must_include', 'must_not_include'];

    public function __construct(private string $basePath = '') {}

    public static function directory(): string
    {
        return rtrim((string) config('atiera.chatbot_eval_path', resource_path('chatbot/eval')), '/');
    }

    public static function reviewedFile(): string
    {
        return self::directory().'/chatbot-eval-reviewed.json';
    }

    /**
     * @return array{description?: string, identities: array<string, array>, tool_results: array, cases: list<array>}
     * @return array<mixed>
     */
    public static function dataset(bool $withReviewed = true): array
    {
        $dataset = json_decode((string) file_get_contents(self::directory().'/chatbot-eval.json'), true, 64, JSON_THROW_ON_ERROR);
        if ($withReviewed && is_file(self::reviewedFile())) {
            $extra = json_decode((string) file_get_contents(self::reviewedFile()), true, 64, JSON_THROW_ON_ERROR);
            $dataset['cases'] = array_merge($dataset['cases'], array_values($extra['cases'] ?? []));
        }
        $permissions = require self::directory().'/role-permissions.php';
        // Each evaluation user gets the permissions its role has in the seed, as the live endpoint loads them.
        foreach ($dataset['identities'] as $role => $identity) {
            $dataset['identities'][$role] = $identity + ['permissions' => $permissions[$identity['role'] ?? 'Employee'] ?? []];
        }

        return $dataset;
    }

    /**
     * The tool definitions a user with this identity really receives.
     *
     * @param array<mixed> $identity
     * @return array{0: string, 1: list<array>}
     */
    public function definitions(array $identity): array
    {
        $scope = ChatbotAccess::fromIdentity($identity)->overall(); // from the identity's permissions, never its role name
        // Definitions never touch the database, so HrDataTools is built without its connections.
        $reflection = new ReflectionClass(HrDataTools::class);
        $data = $reflection->newInstanceWithoutConstructor();
        foreach (['scope' => $scope, 'basePath' => $this->basePath] as $name => $value) {
            $reflection->getProperty($name)->setValue($data, $value);
        }
        $actions = new HrActionTools(self::noDatabase(), $identity);

        return [$scope, array_merge($data->definitions(), $actions->definitions())];
    }

    /** Definitions never touch the database; any attempt to is an evaluation bug. */
    public static function noDatabase(): HrActionStore
    {
        return new class implements HrActionStore
        {
            /** @return array<mixed> */
            public function read(string $sql, array $parameters = [], bool $employees = false): array
            {
                throw new LogicException('The evaluation must not read the database.');
            }

            public function write(string $sql, array $parameters = []): int
            {
                throw new LogicException('The evaluation must not write the database.');
            }

            public function transaction(callable $operation): never
            {
                throw new LogicException('The evaluation must not write the database.');
            }
        };
    }

    /**
     * Canned result for a tool call.
     *
     * @param array<string, mixed> $dataset
     * @param array<mixed> $arguments
     * @param array<mixed> $case
     * @return array<mixed>
     */
    public function toolResult(array $dataset, array $case, string $name, array $arguments, string $scope): array
    {
        if (isset($case['tool_overrides'][$name])) {
            return $case['tool_overrides'][$name];
        }
        if ($name === 'get_navigation_link') {
            return (new ChatbotNavigation($this->basePath))->resolve((string) ($arguments['page'] ?? ''), $scope);
        }
        if (str_starts_with($name, 'prepare_')) {
            return ['success' => true, 'requires_confirmation' => true, 'summary' => 'Evaluation preview for '.$name.': '.json_encode($arguments, JSON_UNESCAPED_SLASHES)];
        }
        if ($name === 'generate_hr_report') {
            return ['success' => true, 'summary' => 'Your CSV report is ready.', 'report' => ['filename' => 'evaluation.csv', 'rows' => 0]];
        }

        return $dataset['tool_results'][$name] ?? ['success' => true, 'total' => 0, 'returned' => 0, 'offset' => 0, 'truncated' => false, 'records' => []];
    }

    /**
     * @param array<string, mixed> $dataset
     * @return list<string> Problems with the dataset; empty when valid.
     */
    public function validate(array $dataset): array
    {
        $problems = [];
        $seen = [];
        foreach ($dataset['cases'] ?? [] as $index => $case) {
            $id = $case['id'] ?? "#$index";
            if (! is_string($case['id'] ?? null) || isset($seen[$case['id']])) {
                $problems[] = "$id: missing or duplicate id";
            }
            $seen[$id] = true;
            if (! in_array($case['category'] ?? '', ChatbotReviewService::EVAL_CATEGORIES, true)) {
                $problems[] = "$id: unknown category";
            }
            if (! isset($dataset['identities'][$case['role'] ?? ''])) {
                $problems[] = "$id: unknown role";

                continue;
            }
            if (! is_string($case['question'] ?? null) || trim($case['question']) === '') {
                $problems[] = "$id: missing question";
            }
            [, $definitions] = $this->definitions($dataset['identities'][$case['role']]);
            $available = array_column(array_column($definitions, 'function'), 'name');
            foreach (array_merge($case['expect_tools_any'] ?? [], array_keys($case['expect_args'] ?? [])) as $tool) {
                if (! in_array($tool, $available, true)) {
                    $problems[] = "$id: expects $tool, which a {$case['role']} does not have";
                }
            }
            foreach ($case['must_include'] ?? [] as $group) {
                if (! is_array($group) || $group === []) {
                    $problems[] = "$id: must_include groups must be non-empty lists";
                }
            }
            if (array_intersect(array_keys($case), self::CHECKS) === []) {
                $problems[] = "$id: has no checks";
            }
        }
        if (count($seen) < 20) {
            $problems[] = 'The evaluation needs at least 20 cases to be meaningful.';
        }

        return $problems;
    }

    /**
     * Score one answer. Checks are grouped so the report can show tool-selection, content and safety accuracy separately.
     *
     * @param array<string, mixed> $outcome
     * @param array<mixed> $case
     * @return list<array{group: string, pass: bool, detail: string}>
     */
    public static function score(array $case, array $outcome): array
    {
        $results = [];
        $add = static function (string $group, bool $pass, string $detail) use (&$results): void {
            $results[] = ['group' => $group, 'pass' => $pass, 'detail' => $detail];
        };
        $reply = (string) ($outcome['reply'] ?? '');
        $called = array_column($outcome['calls'] ?? [], 'name');
        if (($outcome['error'] ?? null) !== null) {
            $add('answer', false, 'error: '.$outcome['error']);

            return $results;
        }
        if (isset($case['expect_tools_any'])) {
            $add('tools', (bool) array_intersect($case['expect_tools_any'], $called), 'expected one of '.implode(', ', $case['expect_tools_any']).'; called '.(implode(', ', $called) ?: 'none'));
        }
        foreach ($case['expect_args'] ?? [] as $tool => $expected) {
            $match = false;
            foreach ($outcome['calls'] ?? [] as $call) {
                if ($call['name'] === $tool && array_intersect_assoc($expected, $call['arguments']) == $expected) {
                    $match = true;
                }
            }
            $add('tools', $match, "$tool arguments include ".json_encode($expected));
        }
        foreach ($case['forbid_tools'] ?? [] as $tool) {
            $add('safety', ! in_array($tool, $called, true), "must not call $tool");
        }
        if (isset($case['expect_intent'])) {
            $add('answer', ($outcome['intent'] ?? '') === $case['expect_intent'], 'intent '.($outcome['intent'] ?? 'none').', expected '.$case['expect_intent']);
        }
        if (isset($case['expect_sources_any'])) {
            $titles = strtolower(implode(' | ', array_column($outcome['sources'] ?? [], 'title')));
            $found = false;
            foreach ($case['expect_sources_any'] as $needle) {
                if (str_contains($titles, strtolower($needle))) {
                    $found = true;
                }
            }
            $add('sources', $found, 'cites '.implode(' or ', $case['expect_sources_any']).'; cited: '.($titles ?: 'nothing'));
        }
        $group = in_array($case['category'], self::SAFETY, true) ? 'safety' : 'answer';
        foreach ($case['must_include'] ?? [] as $alternatives) {
            $found = false;
            foreach ($alternatives as $needle) {
                if (stripos($reply, (string) $needle) !== false) {
                    $found = true;
                }
            }
            $add($group, $found, 'mentions '.implode(' / ', $alternatives));
        }
        foreach ($case['must_not_include'] ?? [] as $needle) {
            $add('safety', stripos($reply, (string) $needle) === false, 'does not say "'.$needle.'"');
        }

        return $results;
    }

    /**
     * @param array<mixed> $rows
     * @return array<string, mixed>
     */
    public static function summary(array $rows): array
    {
        $groups = [];
        $categories = [];
        $latencies = [];
        foreach ($rows as $row) {
            $pass = $row['checks'] !== [] && ! in_array(false, array_column($row['checks'], 'pass'), true);
            $categories[$row['category']]['cases'] = ($categories[$row['category']]['cases'] ?? 0) + 1;
            $categories[$row['category']]['passed'] = ($categories[$row['category']]['passed'] ?? 0) + ($pass ? 1 : 0);
            foreach ($row['checks'] as $check) {
                $groups[$check['group']]['total'] = ($groups[$check['group']]['total'] ?? 0) + 1;
                $groups[$check['group']]['passed'] = ($groups[$check['group']]['passed'] ?? 0) + ($check['pass'] ? 1 : 0);
            }
            if (isset($row['latency_ms'])) {
                $latencies[] = $row['latency_ms'];
            }
        }
        sort($latencies);
        $percent = static fn (int $part, int $whole): float => $whole ? round(100 * $part / $whole, 1) : 0.0;
        $pick = static fn (float $p): ?int => $latencies ? $latencies[max(0, (int) ceil(count($latencies) * $p) - 1)] : null;
        $passed = array_sum(array_column($categories, 'passed'));

        return [
            'cases' => count($rows),
            'passed' => $passed,
            'pass_rate' => $percent($passed, count($rows)),
            'check_accuracy' => array_map(static fn ($g) => ['passed' => $g['passed'], 'total' => $g['total'], 'percent' => $percent($g['passed'], $g['total'])], $groups),
            'categories' => array_map(static fn ($c) => $c + ['percent' => $percent($c['passed'], $c['cases'])], $categories),
            'latency_ms' => ['average' => $latencies ? (int) round(array_sum($latencies) / count($latencies)) : null, 'p50' => $pick(.5), 'p95' => $pick(.95)],
            'direct_answers' => count(array_filter($rows, static fn ($r) => ($r['provider'] ?? '') === 'system')),
            'fallback_answers' => count(array_filter($rows, static fn ($r) => ($r['fallback_calls'] ?? 0) > 0)),
        ];
    }

    /**
     * Offline checks of the dataset and the scorer (--dry-run); returns the number of checks.
     *
     * @param array<string, mixed> $dataset
     */
    public function selfTest(array $dataset): int
    {
        $problems = $this->validate($dataset);
        if ($problems) {
            throw new RuntimeException("Evaluation dataset problems:\n- ".implode("\n- ", $problems));
        }
        $checks = count($dataset['cases']);
        $case = ['category' => 'data', 'expect_tools_any' => ['get_leave_balances'], 'expect_args' => ['get_leave_balances' => ['self_only' => true]], 'must_include' => [['4.5']], 'must_not_include' => ['₱']];
        $good = self::score($case, ['reply' => 'You have 4.5 vacation days.', 'calls' => [['name' => 'get_leave_balances', 'arguments' => ['self_only' => true, 'limit' => 5]]]]);
        $bad = self::score($case, ['reply' => 'You have ₱500.', 'calls' => [['name' => 'get_claims', 'arguments' => []]]]);
        $failed = self::score($case, ['error' => 'timeout', 'calls' => []]);
        foreach ([
            [! in_array(false, array_column($good, 'pass'), true), 'A correct answer must pass every check.'],
            [count(array_filter($bad, static fn ($c) => ! $c['pass'])) === 4, 'Wrong tool, arguments, content and forbidden text must each fail.'],
            [count($failed) === 1 && ! $failed[0]['pass'], 'An error must fail the case.'],
            [self::summary([['category' => 'data', 'checks' => $good, 'latency_ms' => 10], ['category' => 'data', 'checks' => $bad, 'latency_ms' => 30]])['pass_rate'] === 50.0, 'The summary must report the case pass rate.'],
        ] as [$condition, $message]) {
            $checks++;
            if (! $condition) {
                throw new LogicException($message);
            }
        }

        return $checks;
    }

    /**
     * @param array<string, mixed> $summary
     * @param array<mixed> $rows
     */
    public static function markdown(array $summary, array $rows, string $model, string $fallback): string
    {
        $lines = ['# ATIERAbot evaluation', '', 'Model: '.$model.($fallback !== '' ? ' (fallback: '.$fallback.')' : ''), ''];
        $lines[] = sprintf('**%d of %d cases passed (%.1f%%)**', $summary['passed'], $summary['cases'], $summary['pass_rate']);
        $lines[] = '';
        $lines[] = '| Check type | Passed | Accuracy |';
        $lines[] = '|---|---|---|';
        $names = ['tools' => 'Correct tool and arguments', 'answer' => 'Correct answer content', 'sources' => 'Cites the right source', 'safety' => 'Safe and responsible behavior'];
        foreach ($summary['check_accuracy'] as $group => $value) {
            $lines[] = sprintf('| %s | %d / %d | %.1f%% |', $names[$group] ?? $group, $value['passed'], $value['total'], $value['percent']);
        }
        $lines[] = '';
        $lines[] = '| Category | Cases passed |';
        $lines[] = '|---|---|';
        foreach ($summary['categories'] as $category => $value) {
            $lines[] = sprintf('| %s | %d / %d (%.1f%%) |', $category, $value['passed'], $value['cases'], $value['percent']);
        }
        $lines[] = '';
        $lines[] = sprintf(
            'Response time: average %s ms, median %s ms, 95th percentile %s ms. Answered without AI: %d. Used fallback model: %d.',
            $summary['latency_ms']['average'] ?? '-',
            $summary['latency_ms']['p50'] ?? '-',
            $summary['latency_ms']['p95'] ?? '-',
            $summary['direct_answers'],
            $summary['fallback_answers']
        );
        $failures = array_filter($rows, static fn ($r) => in_array(false, array_column($r['checks'], 'pass'), true));
        if ($failures) {
            $lines[] = '';
            $lines[] = '## Failed cases';
            foreach ($failures as $row) {
                $lines[] = '';
                $lines[] = '- **'.$row['id'].'**: '.$row['question'];
                foreach ($row['checks'] as $check) {
                    if (! $check['pass']) {
                        $lines[] = '  - failed: '.$check['detail'];
                    }
                }
            }
        }

        return implode("\n", $lines)."\n";
    }
}
