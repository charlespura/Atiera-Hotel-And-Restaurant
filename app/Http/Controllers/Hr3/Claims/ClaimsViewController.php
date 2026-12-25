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

final class ClaimsViewController
{
    private const BASE = '/hr3/claims/claims-view';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ClaimService $claims, Access $access, ClaimsLock $lock): Response|RedirectResponse
    {
        abort_unless(in_array($access->scope(User::signedIn($request), 'claims.approve'), ['department', 'all'], true), 403);
        if ($request->isMethod('post')) {
            $request->validate(['user_password' => ['nullable', 'string', 'max:1024'], 'money_password' => ['nullable', 'string', 'max:1024']]);
            if ($request->has('verify_password')) {
                $error = $lock->verify($request, $request->string('user_password')->toString(), 'open the claims page');

                return redirect(self::BASE)->with($error ? 'danger' : 'success', $error ?? 'Identity confirmed for five minutes.');
            }
            if (! $lock->open($request)) {
                return redirect(self::BASE)->with('danger', __('Verify your password before opening claims.'));
            }
            if ($request->input('amounts') === 'hide') {
                $lock->showAmounts($request, false);

                return redirect(self::BASE)->with('info', __('Amounts are hidden.'));
            }
            if ($request->has('amounts')) {
                $error = $lock->verify($request, $request->string('money_password')->toString(), 'show claim amounts');
                if (! $error) {
                    $lock->showAmounts($request, true);
                    app(AuditTrail::class)->log('claims.amounts.reveal', [], ['description' => 'Showed claim amounts']);
                }

                return redirect(self::BASE)->with($error ? 'danger' : 'success', $error ? $error.' Amounts stay hidden.' : 'Amounts are shown until you hide them or sign out.');
            }

            return redirect(self::BASE);
        }
        $props = ['locked' => ! $lock->open($request), 'revealed' => $lock->revealed($request)];
        if ($props['locked']) {
            return Inertia::render('hr3/claims/claims-view', $props);
        }
        $rows = $claims->budgets();
        $stats = ['lines' => count($rows), 'departments' => count(array_unique(array_column($rows, 'department_code'))), 'overSpent' => 0];
        foreach ($rows as &$row) {
            $total = (float) $row['total_budget'];
            $row['allocated_percent'] = $total > 0 ? (float) $row['allocated'] / $total * 100 : 0;
            $row['spent_percent'] = $total > 0 ? (float) $row['spent'] / $total * 100 : 0;
            if ($row['spent_percent'] > 90) {
                $stats['overSpent']++;
            }
        }
        unset($row);

        return Inertia::render('hr3/claims/claims-view', $lock->mask($props + ['budgetRows' => $rows, 'stats' => $stats], $request));
    }
}
