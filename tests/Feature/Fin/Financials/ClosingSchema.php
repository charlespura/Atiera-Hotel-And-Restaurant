<?php

namespace Tests\Feature\Fin\Financials;

use App\Fin\Financials\JournalPoster;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

/** SQLite tables for the month closing and bank matching tests (database/migrations/20270115_month_closing.sql). */
final class ClosingSchema
{
    public static function tables(): void
    {
        LoyaltySchema::hotelAndRestaurant();
        DB::unprepared("
            ALTER TABLE fin_accounts ADD COLUMN type DEFAULT 'Asset';
            CREATE TABLE fin_month_closings (closing_id INTEGER PRIMARY KEY AUTOINCREMENT, month, action, note, revenue DEFAULT 0, expenses DEFAULT 0, done_by, done_at);
            CREATE TABLE fin_bank_statements (statement_id PRIMARY KEY, account_code, date_from, date_to, opening_balance, closing_balance, status DEFAULT 'Open', created_by,
                created_at DEFAULT CURRENT_TIMESTAMP, finished_by, finished_at, UNIQUE (account_code, date_from));
            CREATE TABLE fin_bank_lines (bank_line_id PRIMARY KEY, statement_id, position DEFAULT 0, line_date, description, reference, amount, entry_id);
            CREATE TABLE fin_bank_matches (journal_line_id PRIMARY KEY, statement_id, bank_line_id, cancel_group, is_auto DEFAULT 0, matched_by, matched_at);
        ");
        DB::table('fin_accounts')->whereIn('account_code', ['4000', '4100', '4110', '4300', '4800', '4900'])->update(['type' => 'Revenue']);
        DB::table('fin_accounts')->insert(['account_code' => '5900', 'name' => 'Bank charges', 'type' => 'Expense']);
    }

    /** A posted entry that moves money in (or, negative, out of) an account. @return string the entry id */
    public static function entry(string $date, float $amount, string $memo = '', string $account = '1010', string $other = '4000'): string
    {
        static $n = 0;

        return app(JournalPoster::class)->post('Test', 'test-'.++$n, $date, "Entry $n", $amount > 0
            ? [JournalPoster::debit($account, $amount, null, $memo), JournalPoster::credit($other, $amount)]
            : [JournalPoster::debit($other, -$amount), JournalPoster::credit($account, -$amount, null, $memo)], 'Posted', 'clerk');
    }

    /** The journal line of an entry on the bank account. */
    public static function line(string $entryId, string $account = '1010'): string
    {
        return (string) DB::table('fin_journal_lines')->where('entry_id', $entryId)->where('account_code', $account)->value('line_id');
    }
}
