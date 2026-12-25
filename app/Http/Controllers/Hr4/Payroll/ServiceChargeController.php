<?php

namespace App\Http\Controllers\Hr4\Payroll;

use App\Hr4\Payroll\ServiceChargeRules;
use App\Hr4\Payroll\ServiceChargeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HR4 Payroll → Service charge (legacy hr4/payroll/service-charge.php): what CORE2 collected, what each payroll
 * shared and with whom, and who is covered. The route lets in payroll.run or payroll.approve; only the HR head
 * (payroll.approve) sets the rate, which bills carry it, and which positions are managerial.
 */
final class ServiceChargeController
{
    private const BASE = '/hr4/payroll/service-charge';

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, ServiceChargeService $serviceCharge, ServiceChargeRules $rules, Access $access): Response|RedirectResponse
    {
        $canEdit = $access->can(User::signedIn($request), 'payroll.approve');
        if ($request->isMethod('post')) {
            abort_unless($canEdit, 403);
            $flash = null;
            if ($request->input('action') === 'settings') {
                $rate = is_string($request->input('rate_percent')) ? trim($request->input('rate_percent')) : '';
                $serviceCharge->saveSettings(is_numeric($rate) ? (float) $rate : 0.0, array_values(array_filter((array) $request->input('order_types', []), 'is_string')), ! empty($request->input('banquets')));
                $flash = 'Service charge settings saved. Open restaurant bills use them the next time they change; closed bills keep theirs.';
            }
            if ($request->input('action') === 'positions') {
                $managerial = array_map('strval', array_keys(array_filter((array) $request->input('managerial', []))));
                $flash = $serviceCharge->saveManagerialPositions($managerial).' position(s) changed. Recompute open payrolls to apply it.';
            }

            return $flash === null ? redirect(self::BASE) : redirect(self::BASE)->with('success', $flash);
        }

        $pools = $serviceCharge->pools();
        $period = is_string($request->query('period')) ? trim($request->query('period')) : '';
        $selected = $period !== '' ? $serviceCharge->pool($period) : ($pools ? $serviceCharge->pool($pools[0]['period_id']) : null);
        $trim = static fn ($value): string => rtrim(rtrim((string) $value, '0'), '.');

        return Inertia::render('hr4/payroll/service-charge', [
            'canEdit' => $canEdit,
            'pools' => array_map(static fn (array $pool): array => $pool + ['days_shown' => $trim($pool['total_days'])], $pools),
            'selected' => $selected,
            'shares' => $selected ? array_map(static fn (array $share): array => $share + ['days_shown' => $trim($share['service_charge_days'])], $serviceCharge->shares($selected['period_id'])) : [],
            'positions' => $serviceCharge->positions(),
            'ratePercent' => $serviceCharge->ratePercent(),
            'allOrderTypes' => ServiceChargeService::ORDER_TYPES,
            'orderTypes' => $rules->orderTypes(),
            'banquets' => $rules->appliesToBanquets(),
            'collectedThisMonth' => $rules->collected(date('Y-m-01'), date('Y-m-d')),
            'waiting' => $rules->waiting(),
            'maxRate' => ServiceChargeService::MAX_RATE_PERCENT,
        ]);
    }
}
