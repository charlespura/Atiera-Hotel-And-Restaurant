<?php

use App\Adm\Administrative\RecordService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

test('record versions use legacy-compatible private storage and disposal retains the history', function () {
    $disk = Storage::fake('legacy_private');
    config(['filesystems.disks.legacy_private.root' => $disk->path('')]);
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('group_key');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
    });
    Schema::create('records_documents', function (Blueprint $table): void {
        $table->string('document_id')->primary();
        $table->string('title');
        $table->string('category');
        $table->string('access');
        $table->string('created_by');
        $table->unsignedSmallInteger('retention_years')->nullable();
        $table->date('dispose_after')->nullable();
        $table->string('status')->default('Active');
        $table->unsignedSmallInteger('current_version')->default(1);
    });
    Schema::create('records_versions', function (Blueprint $table): void {
        $table->string('version_id')->primary();
        $table->string('document_id');
        $table->unsignedSmallInteger('version_no');
        $table->string('file_path')->nullable();
        $table->string('original_name');
        $table->unsignedInteger('file_size');
        $table->string('note')->nullable();
        $table->string('uploaded_by');
        $table->string('uploaded_by_name');
        $table->timestamp('created_at')->useCurrent();
        $table->unique(['document_id', 'version_no']);
    });
    DB::table('hr_configurable_types')->insert(['group_key' => 'record_category', 'name' => 'Memo']);
    $service = app(RecordService::class);
    $actor = ['user_id' => 'staff', 'name' => 'Mia Santos'];
    $file = fn () => UploadedFile::fake()->createWithContent('memo.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    $id = $service->upload($file(), ['title' => 'Old memo', 'category' => 'Memo', 'access' => 'All staff', 'retention_years' => 1], $actor);

    $firstFile = DB::table('records_versions')->value('file_path');
    $disk->assertExists($firstFile);
    expect(fn () => $service->dispose($id))->toThrow(RuleViolation::class, 'This document is not due for disposal yet.');
    $service->setArchived($id, true);
    expect(fn () => $service->addVersion($id, $file(), null, $actor))->toThrow(RuleViolation::class, 'Restore the document');
    expect($disk->allFiles())->toBe([$firstFile]);

    $service->setArchived($id, false);
    expect($service->addVersion($id, $file(), 'Revised memo', $actor))->toBe(2);
    $document = DB::table('records_documents')->where('document_id', $id)->first();
    $versions = $service->versions($document);
    expect($versions[0]->version_no)->toBe(2)->and($versions[0]->available)->toBeTrue()
        ->and(property_exists($versions[0], 'file_path'))->toBeFalse();

    DB::table('records_documents')->where('document_id', $id)->update(['dispose_after' => now()->toDateString()]);
    $service->dispose($id);
    expect(DB::table('records_documents')->where('document_id', $id)->value('status'))->toBe('Disposed')
        ->and(DB::table('records_versions')->where('document_id', $id)->whereNull('file_path')->count())->toBe(2)
        ->and($disk->allFiles())->toBe([]);
    expect(fn () => $service->dispose($id))->toThrow(RuleViolation::class, 'This document is not due for disposal yet.');
});
