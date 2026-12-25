<?php

namespace App\Http\Controllers\Hr3\Claims;

use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimsLock;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClaimsSummaryController
{
    public function index(Request $request, ClaimService $claims, Access $access, ClaimsLock $lock): JsonResponse
    {
        $scope = $access->scope(User::signedIn($request), 'claims.approve');
        if (!in_array($scope, ['department', 'all'], true)) {
            return response()->json(['error' => 'You do not have permission to view budgets.'], 403);
        }
        if (!$request->isMethod('get') && $scope !== 'all') {
            return response()->json(['error' => 'You do not have permission to change budgets.'], 403);
        }
        if (!$lock->open($request) || !$lock->revealed($request)) {
            return response()->json(['error' => 'Claims are locked. Open Claims → Budget summary, check your password and choose Show amounts, then try again within five minutes.'], 423);
        }
        if (!in_array($request->method(), ['GET', 'POST', 'PUT', 'DELETE'], true)) {
            return response()->json(['error' => 'Method not allowed'], 405);
        }
        // Preserve the endpoint's JSON bodies for POST/PUT and query parameters for GET/DELETE.
        $data = in_array($request->method(), ['GET', 'DELETE'], true) ? $request->query() : json_decode($request->getContent(), true);
        $data = is_array($data) ? $data : [];
        $department = $data['department_code'] ?? '';
        $period = $request->isMethod('get') ? '' : ($data['period'] ?? '');
        if (!is_scalar($department) || !is_scalar($period)) {
            return response()->json(['error' => 'department_code and period must be strings'], 400);
        }
        $department = (string) $department;
        $period = (string) $period;
        if ($request->isMethod('get') ? $department === '' : (!$department || !$period)) {
            return response()->json(['error' => $request->isMethod('get') ? 'department_code is required' : 'department_code and period are required'], 400);
        }
        try {
            if ($request->isMethod('get')) {
                $rows = $claims->budgetPeriods($department);
                $periods = array_map(static fn ($row) => [
                    'period' => $row['period'], 'total_budget' => (float) $row['total_budget'],
                    'allocated' => (float) $row['allocated'], 'spent' => (float) $row['spent'],
                    'remaining' => (float) $row['total_budget'] - (float) $row['spent'],
                ], $rows);

                return response()->json(['department_code' => $department, 'currency' => $rows[0]['currency'] ?? 'PHP', 'periods' => $periods, 'updated_at' => date('c')]);
            }
            if ($request->isMethod('delete')) {
                $claims->deleteBudget($department, $period);

                return response()->json(['success' => true, 'action' => 'deleted']);
            }
            $values = [];
            foreach (['total_budget', 'allocated', 'spent'] as $field) {
                if (isset($data[$field])) {
                    if (!is_scalar($data[$field])) {
                        return response()->json(['error' => 'Invalid budget values.'], 400);
                    }
                    $values[$field] = (float) $data[$field];
                }
            }
            if ($request->isMethod('post')) {
                $currency = $data['currency'] ?? 'PHP';
                if (!is_scalar($currency)) {
                    return response()->json(['error' => 'Invalid budget currency.'], 400);
                }
                $claims->saveBudget($department, $period, (string) $currency, $values['total_budget'] ?? 0, $values['allocated'] ?? 0, $values['spent'] ?? 0);

                return response()->json(['success' => true, 'action' => 'created_or_updated']);
            }
            if (!$values) {
                return response()->json(['error' => 'No fields to update'], 400);
            }
            $claims->updateBudget($department, $period, $values);

            return response()->json(['success' => true, 'action' => 'updated']);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['error' => 'Server error'], 500);
        }
    }
}
