<?php

namespace App\System\Backup;

use Generator;
use mysqli;
use mysqli_result;
use mysqli_sql_exception;
use RuntimeException;
use Throwable;

/**
 * Database backups (legacy app/System/backup.php): the daily job (php artisan backup:run), the restore tool
 * (backup:restore, backup:test, backup:key) and System Health (Back up now, Test restore, Download newest).
 *
 * A backup is a complete SQL dump (every table with its rows, the views and the triggers) written through mysqli inside
 * one consistent snapshot, gzip-compressed and encrypted with AES-256-GCM. Key: BACKUP_KEY ("base64:" + 32 random bytes),
 * else HR_DATA_KEY. Every statement is followed by "-- atiera:end"; the last line is "-- atiera:manifest {json}" with the
 * row count of every table, which the restore test compares. Files: <data root>/backups/daily (newest 14) and weekly
 * (first copy of each week, newest 8); status.json keeps the last backup and restore test. The format is unchanged, so
 * backups made by the old code restore here and the other way round.
 */
final class Backup
{
    public const MAGIC = "ATIERABK1\n";

    public const CHUNK_BYTES = 1048576;

    public const STATEMENT_END = '-- atiera:end';

    public const MANIFEST_PREFIX = '-- atiera:manifest ';

    public const KEEP_DAILY = 14;

    public const KEEP_WEEKLY = 8;

    /** One INSERT stays far below the smallest max_allowed_packet a host is likely to have (1 MB). */
    public const INSERT_BYTES = 262144;

    public const FILE_PATTERN = '/^[A-Za-z0-9_$-]+-\d{4}-\d{2}-\d{2}_\d{6}\.sql\.gz\.enc$/';

    /* ----- settings, key, folders ----- */

    public static function dir(string $sub = ''): string
    {
        return rtrim((string) config('atiera.data_root'), '/').'/backups'.($sub === '' ? '' : '/'.$sub);
    }

    /**
     * host, port, socket, user, pass, db of the main connection.
     *
     * @return array{host: string, port: int, socket: string, user: string, pass: string, db: string}
     */
    public static function config(): array
    {
        $c = config('database.connections.'.config('database.default'));
        $host = (string) ($c['host'] ?? '127.0.0.1');
        $port = (int) ($c['port'] ?? 3306);
        if (preg_match('/^(.+):(\d+)$/', $host, $m)) { // "127.0.0.1:3307"
            [$host, $port] = [$m[1], (int) $m[2]];
        }

        return ['host' => $host, 'port' => $port, 'socket' => (string) ($c['unix_socket'] ?? ''), 'user' => (string) ($c['username'] ?? 'root'),
            'pass' => (string) ($c['password'] ?? ''), 'db' => (string) ($c['database'] ?? '')];
    }

    /** A connection with the session settings every dump and restore uses; $database '' = no default database. */
    public static function connect(?string $database = null): mysqli
    {
        $c = self::config();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $db = new mysqli($c['host'], $c['user'], $c['pass'], $database ?? $c['db'], $c['port'], $c['socket'] !== '' ? $c['socket'] : null);
        $db->set_charset('utf8mb4');
        // TIMESTAMP values are read and written in UTC, so a restore on a server in another time zone keeps them.
        $db->query("SET time_zone = '+00:00'");

        return $db;
    }

    /** The rows of a query that reads. */
    private static function rows(mysqli $db, string $sql, int $mode = MYSQLI_STORE_RESULT): mysqli_result
    {
        $result = $db->query($sql, $mode);

        return $result instanceof mysqli_result ? $result : throw new RuntimeException('The database gave no rows for: '.mb_strimwidth($sql, 0, 120, '…'));
    }

    /** One column of the first row of a query. */
    private static function value(mysqli $db, string $sql, int|string $column = 0): string
    {
        $row = self::rows($db, $sql)->fetch_array();
        if (! is_array($row) || ! array_key_exists($column, $row)) {
            throw new RuntimeException('The database gave no answer for: '.mb_strimwidth($sql, 0, 120, '…'));
        }

        return (string) $row[$column];
    }

