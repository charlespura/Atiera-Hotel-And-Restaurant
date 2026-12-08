<?php

namespace Atiera\Hr3\Timesheet;

/**
 * HR3 → HR4 hand-off page data. The checklist, closing and reopening rules are in app/Hr3/Timesheet/cutoff.php
 * (hr3_cutoff_checklist(), hr3_cutoff_close(), hr3_cutoff_reopen()).
 */
final class CutoffService
{
    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** The regular payroll period that overlaps the cut-off, if any. */
    public function payrollFor(string $start, string $end): ?array
    {
        return hr_one("SELECT name, status FROM payroll_periods WHERE run_type = 'Regular' AND start_date <= ? AND end_date >= ? ORDER BY start_date LIMIT 1", [$end, $start]);
    }
}
