<?php

/**
 * Permissions of the test roles, copied from the seeded RBAC (role_permissions) on 2026-11-30.
 * The live chatbot endpoint always loads a user's permissions (AssistantController); role names never grant access,
 * so chatbot fixtures that describe a user by role get these permissions through hr3_test_identity().
 * The list itself is resources/chatbot/eval/role-permissions.php (also used by php artisan chatbot:eval).
 */
define('HR3_TEST_ROLE_PERMISSIONS', require dirname(__DIR__, 3) . '/resources/chatbot/eval/role-permissions.php');

/** The identity with the permissions its role has in the seed (kept when the fixture already sets them). */
function hr3_test_identity(array $identity): array
{
    return $identity + ['permissions' => HR3_TEST_ROLE_PERMISSIONS[$identity['role'] ?? 'Employee'] ?? []];
}
