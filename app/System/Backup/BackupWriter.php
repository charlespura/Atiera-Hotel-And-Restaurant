<?php

namespace App\System\Backup;

use RuntimeException;

/**
 * Writes an encrypted, gzip-compressed backup file (legacy BackupWriter in app/System/backup.php). Format:
 * MAGIC + 8-byte key fingerprint, then chunks [4-byte length][1-byte last flag][12-byte nonce][16-byte tag][ciphertext]
 * of at most 1 MB of gzip data each, every chunk authenticated with the fingerprint, its number and its flag.
 */
final class BackupWriter
{
    /** @var resource */
    private $file;

    private \DeflateContext $deflate;

    private string $keyId;

    private string $buffer = '';

    private int $index = 0;

    public int $sqlBytes = 0;

    public function __construct(string $path, private string $key)
    {
        $file = @fopen($path, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot create the backup file '.basename($path).'.');
        }
        $this->file = $file;
        $this->keyId = Backup::keyId($key);
        $deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        if ($deflate === false) {
            throw new RuntimeException('The backup could not be compressed.');
        }
        $this->deflate = $deflate;
        $this->put(Backup::MAGIC.$this->keyId);
    }

    public function write(string $sql): void
    {
        $this->sqlBytes += strlen($sql);
        $this->buffer .= deflate_add($this->deflate, $sql, ZLIB_NO_FLUSH);
        while (strlen($this->buffer) >= Backup::CHUNK_BYTES) {
            $this->chunk(substr($this->buffer, 0, Backup::CHUNK_BYTES), false);
            $this->buffer = substr($this->buffer, Backup::CHUNK_BYTES);
        }
    }

    public function close(): void
    {
        $this->buffer .= deflate_add($this->deflate, '', ZLIB_FINISH);
        while (strlen($this->buffer) > Backup::CHUNK_BYTES) {
            $this->chunk(substr($this->buffer, 0, Backup::CHUNK_BYTES), false);
            $this->buffer = substr($this->buffer, Backup::CHUNK_BYTES);
        }
        $this->chunk($this->buffer, true);
        $this->buffer = '';
        if (! fflush($this->file) || ! fclose($this->file)) {
            throw new RuntimeException('The backup file could not be saved completely. Is the disk full?');
        }
    }

    private function chunk(string $data, bool $last): void
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($data, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, Backup::chunkAad($this->keyId, $this->index, $last), 16);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed (OpenSSL).');
        }
        $this->put(pack('N', strlen($cipher)).($last ? "\1" : "\0").$nonce.$tag.$cipher);
        $this->index++;
    }

    private function put(string $bytes): void
    {
        if (fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The backup file could not be written. Is the disk full?');
        }
    }
}
