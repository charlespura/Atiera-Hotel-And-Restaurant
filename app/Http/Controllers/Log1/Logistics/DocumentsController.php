<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Fin\Financials\LedgerService;
use App\Log1\Logistics\DocumentService;
use App\Models\User;
use App\Support\Access;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * LOG1 Logistics documents: the register of every logistics document, the chain from purchase request to
 * payment, and file attachments. logistics.documents.view: department scope sees its department's documents;
 * all scope sees everything.
 */
final class DocumentsController
{
    public function __construct(private DocumentService $documents, private Access $access) {}

    public function legacy(Request $request): RedirectResponse
    {
        $download = $request->query('download');
        if (is_string($download) && $download !== '') {
            return redirect()->route('log1.logistics.documents.download', ['attachment' => $download], 308);
        }
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log1.logistics.documents.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $documents = $this->scoped($request);
        $type = isset(DocumentService::TYPES[$request->string('type')->toString()]) ? $request->string('type')->toString() : '';
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);
        $view = $type !== '' && $request->filled('id') ? $documents->find($type, $request->string('id')->toString()) : null;
        if (! $view && $q !== '') {
            // An exact document number opens it straight away (links from PR and PO pages).
            $view = $documents->findByNo($q);
        }

        return Inertia::render('log1/logistics/documents', [
            'types' => DocumentService::TYPES,
            'type' => $type,
            'q' => $q,
            'allDepartments' => $this->access->scope(User::signedIn($request), 'logistics.documents.view') === 'all',
            'view' => $view ? [
                'doc' => $view,
                'url' => LedgerService::docUrl($view['doc_type'], $view['doc_id']),
                'chain' => $documents->chain($view),
                'files' => array_map(static fn (array $f): array => array_intersect_key($f, array_flip(['attachment_id', 'title', 'original_name', 'file_size', 'uploaded_by_name', 'created_at', 'record_document_id'])),
                    DocumentService::attachments($view['doc_type'], $view['doc_id'])),
                'canViewRecords' => Gate::allows('records.view'),
            ] : null,
            'docs' => $view ? [] : $documents->list($type, $q),
        ]);
    }

    public function attach(Request $request): RedirectResponse
    {
        $documents = $this->scoped($request);
        $doc = $documents->find((string) $request->input('doc_type'), (string) $request->input('doc_id'));
        abort_if($doc === null, 404, 'Document not found.');
        $file = $request->file('file');
        $filed = $documents->attach($doc, trim((string) $request->input('title')), $file instanceof UploadedFile ? $file : null, $request->boolean('file_in_records'), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.documents.index', ['type' => $doc['doc_type'], 'id' => $doc['doc_id']])
            ->with('success', __('File attached to :value1:value2', ['value1' => $doc['doc_no'], 'value2' => $filed ? ' and filed in ADM Documents and records (kept 10 years).' : '.']));
    }

    public function download(Request $request, string $attachment): BinaryFileResponse
    {
        $file = $this->scoped($request)->download($attachment);
        abort_if($file === null, 403, 'You cannot open this file.');
        $extension = pathinfo($file['path'], PATHINFO_EXTENSION);
        $name = ((string) preg_replace('/[^A-Za-z0-9._-]/', '_', (string) preg_replace('/\s+/', '-', (string) $file['title'])) ?: 'document').'.'.$extension;
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'][$extension] ?? null;
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($mime !== null) {
            $headers['Content-Type'] = $mime;
        }

        return response()->download($file['path'], $name, $headers, $mime !== null ? 'inline' : 'attachment');
    }

    private function scoped(Request $request): DocumentService
    {
        $user = User::signedIn($request);

        return $this->documents->forDepartment($this->access->scope($user, 'logistics.documents.view') === 'all'
            ? null : (string) ($this->access->for($user)['department_id'] ?? ''));
    }
}
