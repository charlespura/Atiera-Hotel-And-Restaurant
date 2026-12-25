<?php

namespace App\Hr2\Ess;

use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;
use RuntimeException;

final class ResignationService
{
    public function __construct(private Notifier $notifier) {}

    /** @return array<string, mixed>|null */
    public function open(string $employeeId): ?array
    {
        return Db::one("SELECT * FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance') ORDER BY created_at DESC LIMIT 1", [$employeeId]);
    }

    public function resignationType(): string
    {
        return (string) Db::val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");
    }

    /**
     * @param array<string, string|null> $me
     * @param array<string, mixed>|null $open
     */
    public static function canWithdraw(?array $open, array $me): bool
    {
        return $open && $open['status'] === 'Pending' && $open['filed_by'] === $me['user_id'];
    }

    /** @param array<string, mixed> $open */
    public function withdraw(array $open): void
    {
        Db::exec("UPDATE separations SET status = 'Cancelled' WHERE separation_id = ?", [$open['separation_id']]);
    }

    /** @param array<string, string|null> $me */
    public function file(string $type, ?string $lastDay, string $reason, array $me): void
    {
        if ($type === '') {
            throw new RuntimeException('The resignation type is not configured. Please contact HR.');
        }
        if (! $lastDay || $lastDay < date('Y-m-d')) {
            throw new RuntimeException('Choose your intended last working day.');
        }
        if (strlen($reason) < 10) {
            throw new RuntimeException('Please explain your reason briefly (10+ characters).');
        }
        $id = (string) Str::uuid();
        Db::exec('INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $type, $reason, $lastDay, $me['user_id']]);
        $text = $me['name'].' filed a resignation. Last day '.date('M j, Y', (int) strtotime($lastDay)).'.';
        $this->notifier->permission('separation.approve', $me['department_id'] ?? null, 'separations', $id, 'Resignation filed', $text);
        $this->notifier->permission('separation.clearance.sign', $me['department_id'] ?? null, 'separations', $id,
            'Resignation filed', $text, ['scope' => 'department']);
    }

    /** @return list<array<string, mixed>> */
    public function history(string $employeeId): array
    {
        return Db::all('SELECT * FROM separations WHERE employee_id = ? ORDER BY created_at DESC', [$employeeId]);
    }
}
