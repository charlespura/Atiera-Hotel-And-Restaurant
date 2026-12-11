<?php

namespace App\Http\Controllers\Hr4\Diagnostics;

use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Form helpers shared by the Diagnostic Scheduling pages (legacy hr_in(), hr_date_in(), hr_num()). */
trait ReadsForm
{
    private function legacyRedirect(Request $request, string $base): RedirectResponse
    {
        return redirect($base.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? trim($value) : '';
    }

    /** A Y-m-d value, or null when it is not a valid date. */
    private function date(Request $request, string $key): ?string
    {
        $value = $this->text($request, $key);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    private function number(Request $request, string $key): float
    {
        $value = $this->text($request, $key);

        return is_numeric($value) ? (float) $value : 0.0;
    }
}
