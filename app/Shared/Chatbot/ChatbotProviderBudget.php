<?php

namespace App\Shared\Chatbot;

use InvalidArgumentException;
use RuntimeException;

/** File-locked budgets, expiring leases and a short FIFO queue shared by PHP workers. */
final class ChatbotProviderBudget
{
    private string $file;

    private string $directory;

    /** @var array<string, int> */
    private array $limits = [];

    /** @var callable(): float */
    private $now;

    /** @param array<string, mixed> $limits */
    public function __construct(string $directory, string $group, array $limits = [], ?callable $now = null)
    {
        $this->file = rtrim($directory, '/').'/budget-'.hash('sha256', $group).'.json';
        $this->directory = $directory;
        $limits += ['rpm' => 20, 'tpm' => 6000, 'concurrent' => 2, 'queue' => 4, 'wait_ms' => 1500];
        foreach ($limits as $name => $value) {
            if (! is_int($value) || $value < ($name === 'tpm' ? 0 : 1)) {
                throw new InvalidArgumentException('Invalid chatbot budget.');
            }
            $this->limits[$name] = $value;
        }
        $this->now = $now ?? static fn (): float => microtime(true);
    }

    public static function configured(string $model): self
    {
        return new self(ChatbotStorage::path(), $model, [
            'rpm' => ChatbotStorage::integer('GROQ_CHATBOT_RPM', 10, 1, 10000),
            // Account/model allowances differ. Use provider feedback by default;
            // an explicit nonzero TPM remains a hard local spending ceiling.
            'tpm' => ChatbotStorage::integer('GROQ_CHATBOT_TPM', 0, 0, 10000000),
            'concurrent' => ChatbotStorage::integer('GROQ_CHATBOT_CONCURRENT', 2, 1, 10),
            'queue' => ChatbotStorage::integer('GROQ_CHATBOT_QUEUE', 4, 1, 20),
            'wait_ms' => ChatbotStorage::integer('GROQ_CHATBOT_QUEUE_WAIT_MS', 1500, 50, 3000),
        ]);
    }

    public function acquire(int $tokens): string
    {
        return $this->reserve($tokens, $tokens)['lease'];
    }

    /**
     * Keep enough room for an answer without reserving unused maximum output.
     *
     * @return array<string, mixed>
     */
    public function acquireCompletion(int $inputTokens, int $maxOutputTokens): array
    {
        if ($inputTokens < 1 || $maxOutputTokens < 1) {
            throw new InvalidArgumentException('Invalid chatbot token reservation.');
        }
        $reservation = $this->reserve($inputTokens + $maxOutputTokens, $inputTokens + min(256, $maxOutputTokens));

        return ['lease' => $reservation['lease'], 'max_completion_tokens' => $reservation['tokens'] - $inputTokens];
    }

    /** @return array<mixed> */
    private function reserve(int $tokens, int $minimumTokens): array
    {
        if ($minimumTokens < 1 || $tokens < $minimumTokens) {
            throw new InvalidArgumentException('Invalid chatbot token reservation.');
        }
        if ($this->limits['tpm'] > 0 && $minimumTokens > $this->limits['tpm']) {
            throw new RuntimeException('This question exceeds the configured AI token budget. Ask a shorter question or use a quick action.', 422);
        }
        $ticket = bin2hex(random_bytes(16));
        $deadline = microtime(true) + $this->limits['wait_ms'] / 1000;
        do {
            $decision = $this->mutate(function (array &$state) use ($ticket, $tokens, $minimumTokens): array {
                $now = ($this->now)();
                $this->prune($state, $now);
                if (($state['cooldown_until'] ?? 0) > $now) {
                    unset($state['waiting'][$ticket]);

                    return ['retry' => (int) ceil($state['cooldown_until'] - $now), 'source' => 'provider'];
                }
                $requests = $state['requests'];
                $used = array_sum(array_column($requests, 'tokens'));
                $available = $this->limits['tpm'] > 0 ? $this->limits['tpm'] - $used : PHP_INT_MAX;
                if (count($requests) >= $this->limits['rpm'] || $available < $minimumTokens) {
                    unset($state['waiting'][$ticket]);

                    return ['retry' => max(1, (int) ceil(($requests[0]['at'] ?? $now) + 60 - $now)), 'source' => 'budget'];
                }
                if (! isset($state['waiting'][$ticket])) {
                    if (count($state['waiting']) >= $this->limits['queue']) {
                        return ['retry' => 2, 'source' => 'queue'];
                    }
                    $state['waiting'][$ticket] = $now + $this->limits['wait_ms'] / 1000 + 1;
                }
                if (array_key_first($state['waiting']) === $ticket && count($state['active']) < $this->limits['concurrent']) {
                    unset($state['waiting'][$ticket]);
                    $state['active'][$ticket] = $now + 30;
                    $reserved = max(1, min($tokens, $available));
                    $state['requests'][] = ['id' => $ticket, 'at' => $now, 'tokens' => $reserved];

                    return ['lease' => $ticket, 'tokens' => $reserved];
                }

                return [];
            });
            if (isset($decision['lease'])) {
                return $decision;
            }
            if (isset($decision['retry'])) {
                throw new GroqRateLimitException($decision['retry'], $decision['source']);
            }
            if (microtime(true) < $deadline) {
                usleep(50000);
            }
        } while (microtime(true) < $deadline);
        $this->mutate(static function (array &$state) use ($ticket): void {
            unset($state['waiting'][$ticket]);
        });
        throw new GroqRateLimitException(2, 'queue');
    }

