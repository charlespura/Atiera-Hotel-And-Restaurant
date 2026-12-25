<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Support\Db;
use InvalidArgumentException;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use RuntimeException;

/**
 * Passkeys (WebAuthn, legacy app/System/passkeys.php): Face ID, Touch ID, Windows Hello, an Android screen lock or a
 * security key. Library lbuchs/webauthn; the browser side is public/assets/js/passkeys.js. Binary values travel as
 * base64url strings; the challenge for each ceremony waits in the session.
 */
final class Passkeys
{
    public const TIMEOUT = 120;

    public static function rpId(): string
    {
        return strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) ?: (string) request()->getHost() ?: 'localhost';
    }

    private static function server(): WebAuthn
    {
        return new WebAuthn('ATIERA', self::rpId(), ['android-key', 'android-safetynet', 'apple', 'fido-u2f', 'none', 'packed', 'tpm'], true);
    }

    public static function decode(string $value): string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        if ($decoded === false) {
            throw new InvalidArgumentException('Invalid passkey data.');
        }

        return $decoded;
    }

    public static function encode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    /** The library's options as a PHP value (ByteBuffers become base64url strings). */
    private static function json(mixed $args): mixed
    {
        ByteBuffer::$useBase64UrlEncoding = true;

        return json_decode((string) json_encode($args));
    }

    /** @return list<array<string, mixed>> */
    public static function list(string $userId): array
    {
        return Db::all('SELECT passkey_id, name, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at', [$userId]);
    }

    /**
     * Options for navigator.credentials.create(); the person's existing passkeys are excluded.
     *
     * @param array<string, mixed> $user
     */
    public static function registerOptions(array $user): mixed
    {
        $server = self::server();
        $exclude = array_map(static fn ($row) => self::decode((string) $row['credential_id']), Db::all('SELECT credential_id FROM user_passkeys WHERE user_id = ?', [$user['user_id']]));
        $args = $server->getCreateArgs($user['user_id'], $user['username'], $user['display_name'], self::TIMEOUT, 'required', 'required', null, $exclude);
        $args->publicKey->attestation = 'none';
        session()->put('passkey_register', ['challenge' => base64_encode($server->getChallenge()->getBinaryString()), 'user_id' => $user['user_id'], 'at' => time()]);

        return self::json($args);
    }

    /**
     * Checks the new passkey and saves it. Returns its ID.
     *
     * @param array<mixed> $input
     */
    public static function registerFinish(string $userId, array $input, string $name, string $fallbackName): string
    {
        $state = session()->pull('passkey_register');
        if (! is_array($state) || $state['user_id'] !== $userId || $state['at'] < time() - self::TIMEOUT - 60) {
            throw new RuntimeException('That took too long. Please try again.');
        }
        $data = self::server()->processCreate(
            self::decode((string) ($input['clientDataJSON'] ?? '')),
            self::decode((string) ($input['attestationObject'] ?? '')),
            new ByteBuffer(base64_decode((string) $state['challenge'])),
            true,
            true,
            false
        );
        $passkeyId = bin2hex(random_bytes(16));
        $name = trim((string) preg_replace('/\s+/', ' ', $name)) ?: $fallbackName;
        Db::exec('INSERT INTO user_passkeys (passkey_id, user_id, credential_id, public_key, sign_count, name, aaguid) VALUES (?, ?, ?, ?, ?, ?, ?)', [
            $passkeyId, $userId, self::encode($data->credentialId), $data->credentialPublicKey, (int) $data->signatureCounter,
            mb_substr($name, 0, 80), $data->AAGUID ? bin2hex($data->AAGUID) : null,
        ]);

        return $passkeyId;
    }

    /** Options for navigator.credentials.get(). No account is named: the device offers its passkeys for this site. */
    public static function loginOptions(string $sessionKey = 'passkey_login'): mixed
    {
        $server = self::server();
        $args = $server->getGetArgs([], self::TIMEOUT, true, true, true, true, true, 'required');
        session()->put($sessionKey, ['challenge' => base64_encode($server->getChallenge()->getBinaryString()), 'at' => time()]);

        return self::json($args);
    }

    /**
     * Checks a passkey sign-in. Returns the account's user ID; throws when it is not valid.
     *
     * @param array<mixed> $input
     */
    public static function loginFinish(array $input, string $sessionKey = 'passkey_login'): string
    {
        $state = session()->pull($sessionKey);
        if (! is_array($state) || $state['at'] < time() - self::TIMEOUT - 60) {
            throw new RuntimeException('That took too long. Please try again.');
        }
        $credentialId = self::encode(self::decode((string) ($input['id'] ?? '')));
        $passkey = Db::one('SELECT * FROM user_passkeys WHERE credential_id = ?', [$credentialId]);
        if (! $passkey) {
            throw new RuntimeException('This passkey is not registered. Sign in with your password, then add it in Sign-in & security.');
        }
        $userHandle = (string) ($input['userHandle'] ?? '');
        if ($userHandle !== '' && self::decode($userHandle) !== $passkey['user_id']) {
            throw new RuntimeException('This passkey belongs to a different account.');
        }
        $server = self::server();
        $server->processGet(
            self::decode((string) ($input['clientDataJSON'] ?? '')),
            self::decode((string) ($input['authenticatorData'] ?? '')),
            self::decode((string) ($input['signature'] ?? '')),
            (string) $passkey['public_key'],
            new ByteBuffer(base64_decode((string) $state['challenge'])),
            (int) $passkey['sign_count'],
            true
        );
        Db::exec('UPDATE user_passkeys SET sign_count = ?, last_used_at = NOW() WHERE passkey_id = ?', [(int) ($server->getSignatureCounter() ?? $passkey['sign_count']), $passkey['passkey_id']]);

        return (string) $passkey['user_id'];
    }
}
