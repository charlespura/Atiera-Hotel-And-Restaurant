<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\LedgerService;
use App\Support\Db;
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

    public function __construct(private LedgerService $ledger)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('fin.ledger.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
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
        $me = Me::of($request->user());

        $view = null;
        $id = $request->string('id')->toString();
        if ($id !== '' && $canView && ($entry = $this->ledger->entry($id))) {
            $reversedBy = Db::one("SELECT entry_id, entry_no FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$entry['entry_id']]);
            $mine = $entry['created_by'] === $me['user_id'];
            $view = [
                'entry' => $entry,
                'lines' => Db::all(
                    'SELECT l.line_id, l.account_code, a.name AS account_name, d.name AS department_name, l.memo, l.debit, l.credit FROM fin_journal_lines l
                       JOIN fin_accounts a ON a.account_code = l.account_code LEFT JOIN departments d ON d.department_id = l.department_id
                      WHERE l.entry_id = ? ORDER BY CASE WHEN l.credit > 0 THEN 1 ELSE 0 END, l.account_code',
                    [$entry['entry_id']],
                ),
                'sourceUrl' => LedgerService::sourceUrl($entry),
                'reversedBy' => $reversedBy,
                'yearStart' => substr($entry['entry_date'], 0, 4) . '-01-01',
                'canPost' => $entry['status'] === 'Draft' && $canApprove && !$mine,
                'canDelete' => $entry['status'] === 'Draft' && ($mine || $canApprove),
                'canReverse' => $entry['status'] === 'Posted' && $entry['source'] === 'Manual' && !$reversedBy && $canApprove,
            ];
        }

        $data = [];
        if (!$view) {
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

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('ledger.post');
        $rows = array_values(array_filter((array) $request->input('lines', []), 'is_array'));
        $id = $this->ledger->draft($this->date((string) $request->input('entry_date')), trim((string) $request->input('description')), $rows, Me::of($request->user()));

        return to_route('fin.ledger.index', ['id' => $id])->with('success', 'Journal entry saved as Draft. Another person with posting rights must post it.');
    }

    public function post(Request $request, string $entry): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $row = $this->ledger->find($entry);
        $this->ledger->post($row, $request->user()->user_id);

        return to_route('fin.ledger.index', ['id' => $row['entry_id']])->with('success', $row['entry_no'] . ' posted.');
    }

    public function destroy(Request $request, string $entry): RedirectResponse
    {
        $row = $this->ledger->find($entry);
        $this->ledger->deleteDraft($row, $request->user()->user_id, Gate::allows('ledger.approve'));

        return to_route('fin.ledger.index', ['tab' => 'journal'])->with('info', 'Draft deleted.');
    }

    public function reverse(Request $request, string $entry): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $reversal = $this->ledger->reverse($this->ledger->find($entry), trim((string) $request->input('reason')));

        return to_route('fin.ledger.index', ['id' => $reversal])->with('success', 'Reversing entry posted.');
    }

    public function saveAccount(Request $request): RedirectResponse
    {
        Gate::authorize('ledger.approve');
        $code = $this->ledger->saveAccount($request->only(['account_code', 'name', 'type', 'is_cash', 'is_active', 'description']));

        return to_route('fin.ledger.index', ['tab' => 'accounts'])->with('success', "Account $code saved.");
    }

    private function journal(Request $request, string $from, string $to): array
    {
        $source = $request->string('source')->toString();
        $q = mb_substr($request->string('q')->toString(), 0, 80);
        $where = ["(j.status = 'Draft' OR j.entry_date BETWEEN ? AND ?)"];
        $params = [$from, $to];
        if ($source !== '') {
            $where[] = 'j.source = ?';
            $params[] = $source;
        }
        if ($q !== '') {
            $where[] = '(j.entry_no LIKE ? OR j.description LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        $sql = implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) FROM fin_journal j WHERE $sql", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, $request->integer('page') ?: 1));

        return [
            'source' => $source,
            'q' => $q,
            'sources' => array_column(Db::all('SELECT DISTINCT source FROM fin_journal ORDER BY source'), 'source'),
            'entries' => Db::all(
                "SELECT j.entry_id, j.entry_no, j.entry_date, j.source, j.description, j.status,
                        (SELECT SUM(debit) FROM fin_journal_lines l WHERE l.entry_id = j.entry_id) AS amount
                   FROM fin_journal j WHERE $sql
                  ORDER BY CASE WHEN j.status = 'Draft' THEN 0 ELSE 1 END, j.entry_date DESC, j.entry_no DESC
                  LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE),
                $params,
            ),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    private function chart(Request $request, bool $canApprove): array
    {
        $balances = array_column(Db::all("SELECT l.account_code, SUM(l.debit - l.credit) AS balance FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE j.status = 'Posted' GROUP BY l.account_code"), 'balance', 'account_code');
        $accounts = array_map(static function (array $a) use ($balances): array {
            $balance = (float) ($balances[$a['account_code']] ?? 0);

            return $a + ['balance' => round(in_array($a['type'], ['Asset', 'Expense'], true) ? $balance : -$balance, 2)];
        }, Db::all('SELECT * FROM fin_accounts ORDER BY account_code'));
        $edit = $request->string('edit')->toString();
        $editing = null;
        if ($canApprove && $edit !== '') {
            $editing = $edit === 'new' ? [] : (Db::one('SELECT * FROM fin_accounts WHERE account_code = ?', [$edit]) ?? []);
        }

        return ['accounts' => $accounts, 'types' => LedgerService::ACCOUNT_TYPES, 'editing' => $editing];
    }

    private function accountLedger(string $account, string $from, string $to): array
    {
        $opening = $this->ledger->balance($account, date('Y-m-d', strtotime("$from -1 day")));
        $running = $opening;
        $rows = array_map(static function (array $row) use (&$running): array {
            $running = round($running + (float) $row['debit'] - (float) $row['credit'], 2);

            return $row + ['balance' => $running];
        }, Db::all(
            "SELECT l.line_id, j.entry_id, j.entry_no, j.entry_date, j.description, j.source, l.debit, l.credit, l.memo, d.name AS department_name
               FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id LEFT JOIN departments d ON d.department_id = l.department_id
              WHERE j.status = 'Posted' AND l.account_code = ? AND j.entry_date BETWEEN ? AND ? ORDER BY j.entry_date, j.entry_no LIMIT 1000",
            [$account, $from, $to],
        ));

        return ['account' => $account, 'accounts' => $this->accountOptions(), 'opening' => $opening, 'rows' => $rows];
    }

    private function accountOptions(): array
    {
        return array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'] . ' · ' . $a['name']], LedgerService::accounts());
    }

    private function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
