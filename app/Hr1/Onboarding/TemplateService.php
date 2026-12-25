<?php

namespace App\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TemplateService
{
    public const AREAS = TaskService::AREAS;

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return DB::table('onboarding_templates as t')
            ->leftJoin('departments as d', 'd.department_id', '=', 't.department_id')
            ->orderBy('t.sort_order')
            ->orderBy('t.title')
            ->get(['t.*', 'd.name as department_name'])
            ->map(static fn (object $row): array => (array) $row)
            ->all();
    }

    /** @return array<string, mixed>|null */
    public function find(string $templateId): ?array
    {
        $row = DB::table('onboarding_templates')->where('template_id', $templateId)->first();

        return $row ? (array) $row : null;
    }

    /** @return array<int, array{department_id: string, name: string}> */
    public function departments(): array
    {
        return DB::table('departments')->orderBy('name')->get(['department_id', 'name'])
            ->map(static fn (object $row): array => [
                'department_id' => (string) $row->department_id,
                'name' => (string) $row->name,
            ])->all();
    }

    /** @param array<string, mixed> $input */
    public function save(string $templateId, array $input): void
    {
        $title = trim((string) ($input['title'] ?? ''));
        $url = trim((string) ($input['action_url'] ?? ''));
        if ($title === '') {
            throw new RuleViolation(__('Enter a task title.'));
        }
        if ($url !== '' && ! preg_match('~^/[A-Za-z0-9_/-]+\.php$~', $url)) {
            throw new RuleViolation(__('The related page must look like /folder/page.php'));
        }

        $values = [
            'title' => mb_substr($title, 0, 200),
            'owner_area' => in_array($input['owner_area'] ?? '', self::AREAS, true) ? $input['owner_area'] : 'HR1',
            'days_after_hire' => max(0, (int) ($input['days_after_hire'] ?? 0)),
            'department_id' => (string) ($input['department_id'] ?? ''),
            'action_url' => $url !== '' ? $url : null,
            'sort_order' => (int) ($input['sort_order'] ?? 0),
            'is_active' => (bool) ($input['is_active'] ?? false),
        ];

        try {
            if ($templateId !== '') {
                if (! $this->find($templateId)) {
                    throw new RuleViolation(__('Template not found.'));
                }
                DB::table('onboarding_templates')->where('template_id', $templateId)->update($values);
            } else {
                DB::table('onboarding_templates')->insert(['template_id' => (string) Str::uuid()] + $values);
            }
        } catch (QueryException $exception) {
            throw new RuleViolation(__('A task with this title already exists for that department.'));
        }
    }

    public function delete(string $templateId): void
    {
        DB::table('onboarding_templates')->where('template_id', $templateId)->delete();
    }
}
