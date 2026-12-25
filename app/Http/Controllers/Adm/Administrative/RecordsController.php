<?php

namespace App\Http\Controllers\Adm\Administrative;

use App\Adm\Administrative\RecordService;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class RecordsController
{
    public function __construct(private RecordService $records) {}

    public function legacy(Request $request): RedirectResponse
    {
        $version = $request->query('download');
        if (is_string($version) && $version !== '') {
            return to_route('adm.records.download', ['version' => $version]);
        }

        return to_route('adm.records.index', $request->query());
    }

    public function index(Request $request, Access $access): Response
    {
        $user = User::signedIn($request);
        $canManage = Gate::allows('records.manage');
        $requestedCategory = $this->queryString($request, 'category');
        $categories = $this->records->categories($requestedCategory);
        $states = ['Active', 'Archived'];
        if ($canManage) {
            $states[] = 'Disposed';
        }
        $requestedStatus = $this->queryString($request, 'status');
        $status = in_array($requestedStatus, $states, true) ? $requestedStatus : 'Active';
        $category = in_array($requestedCategory, $categories, true) ? $requestedCategory : '';
        $search = mb_substr($this->queryString($request, 'q'), 0, 200);
        $id = $this->queryString($request, 'id');
        $view = $id !== '' ? $this->find($request, $id) : null;

        return Inertia::render('adm/administrative/records', [
            'canManage' => $canManage,
            'canManageCategories' => $access->scope($user, 'records.manage') === 'all',
            'categories' => $categories,
            'uploadCategories' => $canManage && ! $view ? $this->records->categories() : [],
            'accessLevels' => RecordService::ACCESS,
            'departments' => $canManage && ! $view ? array_map(static fn (array $d): array => ['id' => $d['department_id'], 'name' => $d['name']], Lookups::departments()) : [],
            'status' => $status,
            'states' => $states,
            'category' => $category,
            'search' => $search,
            'items' => $view ? [] : $this->records->list($user, $status, $category, $search),
            'due' => $canManage && ! $view ? $this->records->due($user) : [],
            'view' => $view,
            'disposalDue' => $view && $view->status !== 'Disposed' && $view->dispose_after && $view->dispose_after <= now()->toDateString(),
            'versions' => $view ? $this->records->versions($view) : [],
            'linked' => $view ? $this->records->legalItems($view->document_id) : [],
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        Gate::authorize('records.manage');
        $input = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:100'],
            'access' => ['required', Rule::in(RecordService::ACCESS)],
            'department_id' => ['nullable', 'required_if:access,Department', 'string', 'max:36', 'exists:departments,department_id'],
            'retention_years' => ['nullable', 'integer', 'between:1,100'],
            'description' => ['nullable', 'string', 'max:500'],
            'file' => ['required', 'file', 'max:10240'],
        ]);
        $file = $input['file'];
        unset($input['file']);
        $id = $this->records->upload($file, $input, Me::of(User::signedIn($request)));

        return to_route('adm.records.index', ['id' => $id])->with('success', __('Document saved to the records.'));
    }

    public function version(Request $request, string $document): RedirectResponse
    {
        Gate::authorize('records.manage');
        $this->find($request, $document);
        $input = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $next = $this->records->addVersion($document, $input['file'], $input['note'] ?? null, Me::of(User::signedIn($request)));

        return back()->with('success', __('Version :value1 saved.', ['value1' => $next]));
    }

    public function archive(Request $request, string $document): RedirectResponse
    {
        Gate::authorize('records.manage');
        $this->find($request, $document);
        $archive = $request->validate(['archive' => ['required', 'boolean']])['archive'];
        $this->records->setArchived($document, (bool) $archive);

        return back()->with('info', ($archive ? __('Archived. It stays in the records but is marked inactive.') : __('Restored.')));
    }

    public function dispose(Request $request, string $document): RedirectResponse
    {
        Gate::authorize('records.manage');
        $this->find($request, $document);
        $this->records->dispose($document);

        return back()->with('success', __('Disposed. The register keeps the record of disposal.'));
    }

    public function download(Request $request, string $version, AuditTrail $audit): BinaryFileResponse
    {
        $download = $this->records->downloadable(User::signedIn($request), $version);
        abort_if($download === null, 403, 'Document not available.');
        [$document, $file, $path] = $download;
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $name = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', (string) preg_replace('/\s+/', '-', (string) $document->title)) ?: 'document';
        $name .= '-v'.(int) $file->version_no.'.'.$extension;
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$extension] ?? null;
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($mime !== null) {
            $headers['Content-Type'] = $mime;
        }
        $audit->log('adm.records.download', ['document_id' => $document->document_id, 'version' => (int) $file->version_no]);

        return response()->download($path, $name, $headers, $mime !== null ? 'inline' : 'attachment');
    }

    private function find(Request $request, string $id): \stdClass
    {
        $document = $this->records->find(User::signedIn($request), $id);
        abort_if($document === null, 403, 'Document not found or not shared with you.');

        return $document;
    }

    private function queryString(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
