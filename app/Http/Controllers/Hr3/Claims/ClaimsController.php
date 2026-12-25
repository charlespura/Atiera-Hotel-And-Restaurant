<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimsLock;
use App\Hr3\Claims\ClaimWorkflow;
use App\Http\Requests\Hr3\Claims\ClaimFilingRequest;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Lookups;
use App\Support\PrivateFile;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ClaimsController
{
    private const BASE = '/hr3/claims/claims';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(ClaimFilingRequest $request, Access $access, ClaimsLock $lock, ClaimWorkflow $workflow, ClaimService $data): Response|RedirectResponse
    {
        abort_unless($access->can(User::signedIn($request), 'claims.view'), 403);
        $employeeId = (string) ($access->for(User::signedIn($request))['employee_id'] ?? '');
        $canManage = $access->scope(User::signedIn($request), 'claims.approve') === 'all';
        if ($request->boolean('reset')) {
            $lock->resetDraft($request);

            return redirect(self::BASE);
        }
        if ($request->isMethod('post')) {
            if ($request->has('verify_password')) {
                $error = $lock->verify($request, (string) $request->validated('user_password'), 'open the claims page');

                return $error ? back()->withErrors(['user_password' => $error]) : back()->with('success', __('Identity confirmed for five minutes.'));
            }
            if (! $lock->open($request)) {
                return back()->with('danger', __('Verify your password before opening claims.'));
            }
            if ($request->has('amounts')) {
                if ($request->validated('amounts') === 'hide') {
                    $lock->showAmounts($request, false);

                    return back()->with('info', __('Amounts are hidden.'));
                }
                $error = $lock->verify($request, (string) $request->validated('money_password'), 'show claim amounts');
                if (! $error) {
                    $lock->showAmounts($request, true);
                    app(AuditTrail::class)->log('claims.amounts.reveal', [], ['description' => 'Showed claim amounts']);
                }

                return $error ? back()->withErrors(['money_password' => $error]) : back()->with('success', __('Amounts are shown until you hide them or sign out.'));
            }

            return $this->action($request, $workflow, $employeeId);
        }
        $props = ['locked' => ! $lock->open($request), 'revealed' => $lock->revealed($request), 'canManage' => $canManage];
        if ($props['locked']) {
            return Inertia::render('hr3/claims/claims', $props);
        }
        $id = $request->string('claim_id', (string) $request->session()->get('claims.created_claim_id', ''))->toString();
        $claim = $id !== '' ? $workflow->hr3c_claim($id) : null;
        if ($id !== '') {
            abort_unless($claim && $workflow->hr3c_can_view($claim), 403);
            $request->session()->put('claims.created_claim_id', $id);
        }
        $days = (int) app(Settings::class)->get('claim_filing_days', 60);
        $props += [
            'claim' => $claim ? array_merge($data->find($id), $claim) : null,
            'editable' => $claim && $workflow->hr3c_can_edit($claim), 'actions' => $claim ? $workflow->hr3c_actions($claim) : [],
            'expenses' => $claim ? $data->expenses($id) : [], 'attachments' => $claim ? $data->attachments($id) : [],
            'deciderNames' => $claim ? $data->deciderNames($claim) : [], 'myClaims' => ! $claim ? $data->claimsOf($employeeId) : [],
            'events' => ! $claim ? $data->activeEvents() : [], 'currencies' => ! $claim ? $data->activeCurrencies() : [],
            'expenseTypes' => $claim ? $data->activeExpenseTypes() : [], 'filingDays' => $days,
            'today' => date('Y-m-d'), 'earliestExpenseDate' => date('Y-m-d', (int) strtotime('-'.$days.' days')),
            'people' => ! $claim && $canManage ? Lookups::employeeNames() : [],
            'selfEmployeeId' => $employeeId,
        ];

        return Inertia::render('hr3/claims/claims', $lock->mask($props, $request));
    }

    private function action(ClaimFilingRequest $request, ClaimWorkflow $workflow, string $employeeId): RedirectResponse
    {
        $data = $request->validated();
        $id = $data['claim_id'] ?? '';
        $note = $data['note'] ?? '';
        $result = match ($data['action']) {
            'create' => $workflow->hr3c_create($data['employee_id'] ?? $employeeId, $data['event_type_id'] ?? null, $data['currency_code'] ?? 'PHP', $data['remarks'] ?? ''),
            'add_expense' => $workflow->hr3c_add_expense($id, $data['expense_type_id'], $data['expense_date'], $note, (float) $data['amount']),
            'add_attachment' => $workflow->hr3c_add_attachment($id, $data['file'], $data['description'] ?? ''),
            'submit' => $workflow->hr3c_submit($id),
            'cancel' => $workflow->hr3c_cancel($id, $note),
            default => $workflow->hr3c_decide($id, $data['action'], $note),
        };
        $id = $result['claim_id'] ?? $id;
        if (isset($result['claim_id']) && $result['ok']) {
            $request->session()->put('claims.created_claim_id', $id);
        }
        $redirect = redirect(self::BASE.($id !== '' ? '?claim_id='.urlencode($id) : ''));

        return isset($result['errors']) ? $redirect->withErrors($result['errors']) : $redirect->with($result['ok'] ? 'success' : 'danger', $result['message']);
    }

    public function attachment(Request $request, string $id, ClaimWorkflow $workflow, ClaimsLock $lock): BinaryFileResponse
    {
        $file = $workflow->attachment($id);
        $claim = $file ? $workflow->hr3c_claim($file['claim_id']) : null;
        abort_unless($claim && $workflow->hr3c_can_view($claim) && $lock->open($request), 404);
        $stored = (string) $file['file_path'];
        abort_unless(str_starts_with($stored, 'private:claims/'), 404);

        return PrivateFile::send(substr($stored, 8), pathinfo((string) $file['file_name'], PATHINFO_FILENAME));
    }
}
