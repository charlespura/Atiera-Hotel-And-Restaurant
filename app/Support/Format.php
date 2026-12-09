<?php

namespace App\Support;

final class Format
{
    public static function money(int|float|string|null $amount): string
    {
        return "\u{20B1}" . number_format((float) $amount, 2);
    }
}
