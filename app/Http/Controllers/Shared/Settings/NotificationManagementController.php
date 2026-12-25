<?php

namespace App\Http\Controllers\Shared\Settings;

use App\Models\User;
use App\Shared\Settings\NotificationAlertService;
use App\Shared\Settings\NotificationPreferenceService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Notification management (legacy shared/settings/notification-management.php; company-wide user.manage):
 * every notification with its alerts switch, and the alerts switch of each department (which also covers that
 * department's existing notifications). The bell always shows a notification; alerts are email, Discord and pop-ups.
 */
final class NotificationManagementController
{
    private const BASE = '/shared/settings/notification-management';

    private const PER_PAGE = 25;

    private const FILTERS = ['type', 'department', 'alerts', 'read', 'days', 'q'];

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, NotificationAlertService $alerts, Access $access): Response|RedirectResponse
    {
        abort_unless($access->scope(User::signedIn($request), 'user.manage') === 'all', 403, 'Only administrators can manage notification alerts.');
        $filters = [];
        foreach (self::FILTERS as $key) {
            $filters[$key] = is_string($v = $request->query($key)) ? mb_substr(trim($v), 0, 100) : '';
        }
        $back = self::BASE.(($q = http_build_query(array_filter($filters, static fn (string $value): bool => $value !== ''))) !== '' ? '?'.$q : '');

        if ($request->isMethod('post')) {
            $on = $request->input('alerts') === 'on';
            $department = is_string($d = $request->input('department')) ? $d : '';
            $id = filter_var($request->input('notification_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (isset(NotificationPreferenceService::DEPARTMENTS[$department])) {
                $alerts->setDepartment($department, $on, (string) User::signedIn($request)->user_id);

                return redirect($back)->with('success', __('Alerts for :value1 are now :value2.', ['value1' => NotificationPreferenceService::DEPARTMENTS[$department], 'value2' => $on ? 'on' : 'off']));
            }
            if ($id) {
                $alerts->setNotification((int) $id, $on);

                return redirect($back)->with('success', ($on ? __('Alerts are on for that notification.') : __('Alerts are off for that notification. It still shows in the bell.')));
            }

            return redirect($back);
        }

        $typeCounts = $alerts->typeCounts();
        [$where, $params] = $alerts->where($filters, $typeCounts);
        $total = $alerts->count($where, $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, (int) $request->query('page')));

        return Inertia::render('shared/settings/notification-management', [
            'departments' => NotificationPreferenceService::DEPARTMENTS,
            'departmentOn' => $alerts->departmentAlerts(),
            'types' => array_map(static fn (array $r): array => [
                'value' => (string) $r['source_table'], 'label' => NotificationAlertService::typeLabel((string) $r['source_table']).' ('.(int) $r['n'].')',
            ], $typeCounts),
            'filters' => $filters,
            'rows' => $alerts->page($where, $params, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ]);
    }
}
