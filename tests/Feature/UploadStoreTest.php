<?php

use App\Exceptions\RuleViolation;
use App\Support\Files\UploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

function uploadStorePng(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'atiera-upload-');
    $image = imagecreatetruecolor(4, 4);
    imagepng($image, $path);
    imagedestroy($image);

    return new UploadedFile($path, $name, 'image/png', null, true);
}

test('upload store saves and finds files on the private_files disk', function () {
    $disk = Storage::fake('private_files');
    $store = app(UploadStore::class);

    $relative = $store->store(uploadStorePng('photo.png'), 'documents', ['png']);

    expect($relative)->toMatch('~^documents/\d{4}/[a-f0-9]{32}\.png$~');
    $disk->assertExists($relative);
    expect($store->resolve($relative))->toBe($disk->path($relative));
});

test('upload store answers not found for a file that is not on the disk', function () {
    Storage::fake('private_files');

    app(UploadStore::class)->resolve('documents/2026/'.str_repeat('a', 32).'.pdf');
})->throws(NotFoundHttpException::class);

test('diagnostics and applicant deletes remove the file from the private_files disk', function () {
    $disk = Storage::fake('private_files');
    $store = app(UploadStore::class);
    $diagnostics = $store->store(uploadStorePng('signature.png'), 'diagnostics', ['png']);
    $resume = $store->store(uploadStorePng('photo.png'), 'applicantprofile', ['png']);

    app(App\Hr4\Diagnostics\Diagnostics::class)->forget($diagnostics);
    app(App\Hr1\Recruitment\Careers\ApplicantFiles::class)->delete($resume);
    app(App\Hr4\Diagnostics\Diagnostics::class)->forget($diagnostics); // already gone: no error

    $disk->assertMissing($diagnostics);
    $disk->assertMissing($resume);
});
