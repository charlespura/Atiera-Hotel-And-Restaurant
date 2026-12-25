<?php

namespace App\Adm\Administrative;

use App\Exceptions\RuleViolation;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class VisitorService
{
    public function __construct(private Notifier $notifier) {}

    /**
     * @param array<string, string|null> $actor
     * @param array<mixed> $input
     */
    public function register(array $actor, bool $canManage, array $input): string
    {
        $walkIn = $canManage && ! empty($input['walk_in']);
        $hostId = ($canManage ? ($input['host_employee_id'] ?? null) : null) ?? $actor['employee_id'];
        $host = DB::table('employees')->where('employee_id', $hostId)->first();
        if (! $host) {
            throw new RuleViolation(__('Choose the host employee.'));
        }
        if (! $walkIn && empty($input['expected_at'])) {
            throw new RuleViolation(__('Enter when the visitor is expected.'));
        }
        $expected = $walkIn ? CarbonImmutable::now() : CarbonImmutable::parse($input['expected_at']);
        if (! $walkIn && $expected->lessThan(CarbonImmutable::now()->subHour())) {
            throw new RuleViolation(__('The expected time is in the past.'));
        }
        $idType = $walkIn ? ($input['id_type'] ?? null) : null;
        $this->checkIdType($idType);
        $visit = [
            'visit_id' => (string) Str::uuid(),
            'visitor_name' => $input['visitor_name'],
            'purpose' => $input['purpose'],
            'company' => $input['company'] ?? null,
            'phone' => $input['phone'] ?? null,
            'host_employee_id' => $host->employee_id,
            'host_name' => trim($host->first_name.' '.$host->last_name),
            'expected_at' => $expected->toDateTimeString(),
            'checked_in_at' => $walkIn ? $expected->toDateTimeString() : null,
            'badge_no' => $walkIn ? ($input['badge_no'] ?? null) : null,
            'id_type' => $idType,
            'status' => $walkIn ? 'Inside' : 'Expected',
            'registered_by' => $actor['user_id'],
        ];
        DB::transaction(function () use ($visit, $host, $walkIn, $actor): void {
            DB::table('visitors')->insert($visit);
            if ($walkIn && $host->user_id !== $actor['user_id']) {
                $this->notifyArrival((object) $visit, $host->user_id);
            }
        });

        return $visit['visitor_name'].($walkIn ? ' checked in.' : ' is pre-registered. The front desk will expect them.');
    }

    public function cancel(string $id, ?string $employeeId, bool $canManage): void
    {
        $query = DB::table('visitors')->where('visit_id', $id)->where('status', 'Expected');
        if (! $canManage) {
            $query->where('host_employee_id', $employeeId ?? '');
        }
        if (! $query->update(['status' => 'Cancelled'])) {
            throw new RuleViolation(__('This visit cannot be cancelled.'));
        }
    }

    public function checkIn(string $id, ?string $badge, ?string $idType): string
    {
        return DB::transaction(function () use ($id, $badge, $idType): string {
            $visit = DB::table('visitors')->where('visit_id', $id)->lockForUpdate()->first();
            if (! $visit || $visit->status !== 'Expected') {
                throw new RuleViolation(__('This visitor is not waiting to check in.'));
            }
            $this->checkIdType($idType);
            DB::table('visitors')->where('visit_id', $id)->update([
                'status' => 'Inside', 'checked_in_at' => now()->toDateTimeString(), 'badge_no' => $badge, 'id_type' => $idType,
            ]);
            $host = DB::table('employees')->where('employee_id', $visit->host_employee_id)->value('user_id');
            $this->notifyArrival($visit, $host);

            return $visit->visitor_name.' checked in.'.($host ? ' The host was notified.' : '');
        });
    }

    public function checkOut(string $id): string
    {
        $query = DB::table('visitors')->where('visit_id', $id)->where('status', 'Inside');
        $name = $query->value('visitor_name');
        if ($name === null || ! $query->update(['status' => 'Left', 'checked_out_at' => now()->toDateTimeString()])) {
            throw new RuleViolation(__('This visitor is not inside.'));
        }

        return $name.' checked out.';
    }

    /** @return array<int, \stdClass> */
    public function board(string $day): array
    {
        $start = CarbonImmutable::parse($day)->startOfDay();

        return DB::table('visitors')->where(function ($query) use ($start): void {
            $query->where('expected_at', '>=', $start->toDateTimeString())
                ->where('expected_at', '<', $start->addDay()->toDateTimeString())->where('status', '<>', 'Cancelled');
        })->orWhere('status', 'Inside')
            ->orderByRaw("CASE status WHEN 'Inside' THEN 0 WHEN 'Expected' THEN 1 ELSE 2 END")
            ->orderBy('expected_at')->get($this->columns())->all();
    }

    /** @return array<int, \stdClass> */
    public function mine(?string $employeeId): array
    {
        return DB::table('visitors')->where('host_employee_id', $employeeId ?? '')
            ->where('expected_at', '>=', CarbonImmutable::today()->subDays(30)->toDateTimeString())
            ->orderByDesc('expected_at')->get($this->columns())->all();
    }

    /** @return array<int, \stdClass> */
    public function search(string $search): array
    {
        $pattern = '%'.$search.'%';

        return DB::table('visitors')->where('visitor_name', 'like', $pattern)
            ->orWhere('company', 'like', $pattern)->orWhere('host_name', 'like', $pattern)
            ->orderByDesc('expected_at')->get($this->columns())->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function hosts(): array
    {
        return DB::table('employees as e')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->whereIn('e.status', [1, 2])->orderBy('e.first_name')->orderBy('e.last_name')
            ->get(['e.employee_id', 'e.first_name', 'e.last_name', 'd.name as department'])
            ->map(static fn (object $row): array => [
                'id' => $row->employee_id,
                'label' => trim($row->first_name.' '.$row->last_name).($row->department ? ' · '.$row->department : ''),
            ])->all();
    }

    /** @return array<mixed> */
    public function idTypes(): array
    {
        return DB::table('hr_configurable_types')->where('group_key', 'visitor_id_type')->where('is_active', 1)
            ->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
    }

    /** @return list<string> */
    private function columns(): array
    {
        return ['visit_id', 'visitor_name', 'company', 'purpose', 'host_name', 'expected_at', 'checked_in_at', 'checked_out_at',
            'badge_no', 'id_type', 'status', 'source'];
    }

    private function checkIdType(?string $type): void
    {
        if ($type !== null && ! in_array($type, $this->idTypes(), true)) {
            throw new RuleViolation(__('Choose an active visitor ID type.'));
        }
    }

    private function notifyArrival(\stdClass $visit, ?string $host): void
    {
        if ($host) {
            $this->notifier->user(
                'employee', $host, null, 'visitors', $visit->visit_id, 'Your visitor has arrived',
                $visit->visitor_name.($visit->company ? ' ('.$visit->company.')' : '').' is at the front desk: '.$visit->purpose.'.',
            );
        }
    }
}
