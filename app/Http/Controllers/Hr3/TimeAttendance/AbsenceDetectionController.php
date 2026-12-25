<?php

namespace App\Http\Controllers\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\AbsenceDetection;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Browser run of absence detection (legacy hr3/time-attendance/cronjob-absence.php, same address and JSON):
 * attendance approvers at department or company scope, with ?run_cron. ?action=stats gives the totals only.
 * The command line uses php artisan hr3:detect-absences.
 */
final class AbsenceDetectionController
{
    public function __invoke(Request $request, AbsenceDetection $detection, Access $access): JsonResponse
    {
        if (! in_array($access->scope(User::signedIn($request), 'attendance.correction.approve'), ['department', 'all'], true)) {
            return response()->json(['success' => false, 'error' => 'Only attendance approvers can run absence detection.'], 403);
        }
        if (! $request->has('run_cron')) {
            return response()->json(['success' => false, 'error' => 'Nothing to do.'], 400);
        }
        $action = (string) $request->query('action', 'range');
        [$from, $to] = $detection->range($action, $request->query('start_date'), $request->query('end_date'), true);
        try {
            if ($action === 'stats') {
                return response()->json(['success' => true, 'stats' => $detection->stats($from, $to), 'start_date' => $from, 'end_date' => $to]);
            }

            return response()->json(['success' => true, 'detected' => $detection->run($from, $to), 'start_date' => $from, 'end_date' => $to,
                'message' => "Absence detection completed for $from to $to"]);
        } catch (Throwable $error) {
            report($error);

            return response()->json(['success' => false, 'error' => 'Absence detection failed. See the server log.'], 500);
        }
    }
}