    /** @param array<mixed> $response */
    public function release(string $lease, array $response = [], ?int $actualTokens = null): void
    {
        $this->mutate(function (array &$state) use ($lease, $response, $actualTokens): void {
            $now = ($this->now)();
            $this->prune($state, $now);
            unset($state['active'][$lease]);
            if ($actualTokens !== null && $actualTokens >= 0) {
                foreach ($state['requests'] as &$request) {
                    if ($request['id'] === $lease) {
                        $request['tokens'] = $actualTokens;
                    }
                }
                unset($request);
            }
            $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
            $delay = 0;
            if (($response['status'] ?? 0) === 429) {
                $raw = $headers['retry-after'] ?? '';
                $delay = is_string($raw) && preg_match('/^\d{1,6}$/D', $raw) ? max(1, min(86400, (int) $raw)) : 60;
            }
            foreach (['requests', 'tokens'] as $kind) {
                $remaining = $headers['x-ratelimit-remaining-'.$kind] ?? null;
                if (is_string($remaining) && preg_match('/^\d{1,12}$/D', $remaining)) {
                    $state['remaining_'.$kind] = (int) $remaining;
                    if ((int) $remaining === 0) {
                        $delay = max($delay, self::duration($headers['x-ratelimit-reset-'.$kind] ?? ''));
                    }
                }
            }
            if ($delay > 0) {
                $state['cooldown_until'] = max($state['cooldown_until'] ?? 0, $now + $delay);
            }
        });
    }

    private static function duration(mixed $value): int
    {
        if (! is_string($value) || $value === '' || strlen($value) > 80 || ! preg_match('/^(?:(\d+(?:\.\d+)?)h)?(?:(\d+(?:\.\d+)?)m)?(?:(\d+(?:\.\d+)?)s)?$/D', $value, $m)) {
            return 60;
        }

        return max(1, min(86400, (int) ceil((float) ($m[1] ?? 0) * 3600 + (float) ($m[2] ?? 0) * 60 + (float) ($m[3] ?? 0))));
    }

    /** @param array<mixed> $state */
    private function prune(array &$state, float $now): void
    {
        $state['requests'] = array_values(array_filter($state['requests'] ?? [], static fn ($r) => $r['at'] > $now - 60));
        $state['active'] = array_filter($state['active'] ?? [], static fn ($expiry) => $expiry > $now);
        $state['waiting'] = array_filter($state['waiting'] ?? [], static fn ($expiry) => $expiry > $now);
    }

    private function mutate(callable $callback): mixed
    {
        ChatbotStorage::prepare($this->directory);
        if (is_link($this->file)) {
            throw new RuntimeException('The AI coordinator is unavailable. Please use a quick action.', 503);
        }
        $handle = @fopen($this->file, 'c+');
        if ($handle === false) {
            throw new RuntimeException('The AI coordinator is unavailable. Please use a quick action.', 503);
        }
        try {
            if (! flock($handle, LOCK_EX)) {
                throw new RuntimeException('The AI coordinator is unavailable. Please use a quick action.', 503);
            }
            $raw = stream_get_contents($handle);
            $state = $raw === '' ? [] : json_decode($raw, true);
            if (! is_array($state)) {
                throw new RuntimeException('The AI coordinator needs maintenance. Please use a quick action.', 503);
            }
            $result = $callback($state);
            $json = json_encode($state, JSON_THROW_ON_ERROR);
            rewind($handle);
            if (! ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json) || ! fflush($handle)) {
                throw new RuntimeException('The AI coordinator is unavailable. Please use a quick action.', 503);
            }

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
