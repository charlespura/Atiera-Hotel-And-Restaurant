<?php

namespace App\Http\Controllers\Hr2\Competency;

use App\Exceptions\RuleViolation;
use App\Hr2\Competency\LibraryService;
use App\Support\Db;
use App\Support\Lookups;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class LibraryController
{
    public function index(Request $request, LibraryService $library): Response
    {
        $editing = $library->find($request->string('edit')->trim()->toString());
        $position = $request->string('position')->trim()->toString();

        return Inertia::render('hr2/competency/library', [
            'competencies' => $library->all(), 'editing' => $editing,
            'canManage' => Gate::allows('competency.manage'),
            'categories' => Lookups::types('competency_category', $editing['category'] ?? null),
            'positions' => Db::all('SELECT position_id, title FROM positions ORDER BY title'),
            'position' => $position, 'required' => $position !== '' ? $library->requirements($position) : [],
            'levels' => LibraryService::LEVELS,
        ]);
    }

    public function act(Request $request, LibraryService $library): RedirectResponse
    {
        Gate::authorize('competency.manage');
        $action = $request->string('action')->toString();
        $position = $request->string('position')->trim()->toString();
        $destination = '/hr2/competency/library'.($position !== '' ? '?position='.rawurlencode($position) : '');
        try {
            if ($action === 'save_competency') {
                $request->validate([
                    'competency_id' => ['nullable', 'string', 'max:36'], 'name' => ['nullable', 'string', 'max:128'],
                    'category' => ['nullable', 'string', 'max:128'], 'description' => ['nullable', 'string'],
                ]);
                $library->save($request->string('competency_id')->trim()->toString(), $request->string('name')->trim()->toString(),
                    $request->string('category')->trim()->toString(), $request->string('description')->trim()->toString());

                return redirect($destination)->with('success', 'Competency saved.');
            }
            if ($action === 'delete_competency') {
                $library->delete($request->string('competency_id')->trim()->toString());

                return redirect($destination)->with('info', 'Competency deleted (with its requirements and ratings).');
            }
            if ($action === 'save_requirements' && $position !== '') {
                $request->validate(['level' => ['nullable', 'array']]);
                $library->saveRequirements($position, $request->input('level', []));

                return redirect($destination)->with('success', 'Required levels saved for this position.');
            }
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('danger', 'A competency with that name already exists.');
        } catch (RuleViolation $exception) {
            return back()->withInput()->with('danger', $exception->getMessage());
        }

        return redirect($destination);
    }
}
