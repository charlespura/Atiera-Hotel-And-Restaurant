<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\LedgerQueries;
use App\Fin\Financials\LedgerService;
use App\Http\Requests\Fin\Financials\LedgerRequest;
use App\Models\User;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class LedgerController
{
    private const PER_PAGE = 50;

    public function __construct(private LedgerService $ledger, private LedgerQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('fin.ledger.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $canView = Gate::allows('ledger.view');
        $canApprove = Gate::allows('ledger.approve');
        $tabs = [];
        if ($canView) {
            $drafts = $this->ledger->draftCount();
            $tabs['journal'] = $drafts ? "Journal ($drafts)" : 'Journal';
        }
        if (Gate::allows('ledger.post')) {
            $tabs['new'] = 'New journal entry';
        }
        if ($canView) {
            $tabs['accounts'] = 'Chart of accounts';
            $tabs['gl'] = 'Account ledger';
        }
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);
        $from = $this->date($request->string('from')->toString()) ?? date('Y-m-01');
        $to = $this->date($request->string('to')->toString()) ?? date('Y-m-d');
        $me = Me::of(User::signedIn($request));

        $view = null;
        $id = $request->string('id')->toString();
        if ($id !== '' && $canView && ($entry = $this->ledger->entry($id))) {
            $reversedBy = $this->queries->reversalOf((string) $entry['entry_id']);
            $mine = $entry['created_by'] === $me['user_id'];
            $view = [
                'entry' => $entry,
                'lines' => $this->queries->entryLines((string) $entry['entry_id']),
                'sourceUrl' => LedgerService::sourceUrl($entry),
                'reversedBy' => $reversedBy,
                'yearStart' => substr($entry['entry_date'], 0, 4).'-01-01',
                'canPost' => $entry['status'] === 'Draft' && $canApprove && ! $mine,
                'canDelete' => $entry['status'] === 'Draft' && ($mine || $canApprove),
                'canReverse' => $entry['status'] === 'Posted' && in_array($entry['source'], ['Manual', 'Bank line'], true) && ! $reversedBy && $canApprove,
            ];
        }

        $data = [];
        if (! $view) {
            $data = match ($tab) {
                'new' => ['accounts' => $this->accountOptions(), 'departments' => Lookups::departments()],
                'accounts' => $this->chart($request, $canApprove),
                'gl' => $this->accountLedger($request->string('account')->toString() ?: '1010', $from, $to),
                default => $this->journal($request, $from, $to),
            };
        }

        return Inertia::render('fin/financials/ledger', [
            'tabs' => $tabs,
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'today' => date('Y-m-d'),
            'view' => $view,
            'canApprove' => $canApprove,
            'data' => $data,
        ]);
    }

    public function store(LedgerRequest $request): RedirectResponse
    {
        Gate::authorize('ledger.post');
        $rows = array_values(array_filter((array) $request->validated('lines', []), 'is_array'));
        $id = $this->ledger->draft($this->date((string) $request->validated('entry_date')), trim((string) $request->validated('description')), $rows, Me::of(User::signedIn($request)));

        return to_route('fin.ledger.index', ['id' => $id])->with('success', __('Journal entry saved as Draft. Another person with posting rights must post it.'));
    }

    public function post(Request $request, string $entry): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $row = $this->ledger->find($entry);
        $this->ledger->post($row, User::signedIn($request)->user_id);

        return to_route('fin.ledger.index', ['id' => $row['entry_id']])->with('success', __(':value1 posted.', ['value1' => $row['entry_no']]));
    }

    public function destroy(Request $request, string $entry): RedirectResponse
    {
        $row = $this->ledger->find($entry);
        $this->ledger->deleteDraft($row, User::signedIn($request)->user_id, Gate::allows('ledger.approve'));

        return to_route('fin.ledger.index', ['tab' => 'journal'])->with('info', __('Draft deleted.'));
    }

    public function reverse(LedgerRequest $request, string $entry): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $reversal = $this->ledger->reverse($this->ledger->find($entry), trim((string) $request->validated('reason')));

        return to_route('fin.ledger.index', ['id' => $reversal])->with('success', __('Reversing entry posted.'));
    }

    public function saveAccount(LedgerRequest $request): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $code = $this->ledger->saveAccount($request->safe()->only(['account_code', 'name', 'type', 'is_cash', 'is_active', 'description']));

        return to_route('fin.ledger.index', ['tab' => 'accounts'])->with('success', __('Account :value1 saved.', ['value1' => $code]));
    }

    /** @return array<string, mixed> */
    private function journal(Request $request, string $from, string $to): array
    {
        $source = $request->string('source')->toString();
        $q = mb_substr($request->string('q')->toString(), 0, 80);

        return [
            'source' => $source,
            'q' => $q,
            'sources' => $this->queries->sources(),
        ] + $this->queries->journal($from, $to, $source, $q, $request->integer('page') ?: 1, self::PER_PAGE);
    }

    /** @return array<string, array<mixed>|null> */
    private function chart(Request $request, bool $canApprove): array
    {
        $balances = $this->queries->postedBalances();
        $accounts = array_map(static function (array $a) use ($balances): array {
            $balance = (float) ($balances[$a['account_code']] ?? 0);

            return $a + ['balance' => round(in_array($a['type'], ['Asset', 'Expense'], true) ? $balance : -$balance, 2)];
        }, $this->queries->accounts());
        $edit = $request->string('edit')->toString();
        $editing = null;
        if ($canApprove && $edit !== '') {
            $editing = $edit === 'new' ? [] : ($this->queries->account($edit) ?? []);
        }

        return ['accounts' => $accounts, 'types' => LedgerService::ACCOUNT_TYPES, 'editing' => $editing];
    }

    /** @return array<string, mixed> */
    private function accountLedger(string $account, string $from, string $to): array
    {
        $opening = $this->ledger->balance($account, date('Y-m-d', (int) strtotime("$from -1 day")));
        $running = $opening;
        $rows = array_map(static function (array $row) use (&$running): array {
            $running = round($running + (float) $row['debit'] - (float) $row['credit'], 2);

            return $row + ['balance' => $running];
        }, $this->queries->accountLines($account, $from, $to));

        return ['account' => $account, 'accounts' => $this->accountOptions(), 'opening' => $opening, 'rows' => $rows];
    }

    /** @return array<array-key, array<string, mixed>> */
    private function accountOptions(): array
    {
        return array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']], LedgerService::accounts());
    }

    private function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
