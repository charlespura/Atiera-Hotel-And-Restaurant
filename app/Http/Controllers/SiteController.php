<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Booking\BookingPage;
use App\Support\Db;
use App\Support\Navigation\Shell;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Site pages outside the departments (legacy verify/document.php, app-shell.php, fullscreen.php, not-found.php,
 * config/heartbeat.php, shared/employee/update-employee.php and skill-and-technology.php).
 */
final class SiteController
{
    /**
     * Public check of a document issued through Self-Service (COE or payslip copy): a bank or employer enters the code
     * printed on it. Only what the document already shows is confirmed. 20 checks per session and 60 per address in 10 minutes.
     */
    public function verify(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $code = strtoupper((string) preg_replace('/[^A-Fa-f0-9]/', '', is_string($c = $request->query('code')) ? $c : ''));
        $result = null;
        $limited = false;
        if ($code !== '') {
            $now = time();
            $hits = array_values(array_filter((array) $request->session()->get('verify_hits', []), static fn ($t): bool => $t > $now - 600));
            $hits[] = $now;
            $request->session()->put('verify_hits', $hits);
            $key = 'document_verify:'.$request->ip();
            $limited = count($hits) > 20 || RateLimiter::tooManyAttempts($key, 60);
            RateLimiter::hit($key, 600);
            if (! $limited && strlen($code) === 10) {
                $result = Db::one("SELECT r.doc_type, r.processed_at, r.status, e.first_name, e.last_name, pp.name AS period_name
                    FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id LEFT JOIN payroll_periods pp ON pp.period_id = r.period_id
                    WHERE r.verification_code = ? AND r.doc_type IN ('COE', 'PayslipCopy')", [$code]);
            }
        }

        $types = ['COE' => 'Certificate of Employment', 'PayslipCopy' => 'Payslip copy'];

        return BookingPage::render('verify-document', ['code' => $code, 'limited' => $limited, 'result' => $result && $result['status'] === 'Ready' ? [
            'type' => $types[$result['doc_type']], 'period_name' => $result['period_name'],
            'name' => $result['first_name'].' '.$result['last_name'],
            'issued_text' => CarbonImmutable::parse($result['processed_at'])->format('F j, Y'),
        ] : null], withSite: false);
    }

    /** Saved app-shell.php?page=… addresses: the page itself when it is a safe local path, else the dashboard. */
    public function appShell(Request $request): RedirectResponse|Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return response('Open the module page directly before submitting this form.', 405, ['Allow' => 'GET, HEAD', 'Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $page = is_string($p = $request->query('page')) ? $p : '';
        [$path] = explode('?', explode('#', $page, 2)[0], 2);
        $safe = $page !== '' && strlen($page) < 2048 && preg_match('~^/?[A-Za-z0-9_./-]+$~D', $path) && ! str_contains($path, '//')
            && ! array_intersect(explode('/', trim($path, '/')), ['.', '..']) && ! preg_match('/[\x00-\x1F\x7F\\\\]/', $page);
        if (! $safe) {
            return redirect(Shell::DASHBOARD);
        }
        $path = '/'.ltrim((string) preg_replace('~^/?(AtieraHotelAndRestaurant|AtieraHr3)/~', '', $path), '/');
        // Older bookmarks of the clock-in screen (with or without .php, and the retired Face++ pages) open the kiosk.
        if (preg_match('~^/(timeCheck|hr3/time-check)/(clockin|clock|clockinPython)(\.php)?$~D', $path)) {
            $path = '/hr3/time-check/clockin-python.php';
        }
        // Bookmarks from before the department folders: /leave/x.php is now /hr3/leave/x.php.
        if (preg_match('~^/([A-Za-z]+)(/.*)$~D', $path, $m) && ($department = self::moduleDepartment($m[1])) !== null) {
            $path = '/'.$department.'/'.$m[1].$m[2];
        }
        // The query and fragment stay as they were, without the old embed flag.
        $fragment = str_replace(' ', '%20', explode('#', $page, 2)[1] ?? '');
        $query = array_filter(explode('&', explode('?', explode('#', $page, 2)[0], 2)[1] ?? ''),
            static fn (string $part): bool => $part !== '' && ! preg_match('/^embed(?:\[|$)/D', urldecode(explode('=', $part, 2)[0])));

        return redirect($path.($query ? '?'.implode('&', $query) : '').($fragment !== '' ? '#'.$fragment : ''));
    }

    /** The department folder of a module folder from before the department folders ("leave" => "hr3"). */
    private static function moduleDepartment(string $module): ?string
    {
        $departments = [
            'hr1' => ['recruitment', 'applicants', 'onboarding', 'performance', 'recognition'],
            'hr2' => ['competency', 'learning', 'training', 'succession', 'ess'],
            'hr3' => ['shift', 'staffing', 'time-attendance', 'time-check', 'leave', 'overtime', 'timesheet', 'claims', 'timeAndattendance', 'timeCheck'],
            'hr4' => ['payroll', 'loans', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics'],
            'adm' => ['administrative'], 'core1' => ['hotel'], 'core2' => ['restaurant'], 'log1' => ['logistics'], 'log2' => ['fleet'],
            'fin' => ['financials'], 'shared' => ['employee', 'announcements', 'approvals', 'helpdesk', 'executive', 'rbac', 'settings', 'user'],
        ];
        foreach ($departments as $department => $modules) {
            if (in_array($module, $modules, true)) {
                return $department;
            }
        }

        return null;
    }

    public function home(): RedirectResponse
    {
        return redirect(Shell::DASHBOARD);
    }

    /** The old HR3 pages' module_heartbeat ping: nothing to do any more (System status shows the audit trail). */
    public function heartbeat(): Response
    {
        return response('', 204);
    }

    public function technology(): InertiaResponse
    {
        return Inertia::render('technology', ['stack' => json_decode((string) file_get_contents(resource_path('data/technology.json')), true)]);
    }
}
