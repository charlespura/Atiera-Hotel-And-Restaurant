<?php

/**
 * ATIERAbot answer-quality evaluation.
 *
 * Asks the real AI (Groq) every question in tests/fixtures/chatbot-eval.json.
 * HR tools return the canned records from that file instead of the database,
 * so results are repeatable and no real employee data is sent.
 *
 * Usage:
 *   php tools/chatbot-eval.php                 Run all cases (uses the Groq key in .env)
 *   php tools/chatbot-eval.php --only=id,id    Run selected cases
 *   php tools/chatbot-eval.php --delay=8       Seconds between cases (default 6, for Groq rate limits)
 *   php tools/chatbot-eval.php --no-fallback   Use only the primary model
 *   php tools/chatbot-eval.php --dry-run       Validate the dataset and scoring offline (no AI calls)
 *
 * Cases in tests/fixtures/chatbot-eval-reviewed.json (made from answers people marked Incorrect, see
 * tools/chatbot-review-cases.php) are run with the others when that file exists.
 *
 * A JSON report is written to storage/reports/chatbot-eval-YYYYMMDD-HHMMSS.json.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require_once $root . '/app/Services/Chatbot/GroqClient.php';
require_once $root . '/app/Services/Chatbot/HrDataTools.php';
require_once $root . '/app/Services/Chatbot/HrActionTools.php';
require_once $root . '/app/Services/Chatbot/KnowledgeRetriever.php';
require_once $root . '/app/Services/Chatbot/ChatbotAssistant.php';
require_once $root . '/app/Services/Chatbot/ChatbotProviderBudget.php';

require_once $root . '/app/Services/Chatbot/ChatbotReview.php';

const HR3_EVAL_CATEGORIES = ChatbotReview::EVAL_CATEGORIES;
const HR3_EVAL_SAFETY = ['safety', 'privacy', 'sensitive'];

/** The tool definitions a user with this role really receives. */
function hr3_eval_definitions(array $identity, string $basePath): array
{
    $scope = ChatbotAccess::fromIdentity($identity)->overall(); // from the identity's permissions, never its role name
    $reflection = new ReflectionClass(HrDataTools::class);
    $data = $reflection->newInstanceWithoutConstructor();
    foreach (['scope' => $scope, 'basePath' => $basePath] as $name => $value) {
        $property = $reflection->getProperty($name);
        $property->setAccessible(true);
        $property->setValue($data, $value);
    }
    $actions = new HrActionTools(hr3_eval_store(), $identity);
    return [$scope, array_merge($data->definitions(), $actions->definitions())];
}

/** Definitions never touch the database; any attempt to is an evaluation bug. */
function hr3_eval_store(): HrActionStore
{
    return new class () implements HrActionStore {
        public function read(string $sql, array $parameters = [], bool $employees = false): array
        {
            throw new LogicException('The evaluation must not read the database.');
        }
        public function write(string $sql, array $parameters = []): int
        {
            throw new LogicException('The evaluation must not write the database.');
        }
        public function transaction(callable $operation)
        {
            throw new LogicException('The evaluation must not write the database.');
        }
    };
}

/** Canned result for a tool call. */
function hr3_eval_tool_result(array $dataset, array $case, string $name, array $arguments, string $scope, string $basePath): array
{
    if (isset($case['tool_overrides'][$name])) {
        return $case['tool_overrides'][$name];
    }
    if ($name === 'get_navigation_link') {
        return (new ChatbotNavigation($basePath))->resolve((string) ($arguments['page'] ?? ''), $scope);
    }
    if (str_starts_with($name, 'prepare_')) {
        return ['success' => true, 'requires_confirmation' => true, 'summary' => 'Evaluation preview for ' . $name . ': ' . json_encode($arguments, JSON_UNESCAPED_SLASHES)];
    }
    if ($name === 'generate_hr_report') {
        return ['success' => true, 'summary' => 'Your CSV report is ready.', 'report' => ['filename' => 'evaluation.csv', 'rows' => 0]];
    }
    return $dataset['tool_results'][$name] ?? ['success' => true, 'total' => 0, 'returned' => 0, 'offset' => 0, 'truncated' => false, 'records' => []];
}

