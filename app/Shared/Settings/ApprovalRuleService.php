<?php

namespace App\Shared\Settings;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Payment and manager approval limits (erp_settings): the second FIN approver, and the manager PIN on restaurant and
 * hotel discounts (legacy app/Shared/Settings/ApprovalRuleService.php).
 */
final class ApprovalRuleService
{
    /** Each limit: its label, default, allowed range, decimals, group and help text for the page. */
    public const RULES = [
        'fin_dual_approval_amount' => ['label' => 'Require two approvers for payments at or above (PHP)', 'default' => 100000.0, 'min' => 0.01, 'max' => 1000000000.0, 'decimals' => 2,
            'group' => 'fin', 'short' => 'Second approver at or above', 'unit' => '₱', 'help' => 'A FIN payment of this amount or more needs a second, different approver.'],
        'pos_discount_manager_percent' => ['label' => 'Restaurant discount manager approval above (% of subtotal)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2,
            'group' => 'pos', 'short' => 'Manager PIN above', 'unit' => '%', 'unitNote' => 'of subtotal', 'help' => 'A bigger discount on a restaurant order needs a different manager’s PIN. 0 means every discount does.'],
        'hotel_discount_manager_amount' => ['label' => 'Hotel discount manager approval above (PHP)', 'default' => 1000.0, 'min' => 0.0, 'max' => 10000000.0, 'decimals' => 2,
            'group' => 'hotel', 'short' => 'Manager PIN above amount', 'unit' => '₱', 'help' => 'A discount bigger than this amount needs a manager’s PIN.'],
        'hotel_discount_manager_percent' => ['label' => 'Hotel discount manager approval above (% of balance)', 'default' => 10.0, 'min' => 0.0, 'max' => 100.0, 'decimals' => 2,
            'group' => 'hotel', 'short' => 'Manager PIN above share', 'unit' => '%', 'unitNote' => 'of balance', 'help' => 'Or bigger than this share of the guest’s balance, whichever comes first. 0 means every discount does.'],
    ];

    /** The page's groups: [title, icon, short text]. */
    public const GROUPS = [
        'fin' => ['Payments (FIN)', 'wallet', 'Two people for big payments.'],
        'pos' => ['Restaurant discounts (CORE2)', 'utensils', 'Manager check on POS discounts.'],
        'hotel' => ['Hotel discounts (CORE1)', 'bed-double', 'Manager check on folio discounts.'],
    ];

    public function __construct(private Settings $settings, private AuditTrail $audit) {}

    /**
     * setting key => the current value as the form shows it.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach (self::RULES as $key => $rule) {
            $values[$key] = number_format($this->amount($key, $rule['default']), $rule['decimals'], '.', '');
        }

        return $values;
    }

    /**
     * Checks and saves every limit ($in: setting key => the typed value) in one transaction, with the change in the
     * audit trail.
     *
     * @param array<string, string> $in
     */
    public function save(array $in): void
    {
        $before = [];
        $after = [];
        foreach (self::RULES as $key => $rule) {
            $raw = $in[$key] ?? '';
            if ($raw === '' || ! is_numeric($raw)) {
                throw new RuleViolation(__('Enter a number for every approval limit.'));
            }
            $value = (float) $raw;
            if (! is_finite($value) || $value < $rule['min'] || $value > $rule['max']) {
                throw new RuleViolation(__(':value1 must be between :value2 and :value3.', ['value1' => $rule['label'], 'value2' => number_format($rule['min'], 2), 'value3' => number_format($rule['max'], 2)]));
            }
            $before[$key] = $this->amount($key, $rule['default']);
            $after[$key] = number_format($value, $rule['decimals'], '.', '');
        }
        DB::transaction(static function () use ($after): void {
            foreach ($after as $key => $value) {
                DB::table('erp_settings')->updateOrInsert(['setting_key' => $key], ['value' => $value]);
            }
        });
        $this->settings->forget();
        $this->audit->log('system.approval_rules.update', [], ['description' => 'Changed payment and manager approval limits', 'before' => $before, 'after' => $after]);
    }

    private function amount(string $key, float $default): float
    {
        $value = $this->settings->get($key, (string) $default);

        return is_numeric($value) ? (float) $value : $default;
    }
}
