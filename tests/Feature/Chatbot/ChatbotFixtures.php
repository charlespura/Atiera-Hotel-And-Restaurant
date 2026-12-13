<?php

namespace Tests\Feature\Chatbot;

/**
 * The permissions of the test roles (resources/chatbot/eval/role-permissions.php, copied from the seeded RBAC).
 * The live chatbot always loads a user's permissions; role names never grant access, so the chatbot tests that
 * describe a user by role get these permissions through identity().
 */
final class ChatbotFixtures
{
    /** @return array<string, list<string>> */
    public static function permissions(): array
    {
        static $permissions = null;

        return $permissions ??= require dirname(__DIR__, 3).'/resources/chatbot/eval/role-permissions.php';
    }

    /** The identity with the permissions its role has in the seed (kept when the fixture already sets them). */
    public static function identity(array $identity): array
    {
        return $identity + ['permissions' => self::permissions()[$identity['role'] ?? 'Employee'] ?? []];
    }
}
