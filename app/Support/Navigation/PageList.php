<?php

declare(strict_types=1);

namespace App\Support\Navigation;

/**
 * The one list of staff pages (resources/data/pages.php): each page's heading, module and who may open it.
 * Shell reads the headings and modules, PageAccess the access rules.
 */
final class PageList
{
    /** @var array<string, array{0: ?string, 1: ?string, 2: array<string, mixed>|string}>|null */
    private static ?array $pages = null;

    /** @return array<string, array{0: ?string, 1: ?string, 2: array<string, mixed>|string}> */
    public static function all(): array
    {
        return self::$pages ??= require resource_path('data/pages.php');
    }

    /** "/hr3/leave/assign-leave.php?x=1", "hr3/leave/assign-leave.php" and "/hr3/leave/assign-leave" are one page. */
    public static function key(string $path): string
    {
        $path = (string) strtok($path, '?#');

        return '/'.(string) preg_replace('/\.php$/', '', ltrim($path, '/'));
    }

    /** @return array{0: ?string, 1: ?string, 2: array<string, mixed>|string}|null the page's own row */
    public static function find(string $path): ?array
    {
        return self::all()[self::key($path)] ?? null;
    }

    /** @return array{0: ?string, 1: ?string}|null heading and module; a record page takes its list's */
    public static function heading(string $path): ?array
    {
        $pages = self::all();
        for ($candidate = self::key($path); $candidate !== '' && $candidate !== '/'; $candidate = dirname($candidate)) {
            if (isset($pages[$candidate]) && $pages[$candidate][0] !== null) {
                return [$pages[$candidate][0], $pages[$candidate][1]];
            }
        }

        return null;
    }
}
