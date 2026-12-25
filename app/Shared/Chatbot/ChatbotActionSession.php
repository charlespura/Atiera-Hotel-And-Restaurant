<?php

namespace App\Shared\Chatbot;

use InvalidArgumentException;

/** Browser tokens reference immutable previews held in the authenticated session. */
final class ChatbotActionSession
{
    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $identity
     * @param array<mixed> $proposal
     * @return array<string, mixed>
     */
    public static function issue(array &$session, array $identity, array $proposal, ?int $now = null): array
    {
        $now = $now ?? time();
        $items = array_filter($session['chatbot_actions'] ?? [], static fn ($entry) => ($entry['expires'] ?? 0) > $now);
        $token = bin2hex(random_bytes(16));
        $items[$token] = ['user_id' => (string) $identity['user_id'], 'employee_id' => (string) $identity['employee_id'],
            'proposal' => $proposal, 'expires' => $now + 600];
        $session['chatbot_actions'] = array_slice($items, -10, null, true);

        return ['token' => $token, 'summary' => $proposal['summary'], 'expires_at' => $now + 600];
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $identity
     * @return array<mixed>
     */
    public static function proposal(array $session, array $identity, string $token, ?int $now = null): array
    {
        $entry = $session['chatbot_actions'][$token] ?? null;
        if (! preg_match('/^[a-f0-9]{32}$/D', $token) || ! is_array($entry) || ($entry['expires'] ?? 0) <= ($now ?? time()) ||
            ($entry['user_id'] ?? '') !== (string) $identity['user_id'] || ($entry['employee_id'] ?? '') !== (string) $identity['employee_id']) {
            throw new InvalidArgumentException('This action expired or belongs to another login. Ask for a new preview.');
        }

        return $entry['proposal'];
    }
}
