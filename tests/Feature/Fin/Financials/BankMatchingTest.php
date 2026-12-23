<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BankMatching;
use App\Fin\Financials\BankStatementFile;
use App\Fin\Financials\ClosedMonths;
use App\Fin\Financials\LedgerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Fin\Financials\ClosingSchema;
use Tests\Feature\Hr4\Hr4Schema;

/** Reading a bank statement and matching it with the books. */
beforeEach(function (): void {
    $this->withoutVite();
    ClosingSchema::tables();
    $this->actingAs(Hr4Schema::user('clerk', ['ledger.view' => 'all', 'ledger.post' => 'all']));
    Hr4Schema::user('manager', ['ledger.approve' => 'all']);
    $this->bank = app(BankMatching::class);
});

/** @param list<array{0: string, 1: float, 2?: string, 3?: string}> $lines date, amount, reference, description */
function statement(array $lines, float $opening = 0, string $from = '2026-11-01', string $to = '2026-11-30'): array
{
    $lines = array_map(fn (array $line): array => ['date' => $line[0], 'amount' => $line[1], 'reference' => $line[2] ?? '', 'description' => $line[3] ?? 'Bank line'], $lines);

    return app(BankMatching::class)->create(['account_code' => '1010', 'date_from' => $from, 'date_to' => $to, 'opening_balance' => $opening,
        'closing_balance' => round($opening + array_sum(array_column($lines, 'amount')), 2)], $lines, 'clerk', '2026-12-23');
}

it('reads the ways banks write their files', function (string $csv, array $expected): void {
    expect(array_map(fn (array $line): array => [$line['date'], $line['amount'], $line['reference'], $line['description']], BankStatementFile::read($csv)))->toBe($expected);
})->with([
    'withdrawals and deposits, with a title above and the balance' => ["ATIERA Hotel,,,,\nAccount 1234,,,,\nDate,Description,Withdrawal,Deposit,Balance\n12/01/2026,Opening,,,\"10,000.00\"\n12/05/2026,Card sales,,\"1,250.50\",\"11,250.50\"\n12/06/2026,\"Service fee, monthly\",300.00,,\"10,950.50\"\n",
        [['2026-12-05', 1250.5, '', 'Card sales'], ['2026-12-06', -300.0, '', 'Service fee, monthly']]],
    'one signed amount, year first' => ["Transaction Date;Reference No;Particulars;Amount\n2026-12-05;CHK 001;Check;-500\n2026-12-06;;Deposit;(75.25)\n", [['2026-12-05', -500.0, 'CHK 001', 'Check'], ['2026-12-06', -75.25, '', 'Deposit']]],
    'an amount with DR and CR' => ["Date\tDetails\tAmount\tDR/CR\n13/12/2026\tFee\t20.00\tDR\n05/12/2026\tCard\t90.00\tCR\n", [['2026-12-13', -20.0, '', 'Fee'], ['2026-12-05', 90.0, '', 'Card']]],
    'months in words' => ["Date,Description,Amount\n\"Dec 5, 2026\",Card,90\n06-Dec-26,Fee,-1\n", [['2026-12-05', 90.0, '', 'Card'], ['2026-12-06', -1.0, '', 'Fee']]],
]);

it('says what is wrong with a file', function (): void {
    expect(fn () => BankStatementFile::read("Name,Total\nAna,5\n"))->toThrow(RuleViolation::class, 'The file needs a heading row')
        ->and(fn () => BankStatementFile::read("Date,Description,Amount\nyesterday,Card,90\n"))->toThrow(RuleViolation::class, 'Row 2: the date is not clear.')
        ->and(fn () => BankStatementFile::read("Date,Description,Amount\n02/31/2026,Card,90\n"))->toThrow(RuleViolation::class, 'Row 2');
});

it('matches by itself only what is certain', function (): void {
    $card = ClosingSchema::entry('2026-11-03', 1000, 'Card APPR-778812');
    ClosingSchema::entry('2026-11-03', 1000, 'Card other guest');
    $only = ClosingSchema::entry('2026-11-10', -450);
    ClosingSchema::entry('2026-11-20', 70);
    ClosingSchema::entry('2026-11-21', 70);

    [$id, $matched] = statement([['2026-11-05', 1000, '778812'], ['2026-11-12', -450], ['2026-11-22', 70], ['2026-11-25', 33]]);
    expect($matched)->toBe(2);
    $view = $this->bank->view($id);
    expect(array_map(fn (array $line): ?string => $line['matches'][0]['line_id'] ?? null, $view['lines']))->toBe([ClosingSchema::line($card), ClosingSchema::line($only), null, null])
        ->and($view['unmatched'])->toBe(2)->and($view['open'])->toHaveCount(3)->and($view['books'])->toBe(1690.0)->and($view['outstanding'])->toBe(1140.0)->and($view['difference'])->toBe(-103.0);
});

