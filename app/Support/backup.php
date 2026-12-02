<?php
/**
 * Database backups of atiera_db: the daily job (tools/cron/backup_database.php), the restore tool
 * (tools/backup_restore.php) and Settings → Monitoring & Maintenance (Back up now, Test restore, download).
 *
 * What a backup is
 *   A complete SQL dump (every table with its rows, the view and the triggers) written by PHP through mysqli
 *   inside one consistent snapshot, so it also works on shared hosting where mysqldump or exec() is blocked.
 *   It is gzip-compressed and encrypted with AES-256-GCM, because it holds employee, payroll and guest data.
 *   Key: BACKUP_KEY in .env ("base64:" + 32 random bytes), or HR_DATA_KEY when BACKUP_KEY is not set.
 *   Keep a copy of that key somewhere other than the server: without it no backup can be read.
 *
 * Where and how many
 *   storage/backups/daily/       one copy per run; the newest 14 are kept
 *   storage/backups/weekly/      the first copy of each week (Monday to Sunday); the newest 8 are kept
 *   storage/backups/status.json  the last backup and the last restore test, shown on the status pages
 *
 * File format (.sql.gz.enc)
 *   "ATIERABK1\n" + an 8-byte key fingerprint, then chunks of
 *   [4-byte length][1-byte "last chunk" flag][12-byte nonce][16-byte tag][ciphertext] holding 1 MB of gzip data each.
 *   Every chunk is authenticated together with the fingerprint, its number and its flag, so a chunk cannot be
 *   swapped, dropped or cut off without the restore noticing.
 *   Inside is plain SQL. Every statement is followed by the line "-- atiera:end", so the restore runs one
 *   statement at a time without parsing SQL (standard tools read those lines as comments). The last line is
 *   "-- atiera:manifest {json}" with the row count of every table, which the restore test compares.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once __DIR__ . '/env.php';

date_default_timezone_set('Asia/Manila'); // file names and times in Manila time, like the rest of the system

const BACKUP_MAGIC = "ATIERABK1\n";
const BACKUP_CHUNK_BYTES = 1048576;
const BACKUP_STATEMENT_END = '-- atiera:end';
const BACKUP_MANIFEST_PREFIX = '-- atiera:manifest ';
const BACKUP_KEEP_DAILY = 14;
const BACKUP_KEEP_WEEKLY = 8;
// One INSERT stays far below the smallest max_allowed_packet a host is likely to have (1 MB).
const BACKUP_INSERT_BYTES = 262144;
const BACKUP_FILE_PATTERN = '/^[A-Za-z0-9_$-]+-\d{4}-\d{2}-\d{2}_\d{6}\.sql\.gz\.enc$/';

/* ----------------------------------------------------------------------------------------------
 * Settings, key, folders
 * -------------------------------------------------------------------------------------------- */

function backup_dir(string $sub = ''): string
{
    return hr3_storage_path('backups' . ($sub === '' ? '' : '/' . $sub));
}

/** Database settings from config/database/connection.php: host, user, pass, db. */
function backup_config(): array
{
    $hr3DbConfigOnly = true;
    return require HR3_ROOT . '/config/database/connection.php';
}

/** A connection with the session settings every dump and restore uses. $database '' = no default database. */
function backup_connect(?string $database = null): mysqli
{
    // A separate connection on purpose (config/database/connection.php): dumps stream long unbuffered reads
    // and restores may target another database, which must not disturb the page's shared connection.
    backup_config(); // loads config/database/connection.php
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = hr3_db_open($database);
    // TIMESTAMP values are read and written in UTC, so a restore on a server in another time zone keeps them.
    $db->query("SET time_zone = '+00:00'");
    return $db;
}

/** The 32-byte encryption key: BACKUP_KEY, else HR_DATA_KEY. */
function backup_key(): string
{
    foreach (['BACKUP_KEY', 'HR_DATA_KEY'] as $name) {
        $value = trim((string) hr3_env($name, ''));
        if ($value === '') {
            continue;
        }
        $raw = strncmp($value, 'base64:', 7) === 0 ? base64_decode(substr($value, 7), true) : false;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException("$name in .env must be \"base64:\" followed by 32 random bytes in base64.");
        }
        return $raw;
    }
    throw new RuntimeException('Set BACKUP_KEY (or HR_DATA_KEY) in .env first: backups hold personal data, so they are always encrypted. Create one with: php tools/backup_restore.php key');
}

