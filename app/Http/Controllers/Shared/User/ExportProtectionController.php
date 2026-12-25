<?php

namespace App\Http\Controllers\Shared\User;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Shared\User\ExportProtectionService;
use App\Support\Access;
use App\Support\Exports\ProtectedExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Settings > Export protection (legacy shared/user/pdf-report-password.php; admins and managers open it): per report,
 * whether exported files get a one-time password. report.password.manage changes the levels and looks up the password
 * of a recent export (the look-up is audited).
 */
final class ExportProtectionController
{
    private const BASE = '/shared/user/pdf-report-password';

    private const MODULES = ['HR1' => 'HR1 · Talent Acquisition', 'HR2' => 'HR2 · Talent Development', 'HR3' => 'HR3 · Workforce', 'HR4' => 'HR4 · Compensation and HCM',
        'ESS' => 'Self-Service', 'ADM' => 'ADM · Administrative', 'CORE1' => 'CORE1 · Hotel', 'CORE2' => 'CORE2 · Restaurant', 'LOG1' => 'LOG1 · Logistics 1',
        'LOG2' => 'LOG2 · Fleet', 'FIN' => 'FIN · Financials', 'SYS' => 'System'];

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ExportProtectionService $exports, Access $access, PageAccess $pages): Response|RedirectResponse
    {
        abort_unless($pages->adminMenuScope(User::signedIn($request)) !== 'own', 403);
        $canManage = $access->can(User::signedIn($request), 'report.password.manage');
        $revealed = null;
        if ($request->isMethod('post')) {
            abort_unless($canManage, 403, 'Only administrators can change export protection.');
            try {
                if ($request->input('action') === 'save') {
                    $changed = $exports->save(is_array($l = $request->input('level')) ? $l : [], (string) User::signedIn($request)->user_id);

                    return redirect(self::BASE)->with($changed ? 'success' : 'info', $changed ? 'Export protection saved for '.count($changed).' report(s).' : 'Nothing changed.');
                }
                if ($request->input('action') === 'reveal') {
                    $revealed = $exports->reveal(is_string($id = $request->input('export_id')) ? $id : '');
                }
            } catch (Throwable $error) {
                Log::error('Export protection page: '.$error->getMessage());

                return redirect(self::BASE)->with('danger', __('Could not save. Import database/migrations/20261124_export_protection.sql first.'));
            }
        }

        $search = is_string($q = $request->query('q')) ? trim($q) : '';
        try {
            $levels = $exports->levels();
            $recent = $exports->recent($search);
            $ready = true;
        } catch (Throwable) {
            [$levels, $recent, $ready] = [[], [], false];
        }
        $reports = [];
        foreach (ProtectedExport::REPORTS as $key => [$label, $module, $default, $pages]) {
            $reports[] = [
                'key' => $key, 'label' => $label, 'module' => self::MODULES[$module], 'default' => $default, 'level' => $levels[$key] ?? $default,
                'where' => $pages ? implode(', ', array_map(static fn (string $p): string => ucfirst(strtolower(trim((string) preg_replace('/[\s_.\-]+/', ' ', basename($p, '.php'))))), $pages)) : 'Report buttons on its own page',
            ];
        }

        return Inertia::render('shared/user/pdf-report-password', [
            'ready' => $ready, 'canManage' => $canManage, 'reports' => $reports, 'levels' => ProtectedExport::LEVELS, 'recent' => $recent,
            'search' => $search, 'revealed' => $revealed, 'hours' => ProtectedExport::HOURS,
        ]);
    }
}
