<?php

namespace App\Http\Controllers\Hr2\Ess;

use App\Hr2\Ess\HomeService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController
{
    public function index(Request $request, HomeService $home, Access $access): Response
    {
        Gate::authorize('ess.profile.update');
        $me = Me::of(User::signedIn($request));
        $employeeId = (string) ($me['employee_id'] ?? '');
        $data = $home->summary($employeeId, (string) ($me['department_id'] ?? ''));
        $quick = [
            ['/hr3/leave/assign-leave.php', 'File leave'], ['/hr3/claims/view-assign-claim.php', 'File a claim'],
            ['/hr3/timesheet/timesheet.php', 'My timesheet'], ['/hr3/shift/req-shift.php', 'Request a shift change'],
            ['/hr2/ess/payslips.php', 'My payslips'], ['/hr2/ess/profile-requests.php', 'Update my details'],
        ];
        if ($access->scope(User::signedIn($request), 'overtime.request') !== null) {
            array_splice($quick, 2, 0, [['/hr3/overtime/requests.php', 'File overtime']]);
        }
        if ($access->scope(User::signedIn($request), 'ob.request') !== null) {
            array_splice($quick, 3, 0, [['/hr3/overtime/official-business.php', 'Official business']]);
        }
        if ($access->scope(User::signedIn($request), 'document.request') !== null) {
            $quick[] = ['/hr2/ess/documents.php', 'Request a COE / document'];
        }

        return Inertia::render('hr2/ess/home', ['me' => $me, 'employee' => $home->employee($me['employee_id']), 'quick' => $quick] + $data);
    }
}
