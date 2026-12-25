<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Settings\SecurityAlertService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Security alerts (legacy shared/settings/security-alerts.php): the alerts for people with
 * security.alerts.receive, newest High first, and marking one as checked.
 */
final class SecurityAlertsController
{
    private const BASE = '/shared/settings/security-alerts';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, SecurityAlertService $alerts, Access $access): Response|RedirectResponse
    {
        if ($request->isMethod('post')) {
            if ($request->input('action') === 'check' && is_string($id = $request->input('alert_id'))) {
                $alerts->check($id, (string) User::signedIn($request)->user_id);

                return back()->with('success', __('Alert marked as checked.'));
            }

            return back();
        }
        $onlyOpen = $request->query('open') !== '0';
        $canAudit = $access->can(User::signedIn($request), 'audit.view');

        return Inertia::render('shared/settings/security-alerts', [
            'onlyOpen' => $onlyOpen,
            'highOpen' => $alerts->highOpenCount(),
            'canAudit' => $canAudit,
            'alerts' => array_map(static function (array $a): array {
                $details = json_decode((string) ($a['details'] ?? ''), true);
                $a['details'] = json_encode(is_array($details) ? $details : [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
                unset($a['dedupe_key']);

                return $a;
            }, $alerts->list($onlyOpen)),
        ]);
    }
}
