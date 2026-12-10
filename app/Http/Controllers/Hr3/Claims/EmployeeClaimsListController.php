<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeClaimsListController
{
    public function legacy(Request $request): RedirectResponse
    {
        return redirect('/hr3/claims/employee-claims-list'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ClaimService $claims, Access $access): Response
    {
        abort_unless($access->can($request->user(), 'claims.view'), 403);
        $me = $access->for($request->user());
        $scope = $access->scope($request->user(), 'claims.approve') ?? 'own';
        if ($scope === 'department' && empty($me['department_id'])) {
            $scope = 'own';
        }

        return Inertia::render('hr3/claims/employee-claims-list', [
            'employees' => $claims->employeesWithClaims($scope, $me['employee_id']),
        ]);
    }
}
