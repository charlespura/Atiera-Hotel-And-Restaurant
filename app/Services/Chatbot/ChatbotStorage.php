<?php

namespace App\Services\Chatbot;

use RuntimeException;

final class ChatbotStorage
{
    public static function directory(): string
    {
        $directory = self::path();

        return self::prepare($directory);
    }

    public static function path(): string
    {
        $configured = trim((string) ($_ENV['GROQ_CHATBOT_STATE_DIR'] ?? getenv('GROQ_CHATBOT_STATE_DIR') ?: ''));

        return $configured !== '' ? $configured : storage_path('chatbot');
    }

    public static function prepare(string $directory): string
    {
        if ($directory[0] !== '/' || is_link($directory) || (! is_dir($directory) && ! @mkdir($directory, 0770, true)) || ! is_writable($directory)) {
            throw new RuntimeException('The chatbot runtime storage is unavailable. Ask an administrator to check its permissions.', 503);
        }

        return rtrim($directory, '/');
    }

    public static function integer(string $name, int $default, int $minimum, int $maximum): int
    {
        $value = $_ENV[$name] ?? getenv($name);

        return is_scalar($value) && preg_match('/^\d{1,9}$/D', (string) $value) ? max($minimum, min($maximum, (int) $value)) : $default;
    }
}
