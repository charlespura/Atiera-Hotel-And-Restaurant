<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Notifications\EmailDelivery;
use App\Shared\Settings\EmailLogReport;
use App\Support\Access;
use App\Support\StepUp;
use App\System\SystemStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings → Email notification (legacy shared/settings/email-notification.php; company-wide user.manage, since the logs
 * show recipient addresses): delivery summary, "Send now" (step-up), the email logs (?view=1), a diagnosis (?diagnose=1)
 * and the raw statistics as JSON (?stats=1).
 */
final class EmailSettingsController
{
    public function __construct(private EmailLogReport $report) {}

    private const BASE = '/shared/settings/email-notification';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, Access $access, SystemStatus $status): Response|JsonResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'user.manage') === 'all', 403, 'Only HR administrators can manage email notifications.');
        if ($request->has('stats')) {
            return response()->json(['success' => true, 'stats' => $this->report->stats(max(1, (int) $request->query('days', '7'))), 'timestamp' => date('Y-m-d H:i:s')], 200, [], JSON_PRETTY_PRINT);
        }
        $mode = $request->has('view') ? 'logs' : ($request->has('diagnose') ? 'diagnose' : 'overview');
        $delivery = $status->email();

        return Inertia::render('shared/settings/email-notification', [
            'mode' => $mode,
            'delivery' => $delivery + ['oldest_ago' => SystemStatus::ago($delivery['oldest_waiting']), 'last_ago' => SystemStatus::ago($delivery['last_attempt']),
                'stuck_for' => $delivery['oldest_waiting'] === null ? null : str_replace(' ago', '', SystemStatus::ago($delivery['oldest_waiting']))],
            'stats' => $mode === 'logs' ? $this->report->stats(30) : null,
            'diagnosis' => $mode === 'diagnose' ? $this->report->diagnosis() : null,
        ]);
    }

    public function send(Request $request, Access $access, EmailDelivery $email): RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'user.manage') === 'all', 403, 'Only HR administrators can manage email notifications.');
        if (! StepUp::fresh($request)) {
            return StepUp::redirect('send pending notification emails', self::BASE);
        }
        $r = $email->process(100);
        $summary = sprintf('Checked %d notification%s: %d email%s sent, %d failed.', $r['processed'], $r['processed'] === 1 ? '' : 's', $r['sent'], $r['sent'] === 1 ? '' : 's', $r['failed']);
        if ($r['held'] > 0) {
            $summary .= sprintf(' %d held by the sending limit for the next minute.', $r['held']);
        }
        $problem = $r['failed'] || $r['errors'];

        return redirect(self::BASE)->with($problem ? 'warning' : 'success', $summary.($problem ? ' Open the email logs for the error messages.' : ''));
    }
}
