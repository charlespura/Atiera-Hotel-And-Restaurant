<?php

namespace Tests\Feature\Fin\Financials;

use App\Fin\Financials\JournalPoster;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

/** Tables for the month closing and bank matching tests (database/migrations/20270115_month_closing.sql). */
final class ClosingSchema
{
    public static function tables(): void
    {
        LoyaltySchema::hotelAndRestaurant();
        DB::unprepared("
            ALTER TABLE fin_accounts ADD COLUMN type enum('Asset','Liability','Equity','Revenue','Expense') NULL DEFAULT 'Asset';
            CREATE TABLE fin_month_closings (closing_id bigint(20) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, month char(7) NULL, action enum('Closed','Reopened') NULL, note varchar(255) NULL,
                revenue decimal(14,2) NULL DEFAULT 0, expenses decimal(14,2) NULL DEFAULT 0, done_by char(36) NULL, done_at datetime NULL);
            CREATE TABLE fin_bank_statements (statement_id char(36) NOT NULL PRIMARY KEY, account_code varchar(10) NULL, date_from date NULL, date_to date NULL, opening_balance decimal(14,2) NULL,
                closing_balance decimal(14,2) NULL, status enum('Open','Finished') NULL DEFAULT 'Open', created_by char(36) NULL,
                created_at datetime NULL DEFAULT CURRENT_TIMESTAMP, finished_by char(36) NULL, finished_at datetime NULL, UNIQUE (account_code, date_from));
            CREATE TABLE fin_bank_lines (bank_line_id char(36) NOT NULL PRIMARY KEY, statement_id char(36) NULL, position int(11) NULL DEFAULT 0, line_date date NULL,
                description varchar(255) NULL, reference varchar(64) NULL, amount decimal(14,2) NULL, entry_id char(36) NULL);
            CREATE TABLE fin_bank_matches (journal_line_id char(36) NOT NULL PRIMARY KEY, statement_id char(36) NULL, bank_line_id char(36) NULL, cancel_group char(36) NULL,
                is_auto tinyint(1) NULL DEFAULT 0, matched_by char(36) NULL, matched_at datetime NULL);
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