it('matches one bank line with a day of card sales, and entries that cancel each other', function (): void {
    $sales = [ClosingSchema::entry('2026-11-03', 100), ClosingSchema::entry('2026-11-03', 250), ClosingSchema::entry('2026-11-03', 50)];
    $cancel = [ClosingSchema::entry('2026-11-08', 900), ClosingSchema::entry('2026-11-08', -900)];
    [$id] = statement([['2026-11-04', 400]]);
    $line = $this->bank->view($id)['lines'][0]['bank_line_id'];
    $ids = array_map(fn (string $entry): string => ClosingSchema::line($entry), $sales);

    expect(fn () => $this->bank->match($id, $line, array_slice($ids, 0, 2), 'clerk'))->toThrow(RuleViolation::class, 'The entries add up to ₱350.00, but the bank line is ₱400.00.')
        ->and(fn () => $this->bank->match($id, null, $ids, 'clerk'))->toThrow(RuleViolation::class, 'Entries cancel each other only when they add up to zero.');
    $this->bank->match($id, $line, $ids, 'clerk');
    $this->bank->match($id, null, array_map(fn (string $entry): string => ClosingSchema::line($entry), $cancel), 'clerk');
    $view = $this->bank->view($id);
    expect($view['lines'][0]['matches'])->toHaveCount(3)->and($view['cancelled'])->toHaveCount(1)->and($view['open'])->toBe([])->and($view['difference'])->toBe(0.0)
        ->and(fn () => $this->bank->match($id, $line, $ids, 'clerk'))->toThrow(RuleViolation::class);

    $this->bank->unmatch($id, $view['cancelled'][0][0]['cancel_group']);
    expect($this->bank->view($id)['open'])->toHaveCount(2);
});

it('prepares the entry of a bank fee, and matches it once another person posts it', function (): void {
    [$id] = statement([['2026-11-28', -150, '', 'Monthly service fee']]);
    $line = $this->bank->view($id)['lines'][0]['bank_line_id'];
    expect(fn () => $this->bank->finish($id, 'clerk'))->toThrow(RuleViolation::class, 'Bank lines without an entry: 1.')
        ->and(fn () => $this->bank->record($id, $line, '1010', '', 'clerk', 'Clerk'))->toThrow(RuleViolation::class);
    $entry = $this->bank->record($id, $line, '5900', '', 'clerk', 'Clerk');
    $row = (array) DB::table('fin_journal')->where('entry_id', $entry)->first();
    expect($row['status'])->toBe('Draft')->and($row['entry_date'])->toBe('2026-11-28')->and($row['description'])->toBe('Monthly service fee')
        ->and(fn () => $this->bank->record($id, $line, '5900', '', 'clerk', 'Clerk'))->toThrow(RuleViolation::class, 'This bank line already has an entry.')
        ->and(fn () => app(LedgerService::class)->post($row, 'clerk'))->toThrow(RuleViolation::class);

    app(LedgerService::class)->post($row, 'manager');
    $this->bank->finish($id, 'clerk');
    expect($this->bank->find($id)['status'])->toBe('Finished')
        ->and(fn () => $this->bank->unmatch($id, $line))->toThrow(RuleViolation::class, 'This statement is finished. Open it again to change it.');
});

