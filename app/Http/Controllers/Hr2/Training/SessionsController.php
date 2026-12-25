<?php

namespace App\Http\Controllers\Hr2\Training;

use App\Exceptions\RuleViolation;
use App\Exceptions\StepUpRequired;
use App\Hr2\Training\SessionService;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class SessionsController
{
    public function show(Request $request, SessionService $training, Access $access): Response|RedirectResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $canManage = Gate::allows('training.session.manage');
        $canMark = Gate::allows('training.attendance.mark');
        $sessionId = $request->string('id')->trim()->toString();
        $session = $sessionId !== '' ? $training->find($sessionId) : null;

        if ($request->isMethod('post')) {
            $action = $request->string('action')->toString();
            if ($action === 'create') {
                Gate::authorize('training.session.manage');
                $input = $request->validate([
                    'title' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string'],
                    'trainer' => ['nullable', 'string', 'max:128'], 'location' => ['nullable', 'string', 'max:128'],
                    'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'], 'ends_at' => ['required', 'date_format:Y-m-d\\TH:i'],
                    'capacity' => ['nullable', 'integer', 'min:1', 'max:32767'], 'facility_id' => ['nullable', 'string', 'max:36'],
                    'estimated_cost' => ['nullable', 'numeric', 'min:0'], 'department_id' => ['nullable', 'string', 'max:36'],
                    'budget_reason' => ['nullable', 'string', 'max:500'],
                ]);
                if ($access->scope($user, 'budget.override') !== 'all') {
                    $input['department_id'] = $me['department_id'] ?? '';
                }
                $stepUpUntil = (int) $request->session()->get('step_up_until', 0);
                try {
                    [$id, $message] = $training->create($me, $input, Gate::allows('budget.override'), $stepUpUntil >= time(), Gate::allows('facility.manage'));
                } catch (StepUpRequired) {
                    return redirect()->route('shared.user.step-up.create', [
                        'purpose' => 'override a training budget if needed', 'intended' => '/hr2/training/sessions',
                    ])->withInput();
                } catch (RuleViolation $exception) {
                    return redirect('/hr2/training/sessions')->withInput()->with('danger', $exception->getMessage());
                }

                return redirect('/hr2/training/sessions?id='.rawurlencode($id))->with('success', $message);
            }

            abort_unless($session !== null, 404);
            $destination = '/hr2/training/sessions?id='.rawurlencode($session['session_id']);
            if ($action === 'add_participants') {
                Gate::authorize('training.session.manage');
                $request->validate(['employees' => ['nullable', 'array'], 'employees.*' => ['string', 'max:36']]);
                foreach ($training->addParticipants($session, $request->input('employees', [])) as [$type, $message]) {
                    $request->session()->flash($type, trim((string) $request->session()->get($type).' '.$message));
                }
            } elseif ($action === 'remove') {
                Gate::authorize('training.session.manage');
                $request->validate(['employee_id' => ['required', 'string', 'max:36']]);
                $training->removeParticipant($session['session_id'], $request->string('employee_id')->toString());
            } elseif ($action === 'attendance') {
                Gate::authorize('training.attendance.mark');
                $request->validate(['attendance' => ['nullable', 'array']]);
                $training->markAttendance($session['session_id'], $request->input('attendance', []));
                $request->session()->flash('success', 'Attendance saved.');
            } elseif (in_array($action, ['complete', 'cancel'], true)) {
                Gate::authorize('training.session.manage');
                $training->close($session, $action);
                $request->session()->flash('success', $action === 'complete'
                    ? 'Session completed. The cost stays committed until Finance records the trainer\'s bill.'
                    : 'Session cancelled. Its room booking and budget commitment were released.');
            }

            return redirect($destination);
        }

        $participants = $session ? $training->participants($session['session_id']) : [];
        $conflicts = $session ? SessionService::shiftConflicts($session, array_column($participants, 'employee_id')) : [];
        $bill = $session && (float) ($session['estimated_cost'] ?? 0) > 0
            ? $training->bill((string) $session['session_id'])
            : null;
        $reservation = $session && $session['facility_reservation_id']
            ? $training->facilityReservation((string) $session['facility_reservation_id'])
            : null;

        return Inertia::render('hr2/training/sessions', [
            'canManage' => $canManage, 'canMark' => $canMark, 'canOverrideBudget' => Gate::allows('budget.override'),
            'me' => $me, 'session' => $session, 'sessions' => $session ? [] : $training->all(),
            'participants' => $participants, 'conflicts' => $conflicts, 'bill' => $bill, 'reservation' => $reservation,
            'employees' => $canManage ? $training->activeEmployees() : [],
            'facilities' => $canManage ? $training->trainingRooms() : [],
            'departments' => $canManage ? Lookups::departments() : [],
        ]);
    }
}