/** Which .env setting supplies the key ('BACKUP_KEY', 'HR_DATA_KEY' or null). */
function backup_key_source(): ?string
{
    foreach (['BACKUP_KEY', 'HR_DATA_KEY'] as $name) {
        if (trim((string) hr3_env($name, '')) !== '') {
            return $name;
        }
    }
    return null;
}

/** 8 bytes that identify the key without revealing it, stored in each file to name a wrong-key error clearly. */
function backup_key_id(string $key): string
{
    return substr(hash_hmac('sha256', 'atiera-backup-key-id', $key, true), 0, 8);
}

function backup_ident(string $name): string
{
    return '`' . str_replace('`', '``', $name) . '`';
}

function backup_prepare_folders(): void
{
    foreach (['', 'daily', 'weekly'] as $sub) {
        $dir = backup_dir($sub);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create the folder storage/backups' . ($sub ? "/$sub" : '') . '. Check its permissions.');
        }
    }
}

/* ----------------------------------------------------------------------------------------------
 * Encrypted, compressed file: writer and reader
 * -------------------------------------------------------------------------------------------- */

function backup_chunk_aad(string $keyId, int $index, bool $last): string
{
    return BACKUP_MAGIC . $keyId . pack('J', $index) . ($last ? "\1" : "\0");
}

final class BackupWriter
{
    /** @var resource */
    private $file;
    /** @var resource|\DeflateContext */
    private $deflate;
    private string $key;
    private string $keyId;
    private string $buffer = '';
    private int $index = 0;
    public int $sqlBytes = 0;

    public function __construct(string $path, string $key)
    {
        $file = fopen($path, 'xb');
        if ($file === false) {
            throw new RuntimeException('Cannot create the backup file ' . basename($path) . '.');
        }
        $this->file = $file;
        $this->key = $key;
        $this->keyId = backup_key_id($key);
        $this->deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $this->put(BACKUP_MAGIC . $this->keyId);
    }

    public function write(string $sql): void
    {
        $this->sqlBytes += strlen($sql);
        $this->buffer .= deflate_add($this->deflate, $sql, ZLIB_NO_FLUSH);
        while (strlen($this->buffer) >= BACKUP_CHUNK_BYTES) {
            $this->chunk(substr($this->buffer, 0, BACKUP_CHUNK_BYTES), false);
            $this->buffer = substr($this->buffer, BACKUP_CHUNK_BYTES);
        }
    }

    public function close(): void
    {
        $this->buffer .= deflate_add($this->deflate, '', ZLIB_FINISH);
        while (strlen($this->buffer) > BACKUP_CHUNK_BYTES) {
            $this->chunk(substr($this->buffer, 0, BACKUP_CHUNK_BYTES), false);
            $this->buffer = substr($this->buffer, BACKUP_CHUNK_BYTES);
        }
        $this->chunk($this->buffer, true);
        $this->buffer = '';
        if (!fflush($this->file) || !fclose($this->file)) {
            throw new RuntimeException('The backup file could not be saved completely. Is the disk full?');
        }
    }

    private function chunk(string $data, bool $last): void
    {
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($data, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, backup_chunk_aad($this->keyId, $this->index, $last), 16);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed (OpenSSL).');
        }
        $this->put(pack('N', strlen($cipher)) . ($last ? "\1" : "\0") . $nonce . $tag . $cipher);
        $this->index++;
    }

    private function put(string $bytes): void
    {
        if (fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The backup file could not be written. Is the disk full?');
        }
    }
}

function backup_read_exact($file, int $length): string
{
    $data = '';
    while (strlen($data) < $length && !feof($file)) {
        $part = fread($file, $length - strlen($data));
        if ($part === false || $part === '') {
            break;
        }
        $data .= $part;
    }
    return $data;
}