it('counts what the bank pays later, and keeps the statements in a row', function (): void {
    ClosingSchema::entry('2026-10-15', 5000); // before the first statement: already in its opening balance
    ClosingSchema::entry('2026-11-05', 300);
    ClosingSchema::entry('2026-11-30', 80); // paid by the bank in December
    [$november] = statement([['2026-11-06', 300]], 5000);
    $view = $this->bank->view($november);
    expect($view['difference'])->toBe(0.0)->and($view['outstanding'])->toBe(80.0)->and($view['start_difference'])->toBe(0.0);
    $this->bank->finish($november, 'clerk');

    expect($this->bank->next('1010'))->toBe(['date_from' => '2026-12-01', 'opening_balance' => 5300.0]);
    [$december, $matched] = $this->bank->create(['account_code' => '1010', 'date_from' => '2026-12-03', 'date_to' => '2026-12-15', 'opening_balance' => 1, 'closing_balance' => 5380],
        [['date' => '2026-12-02', 'description' => 'Card', 'reference' => '', 'amount' => 80.0]], 'clerk', '2026-12-23');
    expect($matched)->toBe(1)->and($this->bank->find($december)['date_from'])->toBe('2026-12-01')->and($this->bank->view($december)['difference'])->toBe(0.0)
        ->and($this->bank->view($november)['difference'])->toBe(0.0); // still outstanding on the November statement

    expect(fn () => $this->bank->reopen($november))->toThrow(RuleViolation::class, 'Only the last statement of an account can be opened again');
    $this->bank->delete($december);
    $this->bank->reopen($november);
    expect($this->bank->find($november)['status'])->toBe('Open');
    $this->bank->finish($november, 'clerk');
    DB::table('erp_settings')->insert(['setting_key' => ClosedMonths::SETTING, 'value' => '2026-11-30']);
    expect(fn () => $this->bank->reopen($november))->toThrow(RuleViolation::class);
});

it('refuses a statement that does not add up', function (): void {
    $create = fn (array $in, array $lines = []) => $this->bank->create($in + ['account_code' => '1010', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30', 'opening_balance' => 100, 'closing_balance' => 100], $lines, 'clerk', '2026-12-23');
    $line = ['date' => '2026-11-06', 'description' => 'Card', 'reference' => '', 'amount' => 50.0];
    expect(fn () => $create([], [$line]))->toThrow(RuleViolation::class, 'A line is missing or has the wrong amount (₱50.00).')
        ->and(fn () => $create(['closing_balance' => 150], [['date' => '2026-12-06'] + $line]))->toThrow(RuleViolation::class, 'The line of Dec 6, 2026 is outside the statement')
        ->and(fn () => $create(['date_to' => '2026-10-01']))->toThrow(RuleViolation::class)
        ->and(fn () => $create(['date_to' => '2027-01-01']))->toThrow(RuleViolation::class)
        ->and(fn () => $create(['account_code' => '4000']))->toThrow(RuleViolation::class, 'Choose the bank account.')
        ->and(DB::table('fin_bank_statements')->count())->toBe(0);
});

it('takes a file or pasted lines on the page', function (): void {
    ClosingSchema::entry('2026-11-05', 300);
    $form = ['account_code' => '1010', 'date_from' => '2026-11-01', 'date_to' => '2026-11-30', 'opening_balance' => 0, 'closing_balance' => 300];
    $this->post('/fin/financials/closing/statements', $form)->assertSessionHasErrors('lines');
    $this->post('/fin/financials/closing/statements', $form + ['lines' => "Name,Total\nAna,5"])->assertSessionHasErrors('file');
    $file = UploadedFile::fake()->createWithContent('bank.csv', "Date,Description,Amount\n11/06/2026,Card sales,300.00\n");
    $this->post('/fin/financials/closing/statements', $form + ['file' => $file])->assertSessionHas('success', 'Bank statement saved. Lines matched by themselves: 1.');
    $id = DB::table('fin_bank_statements')->value('statement_id');
    $this->get('/fin/financials/closing?tab=bank')->assertInertia(fn (AssertableInertia $page) => $page->where('data.view', null)->where('data.account', '1010')
        ->where('data.statements.0.unmatched', 0)->where('data.next.date_from', '2026-12-01'));
    $this->get("/fin/financials/closing?tab=bank&id=$id")->assertInertia(fn (AssertableInertia $page) => $page->where('data.view.difference', 0)->has('data.view.lines', 1)->has('data.accountOptions'));
    $this->post("/fin/financials/closing/statements/$id/finish")->assertSessionHas('success', 'The bank and the books agree. The statement is finished.');
    $this->delete("/fin/financials/closing/statements/$id")->assertSessionHas('danger');
    $this->post("/fin/financials/closing/statements/$id/reopen");
    $this->delete("/fin/financials/closing/statements/$id")->assertSessionHas('info', 'Bank statement deleted. The books did not change.');
    expect(DB::table('fin_bank_lines')->count())->toBe(0)->and(DB::table('fin_bank_matches')->count())->toBe(0);
});
