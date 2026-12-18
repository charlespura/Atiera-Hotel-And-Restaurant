<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class Format
{
    public static function money(int|float|string|null $amount): string
    {
        return "\u{20B1}".number_format((float) $amount, 2);
    }

    /** hr_date(): "Dec 9, 2026", or a dash when there is no date. */
    public static function date(?string $value, string $format = 'M j, Y'): string
    {
        if (! $value || str_starts_with($value, '0000')) {
            return '—';
        }
        $time = strtotime($value);

        if (! $time) {
            return '—';
        }
        if (app()->getLocale() === 'fil') {
            $date = CarbonImmutable::createFromTimestamp($time, (string) config('app.timezone'));
            $date->locale('fil');

            return $date->translatedFormat($format);
        }

        return date($format, $time);
    }
}
