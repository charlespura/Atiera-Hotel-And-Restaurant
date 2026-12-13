<?php

namespace App\Console\Commands;

use App\Support\FieldCrypto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Encrypt existing plain-text government ID numbers, bank account numbers, applicant ID numbers and 2FA secrets
 * (legacy tools/encrypt-sensitive-data.php). --init first creates HR_DATA_KEY in .env when it is missing. Safe to run
 * more than once: values that are already encrypted are skipped. Back up the database and .env first; without
 * HR_DATA_KEY the encrypted values cannot be read.
 */
final class EncryptSensitiveDataCommand extends Command
{
    protected $signature = 'atiera:encrypt-sensitive-data {--init : Create HR_DATA_KEY in .env if it is missing}';

    protected $description = 'Encrypt plain-text government IDs, bank numbers, applicant ID numbers and 2FA secrets';

    /** table, key, columns */
    public const TARGETS = [
        ['employee_government_ids', 'employee_id', ['sss_no', 'philhealth_no', 'pagibig_no', 'tin']],
        ['employee_bank_accounts', 'employee_id', ['account_no']],
        ['applicant_documents', 'document_id', ['id_number']],
        ['users', 'user_id', ['two_factor_secret']], // authenticator app secrets
    ];

    public function handle(): int
    {
        $envFile = $this->laravel->environmentFilePath();
        $inFile = is_file($envFile) && preg_match('/^\s*HR_DATA_KEY\s*=/m', (string) file_get_contents($envFile));
        if (! $inFile && (string) config('atiera.data_key') === '') {
            if (! $this->option('init')) {
                $this->error('HR_DATA_KEY is missing from .env. Run again with --init to create it.');

                return self::FAILURE;
            }
            $key = 'base64:'.base64_encode(random_bytes(32));
            $line = "\n# Encryption key for government IDs and bank numbers. Back it up with the database; never commit it.\n"
                .'HR_DATA_KEY='.$key."\n";
            if (@file_put_contents($envFile, $line, FILE_APPEND | LOCK_EX) === false) {
                $this->error('Could not write .env.');

                return self::FAILURE;
            }
            config(['atiera.data_key' => $key]);
            $this->line("Created HR_DATA_KEY in .env. Copy it to your backups and to the production server's .env.");
        }

        $crypto = new FieldCrypto;
        try {
            $crypto->encrypt('check'); // fails early if the key is unusable
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $total = 0;
        foreach (self::TARGETS as [$table, $key, $columns]) {
            $count = DB::transaction(function () use ($crypto, $table, $key, $columns): int {
                $count = 0;
                foreach (DB::table($table)->select([$key, ...$columns])->get() as $row) {
                    $changes = [];
                    foreach ($columns as $column) {
                        $value = $row->$column;
                        if ($value !== null && $value !== '' && ! $crypto->isEncrypted((string) $value)) {
                            $changes[$column] = $crypto->encrypt((string) $value);
                        }
                    }
                    if ($changes) {
                        DB::table($table)->where($key, $row->$key)->update($changes);
                        $count += count($changes);
                    }
                }

                return $count;
            });
            $this->line(str_pad($table, 26)."$count value(s) encrypted");
            $total += $count;
        }
        $this->line("Done: $total value(s) encrypted.");

        return self::SUCCESS;
    }
}
