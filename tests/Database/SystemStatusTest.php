<?php

namespace Tests\Database;

use App\System\Backup\Backup;
use App\System\SystemStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class SystemStatusTest extends TestCase
{
    use Hr4Parity;

    public function test_department_and_delivery_status_match_legacy(): void
    {
        $script = <<<'PHP'
            require_once APP_ROOT . '/app/System/system-status.php';
            $out['departments'] = array_map(static fn ($d) => [$d['code'], $d['state'], $d['missing'], $d['files'], $d['week_changes']], app_system_department_status(hr_db()));
            $email = app_system_email_status(hr_db());
            $out['email'] = [$email['waiting'], $email['sent'], $email['failed']];
            $discord = app_system_discord_status(hr_db());
            $out['discord'] = [$discord['sent'], $discord['failed']];
            PHP;
        $expected = $this->legacy('demo.admin', $script);
        $status = app(SystemStatus::class);
        $this->assertSame($expected['departments'], array_map(static fn ($d) => [$d['code'], $d['state'], $d['missing'], $d['files'], $d['week_changes']], $status->departments()));
        $email = $status->email();
        $this->assertSame($expected['email'], [$email['waiting'], $email['sent'], $email['failed']]);
        $discord = $status->discord();
        $this->assertSame($expected['discord'], [$discord['sent'], $discord['failed']]);
    }

    public function test_a_real_backup_restores_into_the_scratch_database(): void
    {
        // A dump reads the committed data, so leave the test transaction first (nothing was changed in it).
        DB::rollBack();
        $root = sys_get_temp_dir().'/atiera-backup-'.bin2hex(random_bytes(4));
        config(['atiera.data_root' => $root, 'atiera.backup_key' => 'base64:'.base64_encode(random_bytes(32)), 'atiera.backup_test_database' => 'atiera_db_test_restore']);
        try {
            $backup = Backup::run('test');
            $this->assertTrue($backup['ok'], (string) $backup['error']);
            $this->assertGreaterThan(50, $backup['tables']);
            $test = Backup::restoreTest(Backup::resolve($backup['file']), 'test');
            $this->assertTrue($test['ok'], (string) ($test['error'] ?? implode(' ', $test['problems'])));
            $this->assertSame($backup['tables'], $test['tables']);
            $this->assertSame($backup['rows'], $test['rows']);
            $this->assertTrue(Backup::status()['restore_test']['ok']);
        } finally {
            File::deleteDirectory($root);
            DB::beginTransaction();
        }
    }
}
