<?php

namespace App\Http\Controllers\Hr2\Ess;

use App\Exceptions\RuleViolation;
use App\Hr2\Ess\DocumentRequestService;
use App\Models\User;
use App\Support\Access;
use App\Support\Files\UploadStore;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class DocumentsController
{
    public function index(Request $request, DocumentRequestService $documents, Access $access): Response|RedirectResponse|BinaryFileResponse
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $id = $request->string('download')->trim()->toString();
        if ($id !== '') {
            $record = $documents->find($id);
            abort_unless($record && $record['employee_id'] === $me['employee_id'] || ($record && $access->can($user, 'document.manage', $record)), 403, 'Document not available.');
            abort_unless($record['status'] === 'Ready' && $record['doc_type'] === 'BIR2316' && $record['file_path'], 403, 'Document not available.');

            return response()->download(app(UploadStore::class)->resolve($record['file_path']), 'BIR-2316-'.$record['tax_year'].'.pdf');
        }

        if ($request->isMethod('post')) {
            $action = $request->string('action')->toString();
            if ($action === 'request') {
                Gate::authorize('document.request');
                $input = $request->validate([
                    'doc_type' => ['required', 'string', 'max:20'],
                    'purpose' => ['required', 'string', 'max:255'],
                    'tax_year' => ['nullable', 'string', 'max:4'],
                    'period_id' => ['nullable', 'string', 'max:36'],
                    'include_salary' => ['nullable', 'boolean'],
                ]);
                try {
                    $documents->request($me, $input['doc_type'], $input['purpose'], $input['tax_year'] ?? '', $input['period_id'] ?? '', ($request->boolean('include_salary') ? '1' : ''));
                } catch (RuleViolation $error) {
                    return back()->withInput()->with('danger', $error->getMessage());
                }

                return back()->with('success', __(':value1 requested. You will get a notification when it is ready.', ['value1' => DocumentRequestService::TYPES[$input['doc_type']]]));
            }
            if ($action === 'cancel') {
                $cancelled = $documents->cancel($request->string('request_id')->toString(), $me['employee_id']);

                return back()->with($cancelled ? 'info' : 'warning', $cancelled ? 'Request cancelled.' : 'Only your own pending requests can be cancelled.');
            }
            if (in_array($action, ['issue', 'reject'], true)) {
                $record = $documents->find($request->string('request_id')->toString());
                if (! $record || $record['status'] !== 'Pending') {
                    return back()->with('warning', __('This request is no longer pending.'));
                }
                Gate::authorize('document.manage', $record);
                $input = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'file' => ['nullable', 'file', 'max:5120', 'mimes:pdf']]);
                try {
                    $documents->decide($record, $action === 'issue', $input['note'] ?? '', $input['file'] ?? null, $me);
                } catch (RuleViolation $error) {
                    return back()->withInput()->with('danger', $error->getMessage());
                }

                return back()->with('success', DocumentRequestService::TYPES[$record['doc_type']].($action === 'issue' ? ' issued to ' : ' rejected for ').$record['name'].'.');
            }

            return back();
        }

        $viewId = $request->string('view')->trim()->toString();
        $view = null;
        $viewData = null;
        if ($viewId !== '') {
            $view = $documents->find($viewId);
            abort_unless($view && ($view['employee_id'] === $me['employee_id'] || $access->can($user, 'document.manage', $view))
                && $view['status'] === 'Ready' && $view['doc_type'] !== 'BIR2316', 403, 'Document not available.');
            $viewData = $documents->viewData($view);
        }

        $scope = $access->scope($user, 'document.manage');
        [$where, $params] = $scope !== null ? $access->scopeWhere($user, 'document.manage', 'e') : ['1 = 0', []];
        $employeeId = (string) ($me['employee_id'] ?? '');

        return Inertia::render('hr2/ess/documents', [
            'me' => $me, 'view' => $view, 'viewData' => $viewData,
            'canRequest' => $access->scope($user, 'document.request') !== null && $employeeId !== '',
            'canManage' => $scope !== null,
            'mine' => $employeeId !== '' ? $documents->mine($employeeId) : [],
            'periods' => $employeeId !== '' && $access->scope($user, 'document.request') !== null ? $documents->periods($employeeId) : [],
            'queue' => $scope !== null ? $documents->queue($employeeId, $where, $params) : [],
        ]);
    }
}
