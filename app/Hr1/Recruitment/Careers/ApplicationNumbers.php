<?php

namespace App\Hr1\Recruitment\Careers;

use Illuminate\Support\Facades\DB;

/**
 * Hands out application reference numbers (APP-2026-00001) from the shared erp_sequences counter.
 *
 * The old way counted this year's applications and added one, so two applicants submitting at the same moment
 * picked the same number and the unique key on applications.reference_no refused the second one. The counter row
 * is locked inside the caller's transaction, so a second submission waits for the first and gets the next number.
 * The first number of a year continues after the highest one already in use, so existing numbers are never reused.
 *
 * Call it inside the transaction that inserts the application.
 */
final class ApplicationNumbers
{
    private const PREFIX = 'APP';

    public function next(): string
    {
        $year = (int) now()->format('Y');
        DB::table('erp_sequences')->insertOrIgnore(['prefix' => self::PREFIX, 'year' => $year, 'last_no' => 0]);
        $last = (int) DB::table('erp_sequences')->where('prefix', self::PREFIX)->where('year', $year)->lockForUpdate()->value('last_no');
        $number = max($last, $this->highestInUse($year));
        do {
            $number++;
            $reference = sprintf('%s-%d-%05d', self::PREFIX, $year, $number);
        } while (DB::table('applications')->where('reference_no', $reference)->exists());
        DB::table('erp_sequences')->where('prefix', self::PREFIX)->where('year', $year)->update(['last_no' => $number]);

        return $reference;
    }

    private function highestInUse(int $year): int
    {
        $highest = DB::table('applications')->where('reference_no', 'like', self::PREFIX.'-'.$year.'-%')->max('reference_no');

        return is_string($highest) ? (int) substr($highest, strlen(self::PREFIX.'-'.$year.'-')) : 0;
    }
}
