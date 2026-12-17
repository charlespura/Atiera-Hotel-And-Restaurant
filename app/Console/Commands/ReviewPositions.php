<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReviewPositions extends Command
{
    protected $signature = 'positions:review';

    protected $description = 'Preview department matches and employee conflicts without changing data';

    public function handle(): int
    {
        $departments = DB::table('departments')->pluck('name', 'department_id');
        $assignments = DB::table('employees')
            ->select('position_id', 'department_id')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('position_id', 'department_id')->get()->groupBy('position_id');
        $rows = [];
        foreach (DB::table('positions')->orderBy('title')->get() as $position) {
            $groups = $assignments->pull($position->position_id, collect());
            $owner = $position->department_id;
            $candidate = $groups->count() === 1 ? $groups->first()->department_id : null;
            $review = match (true) {
                $owner && ! $departments->has($owner) => 'Unknown department',
                $owner && $groups->contains(fn ($group) => $group->department_id !== $owner) => 'Employee conflict',
                (bool) $owner => 'OK',
                $groups->count() > 1 => 'Multiple departments',
                $candidate && $departments->has($candidate) => 'Check suggested department',
                default => 'Needs assignment',
            };
            $rows[] = [
                $position->code, trim($position->title), $departments[$owner] ?? '-',
                $groups->map(fn ($g) => ($departments[$g->department_id] ?? 'Unknown').' ('.$g->total.')')->implode(', ') ?: '-',
                ! $owner && $candidate ? ($departments[$candidate] ?? '-') : '-',
                $review,
            ];
        }
        $this->table(['Code', 'Position', 'Assigned', 'Employees by department', 'Suggested', 'Review'], $rows);
        $this->line('Employees with missing or unknown positions: '.$assignments->flatten(1)->sum('total'));
        $this->line('Read only. Suggestions reflect current employee records and may need correction.');

        return self::SUCCESS;
    }
}
