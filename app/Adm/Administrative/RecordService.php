<?php

namespace App\Adm\Administrative;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Files\UploadStore;
use App\Support\ListPage;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class RecordService
{
    public const ACCESS = ['All staff', 'Department', 'Restricted'];

    public function __construct(private Access $access, private AuditTrail $audit, private UploadStore $uploads) {}

    /** @return array{rows: array<int, \stdClass>, q: string, page: int, pages: int, total: int} one page of the register, the latest change first */
    public function list(User $user, string $status, string $category, ListPage $list): array
    {
        $like = '%'.addcslashes($list->q, '%_\\').'%';
        $query = $this->visible($user)->where('d.status', $status)
            ->when($category !== '', fn (Builder $query) => $query->where('d.category', $category))
            ->when($list->q !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($like): void {
                $query->where('d.title', 'like', $like)->orWhere('d.description', 'like', $like);
            }));
        $at = $list->at($query->count());

        return ['rows' => $query->orderByDesc('d.updated_at')->orderBy('d.document_id')->forPage($at['page'], $list->size)->get(['d.*', 'dp.name as department_name'])->all()] + $at;
    }

    public function find(User $user, string $id): ?\stdClass
    {
        return $this->visible($user)->where('d.document_id', $id)->first(['d.*', 'dp.name as department_name']);
    }

    /** @return array<mixed> */
    public function categories(?string $preserve = null): array
    {
        return DB::table('hr_configurable_types')->where('group_key', 'record_category')
            ->where(fn (Builder $query) => $query->where('is_active', 1)->orWhere('name', $preserve ?? ''))
            ->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
    }

    /** @return array<int, \stdClass> */
    public function due(User $user): array
    {
        return $this->visible($user)->where('d.status', '<>', 'Disposed')
            ->where('d.dispose_after', '<=', now()->toDateString())->orderBy('d.dispose_after')
            ->get(['d.document_id', 'd.title', 'd.dispose_after'])->all();
    }

    /** @return array<int, \stdClass> */
    public function versions(\stdClass $document): array
    {
        return DB::table('records_versions')->where('document_id', $document->document_id)->orderByDesc('version_no')
            ->get(['version_id', 'version_no', 'original_name', 'file_size', 'note', 'uploaded_by_name', 'created_at', 'file_path'])
            ->map(static function (\stdClass $version) use ($document): \stdClass {
                $version->available = $version->file_path !== null && $document->status !== 'Disposed';
                unset($version->file_path);

                return $version;
            })->all();
    }

    /** @return array<int, \stdClass> */
    public function legalItems(string $id): array
    {
        return DB::table('legal_matters')->where('document_id', $id)->orderBy('title')->get(['matter_id', 'type', 'title'])->all();
    }

    /**
     * @param array<string, string|null> $actor
     * @param array<mixed> $input
     */
    public function upload(UploadedFile $file, array $input, array $actor): string
    {
        if (! in_array($input['category'], $this->categories(), true)) {
            throw new RuleViolation(__('Choose an active records category.'));
        }
        if ($input['access'] === 'Department' && empty($input['department_id'])) {
            throw new RuleViolation(__('Choose the department for a "Department only" document.'));
        }
        $id = (string) Str::uuid();
        $years = isset($input['retention_years']) ? (int) $input['retention_years'] : null;
        $input['dispose_after'] = $years === null ? null : now()->addYears($years)->toDateString();

        $this->withUpload($file, function (array $version) use ($id, $input, $actor): void {
            DB::table('records_documents')->insert($input + ['document_id' => $id, 'created_by' => $actor['user_id']]);
            $this->insertVersion($id, 1, 'First version', $actor, $version);
            $this->audit->log('adm.records.upload', ['document_id' => $id, 'title' => $input['title']]);
        });

        return $id;
    }

    /** @param array<string, string|null> $actor */
    public function addVersion(string $id, UploadedFile $file, ?string $note, array $actor): int
    {
        return $this->withUpload($file, function (array $version) use ($id, $note, $actor): int {
            $document = DB::table('records_documents')->where('document_id', $id)->lockForUpdate()->first();
            if (! $document || $document->status !== 'Active') {
                throw new RuleViolation(__('Restore the document before adding a version.'));
            }
            $next = (int) $document->current_version + 1;
            $this->insertVersion($id, $next, $note, $actor, $version);
            DB::table('records_documents')->where('document_id', $id)->update(['current_version' => $next]);
            $this->audit->log('adm.records.version', ['document_id' => $id, 'version' => $next]);

            return $next;
        });
    }

    public function setArchived(string $id, bool $archived): void
    {
        DB::table('records_documents')->where('document_id', $id)->where('status', '<>', 'Disposed')
            ->update(['status' => $archived ? 'Archived' : 'Active']);
    }

    public function dispose(string $id): void
    {
        $disk = Storage::disk('private_files');
        $staged = [];
        try {
            DB::transaction(function () use ($id, $disk, &$staged): void {
                $doc = DB::table('records_documents')->where('document_id', $id)->lockForUpdate()->first();
                if (! $doc || ! $doc->dispose_after || $doc->dispose_after > now()->toDateString() || $doc->status === 'Disposed') {
                    throw new RuleViolation(__('This document is not due for disposal yet.'));
                }
                $versions = DB::table('records_versions')->where('document_id', $id);
                foreach ($versions->whereNotNull('file_path')->distinct()->pluck('file_path') as $path) {
                    if (! $this->validPath($path)) {
                        throw new RuleViolation(__('This document has an invalid stored file path.'));
                    }
                    if ($disk->fileExists($path)) {
                        $temporary = $path.'.disposing-'.Str::uuid();
                        $disk->move($path, $temporary);
                        $staged[$path] = $temporary;
                    }
                }
                DB::table('records_versions')->where('document_id', $id)->update(['file_path' => null]);
                DB::table('records_documents')->where('document_id', $id)->update(['status' => 'Disposed']);
                $this->audit->log('adm.records.dispose', ['document_id' => $id, 'title' => $doc->title]);
            });
        } catch (Throwable $failure) {
            foreach ($staged as $original => $temporary) {
                $disk->move($temporary, $original);
            }
            throw $failure;
        }

        foreach ($staged as $temporary) {
            try {
                $disk->delete($temporary);
            } catch (Throwable $exception) {
                Log::error('Could not remove a staged records file after disposal.', ['path' => $temporary, 'exception' => $exception]);
            }
        }
    }

    /** @return array{mixed, \stdClass, string}|null */
    public function downloadable(User $user, string $id): ?array
    {
        $version = DB::table('records_versions')->where('version_id', $id)->first();
        $document = $version ? $this->find($user, $version->document_id) : null;
        if (! $document || $document->status === 'Disposed' || ! $version->file_path || ! $this->validPath($version->file_path)) {
            return null;
        }

        return [$document, $version, $this->uploads->resolve($version->file_path)];
    }

    private function withUpload(UploadedFile $file, callable $write): mixed
    {
        $original = mb_substr($file->getClientOriginalName(), 0, 255);
        $size = (int) $file->getSize();
        $path = $this->uploads->store($file, 'records', ['pdf', 'docx', 'jpg', 'jpeg', 'png'], 10 * 1024 * 1024);
        try {
            return DB::transaction(fn () => $write(['file_path' => $path, 'original_name' => $original, 'file_size' => $size]));
        } catch (Throwable $failure) {
            Storage::disk('private_files')->delete($path);
            throw $failure;
        }
    }

    /**
     * @param array<string, string|null> $actor
     * @param array<mixed> $file
     */
    private function insertVersion(string $id, int $number, ?string $note, array $actor, array $file): void
    {
        DB::table('records_versions')->insert($file + [
            'version_id' => (string) Str::uuid(), 'document_id' => $id, 'version_no' => $number, 'note' => $note,
            'uploaded_by' => $actor['user_id'], 'uploaded_by_name' => mb_substr($actor['name'], 0, 128),
        ]);
    }

    private function validPath(string $path): bool
    {
        return preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?|jpe?g|png)$~D', $path) === 1;
    }

    private function visible(User $user): Builder
    {
        $query = DB::table('records_documents as d')->leftJoin('departments as dp', 'dp.department_id', '=', 'd.department_id');
        $scope = $this->access->scope($user, 'records.view');
        if ($scope === 'all' || $this->access->scope($user, 'records.manage') === 'all') {
            return $query;
        }
        if ($scope === null) {
            return $query->whereRaw('1 = 0');
        }
        $department = $this->access->for($user)['department_id'];

        return $query->where('d.status', '<>', 'Disposed')->where(function (Builder $visibility) use ($scope, $department): void {
            $visibility->where('d.access', 'All staff');
            if ($scope === 'department' && $department) {
                $visibility->orWhere(fn (Builder $query) => $query->where('d.access', 'Department')->where('d.department_id', $department));
            }
        });
    }
}
