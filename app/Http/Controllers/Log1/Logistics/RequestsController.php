<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Controllers\Controller;
use App\Http\Requests\Log1\Logistics\StorePurchaseRequest;
use App\Log1\Logistics\RequestService;
use App\Support\Access;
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
    public function __construct(private RequestService $requests, private Access $access)
    {
    }

    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->filled('id')) {
            return to_route('log1.logistics.requests.show', ['pr' => $request->query('id')]);
        }
        if ($request->boolean('new') || $request->query('prefill') === 'low' || $request->filled('helpdesk_id')) {
            return to_route('log1.logistics.requests.create', $request->only('prefill', 'helpdesk_id'));
        }

        $user = $request->user();
        $tabs = $this->requests->tabs($user);
        $tab = (string) $request->query('tab', array_key_first($tabs));
        if (!array_key_exists($tab, $tabs) || $tab === 'new') {
            $tab = array_key_first($tabs) ?? 'list';
        }
        $rows = $this->requests->listForTab($tab, $user);

        return Inertia::render('log1/logistics/requests/index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'requests' => $rows,
            'checks' => $tab === 'budget' ? $this->requests->checksFor($rows, (int) date('Y')) : [],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('purchase.request');
        $user = $request->user();
        $departmentId = $this->requests->departmentFor($user, $request->query('department_id'));
        $ticket = null;
        if ($request->filled('helpdesk_id')) {
            $ticket = DB::table('helpdesk_tickets')->where('ticket_id', $request->query('helpdesk_id'))->first();
            if (!$ticket || ((string) $ticket->requester_user_id !== (string) $user->user_id && Gate::denies('helpdesk.admin'))) {
                abort(404);
            }
        }

        $prefill = [];
        if ($ticket) {
            if ($ticket->department_id !== $departmentId) {
                abort(403, 'You cannot raise a purchase request for this ticket department.');
            }
            $prefill[] = ['item_id' => '', 'description' => $ticket->title, 'unit' => 'pc', 'qty' => 1, 'cost' => $ticket->estimated_cost ?? ''];
        } elseif ($request->query('prefill') === 'low') {
            $prefill = DB::table('inventory_items as i')
                ->leftJoin('inventory_stock as s', 's.item_id', '=', 'i.item_id')
                ->where('i.is_active', 1)->where('i.reorder_level', '>', 0)
                ->groupBy('i.item_id', 'i.reorder_level', 'i.avg_cost')
                ->havingRaw('COALESCE(SUM(s.qty), 0) <= i.reorder_level')
                ->orderBy('i.name')->limit(12)
                ->get(['i.item_id', 'i.name as description', 'i.unit', 'i.reorder_level', 'i.avg_cost', DB::raw('COALESCE(SUM(s.qty), 0) AS on_hand')])
                ->map(static fn (object $item): array => [
                    'item_id' => $item->item_id,
                    'description' => $item->description,
                    'unit' => $item->unit,
                    'qty' => max((float) $item->reorder_level * 2 - (float) $item->on_hand, (float) $item->reorder_level),
                    'cost' => (float) $item->avg_cost ?: '',
                ])->all();
        }

        $departments = $this->access->scope($user, 'purchase.request') === 'all'
            ? DB::table('departments')->orderBy('name')->get(['department_id', 'name'])->map(static fn (object $row): array => (array) $row)->all()
            : [];

        return Inertia::render('log1/logistics/requests/create', [
            'departmentId' => $departmentId,
            'departments' => $departments,
            'accounts' => $this->requests->accounts(),
            'items' => $this->requests->items(),
            'helpdeskTicket' => $ticket ? ['ticket_id' => $ticket->ticket_id, 'ticket_no' => $ticket->ticket_no, 'title' => $ticket->title] : null,
            'prefill' => $prefill,
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        Gate::authorize('purchase.request');
        [$id, $number] = $this->requests->create(
            $this->requests->departmentFor($request->user(), $request->validated('department_id')),
            $request->validated('purpose'),
            $request->validated('needed_by'),
            $request->validated('lines'),
            Me::of($request->user()),
            $request->user(),
            $request->validated('helpdesk_ticket_id'),
        );

        return to_route('log1.logistics.requests.show', ['pr' => $id])->with('success', "$number sent to your department head for approval.");
    }

    public function show(Request $request, string $pr): Response
    {
        $row = $this->findVisible($request, $pr);
        $me = Me::of($request->user());
        $mine = RequestService::isMine($row, $me);

        return Inertia::render('log1/logistics/requests/show', [
            'pr' => $row,
            'lines' => $this->requests->lines($pr),
            'purchaseOrder' => $this->requests->latestOrder($row),
            'approverNames' => $this->requests->approverNames($row),
            'check' => $row['status'] === 'Budget check' && Gate::allows('budget.check', [Target::of($row)])
                ? $this->requests->check((int) date('Y'), $row)
                : null,
            'mine' => $mine,
            'can' => [
                'review' => $row['status'] === 'Pending' && !$mine && Gate::allows('purchase.approve', [Target::of($row)]),
                'budget' => $row['status'] === 'Budget check' && !$mine && Gate::allows('budget.check', [Target::of($row)]),
                'override' => Gate::allows('budget.override', [Target::of($row)]),
                'cancel' => in_array($row['status'], ['Pending', 'Budget check', 'Approved'], true)
                    && ($mine || Gate::allows('purchase.approve', [Target::of($row)])),
            ],
        ]);
    }

    public function review(DecisionRequest $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        Gate::authorize('purchase.approve', [Target::of($row)]);
        $this->requests->review($row, $request->validated('decision') === 'approve', (string) $request->validated('note', ''), Me::of($request->user()));

        return to_route('log1.logistics.requests.show', ['pr' => $pr])
            ->with('success', $request->validated('decision') === 'approve' ? "$row[pr_no] approved. Finance will check the budget next." : "$row[pr_no] rejected.");
    }

    public function budget(DecisionRequest $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        Gate::authorize('budget.check', [Target::of($row)]);
        if ($request->validated('decision') === 'reject') {
            $this->requests->budgetReject($row, (string) $request->validated('note', ''), Me::of($request->user()));
            return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('info', $row['pr_no'] . ' returned to the requester.');
        }

        $this->requests->budgetApprove($row, (int) date('Y'), false, (string) $request->validated('note', ''), Me::of($request->user()), $request->user());
        return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('success', $row['pr_no'] . ' approved and the budget is committed.');
    }

    public function override(Request $request, string $pr): RedirectResponse
    {
        $request->validate(['note' => ['required', 'string', 'max:500']]);
        $row = $this->findVisible($request, $pr);
        Gate::authorize('budget.check', [Target::of($row)]);
        Gate::authorize('budget.override', [Target::of($row)]);
        $this->requests->budgetApprove($row, (int) date('Y'), true, (string) $request->input('note', ''), Me::of($request->user()), $request->user());

        return to_route('log1.logistics.requests.show', ['pr' => $pr])->with('success', $row['pr_no'] . ' approved over budget. The reason is saved in the audit trail.');
    }

    public function cancel(Request $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($request, $pr);
        $me = Me::of($request->user());
        abort_unless(RequestService::isMine($row, $me) || Gate::allows('purchase.approve', [Target::of($row)]), 403);
        $wasApproved = $row['status'] === 'Approved';
        $this->requests->cancel($row);

        return to_route('log1.logistics.requests.show', ['pr' => $pr])
            ->with('info', $row['pr_no'] . ' cancelled' . ($wasApproved ? '; its budget is free again.' : '.'));
    }

    /** @return array<string, mixed> */
    private function findVisible(Request $request, string $id): array
    {
        $row = $this->requests->find($id);
        abort_if($row === null, 404, 'Purchase request not found.');
        $target = Target::of($row);
        if (!$this->access->can($request->user(), 'purchase.request', $target)
            && !$this->access->can($request->user(), 'purchase.approve', $target)
            && !$this->access->can($request->user(), 'budget.check', $target)
            && !$this->access->can($request->user(), 'purchase.order', $target)) {
            abort(403);
        }

        return $row;
    }
}
