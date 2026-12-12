<?php

namespace App\Http\Controllers;

use App\Support\Db;
use Illuminate\Contracts\View\View;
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
    private const HOME = '/hr3/timesheet/dashboard.php';

    /**
     * Public check of a document issued through Self-Service (COE or payslip copy): a bank or employer enters the code
     * printed on it. Only what the document already shows is confirmed. 20 checks per session and 60 per address in 10 minutes.
     */
    public function verify(Request $request): View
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

        return view('verify-document', ['code' => $code, 'limited' => $limited, 'result' => $result,
            'types' => ['COE' => 'Certificate of Employment', 'PayslipCopy' => 'Payslip copy']]);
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
        $target = $safe ? '/'.ltrim((string) preg_replace('~^/?(AtieraHotelAndRestaurant|AtieraHr3)/~', '', $page), '/') : self::HOME;

        return redirect($target);
    }

    public function home(): RedirectResponse
    {
        return redirect(self::HOME);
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
