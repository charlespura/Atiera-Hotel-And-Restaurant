<?php

namespace App\Shared\Chatbot;

/** Small server-held conversation hints. They never grant access or replace live lookups. */
final class ChatbotConversation
{
    /** A whole message that only agrees ("yes", "sige po") and carries no topic of its own. */
    private const CONFIRMATION = '/^(?:(?:yes|yep|yeah|ok|okay|sure|sige|oo|opo|go ahead|please|po|nga)[\s,.!]*)+$/iu';

    /**
     * @param  array<int, array<string, mixed>>  $history
     * @return array<string, mixed>
     */
    public static function summary(array $history): array
    {
        foreach (array_reverse($history) as $turn) {
            if (($turn['role'] ?? '') === 'user' && is_array($turn['lookup_context'] ?? null)) {
                return $turn['lookup_context'];
            }
        }

        return [];
    }

    /** @param  array<int, array<string, mixed>>  $history */
    public static function routingQuestion(string $question, array $history): string
    {
        if (! self::confirms($question) && ! preg_match('/^(?:and\b|what about\b|how about\b|paano\b|sa\b|bukas\b|kahapon\b|tomorrow\b|yesterday\b|that\b|those\b|it\b|yes\b|sige\b|deluxe\b)/iu', trim($question))) {
            return $question;
        }
        foreach (array_reverse($history) as $turn) {
            if (($turn['role'] ?? '') === 'user' && is_string($turn['content'] ?? null) && ! self::confirms($turn['content'])) {
                return $question.' Previous topic: '.mb_substr($turn['content'], 0, 300).' '.json_encode(self::summary($history));
            }
        }

        return $question;
    }

    public static function confirms(string $text): bool
    {
        return preg_match(self::CONFIRMATION, trim($text)) === 1;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{tool: string, filters: array<string, mixed>}
     */
    public static function lookup(string $tool, array $arguments): array
    {
        // Only bounded filters, never rows, totals, permissions, identity or executable action tokens.
        $safe = array_intersect_key($arguments, array_flip(['dataset', 'employee_name', 'self_only', 'status', 'start_date', 'end_date', 'order_no', 'department']));
        $safe = array_filter($safe, static fn ($value) => is_bool($value) || (is_string($value) && mb_strlen($value) <= 120));

        return ['tool' => $tool, 'filters' => $safe];
    }
}
