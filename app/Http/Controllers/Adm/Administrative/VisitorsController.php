<?php

namespace App\Http\Controllers\Adm\Administrative;

use App\Adm\Administrative\VisitorService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

final class VisitorsController
{
    public function __construct(private VisitorService $visitors) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('adm.visitors.index', $request->query());
    }

    public function index(Request $request, Access $access): Response
    {
        $day = $request->query('date');
        $day = Validator::make(['date' => $day], ['date' => 'required|date_format:Y-m-d'])->passes()
            ? $day : now()->toDateString();
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 128) : '';
        $canManage = Gate::allows('visitor.manage');
        $actor = Me::of(User::signedIn($request));

        return Inertia::render('adm/administrative/visitors', [
            'canManage' => $canManage,
            'canRegister' => Gate::allows('visitor.register'),
            'canManageTypes' => $access->scope(User::signedIn($request), 'visitor.manage') === 'all',
            'day' => $day,
            'defaultExpected' => now()->addHour()->format('Y-m-d\TH:i'),
            'search' => $canManage ? $search : '',
            'board' => $canManage ? $this->visitors->board($day) : [],
            'mine' => $this->visitors->mine($actor['employee_id']),
            'log' => $canManage && $search !== '' ? $this->visitors->search($search) : [],
            'hosts' => $canManage ? $this->visitors->hosts() : [],
            'idTypes' => $canManage ? $this->visitors->idTypes() : [],
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        Gate::authorize('visitor.register');
        $input = $request->validate([
            'visitor_name' => ['required', 'string', 'max:128'],
            'company' => ['nullable', 'string', 'max:128'],
            'phone' => ['nullable', 'string', 'max:32'],
            'purpose' => ['required', 'string', 'max:255'],
            'expected_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'host_employee_id' => ['nullable', 'string', 'max:36'],
            'walk_in' => ['nullable', 'boolean'],
            'badge_no' => ['nullable', 'string', 'max:20'],
            'id_type' => ['nullable', 'string', 'max:40'],
        ]);
        $message = $this->visitors->register(Me::of(User::signedIn($request)), Gate::allows('visitor.manage'), $input);

        return back()->with('success', $message);
    }

    public function cancel(Request $request, string $visit): RedirectResponse
    {
        $this->visitors->cancel($visit, Me::of(User::signedIn($request))['employee_id'], Gate::allows('visitor.manage'));

        return back()->with('info', __('Visit cancelled.'));
    }

    public function checkIn(Request $request, string $visit): RedirectResponse
    {
        Gate::authorize('visitor.manage');
        $input = $request->validate([
            'badge_no' => ['nullable', 'string', 'max:20'],
            'id_type' => ['nullable', 'string', 'max:40'],
        ]);
        $message = $this->visitors->checkIn($visit, $input['badge_no'] ?? null, $input['id_type'] ?? null);

        return back()->with('success', $message);
    }

    public function checkOut(string $visit): RedirectResponse
    {
        Gate::authorize('visitor.manage');

        return back()->with('success', $this->visitors->checkOut($visit));
    }
}
