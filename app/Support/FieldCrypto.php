<?php

namespace App\Support;

use App\Exceptions\RuleViolation;
use RuntimeException;

/** Reads and writes the existing HR enc:v1 AES-256-GCM field format. */
final class FieldCrypto
{
    private const PREFIX = 'enc:v1:';

    private ?string $key = null;

    public function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || $this->isEncrypted($plain)) {
            return $plain;
        }

        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Could not encrypt the value.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(?string $stored): ?string
    {
        if (!$this->isEncrypted($stored)) {
            return $stored;
        }

        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(
            substr($raw, 28),
            'aes-256-gcm',
            $this->key(),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16),
        );

        return $plain === false ? null : $plain;
    }

    /**
     * @param list<string> $columns
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    public function decryptRow(?array $row, array $columns): ?array
    {
        if ($row === null) {
            return null;
        }

        foreach ($columns as $column) {
            if (array_key_exists($column, $row)) {
                $row[$column] = $this->decrypt($row[$column]);
            }
        }

        return $row;
    }

    public function isEncrypted(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    public function mask(?string $value): string
    {
        return $value ? str_repeat('•', max(0, mb_strlen($value) - 4)) . mb_substr($value, -4) : '—';
    }

    private function key(): string
    {
        if ($this->key !== null) {
            return $this->key;
        }

        $raw = (string) config('atiera.data_key', '');
        if ($raw === '' && is_file(base_path('.env'))) {
            foreach (file(base_path('.env'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                if (preg_match('/^\s*HR_DATA_KEY\s*=\s*["\']?([^"\'\s]+)/', $line, $match)) {
                    $raw = $match[1];
                    break;
                }
            }
        }

        if ($raw === '') {
            throw new RuleViolation(__('Private numbers cannot be saved or read yet, because the encryption key (HR_DATA_KEY) is not set up. Ask the system administrator.'));
        }

        $decoded = base64_decode(preg_replace('/^base64:/', '', $raw), true);
        if ($decoded === false || strlen($decoded) !== 32) {
            throw new RuntimeException('HR_DATA_KEY must be "base64:" followed by 32 random bytes in base64.');
        }

        return $this->key = $decoded;
    }
}