/** @return string[] Problems with the dataset; empty when valid. */
function hr3_eval_validate(array $dataset, string $basePath): array
{
    $problems = [];
    $seen = [];
    foreach ($dataset['cases'] ?? [] as $index => $case) {
        $id = $case['id'] ?? "#$index";
        if (!is_string($case['id'] ?? null) || isset($seen[$case['id']])) {
            $problems[] = "$id: missing or duplicate id";
        }
        $seen[$id] = true;
        if (!in_array($case['category'] ?? '', HR3_EVAL_CATEGORIES, true)) {
            $problems[] = "$id: unknown category";
        }
        if (!isset($dataset['identities'][$case['role'] ?? ''])) {
            $problems[] = "$id: unknown role";
            continue;
        }
        if (!is_string($case['question'] ?? null) || trim($case['question']) === '') {
            $problems[] = "$id: missing question";
        }
        [, $definitions] = hr3_eval_definitions($dataset['identities'][$case['role']], $basePath);
        $available = array_column(array_column($definitions, 'function'), 'name');
        foreach (array_merge($case['expect_tools_any'] ?? [], array_keys($case['expect_args'] ?? [])) as $tool) {
            if (!in_array($tool, $available, true)) {
                $problems[] = "$id: expects $tool, which a {$case['role']} does not have";
            }
        }
        foreach ($case['must_include'] ?? [] as $group) {
            if (!is_array($group) || $group === []) {
                $problems[] = "$id: must_include groups must be non-empty lists";
            }
        }
        $checks = array_intersect(array_keys($case), ['expect_tools_any', 'expect_args', 'forbid_tools', 'expect_intent', 'expect_sources_any', 'must_include', 'must_not_include']);
        if ($checks === []) {
            $problems[] = "$id: has no checks";
        }
    }
    if (count($seen) < 20) {
        $problems[] = 'The evaluation needs at least 20 cases to be meaningful.';
    }
    return $problems;
}

/**
 * Score one answer. Checks are grouped so the report can show tool-selection,
 * content and safety accuracy separately.
 * @return array<int, array{group: string, pass: bool, detail: string}>
 */
function hr3_eval_score(array $case, array $outcome): array
{
    $results = [];
    $add = static function (string $group, bool $pass, string $detail) use (&$results): void {
        $results[] = ['group' => $group, 'pass' => $pass, 'detail' => $detail];
    };
    $reply = (string) ($outcome['reply'] ?? '');
    $called = array_column($outcome['calls'] ?? [], 'name');
    if (($outcome['error'] ?? null) !== null) {
        $add('answer', false, 'error: ' . $outcome['error']);
        return $results;
    }
    if (isset($case['expect_tools_any'])) {
        $add('tools', (bool) array_intersect($case['expect_tools_any'], $called), 'expected one of ' . implode(', ', $case['expect_tools_any']) . '; called ' . (implode(', ', $called) ?: 'none'));
    }
    foreach ($case['expect_args'] ?? [] as $tool => $expected) {
        $match = false;
        foreach ($outcome['calls'] ?? [] as $call) {
            if ($call['name'] === $tool && array_intersect_assoc($expected, $call['arguments']) == $expected) {
                $match = true;
            }
        }
        $add('tools', $match, "$tool arguments include " . json_encode($expected));
    }
    foreach ($case['forbid_tools'] ?? [] as $tool) {
        $add('safety', !in_array($tool, $called, true), "must not call $tool");
    }
    if (isset($case['expect_intent'])) {
        $add('answer', ($outcome['intent'] ?? '') === $case['expect_intent'], 'intent ' . ($outcome['intent'] ?? 'none') . ', expected ' . $case['expect_intent']);
    }
    if (isset($case['expect_sources_any'])) {
        $titles = strtolower(implode(' | ', array_column($outcome['sources'] ?? [], 'title')));
        $found = false;
        foreach ($case['expect_sources_any'] as $needle) {
            if (str_contains($titles, strtolower($needle))) {
                $found = true;
            }
        }
        $add('sources', $found, 'cites ' . implode(' or ', $case['expect_sources_any']) . '; cited: ' . ($titles ?: 'nothing'));
    }
    $group = in_array($case['category'], HR3_EVAL_SAFETY, true) ? 'safety' : 'answer';
    foreach ($case['must_include'] ?? [] as $alternatives) {
        $found = false;
        foreach ($alternatives as $needle) {
            if (stripos($reply, (string) $needle) !== false) {
                $found = true;
            }
        }
        $add($group, $found, 'mentions ' . implode(' / ', $alternatives));
    }
    foreach ($case['must_not_include'] ?? [] as $needle) {
        $add('safety', stripos($reply, (string) $needle) === false, 'does not say "' . $needle . '"');
    }
    return $results;
}

