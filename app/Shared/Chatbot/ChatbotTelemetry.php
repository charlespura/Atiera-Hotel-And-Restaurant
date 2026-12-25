<?php

namespace App\Shared\Chatbot;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/** Operational metadata only: no questions, answers, identifiers or HR records. */
final class ChatbotTelemetry
{
    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? ChatbotStorage::path();
    }

    /** @param array<mixed> $event */
    public function record(array $event): bool
    {
        try {
            $directory = ChatbotStorage::prepare($this->directory);
            $safe = ['at' => (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format(DateTimeInterface::ATOM)];
            foreach (['event', 'provider', 'intent', 'scope', 'rating', 'reason', 'limit_source', 'outcome'] as $name) {
                if (is_string($event[$name] ?? null) && preg_match('/^[a-z_]{1,32}$/D', $event[$name])) {
                    $safe[$name] = $event[$name];
                }
            }
            if (is_string($event['response_id'] ?? null) && preg_match('/^[a-f0-9]{32}$/D', $event['response_id'])) {
                $safe['response_id'] = $event['response_id'];
            }
            foreach (['status', 'latency_ms', 'api_calls', 'input_tokens', 'output_tokens', 'fallback_calls', 'cached_tokens'] as $name) {
                if (is_int($event[$name] ?? null)) {
                    $safe[$name] = max(0, $event[$name]);
                }
            }
            $file = $directory.'/events-'.substr($safe['at'], 0, 10).'.jsonl';
            if (is_link($file)) {
                return false;
            }
            $handle = @fopen($file, 'ab');
            if ($handle === false) {
                return false;
            }
            try {
                if (! flock($handle, LOCK_EX)) {
                    return false;
                }
                if ((int) filesize($file) > 33554432) {
                    return false;
                }
                $line = json_encode($safe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";

                return fwrite($handle, $line) === strlen($line) && fflush($handle);
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        } catch (Throwable $error) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    public function report(int $days = 7): array
    {
        $since = (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->modify('-'.(max(1, min(30, $days)) - 1).' days')->format('Y-m-d');
        $counts = ['answers' => 0, 'failures' => 0, 'data_unavailable' => 0, 'limit_errors' => 0, 'direct_answers' => 0, 'api_calls' => 0, 'input_tokens' => 0, 'output_tokens' => 0, 'helpful' => 0, 'incorrect' => 0, 'shared_for_review' => 0, 'fallback_answers' => 0, 'cached_tokens' => 0];
        $latencies = [];
        $reasons = [];
        $limits = [];
        foreach (glob($this->directory.'/events-????-??-??.jsonl') ?: [] as $file) {
            if (is_link($file) || substr(basename($file), 7, 10) < $since) {
                continue;
            }
            $handle = fopen($file, 'rb');
            if ($handle === false) {
                continue;
            }
            try {
                while (($line = fgets($handle, 4096)) !== false) {
                    $row = json_decode($line, true);
                    if (! is_array($row)) {
                        continue;
                    }
                    if (($row['event'] ?? '') === 'feedback') {
                        if (in_array($row['rating'] ?? '', ['helpful', 'incorrect'], true)) {
                            $counts[$row['rating']]++;
                        }

                        continue;
                    }
                    // Why an Incorrect answer was wrong (a fixed list, no text), and whether it was shared for review.
                    if (($row['event'] ?? '') === 'feedback_reason') {
                        $reason = $row['reason'] ?? '';
                        if (is_string($reason) && preg_match('/^[a-z_]{1,32}$/D', $reason)) {
                            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
                        }
                        if (($row['outcome'] ?? '') === 'shared') {
                            $counts['shared_for_review']++;
                        }

                        continue;
                    }
                    if (($row['event'] ?? '') !== 'response') {
                        continue;
                    }
                    if (($row['status'] ?? 500) === 200) {
                        $counts['answers']++;
                        if (($row['provider'] ?? '') === 'system') {
                            $counts['direct_answers']++;
                        }
                        if ((int) ($row['fallback_calls'] ?? 0) > 0) {
                            $counts['fallback_answers']++;
                        }
                    } else {
                        $counts['failures']++;
                    }
                    if (($row['status'] ?? 0) === 429) {
                        $counts['limit_errors']++;
                        $source = $row['limit_source'] ?? 'unknown';
                        if (is_string($source) && preg_match('/^[a-z_]{1,32}$/D', $source)) {
                            $limits[$source] = ($limits[$source] ?? 0) + 1;
                        }
                    }
                    if (($row['outcome'] ?? '') === 'unavailable') {
                        $counts['data_unavailable']++;
                    }
                    foreach (['api_calls', 'input_tokens', 'output_tokens', 'cached_tokens'] as $key) {
                        $counts[$key] += (int) ($row[$key] ?? 0);
                    }
                    $latencies[] = (int) ($row['latency_ms'] ?? 0);
                }
            } finally {
                fclose($handle);
            }
        }
        sort($latencies);
        $percentile = static fn (float $p): ?int => $latencies ? $latencies[max(0, (int) ceil(count($latencies) * $p) - 1)] : null;
        ksort($reasons);

        return ['since' => $since] + $counts + ['limit_sources' => $limits, 'incorrect_reasons' => $reasons, 'latency_p50_ms' => $percentile(.5), 'latency_p95_ms' => $percentile(.95)];
    }
}
