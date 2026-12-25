<?php

namespace App\Http\Controllers\Hr4\Payroll;

use App\Hr4\Payroll\RemittanceService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Payroll → Remittances (legacy hr4/payroll/remittances.php; also FIN → Government remittances with
 * ?module=fin): the monthly SSS, PhilHealth, Pag-IBIG and BIR 1601-C reports and the yearly BIR alphalist from
 * released payslips. The route lets in payroll.run, payroll.approve or fin.reports.view; only payroll approvers
 * (the HR head) change the employer's registration numbers.
 */
final class RemittancesController
{
    private const BASE = '/hr4/payroll/remittances';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, RemittanceService $remittances, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $canEdit = $access->can($user, 'payroll.approve');
        $get = static fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $isFin = $get('module') === 'fin';

        if ($request->isMethod('post')) {
            abort_unless($canEdit && $request->input('action') === 'employer', 403);
            $values = [];
            foreach (array_keys(RemittanceService::EMPLOYER_FIELDS) as $key) {
                $values[$key] = is_string($request->input($key)) ? trim($request->input($key)) : '';
            }
            $remittances->saveEmployer($values);
            $keep = array_filter(['module' => $isFin ? 'fin' : null, 'tab' => $get('tab'), 'month' => $get('month'), 'year' => $get('year')]);

            return redirect(self::BASE.($keep ? '?'.http_build_query($keep) : ''))->with('success', __('Employer details saved.'));
        }

        $tab = isset(RemittanceService::TABS[$get('tab')]) ? $get('tab') : 'sss';
        $month = preg_match('/^\d{4}-\d{2}$/', $get('month')) ? $get('month') : date('Y-m', strtotime('first day of last month'));
        [$from, $to] = RemittanceService::monthBounds($month);
        $year = (int) (preg_match('/^\d{4}$/', $get('year')) ? $get('year') : date('Y'));
        $isYear = $tab === 'alphalist';
        $fullIds = $access->scope($user, 'employee.sensitive.view') === 'all';
        ['rows' => $rows, 'bir' => $bir] = $remittances->report($tab, $from, $to, $year, $fullIds);

        return Inertia::render('hr4/payroll/remittances', [
            'tabs' => RemittanceService::TABS,
            'tab' => $tab,
            'isFin' => $isFin,
            'isYear' => $isYear,
            'month' => $month,
            'year' => $year,
            'period' => $isYear ? (string) $year : date('F Y', (int) strtotime($from)),
            'rows' => $rows,
            'lines' => $bir['lines'] ?? [],
            'unreleased' => $isYear ? $remittances->unreleased("$year-01-01", "$year-12-31") : $remittances->unreleased($from, $to),
            'employer' => $remittances->employer(),
            'employerFields' => RemittanceService::EMPLOYER_FIELDS,
            'due' => RemittanceService::DUE[$tab],
            'showFullIds' => $fullIds,
            'canEdit' => $canEdit,
        ]);
    }
}
