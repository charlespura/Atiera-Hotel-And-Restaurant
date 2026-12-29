<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Controllers\Controller;
use App\Http\Requests\Log1\Logistics\DecisionRequest;
use App\Http\Requests\Log1\Logistics\StorePurchaseRequest;
use App\Log1\Logistics\RequestService;
use App\Log1\Logistics\StockLedger;
use App\Models\User;
use App\Support\Access;
use App\Support\ListPage;
use App\Support\Me;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class RequestsController extends Controller
{
    public function __construct(private RequestService $requests, private Access $access) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('log1.logistics.requests.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $id = $request->query('id');
        if (is_string($id) && $id !== '') {
            return to_route('log1.logistics.requests.show', ['pr' => $id]);
        }
        if (Gate::allows('purchase.request') && (
            $request->filled('new') || $request->query('tab') === 'new'
            || $request->query('prefill') === 'low' || $request->filled('helpdesk_id')
        )) {
            return to_route('log1.logistics.requests.create', $request->only('prefill', 'helpdesk_id', 'department_id'));
        }

        $user = User::signedIn($request);
        $tabs = $this->requests->tabs($user);
        $tab = (string) $request->query('tab', array_key_first($tabs));
        if (! array_key_exists($tab, $tabs) || $tab === 'new') {
            $tab = array_key_first($tabs) ?? 'list';
        }
        $requests = $this->requests->listForTab($tab, $user, ListPage::from($request));

        return Inertia::render('log1/logistics/requests/index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'requests' => $requests,
            'checks' => $tab === 'budget' ? $this->requests->checksFor($requests['rows'], (int) date('Y')) : [],
        ]);
    }

    public function create(Request $request, StockLedger $stock): Response
    {
        Gate::authorize('purchase.request');
        $user = User::signedIn($request);
        $ticket = null;
        if ($request->filled('helpdesk_id')) {
            $ticket = $this->requests->helpdeskTicket($user, $request->string('helpdesk_id')->toString());
            abort_if($ticket === null, 404);
        }
        $selectedDepartment = $request->string('department_id')->toString() ?: ($ticket['department_id'] ?? null);
        $departmentId = $this->requests->departmentFor($user, $selectedDepartment);
        abort_if($ticket !== null && $ticket['department_id'] !== $departmentId, 403, 'You cannot raise a purchase request for this ticket department.');

        $prefill = [];
        if ($ticket) {
            $prefill[] = ['item_id' => '', 'description' => $ticket['title'], 'unit' => 'pc', 'qty' => 1, 'cost' => $ticket['estimated_cost'] ?? ''];
        } elseif ($request->query('prefill') === 'low') {
            $prefill = array_map(static fn (array $item): array => [
                'item_id' => $item['item_id'],
                'description' => $item['name'],
                'unit' => $item['unit'],
                'qty' => max((float) $item['reorder_level'] * 2 - (float) $item['on_hand'], (float) $item['reorder_level']),
                'cost' => (float) $item['avg_cost'] ?: '',
            ], array_slice($stock->lowStock(), 0, 12));
        }

        $departments = $this->access->scope($user, 'purchase.request') === 'all'
            ? DB::table('departments')->orderBy('name')->get(['department_id', 'name'])->map(static fn (object $row): array => (array) $row)->all()
            : [];

        return Inertia::render('log1/logistics/requests/create', [
            'departmentId' => $departmentId,
            'departments' => $departments,
            'accounts' => $this->requests->accounts(),
            'items' => $this->requests->items(),
            'helpdeskTicket' => $ticket ? ['ticket_id' => $ticket['ticket_id'], 'ticket_no' => $ticket['ticket_no'], 'title' => $ticket['title']] : null,
            'prefill' => $prefill,
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        Gate::authorize('purchase.request');
        [$id, $number] = $this->requests->create(
            $this->requests->departmentFor(User::signedIn($request), $request->validated('department_id')),
            $request->validated('purpose'),
            $request->validated('needed_by'),
            $request->validated('lines'),
            Me::of(User::signedIn($request)),
            User::signedIn($request),
            $request->validated('helpdesk_ticket_id'),
        );

        return to_route('log1.logistics.requests.show', ['pr' => $id])->with('success', __(':value1 sent to your department head for approval.', ['value1' => $number]));
    }

    public function show(Request $request, string $pr): Response
    {
        $row = $this->findVisible($request, $pr);
        $user = User::signedIn($request);
        $me = Me::of($user);
        $mine = RequestService::isMine($row, $me);
        $ticketId = $row['helpdesk_ticket_id'] ?? null;
        $ticket = $ticketId ? $this->requests->helpdeskTicket($user, $ticketId) : null;

        return Inertia::render('log1/logistics/requests/show', [
            'pr' => $row,
            'lines' => $this->requests->lines($pr),
            'helpdeskUrl' => $ticket ? '/shared/helpdesk/ticket.php?id='.rawurlencode($ticketId) : null,
            'purchaseOrder' => $this->requests->latestOrder($row),
            'approverNames' => $this->requests->approverNames($row),
            'check' => $row['status'] === 'Budget check' && Gate::allows('budget.check', [Target::of($row)])
                ? $this->requests->check((int) date('Y'), $row)
                : null,
            'mine' => $mine,
            'can' => [
                'review' => $row['status'] === 'Pending' && ! $mine && Gate::allows('purchase.approve', [Target::of($row)]),
                'budget' => $row['status'] === 'Budget check' && ! $mine && Gate::allows('budget.check', [Target::of($row)]),
                'override' => Gate::allows('budget.override', [Target::of($row)]),
                'order' => $row['status'] === 'Approved' && Gate::allows('purchase.order', [Target::of($row)]),
                'documents' => Gate::allows('logistics.documents.view'),
                'cancel' => in_array($row['status'], ['Pending', 'Budget check', 'Approved'], true)
                    && ($mine || Gate::allows('purchase.approve', [Target::of($row)])),
            ],
        ]);
    }

    public function review(DecisionRequest $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        Gate::authorize('purchase.approve', [Target::of($row)]);
        $this->requests->review($row, $request->validated('decision') === 'approve', (string) $request->validated('note', ''), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.requests.show', ['pr' => $pr])
            ->with($request->validated('decision') === 'approve' ? 'success' : 'info', $request->validated('decision') === 'approve' ? "$row[pr_no] approved. Finance will check the budget next." : "$row[pr_no] rejected.");
    }

    public function budget(DecisionRequest $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        Gate::authorize('budget.check', [Target::of($row)]);
        if ($request->validated('decision') === 'reject') {
            $this->requests->budgetReject($row, (string) $request->validated('note', ''), Me::of(User::signedIn($request)));

            return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('info', __(':value1 returned to the requester.', ['value1' => $row['pr_no']]));
        }

        $this->requests->budgetApprove($row, (int) date('Y'), false, (string) $request->validated('note', ''), Me::of(User::signedIn($request)), User::signedIn($request));

        return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('success', __(':value1 approved and the budget is committed.', ['value1' => $row['pr_no']]));
    }

    public function override(Request $request, string $pr): RedirectResponse
    {
        $note = (string) $request->validate(['note' => ['required', 'string', 'max:500']])['note'];
        $row = $this->findVisible($request, $pr);
        Gate::authorize('budget.check', [Target::of($row)]);
        Gate::authorize('budget.override', [Target::of($row)]);
        $this->requests->budgetApprove($row, (int) date('Y'), true, $note, Me::of(User::signedIn($request)), User::signedIn($request));

        return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('success', __(':value1 approved over budget. The reason is saved in the audit trail.', ['value1' => $row['pr_no']]));
    }

    public function cancel(Request $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        $me = Me::of(User::signedIn($request));
        abort_unless(RequestService::isMine($row, $me) || Gate::allows('purchase.approve', [Target::of($row)]), 403);
        $wasApproved = $row['status'] === 'Approved';
        $this->requests->cancel($row);

        return to_route('log1.logistics.requests.show', ['pr' => $pr])
            ->with('info', __(':value1 cancelled:value2', ['value1' => $row['pr_no'], 'value2' => $wasApproved ? '; its budget is free again.' : '.']));
    }

    /** @return array<string, mixed> */
    private function findVisible(Request $request, string $id): array
    {
        $row = $this->requests->find($id);
        abort_if($row === null, 404, 'Purchase request not found.');
        $target = Target::of($row);
        if (! $this->access->can(User::signedIn($request), 'purchase.request', $target)
            && ! $this->access->can(User::signedIn($request), 'purchase.approve', $target)
            && ! $this->access->can(User::signedIn($request), 'budget.check', $target)
            && ! $this->access->can(User::signedIn($request), 'purchase.order', $target)) {
            abort(403);
        }

        return $row;
    }
}
