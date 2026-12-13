<?php

declare(strict_types=1);

namespace App\Support;

/** A public file's address with ?v=<modified time>, so browsers fetch it again after it changes. */
final class Asset
{
    public static function v(string $path): string
    {
        $path = ltrim($path, '/');
        $file = public_path($path);

        return '/'.$path.(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
