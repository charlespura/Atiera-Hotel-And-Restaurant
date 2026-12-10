<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimWorkflow;
use App\Hr3\Claims\ClaimsLock;
use App\Support\Access;
use App\Support\Db;
use App\Support\Settings;
use App\Support\Audit\AuditTrail;
use App\Support\Files\UploadStore;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class ClaimsController
{
    private const BASE = '/hr3/claims/claims';

    public function legacy(Request $request)
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, Access $access, ClaimsLock $lock, ClaimWorkflow $workflow, ClaimService $data)
    {
        abort_unless($access->can($request->user(), 'claims.view'), 403);
        $employeeId = (string) ($access->for($request->user())['employee_id'] ?? '');
        $canManage = $access->scope($request->user(), 'claims.approve') === 'all';
        if ($request->boolean('reset')) {
            $request->session()->forget('claims.created_claim_id');
            return redirect(self::BASE);
        }
        if ($request->isMethod('post')) {
            $request->validate(['user_password' => ['nullable', 'string', 'max:1024'], 'money_password' => ['nullable', 'string', 'max:1024']]);
            if ($request->has('verify_password')) {
                $error = $lock->verify($request, $request->string('user_password')->toString(), 'open the claims page');
                return back()->with($error ? 'danger' : 'success', $error ?? 'Identity confirmed for five minutes.');
            }
            if (!$lock->open($request)) {
                return back()->with('danger', 'Verify your password before opening claims.');
            }
            if ($request->has('amounts')) {
                if ($request->input('amounts') === 'hide') {
                    $lock->showAmounts($request, false);
                    return back()->with('info', 'Amounts are hidden.');
                }
                $error = $lock->verify($request, $request->string('money_password')->toString(), 'show claim amounts');
                if (!$error) {
                    $lock->showAmounts($request, true);
                    app(AuditTrail::class)->log('claims.amounts.reveal', [], ['description' => 'Showed claim amounts']);
                }
                return back()->with($error ? 'danger' : 'success', $error ? $error.' Amounts stay hidden.' : 'Amounts are shown until you hide them or sign out.');
            }
            return $this->action($request, $workflow, $employeeId);
        }
        $props = ['locked' => !$lock->open($request), 'revealed' => $lock->revealed($request), 'canManage' => $canManage];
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
            'deciderNames' => $claim ? $data->deciderNames($claim) : [], 'myClaims' => !$claim ? $data->claimsOf($employeeId) : [],
            'events' => !$claim ? $data->activeEvents() : [], 'currencies' => !$claim ? $data->activeCurrencies() : [],
            'expenseTypes' => $claim ? $data->activeExpenseTypes() : [], 'filingDays' => $days,
            'today' => date('Y-m-d'), 'earliestExpenseDate' => date('Y-m-d', strtotime('-'.$days.' days')),
            'people' => !$claim && $canManage ? Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2) ORDER BY first_name, last_name") : [],
            'selfEmployeeId' => $employeeId,
        ];
        return Inertia::render('hr3/claims/claims', $lock->mask($props, $request));
    }

    private function action(Request $request, ClaimWorkflow $workflow, string $employeeId)
    {
        $request->validate(['action' => ['required', 'in:create,add_expense,add_attachment,submit,endorse,approve,return,reject,cancel'],
            'claim_id' => ['nullable', 'string', 'max:64'], 'employee_id' => ['nullable', 'string', 'max:36'], 'event_type_id' => ['nullable', 'string', 'max:36'],
            'expense_type_id' => ['nullable', 'string', 'max:36'], 'expense_date' => ['nullable', 'string', 'max:10'], 'amount' => ['nullable', 'numeric'],
            'note' => ['nullable', 'string', 'max:1000'], 'remarks' => ['nullable', 'string', 'max:5000'],
            'currency_code' => ['nullable', 'string', 'max:10'], 'description' => ['nullable', 'string', 'max:255']]);
        $id = $request->string('claim_id')->toString();
        $note = $request->string('note')->toString();
        $result = match ($request->input('action')) {
            'create' => $workflow->hr3c_create($request->input('employee_id') ?: $employeeId, $request->input('event_type_id'), $request->input('currency_code', 'PHP'), $request->string('remarks')->toString()),
            'add_expense' => $workflow->hr3c_add_expense($id, $request->input('expense_type_id'), $request->string('expense_date')->toString(), $note, (float) $request->input('amount', 0)),
            'add_attachment' => $this->upload($request, $workflow, $id),
            'submit' => $workflow->hr3c_submit($id),
            'cancel' => $workflow->hr3c_cancel($id, $note),
            default => $workflow->hr3c_decide($id, $request->input('action'), $note),
        };
        $id = $result['claim_id'] ?? $id;
        if (isset($result['claim_id']) && $result['ok']) {
            $request->session()->put('claims.created_claim_id', $id);
        }
        return redirect('/hr3/claims/claims'.($id !== '' ? '?claim_id='.urlencode($id) : ''))->with($result['ok'] ? 'success' : 'danger', $result['message']);
    }

    private function upload(Request $request, ClaimWorkflow $workflow, string $id): array
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png']]);
        return $workflow->hr3c_add_attachment($id, $request->file('file'), $request->string('description')->toString());
    }

    public function attachment(Request $request, string $id, ClaimWorkflow $workflow, UploadStore $uploads)
    {
        $file = Db::one('SELECT * FROM claim_attachments WHERE attachment_id = ?', [$id]);
        $claim = $file ? $workflow->hr3c_claim($file['claim_id']) : null;
        abort_unless($claim && $workflow->hr3c_can_view($claim) && app(ClaimsLock::class)->open($request), 404);
        $stored = (string) $file['file_path'];
        if (str_starts_with($stored, 'private:')) {
            $path = $uploads->resolve(substr($stored, 8));
        } else {
            $name = basename(str_replace('\\', '/', $stored));
            abort_unless($name !== '' && preg_match('/^[A-Za-z0-9._ -]+$/', $name), 404);
            $path = base_path('legacy/public/hr3/claims/uploads/'.$name);
            abort_unless(is_file($path), 404);
        }
        return response()->file($path, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

}
