<?php

namespace App\Hr1\Recognition;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** HR1 coworker recognition posts and the recent leader board. */
final class RecognitionService
{
    public function __construct(private Notifier $notifier) {}

    /** @return list<array<string, mixed>> value, label */
    public function employees(): array
    {
        return Lookups::employees();
    }

    /** @return list<string> */
    public function badges(): array
    {
        return Lookups::types('recognition_badge');
    }

    public function post(User $actor, string $toEmployeeId, string $badge, string $message): string
    {
        $from = DB::table('employees')->where('user_id', $actor->user_id)->first();
        if (! $from) {
            throw new RuleViolation(__('Choose a co-worker to recognize.'));
        }

        $recipient = DB::table('employees')
            ->where('employee_id', $toEmployeeId)
            ->first();

        if (! $recipient || (int) $recipient->status > 2) {
            throw new RuleViolation(__('Choose a co-worker to recognize.'));
        }
        if ((string) $recipient->employee_id === (string) $from->employee_id) {
            throw new RuleViolation(__('Recognize a co-worker, not yourself.'));
        }

        $message = trim(mb_substr($message, 0, 500));
        if (! Lookups::typeIsActive('recognition_badge', $badge) || strlen($message) < 10) {
            throw new RuleViolation(__('Choose a badge and write at least a short message (10+ characters).'));
        }

        $recognitionId = (string) Str::uuid();
        DB::table('recognitions')->insert([
            'recognition_id' => $recognitionId,
            'from_employee_id' => $from->employee_id,
            'to_employee_id' => $recipient->employee_id,
            'badge' => $badge,
            'message' => $message,
        ]);

        if ($recipient->user_id) {
            $this->notifier->user(
                'employee',
                (string) $recipient->user_id,
                $recipient->department_id,
                'recognitions',
                $recognitionId,
                'You were recognized: '.$badge,
                trim($from->first_name.' '.$from->last_name).': '.$message,
            );
        }

        return $recognitionId;
    }

    public function setHidden(string $recognitionId, bool $hidden): void
    {
        DB::table('recognitions')->where('recognition_id', $recognitionId)->update(['is_hidden' => $hidden]);
    }

    /** @return array<int, array<string, mixed>> */
    public function posts(bool $withHidden): array
    {
        $query = DB::table('recognitions as r')
            ->join('employees as f', 'f.employee_id', '=', 'r.from_employee_id')
            ->join('employees as t', 't.employee_id', '=', 'r.to_employee_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 't.department_id')
            ->orderByDesc('r.created_at')
            ->limit(100);

        if (! $withHidden) {
            $query->where('r.is_hidden', false);
        }

        return $query->get([
            'r.recognition_id', 'r.badge', 'r.message', 'r.is_hidden', 'r.created_at',
            'f.first_name as from_first_name', 'f.last_name as from_last_name',
            't.first_name as to_first_name', 't.last_name as to_last_name', 'd.name as to_department',
        ])->map(static fn (object $row): array => [
            'recognition_id' => (string) $row->recognition_id,
            'badge' => (string) $row->badge,
            'message' => (string) $row->message,
            'is_hidden' => (bool) $row->is_hidden,
            'created_at' => (string) $row->created_at,
            'from_name' => trim($row->from_first_name.' '.$row->from_last_name),
            'to_name' => trim($row->to_first_name.' '.$row->to_last_name),
            'to_department' => $row->to_department === null ? null : (string) $row->to_department,
        ])->all();
    }

    /** @return array<int, array{name: string, count: int}> */
    public function leaders(): array
    {
        return DB::table('recognitions as r')
            ->join('employees as t', 't.employee_id', '=', 'r.to_employee_id')
            ->where('r.is_hidden', false)
            ->whereDate('r.created_at', '>=', now()->subDays(90)->toDateString())
            ->groupBy('r.to_employee_id', 't.first_name', 't.last_name')
            ->select('t.first_name', 't.last_name')
            ->selectRaw('COUNT(*) AS recognition_count')
            ->orderByDesc('recognition_count')
            ->orderBy('t.first_name')
            ->orderBy('t.last_name')
            ->limit(5)
            ->get()
            ->map(static fn (object $row): array => [
                'name' => trim($row->first_name.' '.$row->last_name),
                'count' => (int) $row->recognition_count,
            ])->all();
    }
}
