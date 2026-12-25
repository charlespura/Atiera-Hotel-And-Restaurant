<?php

namespace App\Hr3\Timesheet;

use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The timesheet notifications from legacy/app/Hr3/notifications.php, with the same titles, wording and sources, so
 * the bell reads the same whichever app sent them:
 *   waiting()   hr3_notify_timesheets_waiting(): approvers hear about new timesheets, once a day per department.
 *   changing()  hr3_timesheets_changing(): which timesheets a decision really changes (call it before the update).
 *   decided()   hr3_notify_timesheets_decided(): one message per employee and outcome.
 */
final class TimesheetNotices
{
    public function __construct(private Notifier $notifier) {}

    /** Timesheets made from attendance since $since (taken just before they were made) wait for approval. */
    public function waiting(?string $since): int
    {
        try {
            if (! $since) {
                return 0;
            }
            $rows = DB::select("SELECT MIN(t.period_start) AS first_day, MAX(t.period_end) AS last_day, e.department_id,
                                       TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS name
                                  FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                                 WHERE t.created_at >= ? AND t.status = 'Pending'
                                 GROUP BY t.user_id, e.department_id, e.first_name, e.last_name ORDER BY name", [$since]);
        } catch (Throwable $error) {
            Log::warning('HR3 timesheet notification failed: '.$error->getMessage());

            return 0;
        }
        $byDepartment = [];
        foreach ($rows as $row) {
            $byDepartment[(string) $row->department_id][] = $row->name.' ('.self::dates((string) $row->first_day, (string) $row->last_day).')';
        }
        $sent = 0;
        foreach ($byDepartment as $departmentId => $people) {
            $departmentId = (string) $departmentId;
            $department = $departmentId !== '' ? (string) DB::table('departments')->where('department_id', $departmentId)->value('name') : '';
            $sent += $this->notifier->permission(
                'timesheet.approve',
                $departmentId !== '' ? $departmentId : null,
                'timesheet',
                'waiting:'.$departmentId.':'.date('Y-m-d'),
                'Timesheets to approve',
                'New timesheets are waiting for approval'.($department !== '' ? " in $department" : '').': '.self::list($people).'.',
                ['once' => true],
            );
        }

        return $sent;
    }

    /**
     * The timesheets in $ids that are not $status yet ($onlyPending: and still Pending).
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function changing(array $ids, string $status, bool $onlyPending = false): array
    {
        $ids = self::ids($ids);
        if (! $ids) {
            return [];
        }

        return array_values(DB::table('timesheet')->whereIn('timesheet_id', $ids)->where('status', '<>', $status)
            ->when($onlyPending, fn ($query) => $query->where('status', 'Pending'))
            ->pluck('timesheet_id')->map(fn ($id): string => (string) $id)->all());
    }

    /**
     * Approved or rejected timesheets: "Your 3 timesheets for Nov 24–27 (25.5 hours) were approved." or
     * "Your timesheet for Thu, Nov 27 (8 hours) was not approved. Reason: …"
     *
     * @param  list<string>  $ids
     */
    public function decided(array $ids, ?string $reason = null): int
    {
        try {
            $ids = self::ids($ids);
            if (! $ids) {
                return 0;
            }
            $rows = DB::table('timesheet')->whereIn('timesheet_id', $ids)->whereIn('status', ['Approved', 'Rejected'])
                ->orderBy('period_start')
                ->get(['timesheet_id', 'user_id', 'period_start', 'period_end', 'total_hours', 'overtime_hours', 'status']);
            $groups = [];
            foreach ($rows as $row) {
                $groups[$row->user_id.'|'.$row->status][] = $row;
            }
            $sent = 0;
            foreach ($groups as $group) {
                $count = count($group);
                $start = min(array_map(fn ($row): string => substr((string) $row->period_start, 0, 10), $group));
                $end = max(array_map(fn ($row): string => substr((string) $row->period_end, 0, 10), $group));
                $overtime = array_sum(array_map(fn ($row): float => (float) $row->overtime_hours, $group));
                $total = array_sum(array_map(fn ($row): float => (float) $row->total_hours, $group));
                $what = ($count === 1 ? 'Your timesheet for ' : "Your $count timesheets for ").($start === $end ? self::day($start) : self::dates($start, $end))
                    .' ('.self::hours($total).($overtime > 0 ? ', '.self::hours($overtime).' overtime' : '').')';
                $approved = $group[0]->status === 'Approved';
                $userId = (string) $group[0]->user_id;
                if ($userId === '' || $userId === (string) (auth()->id() ?? '')) {
                    continue;
                }
                $this->notifier->user(
                    'employee',
                    $userId,
                    null,
                    'timesheet',
                    (string) $group[0]->timesheet_id,
                    $approved ? 'Timesheet approved' : 'Timesheet not approved',
                    $what.($count === 1 ? ' was ' : ' were ').($approved ? 'approved.' : 'not approved.'.self::note('Reason', $reason)),
                );
                $sent++;
            }

            return $sent;
        } catch (Throwable $error) {
            Log::warning('HR3 timesheet notification failed: '.$error->getMessage());

            return 0;
        }
    }

    /**
     * hr3n_list(): "A, B and C", or "A, B, C, D and 3 more" after $show items.
     *
     * @param list<string> $items
     */
    public static function list(array $items, int $show = 4, string $separator = ', '): string
    {
        $more = count($items) - $show;
        $items = array_slice($items, 0, $show);
        if ($more > 0) {
            return implode($separator, $items)." and $more more";
        }
        $last = array_pop($items);

        return $items ? implode($separator, $items)." and $last" : (string) $last;
    }

    /** hr3n_hours(): "8.5 hours", "1 hour" */
    public static function hours(float|int|string $hours): string
    {
        $hours = (float) $hours;

        return rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.').($hours == 1.0 ? ' hour' : ' hours');
    }

    /** hr3n_dates(): "Dec 1", "Dec 1–3", "Dec 30 – Jan 2" */
    public static function dates(string $start, ?string $end = null): string
    {
        $start = (int) strtotime($start);
        $end = (int) strtotime($end ?: date('Y-m-d', $start));
        if (date('Y-m-d', $start) === date('Y-m-d', $end)) {
            return date('M j', $start);
        }

        return date('Y-m', $start) === date('Y-m', $end) ? date('M j', $start).'–'.date('j', $end) : date('M j', $start).' – '.date('M j', $end);
    }

    /** hr3n_day(): "Wed, Nov 26" */
    public static function day(string $date): string
    {
        $time = strtotime($date);

        return $time ? date('D, M j', $time) : $date;
    }

    /** hr3n_note(): " Reason: No official receipt." (160 characters at most, ends with a full stop); empty without text. */
    public static function note(string $label, ?string $text): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));
        if ($text === '') {
            return '';
        }
        $text = mb_strimwidth($text, 0, 160, '…');

        return " $label: $text".(preg_match('/[.!?…]$/u', $text) ? '' : '.');
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $value): bool => $value !== '')));
    }
}
