<?php

namespace App\Http\Controllers\Hr2\Ess;

use App\Hr2\Ess\PayslipService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PayslipsController
{
    public function index(Request $request, PayslipService $payslips, Access $access): Response
    {
        $user = User::signedIn($request);
        Gate::authorize('payslip.view');
        $me = Me::of($user);
        $id = $request->string('id')->trim()->toString();
        $payslip = $id !== '' ? $payslips->find($id) : null;

        if ($payslip) {
            abort_unless($access->can($user, 'payslip.view', $payslip), 403);
            abort_unless($payslip['period_status'] === 'Released' || $access->scope($user, 'payslip.view') === 'all', 403, 'This payslip is not released yet.');
        }

        return Inertia::render('hr2/ess/payslips', [
            'me' => $me,
            'payslip' => $payslip,
            'list' => $payslips->released((string) ($me['employee_id'] ?? '')),
        ]);
    }
}
