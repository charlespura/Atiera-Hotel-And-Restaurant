<?php
require __DIR__ . '/../app/Services/Chatbot/GroqClient.php';
require __DIR__ . '/../app/Services/Chatbot/ChatbotTelemetry.php';
$checks = 0;
$check = static function (bool $pass, string $message) use (&$checks): void { $checks++; if (!$pass) throw new LogicException($message); };
$directory = sys_get_temp_dir() . '/hr3-budget-' . bin2hex(random_bytes(6));
mkdir($directory);
$now = 1000.0;
$clock = static function () use (&$now): float { return $now; };
$limited = static function (callable $action, string $source) use ($check): GroqRateLimitException {
    try { $action(); throw new LogicException('A shared limit was ignored.'); }
    catch (GroqRateLimitException $error) { $check($error->limitSource === $source, 'Wrong shared limit source.'); return $error; }
};
try {
    $one = new ChatbotProviderBudget($directory, 'rpm', ['rpm' => 1], $clock);
    $two = new ChatbotProviderBudget($directory, 'rpm', ['rpm' => 1], $clock);
    $lease = $one->acquire(1000);
    $one->release($lease, [], 10);
    $error = $limited(static fn() => $two->acquire(1000), 'budget');
    $check($error->retryAfter === 60, 'Request budgets must be shared across service instances.');
    $now += 61;
    $lease = $two->acquire(1000); $two->release($lease);

    $a = new ChatbotProviderBudget($directory, 'tokens', ['tpm' => 2000], $clock);
    $b = new ChatbotProviderBudget($directory, 'tokens', ['tpm' => 2000], $clock);
    $lease = $a->acquire(1500);
    $limited(static fn() => $b->acquire(1000), 'budget');
    $a->release($lease, [], 100);
    $lease = $b->acquire(1500); $b->release($lease, [], 100);
    $check(true, 'Reported usage releases unused reservations.');

    $a = new ChatbotProviderBudget($directory, 'cooldown', [], $clock);
    $b = new ChatbotProviderBudget($directory, 'cooldown', [], $clock);
    $lease = $a->acquire(100);
    $a->release($lease, ['status' => 429, 'headers' => ['retry-after' => '23']]);
    $error = $limited(static fn() => $b->acquire(100), 'provider');
    $check($error->retryAfter === 23, 'A provider cooldown must apply to another employee session.');
    $now += 24;
    $lease = $b->acquire(100);
    $b->release($lease, ['status' => 200, 'headers' => ['x-ratelimit-remaining-requests' => '0', 'x-ratelimit-reset-requests' => '2m3.5s']]);
    $error = $limited(static fn() => $a->acquire(100), 'provider');
    $check($error->retryAfter === 124, 'Daily request exhaustion must honor the provider reset duration.');
    $noReset = new ChatbotProviderBudget($directory, 'missing-reset', [], $clock);
    $lease = $noReset->acquire(100);
    $noReset->release($lease, ['status' => 200, 'headers' => ['x-ratelimit-remaining-tokens' => '0']]);
    $error = $limited(static fn() => $noReset->acquire(100), 'provider');
    $check($error->retryAfter === 60, 'Missing reset headers must use the safe cooldown default.');

    $a = new ChatbotProviderBudget($directory, 'concurrency', ['concurrent' => 1, 'wait_ms' => 80], $clock);
    $b = new ChatbotProviderBudget($directory, 'concurrency', ['concurrent' => 1, 'wait_ms' => 80], $clock);
    $lease = $a->acquire(100);
    $started = microtime(true);
    $limited(static fn() => $b->acquire(100), 'queue');
    $check(microtime(true) - $started < 1, 'Queued work must not wait indefinitely.');
    $a->release($lease);
    $lease = $b->acquire(100); $b->release($lease);
    $check(true, 'Expired queue tickets must not block the next request.');

    $a = new ChatbotProviderBudget($directory, 'crash', ['concurrent' => 1, 'wait_ms' => 50], $clock);
    $lease = $a->acquire(100);
    $now += 31;
    $replacement = $a->acquire(100); $a->release($replacement);
    $check($lease !== $replacement, 'A crashed worker lease must expire.');

    $budget = new ChatbotProviderBudget($directory, 'client', ['concurrent' => 1, 'wait_ms' => 50]);
    $client = new GroqClient('offline-key', 'offline-model', static function () { throw new RuntimeException('PRIVATE_DETAIL'); }, 0, $budget);
    try { $client->complete([['role' => 'user', 'content' => 'Example']]); } catch (RuntimeException $error) {
        $check($error->getCode() === 502 && !str_contains($error->getMessage(), 'PRIVATE_DETAIL'), 'Provider failures must remain safe.');
    }
    $lease = $budget->acquire(100); $budget->release($lease);
    $check($client->metrics()['api_calls'] === 1, 'Failed provider attempts must be counted and release their lease.');

    $telemetry = new ChatbotTelemetry($directory);
    $id = str_repeat('a', 32);
    $check($telemetry->record(['event' => 'response', 'response_id' => $id, 'status' => 200, 'provider' => 'system', 'latency_ms' => 10, 'api_calls' => 0, 'question' => 'PRIVATE_QUESTION', 'user_id' => 'PRIVATE_USER', 'reply' => 'PRIVATE_ANSWER']), 'Response metadata should be saved.');
    $telemetry->record(['event' => 'response', 'status' => 429, 'latency_ms' => 100, 'api_calls' => 1, 'input_tokens' => 12, 'output_tokens' => 4]);
    $telemetry->record(['event' => 'feedback', 'response_id' => $id, 'rating' => 'helpful']);
    $report = $telemetry->report();
    $check($report['answers'] === 1 && $report['failures'] === 1 && $report['limit_errors'] === 1 && $report['direct_answers'] === 1 && $report['helpful'] === 1 && $report['api_calls'] === 1, 'Quality reports must aggregate answers, failures, votes and usage.');
    $check($report['latency_p50_ms'] === 10 && $report['latency_p95_ms'] === 100, 'Latency percentiles must include failed requests.');
    foreach (glob($directory . '/events-*') as $file) $check(!str_contains(file_get_contents($file), 'PRIVATE_'), 'Telemetry must never store prompts, replies or user identifiers.');
} finally { foreach (glob($directory . '/*') as $file) unlink($file); rmdir($directory); }
echo $checks . " shared chatbot budget and telemetry checks passed.\n";
