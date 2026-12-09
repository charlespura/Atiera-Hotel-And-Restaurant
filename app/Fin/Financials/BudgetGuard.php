<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/** Shared budget checks, commitments, releases, and Finance Manager overrides. */
final class BudgetGuard
{
    public function __construct(private AuditTrail $audit)
    {
    }

    /** @return array{budget: float, committed: float, actual: float, available: float} */
    public function status(int $year, string $departmentId, string $account, ?array $excludeSource = null): array
    {
        $budget = (float) Db::val(
            'SELECT COALESCE(SUM(amount), 0) FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = ?',
            [$year, $departmentId, $account],
        );
        $sql = 'SELECT kind, COALESCE(SUM(amount), 0) AS total FROM fin_budget_usage WHERE fiscal_year = ? AND department_id = ? AND account_code = ?';
        $params = [$year, $departmentId, $account];
        if ($excludeSource !== null) {
            $sql .= ' AND NOT (source = ? AND source_id = ?)';
            array_push($params, $excludeSource[0], $excludeSource[1]);
        }
        $usage = array_column(Db::all($sql . ' GROUP BY kind', $params), 'total', 'kind');
        $committed = (float) ($usage['Committed'] ?? 0);
        $actual = (float) ($usage['Actual'] ?? 0);

        return [
            'budget' => $budget,
            'committed' => $committed,
            'actual' => $actual,
            'available' => $this->round($budget - $committed - $actual),
        ];
    }

    /** @param array<string, int|float> $needByAccount @return array{ok: bool, lines: list<array{account: string, name: string, need: float, budget: float, available: float, ok: bool}>} */
    public function check(int $year, string $departmentId, array $needByAccount, ?array $excludeSource = null): array
    {
        $lines = [];
        $ok = true;
        foreach ($needByAccount as $account => $amount) {
            $need = $this->round($amount);
            if ($need <= 0) {
                continue;
            }
            $status = $this->status($year, $departmentId, (string) $account, $excludeSource);
            $lineOk = $need <= $status['available'] + 0.004;
            $ok = $ok && $lineOk;
            $lines[] = [
                'account' => (string) $account,
                'name' => (string) (Db::val('SELECT name FROM fin_accounts WHERE account_code = ? LIMIT 1', [(string) $account]) ?? $account),
                'need' => $need,
                'budget' => $status['budget'],
                'available' => $status['available'],
                'ok' => $lineOk,
            ];
        }

        return ['ok' => $ok, 'lines' => $lines];
    }

    /** @param array<string, mixed> $check */
    public function summary(array $check): string
    {
        $parts = [];
        foreach ($check['lines'] as $line) {
            if (!$line['ok']) {
                $parts[] = $line['account'] . ' ' . $line['name'] . ': needs ' . Format::money($line['need'])
                    . ', ' . Format::money(max(0, $line['available']))
                    . ' left' . ($line['budget'] <= 0 ? ' (no budget set)' : '');
            }
        }

        return implode('; ', $parts);
    }

    /** @param array<string, int|float> $amounts */
    public function record(string $source, string $sourceId, string $kind, int $year, string $departmentId, array $amounts, bool $replace = true): void
    {
        if ($replace) {
            Db::exec('DELETE FROM fin_budget_usage WHERE source = ? AND source_id = ? AND kind = ?', [$source, $sourceId, $kind]);
        }
        foreach ($amounts as $account => $amount) {
            $amount = $this->round($amount);
            if ($amount > 0) {
                Db::exec(
                    'INSERT INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $year, $departmentId, (string) $account, $amount, $kind, $source, $sourceId],
                );
            }
        }
    }

    public function release(string $source, string $sourceId): void
    {
        Db::exec("DELETE FROM fin_budget_usage WHERE source = ? AND source_id = ? AND kind = 'Committed'", [$source, $sourceId]);
    }

    /** @param array<string, mixed> $check @param array<string, mixed> $actor */
    public function override(string $source, string $sourceId, string $departmentId, array $check, string $reason, array $actor): void
    {
        $requester = match ($source) {
            'purchase_requests' => Db::val('SELECT created_by FROM purchase_requests WHERE pr_id = ?', [$sourceId]),
            'job_requisitions' => Db::val('SELECT requested_by FROM job_requisitions WHERE requisition_id = ?', [$sourceId]),
            default => null,
        };
        if ($requester && (string) $requester === (string) $actor['user_id']) {
            throw new RuleViolation('The person who filed this request cannot approve its budget override.');
        }

        foreach ($check['lines'] as $line) {
            if (!$line['ok']) {
                Db::exec(
                    'INSERT INTO fin_budget_overrides (override_id, source, source_id, department_id, account_code, amount, available, reason, approved_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $source, $sourceId, $departmentId, $line['account'], $line['need'], $line['available'], mb_substr($reason, 0, 500), $actor['user_id']],
                );
            }
        }

        $this->audit->log('fin.budget.override', [
            'source' => $source,
            'source_id' => $sourceId,
            'department_id' => $departmentId,
            'reason' => $reason,
            'over' => $this->summary($check),
        ]);
    }

    public function round(int|float|string|null $value): float
    {
        return round((float) $value, 2);
    }

    public function nextNumber(string $prefix): string
    {
        $year = (int) date('Y');
        if (LaravelDB::connection()->getDriverName() === 'mysql') {
            Db::exec(
                'INSERT INTO erp_sequences (prefix, year, last_no) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)',
                [$prefix, $year],
            );
            $number = (int) LaravelDB::connection()->getPdo()->lastInsertId();
        } else {
            $row = LaravelDB::table('erp_sequences')->where('prefix', $prefix)->where('year', $year)->lockForUpdate()->first();
            if ($row === null) {
                LaravelDB::table('erp_sequences')->insert(['prefix' => $prefix, 'year' => $year, 'last_no' => 1]);
                $number = 1;
            } else {
                $number = (int) $row->last_no + 1;
                LaravelDB::table('erp_sequences')->where('prefix', $prefix)->where('year', $year)->update(['last_no' => $number]);
            }
        }

        return sprintf('%s-%d-%0' . ($prefix === 'JE' ? 6 : 4) . 'd', $prefix, $year, $number > 0 ? $number : 1);
    }
}
