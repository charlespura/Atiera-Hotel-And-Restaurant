<?php

use Tests\Feature\Translation\TranslationKeys;

/*
 * Keeps Filipino complete: every English text the app translates (t() in React, __() in PHP, the frame's labels) must
 * have its line in lang/fil.json, with the same :placeholders, and Laravel's own message files must exist in lang/fil.
 * docs/translation.md says how to add a word.
 */

function filipinoWords(): array
{
    $words = json_decode((string) file_get_contents(base_path('lang/fil.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($words)->toBeArray();

    return $words;
}

it('has the Filipino for every English text the app shows', function () {
    $words = filipinoWords();
    $missing = [];
    foreach (TranslationKeys::used() as $key => $files) {
        if (! array_key_exists($key, $words)) {
            $missing[] = '"'.$key.'" (used in '.implode(', ', array_slice(array_unique($files), 0, 3)).')';
        }
    }
    sort($missing);

    expect($missing)->toBe([], "These texts have no Filipino in lang/fil.json yet:\n".implode("\n", $missing));
});

it('keeps every placeholder and fills every line', function () {
    $problems = [];
    foreach (filipinoWords() as $english => $filipino) {
        if (! is_string($filipino) || trim($filipino) === '') {
            $problems[] = '"'.$english.'" has an empty translation';

            continue;
        }
        if (TranslationKeys::placeholders((string) $english) !== TranslationKeys::placeholders($filipino)) {
            $problems[] = '"'.$english.'" → "'.$filipino.'" changes the :placeholders';
        }
        if (substr_count((string) $english, '|') !== substr_count($filipino, '|')) {
            $problems[] = '"'.$english.'" → "'.$filipino.'" changes the plural forms (|)';
        }
    }

    expect($problems)->toBe([], implode("\n", $problems));
});

it('has Laravel\'s own messages in Filipino with the same keys as English', function () {
    foreach (['auth', 'pagination', 'passwords', 'validation'] as $group) {
        $english = require base_path("lang/en/{$group}.php");
        $filipino = require base_path("lang/fil/{$group}.php");
        $flatten = static function (array $lines, string $prefix = '') use (&$flatten): array {
            $out = [];
            foreach ($lines as $key => $line) {
                $out += is_array($line) ? $flatten($line, $prefix.$key.'.') : [$prefix.$key => $line];
            }

            return $out;
        };
        $en = $flatten($english);
        $fil = $flatten($filipino);
        expect(array_keys($fil))->toEqualCanonicalizing(array_keys($en), "lang/fil/{$group}.php");
        foreach ($en as $key => $line) {
            expect(TranslationKeys::placeholders((string) $fil[$key]))->toBe(TranslationKeys::placeholders((string) $line), "{$group}.{$key}");
        }
    }
});

it('translates with Laravel\'s translator in Filipino and falls back to English', function () {
    app()->setLocale('fil');
    expect(__('Language'))->toBe(filipinoWords()['Language'])
        ->and(__('A text nobody translated'))->toBe('A text nobody translated')
        ->and(__('validation.required', ['attribute' => 'email']))->not->toBe('validation.required');
});

it('checks module tab labels and numbered department headings without treating paths as text', function () {
    $labels = TranslationKeys::frameLabels();
    expect($labels)->toHaveKeys(['Library and requirements', 'Talent Acquisition', 'Compensation and HCM']);
    foreach (array_keys($labels) as $label) {
        expect(str_starts_with((string) $label, '/'))->toBeFalse();
    }
});
