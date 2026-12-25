<?php

namespace App\Adm\Administrative;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class LegalService
{
    public function __construct(private Access $access, private AuditTrail $audit) {}

    /** @return array<int, array<mixed>> */
    public function items(User $user, string $type, bool $showClosed): array
    {
        return $this->visible($user)
            ->when($type !== '', fn (Builder $query) => $query->where('m.type', $type))
            ->when(! $showClosed, fn (Builder $query) => $query->where('m.status', 'Open'))
            ->orderByRaw("CASE m.status WHEN 'Open' THEN 0 ELSE 1 END, m.end_date IS NULL")
            ->orderBy('m.end_date')->orderBy('m.title')
            ->get(['m.*', 'd.name as department_name', 't.behavior_key'])
            ->map(fn (object $row): array => $this->withExpiry((array) $row))->all();
    }

    /** @return array<mixed>|null */
    public function find(User $user, string $id): ?array
    {
        $row = $this->visible($user)->leftJoin('records_documents as r', 'r.document_id', '=', 'm.document_id')
            ->where('m.matter_id', $id)->first(['m.*', 'd.name as department_name', 't.behavior_key', 'r.title as document_title']);

        return $row === null ? null : $this->withExpiry((array) $row);
    }

    /** @return array<mixed> */
    public function types(?string $preserve = null): array
    {
        return LaravelDB::table('hr_configurable_types')->where('group_key', 'legal_type')
            ->where(fn (Builder $query) => $query->where('is_active', 1)->orWhere('name', $preserve ?? ''))
            ->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
    }

    /**
     * @param array<mixed>|null $editing
     * @return array<string, list<array<string, mixed>>>
     */
    public function options(?array $editing): array
    {
        return [
            'departments' => Db::all('SELECT department_id AS id, name AS label FROM departments ORDER BY name'),
            'documents' => array_map(static fn (array $row): array => [
                'id' => $row['document_id'], 'label' => $row['category'].': '.$row['title'],
            ], Db::all("SELECT document_id, category, title FROM records_documents
                WHERE (status = 'Active' AND category IN ('Contract', 'Permit', 'Other')) OR document_id = ? ORDER BY title", [$editing['document_id'] ?? ''])),
            'suppliers' => Db::all("SELECT supplier_id AS id, name AS label FROM suppliers
                WHERE status <> 'Blacklisted' OR supplier_id = ? ORDER BY name", [$editing['supplier_id'] ?? '']),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function notes(string $id): array
    {
        return Db::all('SELECT note_id, note, created_by_name, created_at FROM legal_notes WHERE matter_id = ? ORDER BY created_at DESC, note_id', [$id]);
    }

    /**
     * @param array<string, string|null> $actor
     * @param array<mixed>|null $existing
     * @param array<mixed> $input
     * @return array<mixed>
     */
    public function save(?array $existing, array $input, ?string $note, array $actor): array
    {
        $type = LaravelDB::table('hr_configurable_types')->where('group_key', 'legal_type')->where('name', $input['type'])->first();
        if ((! $type || ! $type->is_active) && ($existing['type'] ?? null) !== $input['type']) {
            throw new RuleViolation(__('Choose an active legal item type.'));
        }
        $isCase = ($type->behavior_key ?? null) === 'case';
        $supplier = ! $isCase && ! empty($input['supplier_id'])
            ? LaravelDB::table('suppliers')->where('supplier_id', $input['supplier_id'])->first(['supplier_id', 'name'])
            : null;
        $input['supplier_id'] = $supplier?->supplier_id;
        $input['counterparty'] = $input['counterparty'] ?? $supplier?->name;
        $input['amount'] = isset($input['amount']) ? round((float) $input['amount'], 2) : null;

        return Db::tx(function () use ($existing, $input, $note, $actor, $isCase): array {
            if ($existing !== null) {
                $id = $existing['matter_id'];
                LaravelDB::table('legal_matters')->where('matter_id', $id)->update($input);
                $this->audit->log('adm.legal.update', ['matter_id' => $id, 'title' => $input['title']]);

                return [$id, 'Saved.'];
            }

            $id = (string) Str::uuid();
            LaravelDB::table('legal_matters')->insert($input + [
                'matter_id' => $id, 'owner_name' => mb_substr($actor['name'], 0, 128), 'created_by' => $actor['user_id'],
            ]);
            if ($note !== null && $note !== '') {
                $this->addNote($id, $note, $actor['name']);
            }
            $this->audit->log('adm.legal.create', ['matter_id' => $id, 'type' => $input['type'], 'title' => $input['title']]);

            return [$id, $isCase ? 'Case added.' : 'Added.'];
        });
    }

    public function addNote(string $id, string $note, string $author): void
    {
        LaravelDB::table('legal_notes')->insert([
            'note_id' => (string) Str::uuid(),
            'matter_id' => $id,
            'note' => $note,
            'created_by_name' => mb_substr($author, 0, 128),
        ]);
    }

    public function setClosed(string $id, bool $closed, string $author): string
    {
        return Db::tx(function () use ($id, $closed, $author): string {
            $message = $closed ? 'Closed.' : 'Reopened.';
            $status = $closed ? 'Closed' : 'Open';
            $changed = LaravelDB::table('legal_matters')->where('matter_id', $id)->where('status', '<>', $status)
                ->update(['status' => $status]);
            if ($changed) {
                $this->addNote($id, $message, $author);
                $this->audit->log('adm.legal.'.($closed ? 'close' : 'reopen'), ['matter_id' => $id]);
            }

            return $message;
        });
    }

    private function visible(User $user): Builder
    {
        $query = LaravelDB::table('legal_matters as m')->leftJoin('departments as d', 'd.department_id', '=', 'm.department_id')
            ->leftJoin('hr_configurable_types as t', function ($join): void {
                $join->on('t.name', '=', 'm.type')->where('t.group_key', 'legal_type');
            });
        $view = $this->access->scope($user, 'legal.view');
        if ($view === 'all' || $this->access->scope($user, 'legal.manage') === 'all') {
            return $query;
        }

        $department = $this->access->for($user)['department_id'];

        return $view === 'department' && $department ? $query->where('m.department_id', $department) : $query->whereRaw('1 = 0');
    }

    /**
     * @param array<mixed> $matter
     * @return array<mixed>
     */
    private function withExpiry(array $matter): array
    {
        $isCase = $matter['behavior_key'] === 'case';
        $matter['status_label'] = $matter['status'] === 'Closed' ? 'Closed' : ($isCase ? 'Open' : 'Active');
        $matter['status_tone'] = '';
        if ($matter['status'] !== 'Closed' && $matter['end_date']) {
            $date = CarbonImmutable::parse($matter['end_date'])->startOfDay();
            $days = (int) CarbonImmutable::today()->diffInDays($date, false);
            if ($days < 0) {
                $matter['status_label'] = $isCase ? 'Deadline passed' : 'Expired';
                $matter['status_tone'] = 'danger';
            } elseif ($days <= 30) {
                $word = $isCase ? 'Deadline' : 'Expires';
                $matter['status_label'] = $days === 0 ? "$word today" : "$word in $days day".($days === 1 ? '' : 's');
                $matter['status_tone'] = 'warning';
            }
        }

        return $matter;
    }
}
