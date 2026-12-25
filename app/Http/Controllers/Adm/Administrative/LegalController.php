<?php

namespace App\Http\Controllers\Adm\Administrative;

use App\Adm\Administrative\LegalService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class LegalController
{
    public function __construct(private LegalService $legal) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('adm.legal.index', $request->query());
    }

    public function index(Request $request, Access $access): Response
    {
        $user = User::signedIn($request);
        $canManage = Gate::allows('legal.manage');
        $requestedType = $request->string('type')->toString();
        $types = $this->legal->types($requestedType);
        $type = in_array($requestedType, $types, true) ? $requestedType : '';
        $showClosed = $request->boolean('closed');
        $view = $request->filled('id') ? $this->find($request, $request->string('id')->toString()) : null;
        $editing = $canManage && $request->filled('edit') ? $this->find($request, $request->string('edit')->toString()) : null;

        return Inertia::render('adm/administrative/legal', [
            'canManage' => $canManage,
            'canManageTypes' => $access->scope($user, 'legal.manage') === 'all',
            'items' => $view ? [] : $this->legal->items($user, $type, $showClosed),
            'types' => $types,
            'formTypes' => $canManage ? $this->legal->types($editing['type'] ?? null) : [],
            'view' => $view,
            'editing' => $editing,
            'type' => $type,
            'showClosed' => $showClosed,
            'notes' => $view ? $this->legal->notes($view['matter_id']) : [],
            'options' => $canManage && ! $view ? $this->legal->options($editing) : null,
        ]);
    }

    public function save(Request $request, ?string $matter = null): RedirectResponse
    {
        Gate::authorize('legal.manage');
        $existing = $matter !== null ? $this->find($request, $matter) : null;
        $input = $request->validate([
            'type' => ['required', 'string', 'max:100'],
            'title' => ['required', 'string', 'max:200'],
            'counterparty' => ['nullable', 'string', 'max:200'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'department_id' => ['nullable', 'string', 'max:36', 'exists:departments,department_id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'next_action' => ['nullable', 'string', 'max:255'],
            'next_action_date' => ['nullable', 'date_format:Y-m-d'],
            'document_id' => ['nullable', 'string', 'max:36', 'exists:records_documents,document_id'],
            'supplier_id' => ['nullable', 'string', 'max:36'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $note = $input['note'] ?? null;
        unset($input['note']);

        [$id, $message] = $this->legal->save($existing, $input, $note, Me::of(User::signedIn($request)));

        return to_route('adm.legal.index', ['id' => $id])->with('success', $message);
    }

    public function note(Request $request, string $matter): RedirectResponse
    {
        Gate::authorize('legal.manage');
        $this->find($request, $matter);
        $note = $request->validate(['note' => ['required', 'string', 'max:5000']])['note'];
        $this->legal->addNote($matter, $note, User::signedIn($request)->displayName());

        return back()->with('success', __('Note added.'));
    }

    public function status(Request $request, string $matter): RedirectResponse
    {
        Gate::authorize('legal.manage');
        $this->find($request, $matter);
        $status = $request->validate(['status' => ['required', 'in:Open,Closed']])['status'];
        $message = $this->legal->setClosed($matter, $status === 'Closed', User::signedIn($request)->displayName());

        return back()->with('info', $message);
    }

    /** @return array<mixed> */
    private function find(Request $request, string $id): array
    {
        $matter = $this->legal->find(User::signedIn($request), $id);
        abort_if($matter === null, 403, 'Not found or not in your department.');

        return $matter;
    }
}
