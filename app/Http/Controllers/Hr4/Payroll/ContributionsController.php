<?php

namespace App\Http\Controllers\Hr4\Payroll;

use App\Hr4\Payroll\PayrollRateService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Payroll → Rates (legacy hr4/payroll/contributions.php): payroll settings and tax brackets. The route lets in
 * payroll.run or payroll.approve; only approvers (HR admin) change them, so whoever runs payroll cannot change rates.
 */
final class ContributionsController
{
    private const BASE = '/hr4/payroll/contributions';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, PayrollRateService $rates, Access $access): Response|RedirectResponse
    {
        $canEdit = $access->can(User::signedIn($request), 'payroll.approve');
        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403);
            $rates->save((array) $request->input('setting', []), (array) $request->input('bracket', []), (array) $request->input('annual', []));

            return redirect(self::BASE)->with('success', __('Rates saved. Recompute open payroll periods to apply them.'));
        }
        $example = $rates->example(PayrollRateService::EXAMPLE_SALARY);
        // The page shows values as the legacy page printed them: settings without trailing zeros, rates in percent.
        $bracket = static fn (array $row): array => $row + ['rate_percent' => (string) ((float) $row['rate'] * 100)];

        return Inertia::render('hr4/payroll/contributions', [
            'canEdit' => $canEdit,
            'settings' => array_map(static fn (array $row): array => $row + ['shown' => rtrim(rtrim((string) $row['value'], '0'), '.')], $rates->settings()),
            'brackets' => array_map($bracket, $rates->taxBrackets()),
            'annual' => array_map($bracket, $rates->annualTaxBrackets()),
            'example' => PayrollRateService::EXAMPLE_SALARY,
            'statutory' => $example['statutory'],
            'employer' => $example['employer'],
            'tax' => $example['tax'],
        ]);
    }
}
