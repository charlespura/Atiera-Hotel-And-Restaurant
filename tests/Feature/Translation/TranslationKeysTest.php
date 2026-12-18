<?php

use App\Hr3\Timesheet\TimesheetReportLayout;
use App\Support\Format;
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

it('keeps invoice amounts and purchase order identifiers in the right places in Filipino', function () {
    app()->setLocale('fil');
    $key = '3-way match failed: the invoice is %s but the deliveries received on %s are worth %s at PO prices. Ask the supplier for a corrected invoice, or receive the missing items first.';
    $message = sprintf(__($key), 'PHP 900.00', 'PO-EXAMPLE-123', 'PHP 600.00');
    expect($message)->toContain('PHP 900.00', 'PO-EXAMPLE-123', 'PHP 600.00')
        ->and(strpos($message, 'PHP 600.00'))->toBeLessThan(strpos($message, 'PO-EXAMPLE-123'));
});

it('localizes report headings while keeping employee names and remarks intact', function () {
    app()->setLocale('fil');
    $html = TimesheetReportLayout::html([
        ['employee_name' => 'Save Employee', 'department_name' => 'Kitchen', 'position_title' => 'Cook',
            'period_start' => '2026-12-18', 'total_hours' => 8, 'overtime_hours' => 0,
            'undertime_hours' => 0, 'break_hours' => 1, 'status' => 'Approved', 'remarks' => 'Custom staff note'],
    ], [], 'HR3', 'Prepared Person');
    expect($html)->toContain('ULAT NG TIMESHEET NG EMPLEYADO', 'Save Employee', 'Custom staff note', 'Prepared Person');
    expect(Format::date('2026-12-18', 'F'))->not->toBe('December');
    app()->setLocale('en');
    expect(Format::date('2026-12-18', 'F'))->toBe('December');
});
