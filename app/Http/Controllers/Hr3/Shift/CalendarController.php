<?php

namespace App\Http\Controllers\Hr3\Shift;

use App\Hr3\Shift\CalendarService;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Facades\Schema;

final class CalendarController
{
    public function feed(Request $request, CalendarService $calendar): Response
    {
        $token = $request->query('t');
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{48}$/D', $token) === 1, 404);
        abort_unless(Schema::hasTable('calendar_feed_tokens'), 404);

        $employee = Db::one(
            'SELECT f.employee_id FROM calendar_feed_tokens f JOIN employees e ON e.employee_id = f.employee_id
              WHERE f.token = ? AND e.status IN (1, 2)',
            [$token],
        );
        if (! $employee) {
            return response("This calendar link is not valid. Open My schedule in ATIERA for the current link.\n", 404)
                ->header('Content-Type', 'text/plain; charset=utf-8')
                ->header('X-Robots-Tag', 'noindex');
        }

        LaravelDB::table('calendar_feed_tokens')->where('token', $token)->update(['last_used_at' => now()]);
        $today = CarbonImmutable::today();
        $from = $today->subMonthNoOverflow()->startOfMonth()->toDateString();
        $to = $today->addMonthsNoOverflow(2)->endOfMonth()->toDateString();
        $ics = $calendar->ics((string) $employee['employee_id'], $from, $to);

        return response($ics)
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'inline; filename="atiera-schedule.ics"')
            ->header('Cache-Control', 'private, max-age=900')
            ->header('X-Robots-Tag', 'noindex')
            ->header('Content-Length', (string) strlen($ics));
    }

    public function download(Request $request, CalendarService $calendar, Access $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        $request->validate([
            'employee_id' => ['nullable', 'string', 'max:36'],
            'month' => ['nullable', 'integer'],
            'year' => ['nullable', 'integer'],
        ]);
        $accessData = $access->for($user);
        $employeeId = $request->string('employee_id')->trim()->toString();
        if ($employeeId === '') {
            $employeeId = (string) ($accessData['employee_id'] ?? '');
        }
        $owner = $employeeId !== ''
            ? Db::one('SELECT employee_id, department_id FROM employees WHERE employee_id = ?', [$employeeId])
            : null;
        abort_unless(
            $owner && (
                $employeeId === (string) ($accessData['employee_id'] ?? '')
                || $access->can($user, 'schedule.view', $owner)
            ),
            403,
        );

        $withDrafts = $access->can($user, 'schedule.manage', $owner);
        $month = max(1, min(12, $request->integer('month', (int) now()->format('m'))));
        $year = max(2000, min(2100, $request->integer('year', (int) now()->format('Y'))));
        $monthStart = sprintf('%04d-%02d-01', $year, $month);
        $monthEnd = CarbonImmutable::parse($monthStart)->endOfMonth()->toDateString();
        $ics = $calendar->ics($employeeId, $monthStart, $monthEnd, $withDrafts);

        return response($ics)
            ->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="schedule_'.$year.'_'.sprintf('%02d', $month).'.ics"')
            ->header('Content-Length', (string) strlen($ics));
    }
}
