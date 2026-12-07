<?php

/**
 * Encryption at rest for sensitive HR fields: government ID numbers (SSS, PhilHealth, Pag-IBIG, TIN),
 * bank account numbers and applicant ID numbers.
 *
 * AES-256-GCM (OpenSSL) with the key HR_DATA_KEY in .env ("base64:" + 32 random bytes).
 * Stored values look like "enc:v1:<base64 of iv|tag|ciphertext>". A value without that prefix is
 * old plain text and is returned unchanged, so rows keep working until
 * tools/encrypt-sensitive-data.php converts them.
 *
 * Keep HR_DATA_KEY with the database backups: without it the encrypted numbers cannot be read.
 * The production server needs the same key as the database it uses.
 */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';

const HR_CRYPTO_PREFIX = 'enc:v1:';

/** The 32-byte data key from .env (cached). */
function hr_crypto_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    $raw = $_ENV['HR_DATA_KEY'] ?? getenv('HR_DATA_KEY') ?: null;
    if (!$raw && is_file(APP_ROOT . '/.env')) {
        // Read the one line directly so encryption does not depend on Dotenv being loaded.
        foreach (file(APP_ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/^\s*HR_DATA_KEY\s*=\s*["\']?([^"\'\s]+)/', $line, $match)) {
                $raw = $match[1];
                break;
            }
        }
    }
    if (!$raw) {
        throw new RuntimeException('HR_DATA_KEY is missing from .env. Run: php tools/encrypt-sensitive-data.php --init');
    }
    $decoded = base64_decode(preg_replace('/^base64:/', '', $raw), true);
    if ($decoded === false || strlen($decoded) !== 32) {
        throw new RuntimeException('HR_DATA_KEY must be "base64:" followed by 32 random bytes in base64.');
    }
    return $key = $decoded;
}

function hr_is_encrypted(?string $value): bool
{
    return $value !== null && str_starts_with($value, HR_CRYPTO_PREFIX);
}

/** Encrypt a value for storage. Empty stays empty; an already encrypted value is returned as is. */
function hr_encrypt(?string $plain): ?string
{
    if ($plain === null || $plain === '' || hr_is_encrypted($plain)) {
        return $plain;
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', hr_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false) {
        throw new RuntimeException('Could not encrypt the value.');
    }
    return HR_CRYPTO_PREFIX . base64_encode($iv . $tag . $cipher);
}

/** Decrypt a stored value. Old plain-text values are returned unchanged; a damaged value returns null. */
function hr_decrypt(?string $stored): ?string
{
    if (!hr_is_encrypted($stored)) {
        return $stored;
    }
    $raw = base64_decode(substr($stored, strlen(HR_CRYPTO_PREFIX)), true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hr_crypto_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) {
        error_log('hr_decrypt: value could not be decrypted (wrong HR_DATA_KEY or damaged data).');
        return null;
    }
    return $plain;
}

/** Decrypt the given columns of a row (null rows stay null). */
function hr_decrypt_row(?array $row, array $columns): ?array
{
    if ($row === null) {
        return null;
    }
    foreach ($columns as $column) {
        if (array_key_exists($column, $row)) {
            $row[$column] = hr_decrypt($row[$column]);
        }
    }
    return $row;
}

/** "•••••6789": the last 4 characters only. */
function hr_mask(?string $value): string
{
    return $value ? str_repeat('•', max(0, mb_strlen($value) - 4)) . mb_substr($value, -4) : '—';
}
