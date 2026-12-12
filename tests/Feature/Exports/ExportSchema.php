<?php

namespace Tests\Feature\Exports;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The export register tables (20261124_export_protection.sql) and a throw-away storage folder, for SQLite tests. */
final class ExportSchema
{
    public static function create(): string
    {
        Schema::create('report_export_settings', function (Blueprint $t) {
            $t->string('report_key')->primary();
            $t->string('protection')->default('password');
            $t->string('updated_by')->nullable();
        });
        Schema::create('report_exports', function (Blueprint $t) {
            $t->string('export_id')->primary();
            foreach (['report_key', 'report_label', 'format', 'protection', 'file_name'] as $c) {
                $t->string($c);
            }
            foreach (['password_encrypted', 'file_path', 'file_sha256', 'filters', 'page', 'exported_by', 'exported_by_name', 'ip_address'] as $c) {
                $t->text($c)->nullable();
            }
            $t->integer('row_count')->nullable();
            $t->dateTime('created_at');
            $t->dateTime('expires_at')->nullable();
            $t->integer('download_count')->default(0);
            $t->dateTime('last_downloaded_at')->nullable();
        });
        $root = sys_get_temp_dir().'/atiera-export-test-'.bin2hex(random_bytes(4));
        mkdir($root, 0770, true);
        config(['filesystems.disks.legacy_storage.root' => $root, 'atiera.data_key' => base64_encode(str_repeat('k', 32))]);

        return $root;
    }
}
