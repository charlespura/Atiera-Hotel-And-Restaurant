<?php

/**
 * Encrypts existing plain-text government ID numbers, bank account numbers, applicant ID numbers and 2FA secrets.
 *
 *   php tools/encrypt-sensitive-data.php --init   create HR_DATA_KEY in .env if it is missing, then encrypt
 *   php tools/encrypt-sensitive-data.php          encrypt (the key must already exist)
 *
 * Safe to run more than once: values that are already encrypted are skipped.
 * Back up the database and .env first. Without HR_DATA_KEY the encrypted values cannot be read.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require __DIR__ . '/../bootstrap/paths.php';
require APP_ROOT . '/app/Support/system/crypto.php';

$envFile = APP_ROOT . '/.env';
$hasKey = is_file($envFile) && preg_match('/^\s*HR_DATA_KEY\s*=/m', (string) file_get_contents($envFile));
if (!$hasKey) {
    if (!in_array('--init', $argv, true)) {
        fwrite(STDERR, "HR_DATA_KEY is missing from .env. Run again with --init to create it.\n");
        exit(1);
    }
    $line = "\n# Encryption key for government IDs and bank numbers. Back it up with the database; never commit it.\n"
        . 'HR_DATA_KEY=base64:' . base64_encode(random_bytes(32)) . "\n";
    if (file_put_contents($envFile, $line, FILE_APPEND | LOCK_EX) === false) {
        fwrite(STDERR, "Could not write .env.\n");
        exit(1);
    }
    echo "Created HR_DATA_KEY in .env. Copy it to your backups and to the production server's .env.\n";
}
hr_crypto_key(); // fails early if the key is unusable

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once APP_ROOT . '/app/Support/system/db.php';
$db = hr_db();

$targets = [
    ['employee_government_ids', 'employee_id', ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']],
    ['employee_bank_accounts', 'employee_id', ['account_no']],
    ['applicant_documents', 'document_id', ['id_number']],
    ['users', 'user_id', ['two_factor_secret']], // authenticator app secrets (app_auth_secret_store() in login-security.php)
];
$total = 0;
foreach ($targets as [$table, $key, $columns]) {
    $count = 0;
    $db->begin_transaction();
    $rows = $db->query("SELECT `$key`, `" . implode('`, `', $columns) . "` FROM `$table`")->fetch_all(MYSQLI_ASSOC);
    foreach ($rows as $row) {
        $changes = [];
        foreach ($columns as $column) {
            $value = $row[$column];
            if ($value !== null && $value !== '' && !hr_is_encrypted($value)) {
                $changes[$column] = hr_encrypt($value);
            }
        }
        if (!$changes) {
            continue;
        }
        $set = implode(', ', array_map(static fn ($c) => "`$c` = ?", array_keys($changes)));
        $stmt = $db->prepare("UPDATE `$table` SET $set WHERE `$key` = ?");
        $values = [...array_values($changes), $row[$key]];
        $stmt->bind_param(str_repeat('s', count($values)), ...$values);
        $stmt->execute();
        $stmt->close();
        $count += count($changes);
    }
    $db->commit();
    echo str_pad($table, 26) . "$count value(s) encrypted\n";
    $total += $count;
}
echo "Done: $total value(s) encrypted.\n";
