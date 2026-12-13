<?php

declare(strict_types=1);

namespace App\Support;

/** A public file's address with ?v=<modified time>, so browsers fetch it again after it changes. */
final class Asset
{
    public static function v(string $path): string
    {
        $path = ltrim($path, '/');
        foreach ([public_path($path), base_path('legacy/public/'.$path)] as $file) {
            if (is_file($file)) {
                return '/'.$path.'?v='.filemtime($file);
            }
        }

        return '/'.$path;
    }
}
