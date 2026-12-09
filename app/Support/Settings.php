<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Reads the existing application settings tables without changing their keys or value formats. */
final class Settings
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * Payroll settings are most specific for HR rules, ERP settings hold shared operations values,
     * and system settings hold infrastructure values such as the idle timeout.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->values)) {
            return $this->values[$key] ?? $default;
        }

        foreach ([
            ['payroll_settings', 'value'],
            ['erp_settings', 'value'],
            ['system_settings', 'setting_value'],
        ] as [$table, $valueColumn]) {
            try {
                $value = DB::table($table)->where('setting_key', $key)->value($valueColumn);
            } catch (Throwable) {
                // Some installation stages do not have all three settings tables yet.
                continue;
            }

            if ($value !== null) {
                return $this->values[$key] = $value;
            }
        }

        $this->values[$key] = null;

        return $default;
    }

    public function forget(?string $key = null): void
    {
        if ($key === null) {
            $this->values = [];
            return;
        }

        unset($this->values[$key]);
    }
}