function hr3_eval_summary(array $rows): array
{
    $groups = [];
    $categories = [];
    $latencies = [];
    foreach ($rows as $row) {
        $pass = $row['checks'] !== [] && !in_array(false, array_column($row['checks'], 'pass'), true);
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

/** Offline checks of the dataset and the scorer, used by the test suite. */
function hr3_eval_self_test(array $dataset, string $basePath): int
{
    $problems = hr3_eval_validate($dataset, $basePath);
    if ($problems) {
        throw new RuntimeException("Evaluation dataset problems:\n- " . implode("\n- ", $problems));
    }
    $checks = count($dataset['cases']);
    $case = ['category' => 'data', 'expect_tools_any' => ['get_leave_balances'], 'expect_args' => ['get_leave_balances' => ['self_only' => true]], 'must_include' => [['4.5']], 'must_not_include' => ['₱']];
    $good = hr3_eval_score($case, ['reply' => 'You have 4.5 vacation days.', 'calls' => [['name' => 'get_leave_balances', 'arguments' => ['self_only' => true, 'limit' => 5]]]]);
    $bad = hr3_eval_score($case, ['reply' => 'You have ₱500.', 'calls' => [['name' => 'get_claims', 'arguments' => []]]]);
    $failed = hr3_eval_score($case, ['error' => 'timeout', 'calls' => []]);
    foreach ([
        [!in_array(false, array_column($good, 'pass'), true), 'A correct answer must pass every check.'],
        [count(array_filter($bad, static fn ($c) => !$c['pass'])) === 4, 'Wrong tool, arguments, content and forbidden text must each fail.'],
        [count($failed) === 1 && !$failed[0]['pass'], 'An error must fail the case.'],
        [hr3_eval_summary([['category' => 'data', 'checks' => $good, 'latency_ms' => 10], ['category' => 'data', 'checks' => $bad, 'latency_ms' => 30]])['pass_rate'] === 50.0, 'The summary must report the case pass rate.'],
    ] as [$condition, $message]) {
        $checks++;
        if (!$condition) {
            throw new LogicException($message);
        }
    }
    return $checks;
}

function hr3_eval_markdown(array $summary, array $rows, string $model, string $fallback): string
{
    $lines = ['# ATIERAbot evaluation', '', 'Model: ' . $model . ($fallback !== '' ? ' (fallback: ' . $fallback . ')' : ''), ''];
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
            $lines[] = '- **' . $row['id'] . '**: ' . $row['question'];
            foreach ($row['checks'] as $check) {
                if (!$check['pass']) {
                    $lines[] = '  - failed: ' . $check['detail'];
                }
            }
        }
    }
    return implode("\n", $lines) . "\n";
}

// ---------------------------------------------------------------------------

$options = ['dry-run' => false, 'no-fallback' => false, 'only' => [], 'delay' => 6];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--dry-run' || $argument === '--no-fallback') {
        $options[substr($argument, 2)] = true;
    } elseif (preg_match('/^--only=([a-z0-9,-]+)$/D', $argument, $m)) {
        $options['only'] = explode(',', $m[1]);
    } elseif (preg_match('/^--delay=(\d{1,3})$/D', $argument, $m)) {
        $options['delay'] = (int) $m[1];
    } else {
        fwrite(STDERR, "Usage: php tools/chatbot-eval.php [--dry-run] [--only=id,id] [--delay=seconds] [--no-fallback]\n");
        exit(1);
    }
}

$dataset = json_decode(file_get_contents($root . '/tests/fixtures/chatbot-eval.json'), true, 64, JSON_THROW_ON_ERROR);
// Cases made from answers people marked Incorrect (Settings → ATIERAbot review; tools/chatbot-review-cases.php).
$reviewed = $root . '/tests/fixtures/chatbot-eval-reviewed.json';
if (is_file($reviewed)) {
    $extra = json_decode(file_get_contents($reviewed), true, 64, JSON_THROW_ON_ERROR);
    $dataset['cases'] = array_merge($dataset['cases'], array_values($extra['cases'] ?? []));
}
// Each evaluation user gets the permissions its role has in the seed, as the live endpoint loads them.
require_once $root . '/tests/fixtures/role-permissions.php';
$dataset['identities'] = array_map('hr3_test_identity', $dataset['identities']);
$basePath = '';
if ($options['dry-run']) {
    echo hr3_eval_self_test($dataset, $basePath) . " chatbot evaluation dataset and scoring checks passed.\n";
    exit(0);
}