/** Decrypt and decompress a backup file: yields SQL text in pieces. Throws on a wrong key or any damage. */
function backup_read(string $path, string $key): Generator
{
    $file = @fopen($path, 'rb');
    if ($file === false) {
        throw new RuntimeException('Cannot open ' . basename($path) . '.');
    }
    try {
        $header = backup_read_exact($file, strlen(BACKUP_MAGIC) + 8);
        if (strncmp($header, BACKUP_MAGIC, strlen(BACKUP_MAGIC)) !== 0) {
            throw new RuntimeException(basename($path) . ' is not an ATIERA backup file.');
        }
        $keyId = substr($header, strlen(BACKUP_MAGIC));
        if (!hash_equals(backup_key_id($key), $keyId)) {
            throw new RuntimeException('This backup was encrypted with a different key. Put the BACKUP_KEY (or HR_DATA_KEY) that was in .env when it was made back into .env.');
        }
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);
        for ($index = 0, $last = false; !$last; $index++) {
            $head = backup_read_exact($file, 4 + 1 + 12 + 16);
            if (strlen($head) !== 33) {
                throw new RuntimeException('The backup file is cut off: it ends before its last part.');
            }
            $length = unpack('N', substr($head, 0, 4))[1];
            $last = $head[4] === "\1";
            if ($length > BACKUP_CHUNK_BYTES + 16) {
                throw new RuntimeException('The backup file is damaged (part ' . ($index + 1) . ' has an impossible size).');
            }
            $cipher = backup_read_exact($file, $length);
            if (strlen($cipher) !== $length) {
                throw new RuntimeException('The backup file is cut off in part ' . ($index + 1) . '.');
            }
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($head, 5, 12), substr($head, 17, 16), backup_chunk_aad($keyId, $index, $last));
            if ($plain === false) {
                throw new RuntimeException('The backup file is damaged or was changed: part ' . ($index + 1) . ' failed its check.');
            }
            $text = @inflate_add($inflate, $plain, $last ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
            if ($text === false) {
                throw new RuntimeException('The backup could not be decompressed.');
            }
            if ($text !== '') {
                yield $text;
            }
        }
        if (fread($file, 1) !== '') {
            throw new RuntimeException('The backup file has extra data after its end.');
        }
    } finally {
        fclose($file);
    }
}

/**
 * The SQL statements of a decrypted backup, one at a time (DELIMITER lines and the final ";" removed).
 * The generator's return value is the manifest (or null when the file has none).
 */
function backup_statements(iterable $pieces): Generator
{
    $buffer = '';
    $statement = '';
    $manifest = null;
    $finish = static function (string $sql): ?string {
        $lines = array_filter(explode("\n", $sql), static fn (string $line): bool => strncmp($line, 'DELIMITER ', 10) !== 0);
        $sql = rtrim(implode("\n", $lines), " \t\r\n;");
        $code = trim(preg_replace('/^--[^\n]*$/m', '', $sql));
        return $code === '' ? null : $sql;
    };
    foreach ($pieces as $piece) {
        $buffer .= $piece;
        $offset = 0;
        while (($newline = strpos($buffer, "\n", $offset)) !== false) {
            $line = substr($buffer, $offset, $newline - $offset);
            $offset = $newline + 1;
            if ($line === BACKUP_STATEMENT_END) {
                $sql = $finish($statement);
                $statement = '';
                if ($sql !== null) {
                    yield $sql;
                }
            } elseif (strncmp($line, BACKUP_MANIFEST_PREFIX, strlen(BACKUP_MANIFEST_PREFIX)) === 0) {
                $manifest = json_decode(substr($line, strlen(BACKUP_MANIFEST_PREFIX)), true);
            } else {
                $statement .= $line . "\n";
            }
        }
        $buffer = substr($buffer, $offset);
    }
    return is_array($manifest) ? $manifest : null;
}

/* ----------------------------------------------------------------------------------------------
 * Dump
 * -------------------------------------------------------------------------------------------- */

