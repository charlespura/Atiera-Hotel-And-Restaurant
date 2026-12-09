<?php

use App\Exceptions\RuleViolation;

test('upload store rejects a renamed plain text file', function () {
    $path = tempnam(sys_get_temp_dir(), 'atiera-upload-');
    file_put_contents($path, 'this is not a PDF');
    $upload = new Illuminate\Http\UploadedFile($path, 'report.pdf', 'application/pdf', null, true);

    try {
        app(App\Support\Files\UploadStore::class)->store($upload, 'documents');
        test()->fail('A renamed text file must be rejected.');
    } catch (RuleViolation $exception) {
        expect($exception->getMessage())->toContain('content does not match');
    } finally {
        @unlink($path);
    }
});

test('upload store refuses PDFs that include active scripts', function () {
    $path = tempnam(sys_get_temp_dir(), 'atiera-upload-');
    file_put_contents($path, "%PDF-1.4\n1 0 obj << /JavaScript (alert) >> endobj\n");

    try {
        app(App\Support\Files\UploadStore::class)->validatePdf($path);
        test()->fail('A PDF with active script content must be rejected.');
    } catch (RuleViolation $exception) {
        expect($exception->getMessage())->toContain('scripts or hidden files');
    } finally {
        @unlink($path);
    }
});
