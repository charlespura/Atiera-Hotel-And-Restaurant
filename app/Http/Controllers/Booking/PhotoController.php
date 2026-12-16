<?php

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingQueries;
use App\Support\PrivateFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /booking/photo.php?f=site/<year>/<hex>.jpg (legacy public/booking/photo.php): a room type, outlet or
 * landing-page photo staff uploaded. Only files registered in site_photos are served.
 */
final class PhotoController
{
    public function __invoke(BookingQueries $queries): BinaryFileResponse|Response
    {
        $file = is_string($value = request()->query('f')) ? $value : '';
        if (! preg_match('~^site/\d{4}/[a-f0-9]{32}\.jpg$~', $file) || ! $queries->isSitePhoto($file)) {
            return response('Photo not found.', 404);
        }
        $path = PrivateFile::path($file);
        if (! is_file($path)) {
            return response('Photo not found.', 404);
        }

        return response()->file($path, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
        ]);
    }
}
