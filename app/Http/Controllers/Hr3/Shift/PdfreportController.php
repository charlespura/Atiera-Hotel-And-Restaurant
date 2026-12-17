<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\RosterService;
use App\Hr3\Shift\ShiftReportService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** @phpstan-import-type ShiftReport from ShiftReportService */
final class PdfreportController
{
    private const BASE = '/hr3/shift/pdfreport';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function legacyExport(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ShiftReportService $service, Access $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        $format = $request->validate(['export' => ['nullable', 'in:pdf,xlsx']])['export'] ?? null;
        $report = $this->report($request, $service, $access, $user);

        if ($format === 'pdf') {
            $service->sendPdf($report);
        }
        if ($format === 'xlsx') {
            $service->sendExcel($report);
        }

        return Inertia::render('hr3/shift/pdfreport', [
            'allDepartments' => $access->scope($user, 'schedule.manage') === 'all',
            'csrfToken' => $request->session()->token(),
            'report' => $report,
        ]);
    }

    public function export(Request $request, ShiftReportService $service, Access $access): void
    {
        /** @var User $user */
        $user = $request->user();
        $report = $this->report($request, $service, $access, $user);

        $service->sendPdf($report);
    }

    /** @return ShiftReport */
    private function report(Request $request, ShiftReportService $service, Access $access, User $user): array
    {
        $scope = $access->scope($user, 'schedule.manage');
        abort_unless(in_array($scope, ['department', 'all'], true), 403, 'You do not manage schedules.');

        $request->validate([
            'department' => ['nullable', 'string', 'max:36'],
            'role' => ['nullable', 'string', 'max:36'],
            'week_start' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $department = $scope === 'all' ? $request->string('department')->trim()->toString() : '';
        $position = $request->string('role')->trim()->toString();
        $monday = RosterService::monday($request->string('week_start')->toString());

        return $service->report($user, $department, $position, $monday);
    }
}
