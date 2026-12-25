<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimsLock;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeClaimsDetailController
{
    private const BASE = '/hr3/claims/employee-claims-detail';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ClaimService $claims, ClaimsLock $lock, Access $access): Response|RedirectResponse
    {
        abort_unless($access->can(User::signedIn($request), 'claims.view'), 403);
        $id = $request->query('employee_id', '');
        $id = is_string($id) ? trim($id) : '';
        $employee = $id !== '' ? $claims->employee($id) : null;
        if (! $employee) {
            return redirect('/hr3/claims/claims');
        }
        abort_unless($access->can(User::signedIn($request), 'claims.view', $employee), 403, 'You can only view claims you are allowed to see.');
        $url = self::BASE.'?'.http_build_query(['employee_id' => $id]);
        if ($request->isMethod('post')) {
            $request->validate(['user_password' => ['nullable', 'string', 'max:1024'], 'money_password' => ['nullable', 'string', 'max:1024']]);
            if ($request->has('verify_password')) {
                $error = $lock->verify($request, $request->string('user_password')->toString(), 'open the claims page');

                return redirect($url)->with($error ? 'danger' : 'success', $error ?? 'Identity confirmed for five minutes.');
            }
            if (! $lock->open($request)) {
                return redirect($url)->with('danger', __('Verify your password before opening claims.'));
            }
            if ($request->input('amounts') === 'hide') {
                $lock->showAmounts($request, false);

                return redirect($url)->with('info', __('Amounts are hidden.'));
            }
            if ($request->has('amounts')) {
                $error = $lock->verify($request, $request->string('money_password')->toString(), 'show claim amounts');
                if (! $error) {
                    $lock->showAmounts($request, true);
                    app(AuditTrail::class)->log('claims.amounts.reveal', [], ['description' => 'Showed claim amounts']);
                }

                return redirect($url)->with($error ? 'danger' : 'success', $error ? $error.' Amounts stay hidden.' : 'Amounts are shown until you hide them or sign out.');
            }

            return redirect($url);
        }
        $props = ['locked' => ! $lock->open($request), 'revealed' => $lock->revealed($request)];
        if ($props['locked']) {
            return Inertia::render('hr3/claims/employee-claims-detail', $props);
        }
        $rows = $claims->allClaimsOf($id);
        $props += [
            'employee' => array_intersect_key($employee, array_flip(['employee_id', 'first_name', 'last_name', 'department_name', 'position_title'])),
            'claims' => $rows, 'counts' => array_count_values(array_column($rows, 'status')),
            'total_amount' => array_sum(array_column($rows, 'total_amount')),
        ];

        return Inertia::render('hr3/claims/employee-claims-detail', $lock->mask($props, $request));
    }
}