/** Writes the whole database to $out. Returns the manifest (row count per table, views, triggers, warnings). */
function backup_dump(mysqli $db, BackupWriter $out, string $database): array
{
    $manifest = ['format' => 1, 'database' => $database, 'created_at' => date('c'), 'server' => $db->server_info,
        'tables' => [], 'views' => [], 'triggers' => [], 'warnings' => []];
    $statement = static function (string $sql) use ($out): void {
        $out->write(rtrim($sql, " \t\r\n;") . ";\n" . BACKUP_STATEMENT_END . "\n");
    };

    $db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');

    $out->write('-- ATIERA database backup of ' . backup_ident($database) . ', made ' . date('Y-m-d H:i:s T') . "\n"
        . "-- Encrypted copy of this file: restore it with  php tools/backup_restore.php restore <file> <database>\n");
    foreach (["SET NAMES utf8mb4", "SET time_zone = '+00:00'", "SET FOREIGN_KEY_CHECKS = 0", "SET UNIQUE_CHECKS = 0",
              "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'"] as $sql) {
        $statement($sql);
    }

    $tables = [];
    $views = [];
    $result = $db->query('SHOW FULL TABLES');
    while ($row = $result->fetch_row()) {
        if (strtoupper((string) $row[1]) === 'VIEW') {
            $views[] = (string) $row[0];
        } else {
            $tables[] = (string) $row[0];
        }
    }
    $result->free();

    foreach ($tables as $table) {
        $create = (string) $db->query('SHOW CREATE TABLE ' . backup_ident($table))->fetch_row()[1];
        $out->write('-- Table ' . $table . "\n");
        $statement('DROP TABLE IF EXISTS ' . backup_ident($table));
        $statement($create);
        $manifest['tables'][$table] = backup_dump_rows($db, $statement, $table);
    }

    foreach (backup_view_order($db, $views) as $view => $create) {
        $statement('DROP TABLE IF EXISTS ' . backup_ident($view));
        $statement('DROP VIEW IF EXISTS ' . backup_ident($view));
        $statement(backup_strip_definer($create));
        $manifest['views'][] = $view;
    }

    $result = $db->query('SHOW TRIGGERS');
    $triggers = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    foreach ($triggers as $trigger) {
        $row = $db->query('SHOW CREATE TRIGGER ' . backup_ident($trigger['Trigger']))->fetch_assoc();
        $statement("SET SESSION SQL_MODE = '" . $db->real_escape_string((string) $row['sql_mode']) . "'");
        $out->write("DELIMITER ;;\n" . backup_strip_definer((string) $row['SQL Original Statement']) . ";;\nDELIMITER ;\n" . BACKUP_STATEMENT_END . "\n");
        $manifest['triggers'][] = (string) $trigger['Trigger'];
    }
    $statement("SET SESSION SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");

    // The system uses no stored procedures or events; say so in the manifest if someone adds one by hand.
    try {
        $routines = (int) $db->query('SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()')->fetch_row()[0];
        if ($routines > 0) {
            $manifest['warnings'][] = "$routines stored procedure(s) or function(s) are not included.";
        }
    } catch (Throwable $error) {
        // Some servers cannot list routines (for example an XAMPP needing mysql_upgrade); the system has none.
    }

    $statement('SET FOREIGN_KEY_CHECKS = 1');
    $statement('SET UNIQUE_CHECKS = 1');
    $db->query('COMMIT');
    $out->write(BACKUP_MANIFEST_PREFIX . json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    return $manifest;
}

/** INSERT statements for every row of $table, in batches. Returns the number of rows. */
function backup_dump_rows(mysqli $db, callable $statement, string $table): int
{
    // Generated columns are computed by the server and cannot be inserted.
    $lookup = $db->prepare('SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
    $lookup->bind_param('s', $table);
    $lookup->execute();
    $columns = [];
    foreach ($lookup->get_result()->fetch_all(MYSQLI_ASSOC) as $column) {
        if (!preg_match('/GENERATED|VIRTUAL|PERSISTENT|STORED/i', (string) $column['EXTRA'])) {
            $columns[] = backup_ident($column['COLUMN_NAME']);
        }
    }
    $lookup->close();
    if (!$columns) {
        return 0;
    }
    $list = implode(', ', $columns);
    $result = $db->query('SELECT ' . $list . ' FROM ' . backup_ident($table), MYSQLI_USE_RESULT);
    $binaryTypes = [MYSQLI_TYPE_TINY_BLOB, MYSQLI_TYPE_MEDIUM_BLOB, MYSQLI_TYPE_LONG_BLOB, MYSQLI_TYPE_BLOB,
        MYSQLI_TYPE_STRING, MYSQLI_TYPE_VAR_STRING, MYSQLI_TYPE_BIT, MYSQLI_TYPE_GEOMETRY];
    $binary = array_map(static fn ($field): bool => (int) $field->charsetnr === 63 && in_array($field->type, $binaryTypes, true), $result->fetch_fields());

    $prefix = 'INSERT INTO ' . backup_ident($table) . ' (' . $list . ") VALUES\n";
    $batch = '';
    $rows = 0;
    while ($row = $result->fetch_row()) {
        $values = [];
        foreach ($row as $i => $value) {
            if ($value === null) {
                $values[] = 'NULL';
            } elseif ($binary[$i]) {
                $values[] = $value === '' ? "''" : '0x' . bin2hex($value);
            } else {
                $values[] = "'" . $db->real_escape_string((string) $value) . "'";
            }
        }
        $tuple = '(' . implode(',', $values) . ')';
        if ($batch !== '' && strlen($batch) + strlen($tuple) > BACKUP_INSERT_BYTES) {
            $statement($prefix . $batch);
            $batch = '';
        }
        $batch .= ($batch === '' ? '' : ",\n") . $tuple;
        $rows++;
    }
    $result->free();
    if ($batch !== '') {
        $statement($prefix . $batch);
    }
    return $rows;
}

/** View definitions, with views that other views use first: [name => CREATE VIEW ...]. */
function backup_view_order(mysqli $db, array $views): array
{
    $creates = [];
    foreach ($views as $view) {
        $creates[$view] = (string) $db->query('SHOW CREATE VIEW ' . backup_ident($view))->fetch_row()[1];
    }
    $ordered = [];
    while ($creates) {
        $progress = false;
        foreach ($creates as $view => $create) {
            $waits = false;
            foreach (array_keys($creates) as $other) {
                $waits = $waits || ($other !== $view && strpos($create, backup_ident($other)) !== false);
            }
            if (!$waits) {
                $ordered[$view] = $create;
                unset($creates[$view]);
                $progress = true;
            }
        }
        if (!$progress) { // circular references cannot be created anyway; keep the rest in name order
            $ordered += $creates;
            break;
        }
    }
    return $ordered;
}

/** Remove DEFINER=`user`@`host`: on another server that account may not exist. */
function backup_strip_definer(string $sql): string
{
    return (string) preg_replace('/\s+DEFINER\s*=\s*(`(?:[^`]|``)*`|\'[^\']*\'|\S+)@(`(?:[^`]|``)*`|\'[^\']*\'|\S+)/i', '', $sql, 1);
}

/* ----------------------------------------------------------------------------------------------
 * Jobs: back up, keep, restore, test
 * -------------------------------------------------------------------------------------------- */

/** Only one backup or restore test at a time. Returns the lock handle; release with backup_unlock(). */
function backup_lock()
{
    backup_prepare_folders();
    $lock = @fopen(backup_dir('.lock'), 'c');
    if ($lock === false) {
        // Usually the web server runs as another user than cron (XAMPP: Apache runs as "daemon").
        throw new RuntimeException('This program cannot write to storage/backups (the .lock file). Give the web server and cron write access to storage/backups and its daily and weekly folders.');
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        throw new RuntimeException('Another backup or restore test is running right now. Try again in a few minutes.');
    }
    return $lock;
}

function backup_unlock($lock): void
{
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * Make a backup now. Returns the status entry (also saved in status.json under "backup").
 * $by: who started it (cron, a user name, before-restore).
 */
function backup_run(string $by = 'cron'): array
{
    $started = microtime(true);
    $entry = ['ok' => false, 'at' => date('c'), 'by' => $by, 'file' => null, 'bytes' => 0, 'tables' => 0, 'rows' => 0,
        'views' => 0, 'triggers' => 0, 'seconds' => 0, 'weekly' => false, 'removed' => 0, 'warnings' => [], 'error' => null];
    $temp = null;
    $lock = null;
    try {
        $lock = backup_lock();
        $key = backup_key();
        $config = backup_config();
        $name = preg_replace('/[^A-Za-z0-9_$-]/', '_', (string) $config['db']) . '-' . date('Y-m-d_His') . '.sql.gz.enc';
        $path = backup_dir('daily/' . $name);
        $temp = $path . '.part';
        $db = backup_connect();
        $writer = new BackupWriter($temp, $key);
        $manifest = backup_dump($db, $writer, (string) $config['db']);
        $writer->close();
        $db->close();
        if (!rename($temp, $path)) {
            throw new RuntimeException('The finished backup could not be moved into storage/backups/daily.');
        }
        $temp = null;
        @chmod($path, 0640);
        $entry['ok'] = true;
        $entry['file'] = 'daily/' . $name;
        $entry['bytes'] = (int) filesize($path);
        $entry['tables'] = count($manifest['tables']);
        $entry['rows'] = array_sum($manifest['tables']);
        $entry['views'] = count($manifest['views']);
        $entry['triggers'] = count($manifest['triggers']);
        $entry['warnings'] = $manifest['warnings'];
        $entry['weekly'] = backup_keep_weekly($path);
        $entry['removed'] = backup_prune();
    } catch (Throwable $error) {
        $entry['error'] = $error->getMessage();
        error_log('Database backup failed: ' . $error->getMessage());
    } finally {
        if ($temp !== null && is_file($temp)) {
            @unlink($temp);
        }
        $entry['seconds'] = round(microtime(true) - $started, 1);
        backup_unlock($lock);
    }
    backup_save_status('backup', $entry);
    return $entry;
}

/** Copy the new backup into weekly/ when this week (Monday to Sunday) has no weekly copy yet. */
function backup_keep_weekly(string $path): bool
{
    $week = date('o-W');
    foreach (backup_files('weekly') as $file) {
        if (date('o-W', backup_file_time($file['name'])) === $week) {
            return false;
        }
    }
    if (!copy($path, backup_dir('weekly/' . basename($path)))) {
        throw new RuntimeException('The weekly copy could not be saved.');
    }
    @chmod(backup_dir('weekly/' . basename($path)), 0640);
    return true;
}

/** Delete copies beyond the newest 14 daily and 8 weekly, and unfinished files older than a day. Returns how many. */
function backup_prune(): int
{
    $removed = 0;
    foreach (['daily' => BACKUP_KEEP_DAILY, 'weekly' => BACKUP_KEEP_WEEKLY] as $folder => $keep) {
        foreach (array_slice(backup_files($folder), $keep) as $file) {
            $removed += @unlink($file['path']) ? 1 : 0;
        }
        foreach (glob(backup_dir($folder) . '/*.part') ?: [] as $part) {
            if (filemtime($part) < time() - 86400) {
                @unlink($part);
            }
        }
    }
    return $removed;
}

/** When a backup was made, from its name (…-YYYY-MM-DD_HHMMSS.sql.gz.enc). */
function backup_file_time(string $name): int
{
    return preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})\.sql\.gz\.enc$/', $name, $m)
        ? (int) strtotime("{$m[1]} {$m[2]}:{$m[3]}:{$m[4]}") : 0;
}

/** Backup files in one folder (daily or weekly), newest first: [name, folder, path, bytes, time]. */
function backup_files(string $folder): array
{
    $files = [];
    foreach (glob(backup_dir($folder) . '/*.sql.gz.enc') ?: [] as $path) {
        $name = basename($path);
        if (preg_match(BACKUP_FILE_PATTERN, $name)) {
            $files[] = ['name' => $name, 'folder' => $folder, 'path' => $path, 'bytes' => (int) filesize($path), 'time' => backup_file_time($name)];
        }
    }
    usort($files, static fn (array $a, array $b): int => $b['time'] <=> $a['time'] ?: strcmp($b['name'], $a['name']));
    return $files;
}

/** Every backup (daily and weekly), newest first. */
function backup_list(): array
{
    $files = array_merge(backup_files('daily'), backup_files('weekly'));
    usort($files, static fn (array $a, array $b): int => $b['time'] <=> $a['time'] ?: strcmp($a['folder'], $b['folder']));
    return $files;
}

/**
 * A backup file from "daily/name", "weekly/name", a bare name, or a full path. Only real backup files
 * inside storage/backups are accepted from names; a full path is accepted only from the command line.
 */
function backup_resolve(string $file, bool $allowPath = false): string
{
    if ($allowPath && is_file($file)) {
        return $file;
    }
    $file = str_replace('\\', '/', $file);
    $parts = explode('/', $file);
    $name = array_pop($parts);
    $folders = $parts ? [implode('/', $parts)] : ['daily', 'weekly'];
    if (!preg_match(BACKUP_FILE_PATTERN, $name)) {
        throw new RuntimeException('Not a backup file name: ' . $file);
    }
    foreach ($folders as $folder) {
        if (in_array($folder, ['daily', 'weekly'], true) && is_file(backup_dir("$folder/$name"))) {
            return backup_dir("$folder/$name");
        }
    }
    throw new RuntimeException('Backup not found: ' . $file);
}

/** Drop every table and view in the connection's database. Refuses the live database unless $allowLive. */
function backup_empty_database(mysqli $db, bool $allowLive = false): void
{
    $current = (string) $db->query('SELECT DATABASE()')->fetch_row()[0];
    if (!$allowLive && $current === (string) backup_config()['db']) {
        throw new RuntimeException("Refusing to empty the live database $current.");
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    $result = $db->query('SHOW FULL TABLES');
    $objects = $result->fetch_all(MYSQLI_NUM);
    $result->free();
    foreach ($objects as [$name, $type]) {
        $db->query((strtoupper((string) $type) === 'VIEW' ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ') . backup_ident((string) $name));
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 1');
}

/**
 * Restore a backup into $database (it must exist). A database that already has tables is refused unless
 * $overwrite: then every table in it is dropped first. Returns statements run, the manifest and any problems
 * found when the row counts are compared.
 */
function backup_restore(string $path, string $database, bool $overwrite = false): array
{
    if (!preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $database)) {
        throw new RuntimeException('Not a valid database name: ' . $database);
    }
    $key = backup_key();
    $db = backup_connect($database);
    try {
        $existing = (int) $db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetch_row()[0];
        if ($existing > 0) {
            if (!$overwrite) {
                throw new RuntimeException("$database already has $existing tables. Use --overwrite to replace them (every table in it is dropped first).");
            }
            backup_empty_database($db, true);
        }
        $statements = backup_statements(backup_read($path, $key));
        $count = 0;
        foreach ($statements as $sql) {
            $count++;
            try {
                $db->query($sql);
            } catch (mysqli_sql_exception $error) {
                throw new RuntimeException("Statement $count failed: " . $error->getMessage() . ' (' . mb_strimwidth(preg_replace('/\s+/', ' ', $sql), 0, 120, '…') . ')');
            }
        }
        $manifest = $statements->getReturn();
        if (!$manifest) {
            throw new RuntimeException('The backup has no manifest at its end, so it is incomplete.');
        }
        return ['statements' => $count, 'manifest' => $manifest, 'problems' => backup_verify($db, $manifest)];
    } finally {
        $db->close();
    }
}

/** Compare a restored database with the manifest: every table with the same number of rows, the views and triggers. */
function backup_verify(mysqli $db, array $manifest): array
{
    $problems = [];
    foreach ((array) ($manifest['tables'] ?? []) as $table => $rows) {
        try {
            $found = (int) $db->query('SELECT COUNT(*) FROM ' . backup_ident((string) $table))->fetch_row()[0];
        } catch (mysqli_sql_exception $error) {
            $problems[] = "Table $table is missing.";
            continue;
        }
        if ($found !== (int) $rows) {
            $problems[] = "Table $table has $found rows; the backup has $rows.";
        }
    }
    foreach ((array) ($manifest['views'] ?? []) as $view) {
        try {
            $db->query('SELECT 1 FROM ' . backup_ident((string) $view) . ' LIMIT 1')->free();
        } catch (mysqli_sql_exception $error) {
            $problems[] = "View $view does not work: " . $error->getMessage();
        }
    }
    $triggers = (int) $db->query('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()')->fetch_row()[0];
    if ($triggers !== count((array) ($manifest['triggers'] ?? []))) {
        $problems[] = "$triggers triggers were restored; the backup has " . count((array) ($manifest['triggers'] ?? [])) . '.';
    }
    return $problems;
}

/** The scratch database the restore test fills and empties again: BACKUP_TEST_DB_NAME, else <db>_restore_test. */
function backup_test_database(): string
{
    $name = trim((string) hr3_env('BACKUP_TEST_DB_NAME', ''));
    return $name !== '' ? $name : backup_config()['db'] . '_restore_test';
}

/**
 * Prove a backup can be restored: load it into the scratch database, compare every table's row count with
 * the backup's manifest, then remove everything again. Never touches the live database.
 * Returns the status entry (also saved in status.json under "restore_test").
 */
function backup_restore_test(?string $path = null, string $by = 'cron'): array
{
    $started = microtime(true);
    $entry = ['ok' => false, 'at' => date('c'), 'by' => $by, 'file' => null, 'database' => null, 'tables' => 0, 'rows' => 0,
        'seconds' => 0, 'problems' => [], 'error' => null];
    $lock = null;
    try {
        $lock = backup_lock();
        if ($path === null) {
            $newest = backup_list()[0] ?? null;
            if (!$newest) {
                throw new RuntimeException('There is no backup to test yet.');
            }
            $path = $newest['path'];
        }
        $entry['file'] = basename(dirname($path)) . '/' . basename($path);
        $target = backup_test_database();
        $entry['database'] = $target;
        if ($target === (string) backup_config()['db']) {
            throw new RuntimeException('BACKUP_TEST_DB_NAME must be a different, empty database: the restore test deletes everything in it.');
        }
        $created = false;
        try {
            backup_connect($target)->close();
        } catch (mysqli_sql_exception $error) {
            try {
                $server = backup_connect('');
                $server->query('CREATE DATABASE ' . backup_ident($target) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                $server->close();
                $created = true;
            } catch (Throwable $createError) {
                throw new RuntimeException("The restore test needs an empty database named $target. Create it in your hosting panel and give the database user all privileges on it, or set BACKUP_TEST_DB_NAME in .env to an empty database you made.");
            }
        }
        try {
            $result = backup_restore($path, $target, true);
            $entry['tables'] = count((array) $result['manifest']['tables']);
            $entry['rows'] = array_sum((array) $result['manifest']['tables']);
            $entry['problems'] = $result['problems'];
            $entry['ok'] = !$result['problems'];
        } finally {
            try { // leave nothing behind
                if ($created) {
                    $server = backup_connect('');
                    $server->query('DROP DATABASE ' . backup_ident($target));
                    $server->close();
                } else {
                    $db = backup_connect($target);
                    backup_empty_database($db);
                    $db->close();
                }
            } catch (Throwable $cleanupError) {
                error_log('Restore test clean-up failed: ' . $cleanupError->getMessage());
            }
        }
    } catch (Throwable $error) {
        $entry['error'] = $error->getMessage();
        error_log('Backup restore test failed: ' . $error->getMessage());
    } finally {
        $entry['seconds'] = round(microtime(true) - $started, 1);
        backup_unlock($lock);
    }
    backup_save_status('restore_test', $entry);
    return $entry;
}

/* ----------------------------------------------------------------------------------------------
 * Status (storage/backups/status.json)
 * -------------------------------------------------------------------------------------------- */

function backup_status(): array
{
    $path = backup_dir('status.json');
    $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    return is_array($data) ? $data : [];
}

function backup_save_status(string $key, array $entry): void
{
    try {
        backup_prepare_folders();
        $status = backup_status();
        $status[$key] = $entry;
        ini_set('serialize_precision', '-1'); // 1.7, not 1.69999…
        $temp = backup_dir('status.json.' . bin2hex(random_bytes(4)));
        file_put_contents($temp, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($temp, backup_dir('status.json'));
    } catch (Throwable $error) {
        error_log('Backup status could not be saved: ' . $error->getMessage());
    }
}

/**
 * For the status pages: state ok | warning | off and a short message.
 * ok = the last backup worked and is under 36 hours old, and the last restore test (under 8 days old) passed.
 */
function backup_health(?array $status = null, ?int $now = null, ?array $files = null): array
{
    $status ??= backup_status();
    $now ??= time();
    $files ??= backup_list();
    $backup = $status['backup'] ?? null;
    $test = $status['restore_test'] ?? null;
    $lastOk = $files ? (int) $files[0]['time'] : null;
    $age = $lastOk === null ? null : $now - $lastOk;
    $testAge = $test ? $now - (int) strtotime((string) $test['at']) : null;
    $messages = [];
    if (!$backup && $lastOk === null) {
        return ['state' => 'off', 'age' => null, 'test_age' => $testAge, 'messages' => ['No backup has been made yet. Set up the daily job tools/cron/backup_database.php.']];
    }
    if ($backup && !$backup['ok']) {
        $messages[] = 'The last backup failed: ' . $backup['error'];
    }
    if ($age === null || $age > 36 * 3600) {
        $messages[] = 'The newest backup is more than a day and a half old. Is the daily job running?';
    }
    if (!$test) {
        $messages[] = 'No restore test has run yet.';
    } elseif (!$test['ok']) {
        $messages[] = 'The last restore test failed: ' . ($test['error'] ?: implode(' ', array_slice((array) $test['problems'], 0, 3)));
    } elseif ($testAge > 8 * 86400) {
        $messages[] = 'The last successful restore test is more than a week old.';
    }
    return ['state' => $messages ? 'warning' : 'ok', 'age' => $age, 'test_age' => $testAge, 'messages' => $messages];
}

/** 1536 -> "1.5 KB". */
function backup_size(int $bytes): string
{
    foreach ([[1073741824, 'GB'], [1048576, 'MB'], [1024, 'KB']] as [$size, $unit]) {
        if ($bytes >= $size) {
            return round($bytes / $size, 1) . ' ' . $unit;
        }
    }
    return $bytes . ' bytes';
}