    /** The 32-byte encryption key: BACKUP_KEY, else HR_DATA_KEY. */
    public static function key(): string
    {
        foreach (['BACKUP_KEY' => config('atiera.backup_key'), 'HR_DATA_KEY' => config('atiera.data_key')] as $name => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $raw = str_starts_with($value, 'base64:') ? base64_decode(substr($value, 7), true) : false;
            if ($raw === false || strlen($raw) !== 32) {
                throw new RuntimeException("$name in .env must be \"base64:\" followed by 32 random bytes in base64.");
            }

            return $raw;
        }
        throw new RuntimeException('Set BACKUP_KEY (or HR_DATA_KEY) in .env first: backups hold personal data, so they are always encrypted. Create one with: php artisan backup:tool key');
    }

    /** Which .env setting supplies the key ('BACKUP_KEY', 'HR_DATA_KEY' or null). */
    public static function keySource(): ?string
    {
        foreach (['BACKUP_KEY' => config('atiera.backup_key'), 'HR_DATA_KEY' => config('atiera.data_key')] as $name => $value) {
            if (trim((string) $value) !== '') {
                return $name;
            }
        }

        return null;
    }

    /** 8 bytes that identify the key without revealing it. */
    public static function keyId(string $key): string
    {
        return substr(hash_hmac('sha256', 'atiera-backup-key-id', $key, true), 0, 8);
    }

    public static function ident(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    public static function chunkAad(string $keyId, int $index, bool $last): string
    {
        return self::MAGIC.$keyId.pack('J', $index).($last ? "\1" : "\0");
    }

    public static function prepareFolders(): void
    {
        foreach (['', 'daily', 'weekly'] as $sub) {
            $dir = self::dir($sub);
            if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
                throw new RuntimeException('Cannot create the folder storage/backups'.($sub ? "/$sub" : '').'. Check its permissions.');
            }
        }
    }

    /* ----- reader ----- */

    /** @param resource $file */
    private static function readExact($file, int $length): string
    {
        $data = '';
        while (strlen($data) < $length && ! feof($file)) {
            $part = fread($file, max(1, $length - strlen($data)));
            if ($part === false || $part === '') {
                break;
            }
            $data .= $part;
        }

        return $data;
    }

