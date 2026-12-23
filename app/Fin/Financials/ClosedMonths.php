<?php

namespace App\Fin\Financials;

use Illuminate\Support\Facades\DB as LaravelDB;

/** How far the books are closed. MonthClosing changes it; JournalPoster and LedgerService ask before every posting. */
final class ClosedMonths
{
    public const SETTING = 'fin_closed_through';

    /**
     * The last closed day, or null. Inside Db::tx() the row stays share-locked until the posting is saved, so a month
     * cannot be closed while an entry for it is still being written.
     */
    public function through(): ?string
    {
        $value = (string) LaravelDB::table('erp_settings')->where('setting_key', self::SETTING)->sharedLock()->value('value');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }

    public static function nextDay(string $date): string
    {
        return date('Y-m-d', (int) strtotime("$date +1 day"));
    }
}
