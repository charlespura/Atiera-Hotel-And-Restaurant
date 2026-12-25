<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimsLock;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ViewAssignClaimController
{
    private const BASE = '/hr3/claims/view-assign-claim';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ClaimService $claims, Access $access, ClaimsLock $lock): Response|RedirectResponse
    {
        abort_unless($access->can(User::signedIn($request), 'claims.view'), 403);
        if ($request->boolean('reset')) {
            $lock->resetDraft($request);

            return redirect('/hr3/claims/claims');
        }
        if ($request->isMethod('post')) {
            $request->validate(['user_password' => ['nullable', 'string', 'max:1024'], 'money_password' => ['nullable', 'string', 'max:1024']]);
            $back = redirect($request->fullUrl());
            if ($request->has('verify_password')) {
                $error = $lock->verify($request, $request->string('user_password')->toString(), 'open the claims page');

                return $back->with($error ? 'danger' : 'success', $error ?? 'Identity confirmed for five minutes.');
            }
            if (! $lock->open($request)) {
                return $back->with('danger', __('Verify your password before opening claims.'));
            }
            if ($request->input('amounts') === 'hide') {
                $lock->showAmounts($request, false);

                return $back->with('info', __('Amounts are hidden.'));
            }
            if ($request->has('amounts')) {
                $error = $lock->verify($request, $request->string('money_password')->toString(), 'show claim amounts');
                if (! $error) {
                    $lock->showAmounts($request, true);
                    app(AuditTrail::class)->log('claims.amounts.reveal', [], ['description' => 'Showed claim amounts']);
                }

                return $back->with($error ? 'danger' : 'success', $error ? $error.' Amounts stay hidden.' : 'Amounts are shown until you hide them or sign out.');
            }

            return $back;
        }

        $me = $access->for(User::signedIn($request));
        $scope = $access->scope(User::signedIn($request), 'claims.approve') ?? 'own';
        if ($scope === 'department' && empty($me['department_id'])) {
            $scope = 'own';
        }
        $props = ['locked' => ! $lock->open($request), 'revealed' => $lock->revealed($request), 'scope' => $scope];
        if ($props['locked']) {
            return Inertia::render('hr3/claims/view-assign-claim', $props);
        }
        $employeeId = (string) ($me['employee_id'] ?? '');
        $departmentId = $scope === 'department' && $employeeId !== '' ? $claims->departmentOf($employeeId) : null;
        [$sql, $args] = ClaimService::scopeSql($scope, $departmentId ? (string) $departmentId : null, $employeeId);
        $filters = [];
        foreach (['employee_name', 'reference_id', 'department_id', 'event_type', 'status', 'from_date', 'to_date', 'amount_range', 'claim_age', 'currency'] as $field) {
            $request->validate([$field => ['nullable', 'string', 'max:255']]);
            $filters[$field] = $request->string($field)->trim()->toString();
        }
        foreach (['from_date', 'to_date'] as $field) {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filters[$field]) ? DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$field]) : false;
            if (! $date || $date->format('Y-m-d') !== $filters[$field]) {
                $filters[$field] = '';
            }
        }
        $filters['current_only'] = $request->has('current_only');
        $props += [
            'filters' => $filters,
            'metrics' => $scope !== 'own' ? $claims->metrics($sql, $args) : null,
            'employees' => $claims->byEmployee($sql, $args, $filters),
            'departments' => $scope === 'all' ? $claims->departments() : [],
            'eventTypes' => $claims->activeEventNames(), 'currencies' => $claims->activeCurrencyCodes(),
            'statuses' => ClaimService::STATUSES, 'amountRanges' => ClaimService::AMOUNT_RANGES, 'claimAges' => ClaimService::CLAIM_AGES,
            'quick' => [
                'Today' => ['from_date' => date('Y-m-d'), 'to_date' => date('Y-m-d')],
                'Waiting for approval' => ['status' => 'Submitted'], 'Approved' => ['status' => 'Approved'],
                'High value (10,000 - 50,000)' => ['amount_range' => '10000-50000'],
                'This month' => ['from_date' => date('Y-m-01'), 'to_date' => date('Y-m-d')],
            ],
        ];

        return Inertia::render('hr3/claims/view-assign-claim', $lock->mask($props, $request));
    }
}
