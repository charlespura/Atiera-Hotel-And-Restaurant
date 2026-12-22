<?php

namespace App\Core1\Hotel;

use App\Support\Db;
use App\Support\Settings;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * The loyalty program's rules, read from erp_settings (CORE1 > Loyalty > Rules): how points are earned, what they are
 * worth, how many can be used on a bill, when they expire, and the Silver and Gold levels.
 */
final class LoyaltyRules
{
    /**
     * Every rule: its default and the smallest and largest value the Rules page accepts.
     *
     * @var array<string, array{default: int|float, min: int|float, max: int|float, whole: bool}>
     */
    public const FIELDS = [
        'loyalty_pesos_per_point' => ['default' => 100, 'min' => 1, 'max' => 100000, 'whole' => false],
        'loyalty_point_value' => ['default' => 1, 'min' => 0.01, 'max' => 1000, 'whole' => false],
        'loyalty_min_redeem' => ['default' => 100, 'min' => 1, 'max' => 100000, 'whole' => true],
        'loyalty_max_bill_percent' => ['default' => 50, 'min' => 1, 'max' => 90, 'whole' => true], // never a whole bill
        'loyalty_expiry_months' => ['default' => 12, 'min' => 0, 'max' => 120, 'whole' => true],
        'loyalty_expiry_warning_days' => ['default' => 30, 'min' => 0, 'max' => 90, 'whole' => true],
        'loyalty_silver_spend' => ['default' => 50000, 'min' => 1, 'max' => 100000000, 'whole' => false],
        'loyalty_gold_spend' => ['default' => 150000, 'min' => 1, 'max' => 100000000, 'whole' => false],
        'loyalty_silver_bonus_percent' => ['default' => 25, 'min' => 0, 'max' => 500, 'whole' => true],
        'loyalty_gold_bonus_percent' => ['default' => 50, 'min' => 0, 'max' => 500, 'whole' => true],
        'loyalty_birthday_points' => ['default' => 100, 'min' => 0, 'max' => 100000, 'whole' => true],
    ];

    public const LEVELS = ['Member', 'Silver', 'Gold'];

    public function __construct(private Settings $settings) {}

    public function enabled(): bool
    {
        return (string) $this->settings->get('loyalty_enabled', '1') === '1';
    }

    /** One rule's value; a missing or broken setting falls back to its default. */
    public function get(string $key): float
    {
        $rule = self::FIELDS[$key];
        $value = $this->settings->get($key, $rule['default']);

        return is_numeric($value) ? max($rule['min'], min($rule['max'], (float) $value)) : (float) $rule['default'];
    }

    /** @return array<string, bool|float> every rule as the pages show it */
    public function all(): array
    {
        $rules = ['loyalty_enabled' => $this->enabled()];
        foreach (array_keys(self::FIELDS) as $key) {
            $rules[$key] = $this->get($key);
        }

        return $rules;
    }

    /** @param array<string, string> $values */
    public function save(array $values): void
    {
        Db::tx(static function () use ($values): void {
            foreach ($values as $key => $value) {
                LaravelDB::table('erp_settings')->updateOrInsert(['setting_key' => $key], ['value' => $value]);
            }
        });
        $this->settings->forget();
    }

    /** The level reached by the pesos spent in the last 12 months. */
    public function level(float $spent): string
    {
        return match (true) {
            $spent >= $this->get('loyalty_gold_spend') => 'Gold',
            $spent >= $this->get('loyalty_silver_spend') => 'Silver',
            default => 'Member',
        };
    }

    public function bonusPercent(string $level): float
    {
        return match ($level) {
            'Gold' => $this->get('loyalty_gold_bonus_percent'),
            'Silver' => $this->get('loyalty_silver_bonus_percent'),
            default => 0.0,
        };
    }

    /** Whole points earned by this many pesos at this level. Parts of a point are dropped. */
    public function pointsFor(float $pesos, string $level): int
    {
        $points = floor(round($pesos / $this->get('loyalty_pesos_per_point'), 6));

        return (int) floor(round($points * (1 + $this->bonusPercent($level) / 100), 6));
    }

    /** What these points take off a bill, in pesos. */
    public function worth(int $points): float
    {
        return round($points * $this->get('loyalty_point_value'), 2);
    }

    /**
     * What is left to spend to reach the next level, or null at the top.
     *
     * @return array{level: string, pesos: float}|null
     */
    public function nextLevel(float $spent): ?array
    {
        return match ($this->level($spent)) {
            'Member' => ['level' => 'Silver', 'pesos' => round($this->get('loyalty_silver_spend') - $spent, 2)],
            'Silver' => ['level' => 'Gold', 'pesos' => round($this->get('loyalty_gold_spend') - $spent, 2)],
            default => null,
        };
    }
}