    /** Decrypt and decompress a backup file: yields SQL text in pieces. Throws on a wrong key or any damage. */
    public static function read(string $path, string $key): Generator
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException('Cannot open '.basename($path).'.');
        }
        try {
            $header = self::readExact($file, strlen(self::MAGIC) + 8);
            if (strncmp($header, self::MAGIC, strlen(self::MAGIC)) !== 0) {
                throw new RuntimeException(basename($path).' is not an ATIERA backup file.');
            }
            $keyId = substr($header, strlen(self::MAGIC));
            if (! hash_equals(self::keyId($key), $keyId)) {
                throw new RuntimeException('This backup was encrypted with a different key. Put the BACKUP_KEY (or HR_DATA_KEY) that was in .env when it was made back into .env.');
            }
            $inflate = inflate_init(ZLIB_ENCODING_GZIP);
            if ($inflate === false) {
                throw new RuntimeException('The backup could not be decompressed.');
            }
            for ($index = 0, $last = false; ! $last; $index++) {
                $head = self::readExact($file, 33);
                if (strlen($head) !== 33) {
                    throw new RuntimeException('The backup file is cut off: it ends before its last part.');
                }
                $length = (int) hexdec(bin2hex(substr($head, 0, 4))); // 4 bytes, highest first
                $last = $head[4] === "\1";
                if ($length > self::CHUNK_BYTES + 16) {
                    throw new RuntimeException('The backup file is damaged (part '.($index + 1).' has an impossible size).');
                }
                $cipher = self::readExact($file, $length);
                if (strlen($cipher) !== $length) {
                    throw new RuntimeException('The backup file is cut off in part '.($index + 1).'.');
                }
                $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($head, 5, 12), substr($head, 17, 16), self::chunkAad($keyId, $index, $last));
                if ($plain === false) {
                    throw new RuntimeException('The backup file is damaged or was changed: part '.($index + 1).' failed its check.');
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
     * The SQL statements of a decrypted backup, one at a time; the generator's return value is the manifest.
     *
     * @param array<mixed> $pieces
     */
    public static function statements(iterable $pieces): Generator
    {
        $buffer = '';
        $statement = '';
        $manifest = null;
        $finish = static function (string $sql): ?string {
            $lines = array_filter(explode("\n", $sql), static fn (string $line): bool => strncmp($line, 'DELIMITER ', 10) !== 0);
            $sql = rtrim(implode("\n", $lines), " \t\r\n;");
            $code = trim((string) preg_replace('/^--[^\n]*$/m', '', $sql));

            return $code === '' ? null : $sql;
        };
        foreach ($pieces as $piece) {
            $buffer .= $piece;
            $offset = 0;
            while (($newline = strpos($buffer, "\n", $offset)) !== false) {
                $line = substr($buffer, $offset, $newline - $offset);
                $offset = $newline + 1;
                if ($line === self::STATEMENT_END) {
                    $sql = $finish($statement);
                    $statement = '';
                    if ($sql !== null) {
                        yield $sql;
                    }
                } elseif (strncmp($line, self::MANIFEST_PREFIX, strlen(self::MANIFEST_PREFIX)) === 0) {
                    $manifest = json_decode(substr($line, strlen(self::MANIFEST_PREFIX)), true);
                } else {
                    $statement .= $line."\n";
                }
            }
            $buffer = substr($buffer, $offset);
        }

        return is_array($manifest) ? $manifest : null;
    }

    /* ----- dump ----- */

    /**
     * Writes the whole database to $out. Returns the manifest (row count per table, views, triggers, warnings).
     *
     * @return array<string, mixed>
     */
    public static function dump(mysqli $db, BackupWriter $out, string $database): array
    {
        $manifest = ['format' => 1, 'database' => $database, 'created_at' => date('c'), 'server' => $db->server_info,
            'tables' => [], 'views' => [], 'triggers' => [], 'warnings' => []];
        $statement = static function (string $sql) use ($out): void {
            $out->write(rtrim($sql, " \t\r\n;").";\n".self::STATEMENT_END."\n");
        };
        $db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $out->write('-- ATIERA database backup of '.self::ident($database).', made '.date('Y-m-d H:i:s T')."\n"
            ."-- Encrypted copy of this file: restore it with  php artisan backup:restore <file> <database>\n");
        foreach (['SET NAMES utf8mb4', "SET time_zone = '+00:00'", 'SET FOREIGN_KEY_CHECKS = 0', 'SET UNIQUE_CHECKS = 0', "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'"] as $sql) {
            $statement($sql);
        }
        $tables = [];
        $views = [];
        $result = self::rows($db, 'SHOW FULL TABLES');
        while ($row = $result->fetch_row()) {
            if (strtoupper((string) $row[1]) === 'VIEW') {
                $views[] = (string) $row[0];
            } else {
                $tables[] = (string) $row[0];
            }
        }
        $result->free();
        foreach ($tables as $table) {
            $create = self::value($db, 'SHOW CREATE TABLE '.self::ident($table), 1);
            $out->write('-- Table '.$table."\n");
            $statement('DROP TABLE IF EXISTS '.self::ident($table));
            $statement($create);
            $manifest['tables'][$table] = self::dumpRows($db, $statement, $table);
        }
        foreach (self::viewOrder($db, $views) as $view => $create) {
            $statement('DROP TABLE IF EXISTS '.self::ident($view));
            $statement('DROP VIEW IF EXISTS '.self::ident($view));
            $statement(self::stripDefiner($create));
            $manifest['views'][] = $view;
        }
        $result = self::rows($db, 'SHOW TRIGGERS');
        $triggers = $result->fetch_all(MYSQLI_ASSOC);
        $result->free();
        foreach ($triggers as $trigger) {
            $create = 'SHOW CREATE TRIGGER '.self::ident((string) $trigger['Trigger']);
            $statement("SET SESSION SQL_MODE = '".$db->real_escape_string(self::value($db, $create, 'sql_mode'))."'");
            $out->write("DELIMITER ;;\n".self::stripDefiner(self::value($db, $create, 'SQL Original Statement')).";;\nDELIMITER ;\n".self::STATEMENT_END."\n");
            $manifest['triggers'][] = (string) $trigger['Trigger'];
        }
        $statement("SET SESSION SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'");
        try {
            $routines = (int) self::value($db, 'SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()');
            if ($routines > 0) {
                $manifest['warnings'][] = "$routines stored procedure(s) or function(s) are not included.";
            }
        } catch (Throwable) {
            // Some servers cannot list routines; the system has none.
        }
        $statement('SET FOREIGN_KEY_CHECKS = 1');
        $statement('SET UNIQUE_CHECKS = 1');
        $db->query('COMMIT');
        $out->write(self::MANIFEST_PREFIX.json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

        return $manifest;
    }

    /** INSERT statements for every row of $table, in batches. Returns the number of rows. */
    private static function dumpRows(mysqli $db, callable $statement, string $table): int
    {
        $lookup = self::rows($db, "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '"
            .$db->real_escape_string($table)."' ORDER BY ORDINAL_POSITION");
        $columns = [];
        foreach ($lookup->fetch_all(MYSQLI_ASSOC) as $column) {
            if (! preg_match('/GENERATED|VIRTUAL|PERSISTENT|STORED/i', (string) $column['EXTRA'])) {
                $columns[] = self::ident((string) $column['COLUMN_NAME']);
            }
        }
        $lookup->free();
        if (! $columns) {
            return 0;
        }
        $list = implode(', ', $columns);
        $result = self::rows($db, 'SELECT '.$list.' FROM '.self::ident($table), MYSQLI_USE_RESULT);
        $binaryTypes = [MYSQLI_TYPE_TINY_BLOB, MYSQLI_TYPE_MEDIUM_BLOB, MYSQLI_TYPE_LONG_BLOB, MYSQLI_TYPE_BLOB,
            MYSQLI_TYPE_STRING, MYSQLI_TYPE_VAR_STRING, MYSQLI_TYPE_BIT, MYSQLI_TYPE_GEOMETRY];
        $binary = array_map(static fn ($field): bool => (int) $field->charsetnr === 63 && in_array($field->type, $binaryTypes, true), $result->fetch_fields());
        $prefix = 'INSERT INTO '.self::ident($table).' ('.$list.") VALUES\n";
        $batch = '';
        $rows = 0;
        while ($row = $result->fetch_row()) {
            $values = [];
            foreach ($row as $i => $value) {
                if ($value === null) {
                    $values[] = 'NULL';
                } elseif ($binary[$i]) {
                    $values[] = $value === '' ? "''" : '0x'.bin2hex($value);
                } else {
                    $values[] = "'".$db->real_escape_string((string) $value)."'";
                }
            }
            $tuple = '('.implode(',', $values).')';
            if ($batch !== '' && strlen($batch) + strlen($tuple) > self::INSERT_BYTES) {
                $statement($prefix.$batch);
                $batch = '';
            }
            $batch .= ($batch === '' ? '' : ",\n").$tuple;
            $rows++;
        }
        $result->free();
        if ($batch !== '') {
            $statement($prefix.$batch);
        }

        return $rows;
    }

    /**
     * View definitions, with views that other views use first.
     *
     * @param list<string> $views
     * @return array<array-key, string>
     */
    private static function viewOrder(mysqli $db, array $views): array
    {
        $creates = [];
        foreach ($views as $view) {
            $creates[$view] = self::value($db, 'SHOW CREATE VIEW '.self::ident($view), 1);
        }
        $ordered = [];
        while ($creates) {
            $progress = false;
            foreach ($creates as $view => $create) {
                $waits = false;
                foreach (array_keys($creates) as $other) {
                    $waits = $waits || ($other !== $view && str_contains($create, self::ident($other)));
                }
                if (! $waits) {
                    $ordered[$view] = $create;
                    unset($creates[$view]);
                    $progress = true;
                }
            }
            if (! $progress) {
                $ordered += $creates;
                break;
            }
        }

        return $ordered;
    }

    /** Remove DEFINER=`user`@`host`: on another server that account may not exist. */
    public static function stripDefiner(string $sql): string
    {
        return (string) preg_replace('/\s+DEFINER\s*=\s*(`(?:[^`]|``)*`|\'[^\']*\'|\S+)@(`(?:[^`]|``)*`|\'[^\']*\'|\S+)/i', '', $sql, 1);
    }

    /* ----- jobs ----- */

    /**
     * Only one backup or restore test at a time.
     *
     * @return resource
     */
    private static function lock()
    {
        self::prepareFolders();
        $lock = @fopen(self::dir('.lock'), 'c');
        if ($lock === false) {
            throw new RuntimeException('This program cannot write to storage/backups (the .lock file). Give the web server and cron write access to storage/backups and its daily and weekly folders.');
        }
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException('Another backup or restore test is running right now. Try again in a few minutes.');
        }

        return $lock;
    }

    /** @param resource|null $lock */
    private static function unlock($lock): void
    {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Make a backup now; returns the status entry (also saved in status.json under "backup").
     *
     * @return array<string, mixed>
     */
    public static function run(string $by = 'cron'): array
    {
        $started = microtime(true);
        $entry = ['ok' => false, 'at' => date('c'), 'by' => $by, 'file' => null, 'bytes' => 0, 'tables' => 0, 'rows' => 0,
            'views' => 0, 'triggers' => 0, 'seconds' => 0, 'weekly' => false, 'removed' => 0, 'warnings' => [], 'error' => null];
        $temp = null;
        $lock = null;
        try {
            $lock = self::lock();
            $key = self::key();
            $config = self::config();
            $name = preg_replace('/[^A-Za-z0-9_$-]/', '_', $config['db']).'-'.date('Y-m-d_His').'.sql.gz.enc';
            $path = self::dir('daily/'.$name);
            $temp = $path.'.part';
            $db = self::connect();
            $writer = new BackupWriter($temp, $key);
            $manifest = self::dump($db, $writer, $config['db']);
            $writer->close();
            $db->close();
            if (! rename($temp, $path)) {
                throw new RuntimeException('The finished backup could not be moved into storage/backups/daily.');
            }
            $temp = null;
            @chmod($path, 0640);
            $entry = ['ok' => true, 'file' => 'daily/'.$name, 'bytes' => (int) filesize($path), 'tables' => count($manifest['tables']),
                'rows' => array_sum($manifest['tables']), 'views' => count($manifest['views']), 'triggers' => count($manifest['triggers']),
                'warnings' => $manifest['warnings'], 'weekly' => self::keepWeekly($path), 'removed' => self::prune()] + $entry;
        } catch (Throwable $error) {
            $entry['error'] = $error->getMessage();
            error_log('Database backup failed: '.$error->getMessage());
        } finally {
            if ($temp !== null && is_file($temp)) {
                @unlink($temp);
            }
            $entry['seconds'] = round(microtime(true) - $started, 1);
            self::unlock($lock);
        }
        self::saveStatus('backup', $entry);

        return $entry;
    }

    /** Copy the new backup into weekly/ when this week (Monday to Sunday) has no weekly copy yet. */
    private static function keepWeekly(string $path): bool
    {
        $week = date('o-W');
        foreach (self::files('weekly') as $file) {
            if (date('o-W', self::fileTime($file['name'])) === $week) {
                return false;
            }
        }
        if (! copy($path, self::dir('weekly/'.basename($path)))) {
            throw new RuntimeException('The weekly copy could not be saved.');
        }
        @chmod(self::dir('weekly/'.basename($path)), 0640);

        return true;
    }

    /** Delete copies beyond the newest 14 daily and 8 weekly, and unfinished files older than a day. */
    private static function prune(): int
    {
        $removed = 0;
        foreach (['daily' => self::KEEP_DAILY, 'weekly' => self::KEEP_WEEKLY] as $folder => $keep) {
            foreach (array_slice(self::files($folder), $keep) as $file) {
                $removed += @unlink($file['path']) ? 1 : 0;
            }
            foreach (glob(self::dir($folder).'/*.part') ?: [] as $part) {
                if (filemtime($part) < time() - 86400) {
                    @unlink($part);
                }
            }
        }

        return $removed;
    }

    /** When a backup was made, from its name (…-YYYY-MM-DD_HHMMSS.sql.gz.enc). */
    public static function fileTime(string $name): int
    {
        return preg_match('/(\d{4}-\d{2}-\d{2})_(\d{2})(\d{2})(\d{2})\.sql\.gz\.enc$/', $name, $m)
            ? (int) strtotime("{$m[1]} {$m[2]}:{$m[3]}:{$m[4]}") : 0;
    }

    /**
     * Backup files in one folder, newest first: [name, folder, path, bytes, time].
     *
     * @return list<array{name: string, folder: string, path: string, bytes: int, time: int}>
     */
    public static function files(string $folder): array
    {
        $files = [];
        foreach (glob(self::dir($folder).'/*.sql.gz.enc') ?: [] as $path) {
            $name = basename($path);
            if (preg_match(self::FILE_PATTERN, $name)) {
                $files[] = ['name' => $name, 'folder' => $folder, 'path' => $path, 'bytes' => (int) filesize($path), 'time' => self::fileTime($name)];
            }
        }
        usort($files, static fn (array $a, array $b): int => $b['time'] <=> $a['time'] ?: strcmp($b['name'], $a['name']));

        return $files;
    }

    /**
     * Every backup (daily and weekly), newest first.
     *
     * @return list<array{name: string, folder: string, path: string, bytes: int, time: int}>
     */
    public static function all(): array
    {
        $files = array_merge(self::files('daily'), self::files('weekly'));
        usort($files, static fn (array $a, array $b): int => $b['time'] <=> $a['time'] ?: strcmp($a['folder'], $b['folder']));

        return $files;
    }

    /** A backup file from "daily/name", "weekly/name", a bare name, or (command line only) a full path. */
    public static function resolve(string $file, bool $allowPath = false): string
    {
        if ($allowPath && is_file($file)) {
            return $file;
        }
        $parts = explode('/', str_replace('\\', '/', $file));
        $name = array_pop($parts);
        $folders = $parts ? [implode('/', $parts)] : ['daily', 'weekly'];
        if (! preg_match(self::FILE_PATTERN, $name)) {
            throw new RuntimeException('Not a backup file name: '.$file);
        }
        foreach ($folders as $folder) {
            if (in_array($folder, ['daily', 'weekly'], true) && is_file(self::dir("$folder/$name"))) {
                return self::dir("$folder/$name");
            }
        }
        throw new RuntimeException('Backup not found: '.$file);
    }

    /** Drop every table and view in the connection's database. Refuses the live database unless $allowLive. */
    public static function emptyDatabase(mysqli $db, bool $allowLive = false): void
    {
        $current = self::value($db, 'SELECT DATABASE()');
        if (! $allowLive && $current === self::config()['db']) {
            throw new RuntimeException("Refusing to empty the live database $current.");
        }
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        $result = self::rows($db, 'SHOW FULL TABLES');
        $objects = $result->fetch_all(MYSQLI_NUM);
        $result->free();
        foreach ($objects as [$name, $type]) {
            $db->query((strtoupper((string) $type) === 'VIEW' ? 'DROP VIEW IF EXISTS ' : 'DROP TABLE IF EXISTS ').self::ident((string) $name));
        }
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Restore a backup into $database (it must exist); an existing database is refused unless $overwrite.
     *
     * @return array<string, mixed>
     */
    public static function restore(string $path, string $database, bool $overwrite = false): array
    {
        if (! preg_match('/^[A-Za-z0-9_$-]{1,64}$/', $database)) {
            throw new RuntimeException('Not a valid database name: '.$database);
        }
        $key = self::key();
        $db = self::connect($database);
        try {
            $existing = (int) self::value($db, 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
            if ($existing > 0) {
                if (! $overwrite) {
                    throw new RuntimeException("$database already has $existing tables. Use --overwrite to replace them (every table in it is dropped first).");
                }
                self::emptyDatabase($db, true);
            }
            $statements = self::statements(self::read($path, $key));
            $count = 0;
            foreach ($statements as $sql) {
                $count++;
                try {
                    $db->query($sql);
                } catch (mysqli_sql_exception $error) {
                    throw new RuntimeException("Statement $count failed: ".$error->getMessage().' ('.mb_strimwidth((string) preg_replace('/\s+/', ' ', $sql), 0, 120, '…').')');
                }
            }
            $manifest = $statements->getReturn();
            if (! $manifest) {
                throw new RuntimeException('The backup has no manifest at its end, so it is incomplete.');
            }

            return ['statements' => $count, 'manifest' => $manifest, 'problems' => self::verify($db, $manifest)];
        } finally {
            $db->close();
        }
    }

    /**
     * Compare a restored database with the manifest.
     *
     * @param array<mixed> $manifest
     * @return list<string>
     */
    private static function verify(mysqli $db, array $manifest): array
    {
        $problems = [];
        foreach ((array) ($manifest['tables'] ?? []) as $table => $rows) {
            try {
                $found = (int) self::value($db, 'SELECT COUNT(*) FROM '.self::ident((string) $table));
            } catch (mysqli_sql_exception) {
                $problems[] = "Table $table is missing.";

                continue;
            }
            if ($found !== (int) $rows) {
                $problems[] = "Table $table has $found rows; the backup has $rows.";
            }
        }
        foreach ((array) ($manifest['views'] ?? []) as $view) {
            try {
                self::rows($db, 'SELECT 1 FROM '.self::ident((string) $view).' LIMIT 1')->free();
            } catch (mysqli_sql_exception $error) {
                $problems[] = "View $view does not work: ".$error->getMessage();
            }
        }
        $triggers = (int) self::value($db, 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()');
        if ($triggers !== count((array) ($manifest['triggers'] ?? []))) {
            $problems[] = "$triggers triggers were restored; the backup has ".count((array) ($manifest['triggers'] ?? [])).'.';
        }

        return $problems;
    }

    /** The scratch database the restore test fills and empties again. */
    public static function testDatabase(): string
    {
        $name = trim((string) config('atiera.backup_test_database'));

        return $name !== '' ? $name : self::config()['db'].'_restore_test';
    }

    /**
     * Prove a backup can be restored into the scratch database, then empty it. Never touches the live database.
     *
     * @return array<string, mixed>
     */
    public static function restoreTest(?string $path = null, string $by = 'cron'): array
    {
        $started = microtime(true);
        $entry = ['ok' => false, 'at' => date('c'), 'by' => $by, 'file' => null, 'database' => null, 'tables' => 0, 'rows' => 0,
            'seconds' => 0, 'problems' => [], 'error' => null];
        $lock = null;
        try {
            $lock = self::lock();
            if ($path === null) {
                $newest = self::all()[0] ?? null;
                if (! $newest) {
                    throw new RuntimeException('There is no backup to test yet.');
                }
                $path = $newest['path'];
            }
            $entry['file'] = basename(dirname($path)).'/'.basename($path);
            $target = self::testDatabase();
            $entry['database'] = $target;
            if ($target === self::config()['db']) {
                throw new RuntimeException('BACKUP_TEST_DB_NAME must be a different, empty database: the restore test deletes everything in it.');
            }
            $created = false;
            try {
                self::connect($target)->close();
            } catch (mysqli_sql_exception) {
                try {
                    $server = self::connect('');
                    $server->query('CREATE DATABASE '.self::ident($target).' CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                    $server->close();
                    $created = true;
                } catch (Throwable) {
                    throw new RuntimeException("The restore test needs an empty database named $target. Create it in your hosting panel and give the database user all privileges on it, or set BACKUP_TEST_DB_NAME in .env to an empty database you made.");
                }
            }
            try {
                $result = self::restore($path, $target, true);
                $entry['tables'] = count((array) $result['manifest']['tables']);
                $entry['rows'] = array_sum((array) $result['manifest']['tables']);
                $entry['problems'] = $result['problems'];
                $entry['ok'] = ! $result['problems'];
            } finally {
                try {
                    if ($created) {
                        $server = self::connect('');
                        $server->query('DROP DATABASE '.self::ident($target));
                        $server->close();
                    } else {
                        $db = self::connect($target);
                        self::emptyDatabase($db);
                        $db->close();
                    }
                } catch (Throwable $cleanup) {
                    error_log('Restore test clean-up failed: '.$cleanup->getMessage());
                }
            }
        } catch (Throwable $error) {
            $entry['error'] = $error->getMessage();
            error_log('Backup restore test failed: '.$error->getMessage());
        } finally {
            $entry['seconds'] = round(microtime(true) - $started, 1);
            self::unlock($lock);
        }
        self::saveStatus('restore_test', $entry);

        return $entry;
    }

    /* ----- status.json ----- */

    /** @return array<mixed> */
    public static function status(): array
    {
        $path = self::dir('status.json');
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $entry */
    public static function saveStatus(string $key, array $entry): void
    {
        try {
            self::prepareFolders();
            $status = self::status();
            $status[$key] = $entry;
            ini_set('serialize_precision', '-1');
            $temp = self::dir('status.json.'.bin2hex(random_bytes(4)));
            file_put_contents($temp, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            rename($temp, self::dir('status.json'));
        } catch (Throwable $error) {
            error_log('Backup status could not be saved: '.$error->getMessage());
        }
    }

    /**
     * For the status pages: state ok | warning | off and messages. ok = the last backup worked and is under 36 hours old,
     * and the last restore test (under 8 days old) passed.
     *
     * @param list<mixed> $files
     * @param array<mixed> $status
     * @return array<string, mixed>
     */
    public static function health(?array $status = null, ?int $now = null, ?array $files = null): array
    {
        $status ??= self::status();
        $now ??= time();
        $files ??= self::all();
        $backup = $status['backup'] ?? null;
        $test = $status['restore_test'] ?? null;
        $lastOk = $files ? (int) $files[0]['time'] : null;
        $age = $lastOk === null ? null : $now - $lastOk;
        $testAge = $test ? $now - (int) strtotime((string) $test['at']) : null;
        $messages = [];
        if (! $backup && $lastOk === null) {
            return ['state' => 'off', 'age' => null, 'test_age' => $testAge, 'messages' => ['No backup has been made yet. Set up the daily job php artisan backup:run (the scheduler runs it every night).']];
        }
        if ($backup && ! $backup['ok']) {
            $messages[] = 'The last backup failed: '.$backup['error'];
        }
        if ($age === null || $age > 36 * 3600) {
            $messages[] = 'The newest backup is more than a day and a half old. Is the daily job running?';
        }
        if (! $test) {
            $messages[] = 'No restore test has run yet.';
        } elseif (! $test['ok']) {
            $messages[] = 'The last restore test failed: '.($test['error'] ?: implode(' ', array_slice((array) $test['problems'], 0, 3)));
        } elseif ($testAge > 8 * 86400) {
            $messages[] = 'The last successful restore test is more than a week old.';
        }

        return ['state' => $messages ? 'warning' : 'ok', 'age' => $age, 'test_age' => $testAge, 'messages' => $messages];
    }

    /** 1536 => "1.5 KB". */
    public static function size(int $bytes): string
    {
        foreach ([[1073741824, 'GB'], [1048576, 'MB'], [1024, 'KB']] as [$size, $unit]) {
            if ($bytes >= $size) {
                return round($bytes / $size, 1).' '.$unit;
            }
        }

        return $bytes.' bytes';
    }
}
