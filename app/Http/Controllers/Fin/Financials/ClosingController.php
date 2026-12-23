<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\BankMatching;
use App\Fin\Financials\BankStatementFile;
use App\Fin\Financials\LedgerService;
use App\Fin\Financials\MonthClosing;
use App\Models\User;
use App\Support\Format;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** FIN Month closing: matching the bank's statements with the books, then closing the month. */
final class ClosingController
{
    public function __construct(private MonthClosing $months, private BankMatching $bank) {}

    public function index(Request $request): Response
    {
        $today = date('Y-m-d');
        $tabs = ['months' => 'Months', 'bank' => 'Bank matching'];
        $tab = $request->string('tab')->toString() === 'bank' ? 'bank' : 'months';
        $data = $tab === 'bank' ? $this->bankData($request) : ['months' => $this->months->months($today)];

        return Inertia::render('fin/financials/closing', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => $today,
            'canClose' => Gate::allows('ledger.approve'),
            'canMatch' => Gate::allows('ledger.post'),
            // Asked for when the "Close month" window opens.
            'check' => Inertia::optional(fn (): array => $this->months->check($this->month($request->string('month')->toString()), $today)),
            'data' => $data,
        ]);
    }

    public function close(Request $request): RedirectResponse
    {
        $input = $request->validate(['month' => ['required', 'date_format:Y-m'], 'note' => ['nullable', 'string', 'max:255']]);
        $this->months->close($input['month'], (string) ($input['note'] ?? ''), (string) $request->user()?->getAuthIdentifier(), date('Y-m-d'));

        return to_route('fin.closing.index')->with('success', __(':month is closed. Nothing can be dated in it any more.', ['month' => Format::date($input['month'].'-01', 'F Y')]));
    }

    public function reopen(Request $request): RedirectResponse
    {
        $input = $request->validate(['month' => ['required', 'date_format:Y-m'], 'reason' => ['required', 'string', 'max:255']]);
        $this->months->reopen($input['month'], $input['reason'], (string) $request->user()?->getAuthIdentifier());

        return to_route('fin.closing.index')->with('info', __(':month is open again. Close it as soon as the correction is posted.', ['month' => Format::date($input['month'].'-01', 'F Y')]));
    }

    public function storeStatement(Request $request): RedirectResponse
    {
        $money = ['numeric', 'min:-999999999999.99', 'max:999999999999.99'];
        $input = $request->validate([
            'account_code' => ['required', 'string', 'max:10'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d'],
            'opening_balance' => ['nullable', ...$money],
            'closing_balance' => ['required', ...$money],
            'file' => ['nullable', 'file', 'max:2048', 'extensions:csv,txt'],
            'lines' => ['required_without:file', 'nullable', 'string', 'max:500000'],
        ]);
        $file = $request->file('file');
        $content = $file instanceof UploadedFile ? (string) $file->get() : (string) ($input['lines'] ?? '');
        [$id, $matched] = $this->bank->create([
            'account_code' => $input['account_code'],
            'date_from' => $input['date_from'] ?? null,
            'date_to' => $input['date_to'],
            'opening_balance' => isset($input['opening_balance']) ? (float) $input['opening_balance'] : null,
            'closing_balance' => (float) $input['closing_balance'],
        ], BankStatementFile::read($content), (string) $request->user()?->getAuthIdentifier(), date('Y-m-d'));

        return $this->toStatement($id)->with('success', __('Bank statement saved. Lines matched by themselves: :count.', ['count' => $matched]));
    }

    public function auto(Request $request, string $statement): RedirectResponse
    {
        $count = $this->bank->matchCertain($statement, (string) $request->user()?->getAuthIdentifier());

        return $this->toStatement($statement)->with($count > 0 ? 'success' : 'info', $count > 0
            ? __('Lines matched: :count.', ['count' => $count]) : __('Nothing more is certain. Match the rest by hand.'));
    }

    public function match(Request $request, string $statement): RedirectResponse
    {
        $input = $request->validate([
            'bank_line_id' => ['nullable', 'string', 'max:36'],
            'entries' => ['required', 'array', 'min:1', 'max:500'],
            'entries.*' => ['string', 'max:36'],
        ]);
        $this->bank->match($statement, $input['bank_line_id'] ?? null, array_values($input['entries']), (string) $request->user()?->getAuthIdentifier());

        return $this->toStatement($statement);
    }

    public function unmatch(Request $request, string $statement): RedirectResponse
    {
        $input = $request->validate(['match' => ['required', 'string', 'max:36']]);
        $this->bank->unmatch($statement, $input['match']);

        return $this->toStatement($statement);
    }

    public function record(Request $request, string $statement): RedirectResponse
    {
        $input = $request->validate([
            'bank_line_id' => ['required', 'string', 'max:36'],
            'account_code' => ['required', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $me = Me::of($user);
        $this->bank->record($statement, $input['bank_line_id'], $input['account_code'], (string) ($input['description'] ?? ''), (string) $me['user_id'], (string) $me['name']);

        return $this->toStatement($statement)->with('success', __('Saved as a draft entry. When another person posts it, the bank line matches by itself.'));
    }

    public function finish(Request $request, string $statement): RedirectResponse
    {
        $this->bank->finish($statement, (string) $request->user()?->getAuthIdentifier());

        return $this->toStatement($statement)->with('success', __('The bank and the books agree. The statement is finished.'));
    }

    public function reopenStatement(string $statement): RedirectResponse
    {
        $this->bank->reopen($statement);

        return $this->toStatement($statement);
    }

    public function deleteStatement(string $statement): RedirectResponse
    {
        $account = $this->bank->find($statement)['account_code'];
        $this->bank->delete($statement);

        return to_route('fin.closing.index', ['tab' => 'bank', 'account' => $account])->with('info', __('Bank statement deleted. The books did not change.'));
    }

    /** @return array<string, mixed> */
    private function bankData(Request $request): array
    {
        $options = static fn (): array => array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']], LedgerService::accounts());
        $id = $request->string('id')->toString();
        if ($id !== '') {
            return ['view' => $this->bank->view($id), 'accountOptions' => $options()];
        }
        $accounts = $this->bank->accounts();
        $account = $request->string('account')->toString();
        $account = in_array($account, array_column($accounts, 'account_code'), true) ? $account : (string) ($accounts[0]['account_code'] ?? '');

        return ['view' => null, 'accounts' => $accounts, 'account' => $account, 'statements' => $this->bank->statements($account), 'next' => $this->bank->next($account)];
    }

    private function month(string $value): string
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : date('Y-m');
    }

    private function toStatement(string $id): RedirectResponse
    {
        return to_route('fin.closing.index', ['tab' => 'bank', 'id' => $id]);
    }
}
