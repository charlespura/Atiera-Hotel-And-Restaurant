<?php

namespace Atiera\Hr2\Competency;

use Atiera\Exceptions\ValidationException;

/**
 * HR2 Competency library: the competencies, and the level each position requires.
 */
final class LibraryService
{
    public const LEVELS = [0 => 'Not required', 1 => '1 · Basic', 2 => '2 · Developing', 3 => '3 · Proficient', 4 => '4 · Advanced', 5 => '5 · Expert'];

    /**
     * Saves a competency: updates $competencyId, or adds one when it is empty. The category must be active,
     * unless an edit keeps its current one. A duplicate name throws mysqli_sql_exception.
     */
    public function save(string $competencyId, string $name, string $category, string $description): void
    {
        if ($name === '') {
            throw new ValidationException('Enter a competency name.');
        }
        $oldCategory = $competencyId !== '' ? hr_val('SELECT category FROM competencies WHERE competency_id = ?', [$competencyId]) : null;
        if (!hr_configurable_type_is_active('competency_category', $category) && ($oldCategory === null || $category !== $oldCategory)) {
            throw new ValidationException('Choose an active competency category.');
        }
        if ($competencyId !== '') {
            hr_exec('UPDATE competencies SET name = ?, category = ?, description = ? WHERE competency_id = ?', [$name, $category, $description ?: null, $competencyId]);
        } else {
            hr_exec('INSERT INTO competencies (competency_id, name, category, description) VALUES (?, ?, ?, ?)', [hr_uuid(), $name, $category, $description ?: null]);
        }
    }

    /** Deletes a competency, with its requirements and ratings. */
    public function delete(string $competencyId): void
    {
        hr_exec('DELETE FROM competencies WHERE competency_id = ?', [$competencyId]);
    }

    /** Sets the levels a position requires: $levels maps competency ids to 1..5, or 0 for not required. */
    public function saveRequirements(string $positionId, array $levels): void
    {
        hr_tx(function () use ($positionId, $levels) {
            foreach ($levels as $competencyId => $level) {
                $level = (int) $level;
                if ($level === 0) {
                    hr_exec('DELETE FROM position_competencies WHERE position_id = ? AND competency_id = ?', [$positionId, (string) $competencyId]);
                } elseif ($level >= 1 && $level <= 5) {
                    hr_exec('INSERT INTO position_competencies (position_id, competency_id, required_level) VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE required_level = VALUES(required_level)', [$positionId, (string) $competencyId, $level]);
                }
            }
        });
    }

    /** Every competency with the number of positions that require it, in category order. */
    public function all(): array
    {
        return hr_all("SELECT c.*, (SELECT COUNT(*) FROM position_competencies pc WHERE pc.competency_id = c.competency_id) AS positions
                         FROM competencies c LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
                         ORDER BY COALESCE(t.sort_order, 9999), c.category, c.name");
    }

    public function find(string $competencyId): ?array
    {
        return hr_one('SELECT * FROM competencies WHERE competency_id = ?', [$competencyId]);
    }

    /** The levels a position requires: [competency_id => level]. */
    public function requirements(string $positionId): array
    {
        return array_column(hr_all('SELECT competency_id, required_level FROM position_competencies WHERE position_id = ?', [$positionId]), 'required_level', 'competency_id');
    }
}
