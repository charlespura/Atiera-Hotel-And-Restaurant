<?php

namespace Tests\Database;

use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Where the parity tests find the old code they compare with. legacy/ is gone from the branch, so CI unpacks the
 * last commit that had legacy/ (LEGACY_COMMIT in ci.yml) and sets LEGACY_ROOT to its legacy/ folder (with its own composer install). Without that, the
 * comparisons are skipped and the Laravel side is still tested by the rest of the suite.
 */
final class OldCode
{
    public static function root(): string
    {
        return self::find()
            ?? Assert::markTestSkipped('The old code is not here: check out the last commit with legacy/ (docs/archive/Laravel13.md, Phase 9) and set LEGACY_ROOT to compare with it.');
    }

    /** The old code's folder, or null when it is not here (for clean-up that must not skip). */
    public static function find(): ?string
    {
        $set = getenv('LEGACY_ROOT');
        $root = $set ?: base_path('legacy');
        if (is_file($root.'/app/System/hr.php') && is_file($root.'/vendor/autoload.php')) {
            return $root;
        }
        if ($set) {
            throw new RuntimeException("LEGACY_ROOT=$set is not a legacy/ folder with its composer install (docs/archive/Laravel13.md, Phase 9).");
        }

        return null;
    }
}
