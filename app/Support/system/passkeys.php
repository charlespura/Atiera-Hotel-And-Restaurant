<?php

/**
 * Passkeys (WebAuthn): sign in with Face ID, Touch ID, Windows Hello, an Android screen lock or a security key.
 * A passkey proves two things at once (this device, and the person's fingerprint, face or PIN on it), so signing in
 * with one needs no password, no email code and no authenticator code.
 *
 * Library: lbuchs/webauthn (composer). The browser side is public/assets/js/passkeys.js.
 * Binary values travel as base64url strings; the challenge for each ceremony waits in the session.
 * Works on https sites and on http://localhost (browsers allow passkeys nowhere else).
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/login-security.php';
require_once APP_ROOT . '/vendor/autoload.php';

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;

const APP_PASSKEY_TIMEOUT = 120; // seconds the browser waits for the person

/** The site's host name: BASE_URL in .env, else this request's host in local mode (see app_app_origin()). */
function app_passkey_rp_id(): string
{
    return strtolower((string) parse_url(app_app_origin(), PHP_URL_HOST)) ?: 'localhost';
}

function app_passkey_server(): WebAuthn
{
    // Every attestation format is accepted; we ask browsers for none (no make-and-model prompt, nothing to check).
    return new WebAuthn('ATIERA', app_passkey_rp_id(), ['android-key', 'android-safetynet', 'apple', 'fido-u2f', 'none', 'packed', 'tpm'], true);
}

function app_passkey_b64url_decode(string $value): string
{
    $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
    if ($decoded === false) {
        throw new InvalidArgumentException('Invalid passkey data.');
    }
    return $decoded;
}

function app_passkey_b64url(string $binary): string
{
    return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
}

/** Encodes the library's options (ByteBuffers become base64url strings). */
function app_passkey_json($args): string
{
    ByteBuffer::$useBase64UrlEncoding = true;
    return json_encode($args);
}

function app_passkey_list(mysqli $db, string $userId): array
{
    return app_auth_all($db, 'SELECT passkey_id, name, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at', [$userId]);
}

/** Options for navigator.credentials.create(). The person's existing passkeys are excluded (no duplicates on one device). */
function app_passkey_register_options(mysqli $db, array $user): string
{
    $server = app_passkey_server();
    $exclude = array_map(
        static fn ($row) => app_passkey_b64url_decode($row['credential_id']),
        app_auth_all($db, 'SELECT credential_id FROM user_passkeys WHERE user_id = ?', [$user['user_id']])
    );
    $args = $server->getCreateArgs($user['user_id'], $user['username'], $user['display_name'], APP_PASSKEY_TIMEOUT, 'required', 'required', null, $exclude);
    $args->publicKey->attestation = 'none';
    $_SESSION['passkey_register'] = ['challenge' => $server->getChallenge()->getBinaryString(), 'user_id' => $user['user_id'], 'at' => time()];
    return app_passkey_json($args);
}

/** Checks the new passkey and saves it. Returns its ID. */
function app_passkey_register_finish(mysqli $db, string $userId, array $input, string $name): string
{
    $state = $_SESSION['passkey_register'] ?? null;
    unset($_SESSION['passkey_register']);
    if (!is_array($state) || $state['user_id'] !== $userId || $state['at'] < time() - APP_PASSKEY_TIMEOUT - 60) {
        throw new RuntimeException('That took too long. Please try again.');
    }
    $data = app_passkey_server()->processCreate(
        app_passkey_b64url_decode((string) ($input['clientDataJSON'] ?? '')),
        app_passkey_b64url_decode((string) ($input['attestationObject'] ?? '')),
        new ByteBuffer($state['challenge']),
        true,
        true,
        false
    );
    $passkeyId = bin2hex(random_bytes(16));
    $name = trim(preg_replace('/\s+/', ' ', $name)) ?: app_auth_device_label();
    app_auth_run($db, 'INSERT INTO user_passkeys (passkey_id, user_id, credential_id, public_key, sign_count, name, aaguid) VALUES (?, ?, ?, ?, ?, ?, ?)', [
        $passkeyId, $userId, app_passkey_b64url($data->credentialId), $data->credentialPublicKey, (int) $data->signatureCounter,
        mb_substr($name, 0, 80), $data->AAGUID ? bin2hex($data->AAGUID) : null,
    ]);
    return $passkeyId;
}

/** Options for navigator.credentials.get(). No account is named: the device offers its passkeys for this site. */
function app_passkey_login_options(): string
{
    $server = app_passkey_server();
    $args = $server->getGetArgs([], APP_PASSKEY_TIMEOUT, true, true, true, true, true, 'required');
    $_SESSION['passkey_login'] = ['challenge' => $server->getChallenge()->getBinaryString(), 'at' => time()];
    return app_passkey_json($args);
}

/** Checks a passkey sign-in. Returns the account's user ID; throws when it is not valid. */
function app_passkey_login_finish(mysqli $db, array $input): string
{
    $state = $_SESSION['passkey_login'] ?? null;
    unset($_SESSION['passkey_login']);
    if (!is_array($state) || $state['at'] < time() - APP_PASSKEY_TIMEOUT - 60) {
        throw new RuntimeException('That took too long. Please try again.');
    }
    $credentialId = app_passkey_b64url(app_passkey_b64url_decode((string) ($input['id'] ?? '')));
    $passkey = app_auth_one($db, 'SELECT * FROM user_passkeys WHERE credential_id = ?', [$credentialId]);
    if (!$passkey) {
        throw new RuntimeException('This passkey is not registered. Sign in with your password, then add it in Sign-in & security.');
    }
    $userHandle = (string) ($input['userHandle'] ?? '');
    if ($userHandle !== '' && app_passkey_b64url_decode($userHandle) !== $passkey['user_id']) {
        throw new RuntimeException('This passkey belongs to a different account.');
    }
    $server = app_passkey_server();
    $server->processGet(
        app_passkey_b64url_decode((string) ($input['clientDataJSON'] ?? '')),
        app_passkey_b64url_decode((string) ($input['authenticatorData'] ?? '')),
        app_passkey_b64url_decode((string) ($input['signature'] ?? '')),
        $passkey['public_key'],
        new ByteBuffer($state['challenge']),
        (int) $passkey['sign_count'],
        true
    );
    app_auth_exec(
        $db,
        'UPDATE user_passkeys SET sign_count = ?, last_used_at = NOW() WHERE passkey_id = ?',
        [(int) ($server->getSignatureCounter() ?? $passkey['sign_count']), $passkey['passkey_id']]
    );
    return $passkey['user_id'];
}
