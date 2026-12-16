<?php

namespace App\Services\Chatbot;

use App\Support\Db;

/** The chat panel's saved conversation, one row per message. */
final class ChatHistory
{
    /** @return array<int, array<string, mixed>> sender, message and time, oldest first */
    public function forEmployee(string $employeeId): array
    {
        return Db::all('SELECT sender, message, created_at FROM chat_history WHERE employee_id = ? ORDER BY created_at ASC', [$employeeId]);
    }

    public function add(string $employeeId, string $sender, string $message): void
    {
        Db::exec('INSERT INTO chat_history (employee_id, sender, message, date_used) VALUES (?, ?, ?, ?)', [$employeeId, $sender, $message, now()->toDateString()]);
    }
}
