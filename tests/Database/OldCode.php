<?php

namespace Tests\Database;

use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Where the parity tests find the old code they compare with. legacy/ is gone from the branch, so CI unpacks the
 * legacy-final tag and sets LEGACY_ROOT to its legacy/ folder (with its own composer install). Without that, the
 * comparisons are skipped and the Laravel side is still tested by the rest of the suite.
 */
final class OldCode
{
    public static function root(): string
    {
        $set = getenv('LEGACY_ROOT');
        $root = $set ?: base_path('legacy');
        if (is_file($root.'/app/System/hr.php') && is_file($root.'/vendor/autoload.php')) {
            return $root;
        }
        if ($set) {
            throw new RuntimeException("LEGACY_ROOT=$set is not the legacy/ folder of the legacy-final tag with its composer install.");
        }
        Assert::markTestSkipped('The old code is not here: unpack the legacy-final tag and set LEGACY_ROOT to compare with it.');
    }
}