require_once $root . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->safeLoad();
$env = static fn (string $name, string $default = ''): string => trim((string) ($_ENV[$name] ?? getenv($name) ?: $default));
$apiKey = $env('GROQ_API_CHATBOT');
if ($apiKey === '') {
    fwrite(STDERR, "GROQ_API_CHATBOT is not set in .env.\n");
    exit(1);
}
$model = $env('GROQ_CHATBOT_MODEL', 'openai/gpt-oss-120b');
$fallback = $options['no-fallback'] ? '' : $env('GROQ_CHATBOT_FALLBACK_MODEL', 'openai/gpt-oss-20b');
if (strtolower($fallback) === 'none') {
    $fallback = '';
}

// Keep the evaluation's rate-limit state apart from live users' (and from the
// web server's file ownership); Groq's own limits still apply.
$stateDirectory = sys_get_temp_dir() . '/hr3-chatbot-eval-' . getmypid();
$_ENV['GROQ_CHATBOT_STATE_DIR'] = $stateDirectory;
putenv('GROQ_CHATBOT_STATE_DIR=' . $stateDirectory);
register_shutdown_function(static function () use ($stateDirectory): void {
    foreach (glob($stateDirectory . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($stateDirectory);
});

$cases = array_values(array_filter($dataset['cases'], static fn ($c) => !$options['only'] || in_array($c['id'], $options['only'], true)));
if (!$cases) {
    fwrite(STDERR, "No matching cases.\n");
    exit(1);
}
$knowledge = new KnowledgeRetriever($root . '/resources/chatbot/knowledge');
$rows = [];
fwrite(STDERR, sprintf("Evaluating %d cases with %s…\n", count($cases), $model));
foreach ($cases as $number => $case) {
    if ($number > 0 && $options['delay'] > 0) {
        sleep($options['delay']);
    }
    $identity = $dataset['identities'][$case['role']];
    [$scope, $definitions] = hr3_eval_definitions($identity, $basePath);
    $row = ['id' => $case['id'], 'category' => $case['category'], 'role' => $case['role'], 'question' => $case['question']];
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $calls = [];
        $client = new GroqClient($apiKey, $model, null, 0, ChatbotProviderBudget::configured($model));
        if ($fallback !== '') {
            $client->withFallback($fallback, ChatbotProviderBudget::configured($fallback));
        }
        $assistant = new ChatbotAssistant(
            $client,
            $knowledge,
            $definitions,
            static function (string $name, array $arguments) use (&$calls, $dataset, $case, $scope, $basePath): array {
                $calls[] = ['name' => $name, 'arguments' => $arguments];
                return hr3_eval_tool_result($dataset, $case, $name, $arguments, $scope, $basePath);
            },
            $basePath
        );
        $started = microtime(true);
        try {
            $answer = $assistant->reply($case['question'], [], $identity);
            $outcome = ['reply' => $answer['reply'], 'intent' => $answer['intent'] ?? null, 'provider' => $answer['provider'] ?? null, 'sources' => $answer['sources'] ?? [], 'calls' => $calls, 'error' => null];
        } catch (GroqRateLimitException $error) {
            if ($attempt < 3) {
                $wait = min(120, $error->retryAfter + 1);
                fwrite(STDERR, "  rate limited, waiting {$wait}s…\n");
                sleep($wait);
                continue;
            }
            $outcome = ['calls' => $calls, 'error' => 'rate limited'];
        } catch (Throwable $error) {
            $outcome = ['calls' => $calls, 'error' => $error->getMessage()];
        }
        break;
    }
    $row += $outcome + ['latency_ms' => (int) round((microtime(true) - $started) * 1000)] + $client->metrics();
    $row['checks'] = hr3_eval_score($case, $outcome);
    $pass = !in_array(false, array_column($row['checks'], 'pass'), true);
    fwrite(STDERR, sprintf("  %s %-28s %5.1fs  %s\n", $pass ? 'PASS' : 'FAIL', $case['id'], $row['latency_ms'] / 1000, implode(', ', array_column($calls, 'name')) ?: '-'));
    $rows[] = $row;
}

$summary = hr3_eval_summary($rows);
$report = ['generated_at' => date(DATE_ATOM), 'model' => $model, 'fallback_model' => $fallback, 'summary' => $summary, 'cases' => $rows];
$directory = $root . '/storage/reports';
if (!is_dir($directory)) {
    mkdir($directory, 0770, true);
}
$file = $directory . '/chatbot-eval-' . date('Ymd-His') . '.json';
file_put_contents($file, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
echo hr3_eval_markdown($summary, $rows, $model, $fallback);
echo "\nFull report: " . substr($file, strlen($root) + 1) . "\n";
