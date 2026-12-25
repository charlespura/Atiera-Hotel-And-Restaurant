<?php

namespace Tests\Feature\Translation;

/**
 * Finds every English text the app passes through the translator, so TranslationKeysTest can check that
 * lang/fil.json has its Filipino.
 *
 *  - React: t('…'), tc('…', n) and the tk('…') marker in resources/js (resources/js/lib/i18n.ts).
 *  - PHP and Blade: __('…'), trans('…'), trans_choice('…', n) and @lang('…') in app/, routes/, resources/views/.
 *  - The frame's labels: the English labels of app/Shared/Navigation/Shell.php and ModuleTabs.php and the headings of
 *    resources/data/pages.php, which the frame translates as it draws them (Shell::say()).
 *
 * Only literal texts can be checked. A text drawn with t(label) must be marked where it is written (tk('…') in
 * React, __('…') at output time in PHP) or be one of the frame's labels.
 */
final class TranslationKeys
{
    /** Generated code and third-party UI parts that hold no app text. */
    private const SKIP = ['resources/js/actions/', 'resources/js/routes/', 'resources/js/wayfinder/'];

    /** @return array<string, list<string>> key => files that use it */
    public static function used(): array
    {
        $keys = [];
        foreach (self::files('resources/js', '/\.(ts|tsx|js)$/') as $file) {
            self::collect($keys, $file, '/(?<![\w.$])(?:t[ck]?|translate)\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\])*"|`(?:\\\\.|[^`\\\\$])*`)/s', 'js');
        }
        foreach ([...self::files('app', '/\.php$/'), ...self::files('routes', '/\.php$/'), ...self::files('resources/views', '/\.php$/')] as $file) {
            self::collect($keys, $file, '/(?<![\w>:$])(?:__|trans|trans_choice|@lang)\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\$])*")/s', 'php');
        }
        foreach (self::frameLabels() as $label => $file) {
            $keys[$label][] = $file;
        }

        return $keys;
    }

    /** The English labels the app frame shows: sidebar sections and links, short names, module tabs, page headings. */
    public static function frameLabels(): array
    {
        $labels = [];
        foreach (['app/Shared/Navigation/Shell.php', 'app/Shared/Navigation/ModuleTabs.php'] as $file) {
            $source = (string) file_get_contents(base_path($file));
            // A label is the first item of a link or tab row (['Label', '/path', …]) or a short name value.
            preg_match_all("/\\[\\s*'([A-Z][^'\\/]*?)'\\s*,\\s*(?:'\\/|\\[|\\\$)/", $source, $rows);
            preg_match_all("/'([A-Z][A-Za-z0-9 &·.-]*)'\\s*=>\\s*\\[/", $source, $sections);
            preg_match_all("/=>\\s*'([A-Z][A-Za-z &.-]*)'\\s*,/", $source, $values);
            preg_match_all("/\\[\\s*'\\/[^']*'\\s*,\\s*'([A-Z0-9][^']*)'/", $source, $tabs);
            foreach ([...$rows[1], ...$sections[1], ...$values[1], ...$tabs[1]] as $label) {
                foreach (self::parts($label) as $part) {
                    $labels[$part] = $file;
                }
            }
        }
        $pages = require base_path('resources/data/pages.php');
        foreach ($pages as $row) {
            if (is_array($row) && is_string($row[0] ?? null)) {
                foreach (self::parts($row[0]) as $part) {
                    $labels[$part] = 'resources/data/pages.php';
                }
            }
        }

        return $labels;
    }

    /** 'HR1 · Talent Acquisition' → ['Talent Acquisition']; 'Employee | Add Employee' → both halves. */
    private static function parts(string $label): array
    {
        $parts = [];
        foreach (explode(' | ', $label) as $half) {
            $pieces = explode('·', $half, 2);
            $parts[] = trim(count($pieces) === 2 ? $pieces[1] : $half);
        }

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /** @return list<string> */
    private static function files(string $dir, string $pattern): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $relative = str_replace(base_path().'/', '', $file->getPathname());
            if (preg_match($pattern, $relative) && ! array_filter(self::SKIP, static fn (string $skip): bool => str_starts_with($relative, $skip))) {
                $out[] = $relative;
            }
        }
        sort($out);

        return $out;
    }

    /** @param  array<string, list<string>>  $keys */
    private static function collect(array &$keys, string $file, string $pattern, string $kind): void
    {
        preg_match_all($pattern, (string) file_get_contents(base_path($file)), $matches);
        foreach ($matches[1] as $literal) {
            $key = self::unquote($literal, $kind);
            if ($key === '' || self::isGroupKey($key)) {
                continue;
            }
            $keys[$key][] = $file;
        }
    }

    /** Laravel's own group keys (validation.required, passwords.reset) live in lang/fil/*.php, not fil.json. */
    public static function isGroupKey(string $key): bool
    {
        return (bool) preg_match('/^(auth|pagination|passwords|validation)\.[\w.-]+$/', $key);
    }

    private static function unquote(string $literal, string $kind): string
    {
        $quote = $literal[0];
        $body = substr($literal, 1, -1);
        if ($kind === 'php' && $quote === "'") {
            return str_replace(["\\'", '\\\\'], ["'", '\\'], $body);
        }

        return (string) preg_replace_callback('/\\\\(.)/s', static fn (array $m): string => match ($m[1]) {
            'n' => "\n", 't' => "\t", default => $m[1],
        }, $body);
    }

    /** ':name' placeholders, case-insensitive (':Name' and ':NAME' change only the case of the value). */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:([a-zA-Z_][a-zA-Z0-9_]*)/', $text, $matches);
        $names = array_unique(array_map('strtolower', $matches[1]));
        sort($names);

        return $names;
    }
}
