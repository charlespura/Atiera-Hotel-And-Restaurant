<?php

namespace App\Hr2\Competency;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Lookups;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class LibraryService
{
    public const LEVELS = [0 => 'Not required', 1 => '1 · Basic', 2 => '2 · Developing', 3 => '3 · Proficient', 4 => '4 · Advanced', 5 => '5 · Expert'];

    public function save(string $competencyId, string $name, string $category, string $description): void
    {
        if ($name === '') {
            throw new RuleViolation(__('Enter a competency name.'));
        }
        $oldCategory = $competencyId !== '' ? Db::val('SELECT category FROM competencies WHERE competency_id = ?', [$competencyId]) : null;
        if (! Lookups::typeIsActive('competency_category', $category) && ($oldCategory === null || $category !== $oldCategory)) {
            throw new RuleViolation(__('Choose an active competency category.'));
        }
        if ($competencyId !== '') {
            Db::exec('UPDATE competencies SET name = ?, category = ?, description = ? WHERE competency_id = ?', [$name, $category, $description ?: null, $competencyId]);
        } else {
            Db::exec('INSERT INTO competencies (competency_id, name, category, description) VALUES (?, ?, ?, ?)', [(string) Str::uuid(), $name, $category, $description ?: null]);
        }
    }

    public function delete(string $competencyId): void
    {
        Db::exec('DELETE FROM competencies WHERE competency_id = ?', [$competencyId]);
    }

    /** @param array<mixed> $levels */
    public function saveRequirements(string $positionId, array $levels): void
    {
        LaravelDB::transaction(function () use ($positionId, $levels): void {
            foreach ($levels as $competencyId => $level) {
                $level = (int) $level;
                if ($level === 0) {
                    LaravelDB::table('position_competencies')->where('position_id', $positionId)->where('competency_id', (string) $competencyId)->delete();
                } elseif ($level >= 1 && $level <= 5) {
                    LaravelDB::table('position_competencies')->upsert([
                        ['position_id' => $positionId, 'competency_id' => (string) $competencyId, 'required_level' => $level],
                    ], ['position_id', 'competency_id'], ['required_level']);
                }
            }
        });
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return Db::all("SELECT c.*, (SELECT COUNT(*) FROM position_competencies pc WHERE pc.competency_id = c.competency_id) AS positions
            FROM competencies c LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
            ORDER BY COALESCE(t.sort_order, 9999), c.category, c.name");
    }

    /** @return array<string, mixed>|null */
    public function find(string $competencyId): ?array
    {
        return Db::one('SELECT * FROM competencies WHERE competency_id = ?', [$competencyId]);
    }

    /** @return array<mixed> */
    public function requirements(string $positionId): array
    {
        return array_column(Db::all('SELECT competency_id, required_level FROM position_competencies WHERE position_id = ?', [$positionId]), 'required_level', 'competency_id');
    }
}
