<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\ReportService;
use App\Support\Db;
use DateTimeImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class ReportsController
{
    private const TABS = [
        'summary' => 'Summary',
        'trial' => 'Trial balance',
        'income' => 'Income statement',
        'balance' => 'Balance sheet',
        'aging' => 'Aging',
        'tax' => 'VAT and withholding',
    ];

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('fin.reports.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, ReportService $reports, HrVoucherSync $vouchers): Response
    {
        Gate::authorize('fin.reports.view');
        $vouchers->sync();

        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'summary';
        $today = date('Y-m-d');
        $from = $this->date($request->string('from')->toString(), date('Y-01-01'));
        $to = $this->date($request->string('to')->toString(), $today);
        $department = $request->string('department')->toString();
        $departments = $tab === 'income' ? Db::all('SELECT department_id, name FROM departments ORDER BY name') : [];
        $report = match ($tab) {
            'trial' => $reports->trial($to),
            'income' => $reports->income($from, $to, $department !== '' ? $department : null),
            'balance' => $reports->balanceSheet($to),
            'aging' => $reports->aging($today),
            'tax' => $reports->tax($from, $to),
            default => $reports->summary($today),
        };

        return Inertia::render('fin/financials/reports', [
            'tabs' => self::TABS,
            'report' => ['tab' => $tab, ...$report],
            'from' => $from,
            'to' => $to,
            'department' => $department,
            'departments' => $departments,
            'canOpenPayments' => Gate::any(['disbursement.release', 'disbursement.approve']),
        ]);
    }

    private function date(string $value, string $fallback): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : $fallback;
    }
}
