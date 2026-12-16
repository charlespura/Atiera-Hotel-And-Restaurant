<?php

namespace Tests\Feature\System;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class MoveLegacyFilesTest extends TestCase
{
    private string $base;

    private string $publicPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/atiera-move-'.bin2hex(random_bytes(4));
        $this->publicPath = public_path();
        foreach ([
            'legacy/storage/.gitignore' => '*',
            'legacy/storage/private/.gitkeep' => '',
            'legacy/storage/backups/atiera_db-2026-12-01.sql.gz.enc' => 'backup',
            'legacy/storage/private/hr/leave/2026/'.str_repeat('a', 32).'.pdf' => 'leave',
            'legacy/storage/logs/cron_status.json' => '{}',
            'legacy/public/hr3/claims/uploads/receipt 1.jpg' => 'receipt',
            'legacy/public/uploads/leave_attachments/old.pdf' => 'old',
            'legacy/public/booking/index.php' => '<?php // page, not an upload',
            'data/backups/already.sql.gz.enc' => 'kept',
            'legacy/storage/backups/already.sql.gz.enc' => 'old copy',
            'public/.keep' => '',
        ] as $path => $contents) {
            File::ensureDirectoryExists(dirname($this->base.'/'.$path));
            file_put_contents($this->base.'/'.$path, $contents);
        }
        mkdir($this->base.'/assets-new');
        file_put_contents($this->base.'/assets-new/app.css', 'css');
        symlink($this->base.'/assets-new', $this->base.'/legacy/public/assets');
        config([
            'atiera.data_root' => $this->base.'/data',
            'filesystems.disks.private_files.root' => $this->base.'/data/private/hr',
        ]);
        $this->app->usePublicPath($this->base.'/public');
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->publicPath);
        File::deleteDirectory($this->base);
        parent::tearDown();
    }

    public function test_without_apply_it_only_lists_the_files(): void
    {
        $this->artisan('atiera:move-legacy-files', ['--from' => $this->base.'/legacy'])
            ->expectsOutputToContain('would move:')
            ->expectsOutputToContain('exists, left in place:')
            ->expectsOutputToContain('5 file(s) to move, 1 already there. Run again with --apply to move them.')
            ->assertSuccessful();

        $this->assertFileExists($this->base.'/legacy/storage/backups/atiera_db-2026-12-01.sql.gz.enc');
        $this->assertDirectoryDoesNotExist($this->base.'/data/private');
    }

    public function test_apply_moves_storage_and_uploads_and_never_overwrites(): void
    {
        $this->artisan('atiera:move-legacy-files', ['--from' => $this->base.'/legacy', '--apply' => true])
            ->expectsOutputToContain('5 moved, 1 already there, 0 failed.')
            ->assertSuccessful();

        $this->assertSame('backup', file_get_contents($this->base.'/data/backups/atiera_db-2026-12-01.sql.gz.enc'));
        $this->assertSame('leave', file_get_contents($this->base.'/data/private/hr/leave/2026/'.str_repeat('a', 32).'.pdf'));
        $this->assertSame('{}', file_get_contents($this->base.'/data/logs/cron_status.json'));
        $this->assertSame('receipt', file_get_contents($this->base.'/data/private/hr/legacy-claims/receipt 1.jpg'));
        $this->assertSame('old', file_get_contents($this->base.'/public/uploads/leave_attachments/old.pdf'));
        $this->assertFileDoesNotExist($this->base.'/legacy/storage/backups/atiera_db-2026-12-01.sql.gz.enc');
        $this->assertFileDoesNotExist($this->base.'/legacy/public/hr3/claims/uploads/receipt 1.jpg');
        $this->assertFileDoesNotExist($this->base.'/public/hr3/claims/uploads/receipt 1.jpg');

        // Not moved: placeholders, pages, files behind a symlink, and a file whose target exists.
        $this->assertFileExists($this->base.'/legacy/storage/.gitignore');
        $this->assertFileDoesNotExist($this->base.'/data/.gitignore');
        $this->assertFileExists($this->base.'/legacy/public/booking/index.php');
        $this->assertFileDoesNotExist($this->base.'/public/booking/index.php');
        $this->assertFileDoesNotExist($this->base.'/public/assets/app.css');
        $this->assertSame('kept', file_get_contents($this->base.'/data/backups/already.sql.gz.enc'));
        $this->assertSame('old copy', file_get_contents($this->base.'/legacy/storage/backups/already.sql.gz.enc'));
    }

    public function test_a_missing_legacy_folder_is_nothing_to_do(): void
    {
        $this->artisan('atiera:move-legacy-files', ['--from' => $this->base.'/nowhere'])
            ->expectsOutputToContain('Nothing to move')
            ->assertSuccessful();
    }
}
