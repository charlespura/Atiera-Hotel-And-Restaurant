<?php

namespace Atiera\Hr4\Benefits;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Benefit plans and benefit types. A type that plans use keeps its name, and is deactivated instead of
 * deleted.
 */
final class PlanService
{
    /**
     * Saves a plan ($in: name, provider, type, coverage, employee_share, employer_share): updates $planId, or adds
     * one when it is empty. The type must be active, unless an edit keeps its current one. A duplicate name throws
     * mysqli_sql_exception.
     */
    public function save(string $planId, array $in, bool $active): void
    {
        if ($in['name'] === '') {
            throw new ValidationException('Enter a plan name.');
        }
        $type = $in['type'];
        $existingType = $planId !== '' ? hr_val('SELECT type FROM benefit_plans WHERE plan_id = ?', [$planId]) : null;
        if (!hr_val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND (is_active = 1 OR name = ?)', [$type, $existingType ?? ''])) {
            throw new ValidationException('Choose an active benefit type.');
        }
        $values = [$in['name'], $in['provider'] ?: null, $type,
            $in['coverage'] ?: null, max(0, $in['employee_share']), max(0, $in['employer_share']), $active ? 1 : 0];
        if ($planId !== '') {
            hr_exec('UPDATE benefit_plans SET name = ?, provider = ?, type = ?, coverage = ?, employee_share = ?, employer_share = ?, is_active = ? WHERE plan_id = ?', [...$values, $planId]);
        } else {
            hr_exec('INSERT INTO benefit_plans (name, provider, type, coverage, employee_share, employer_share, is_active, plan_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
        }
    }

    public function find(string $planId): ?array
    {
        return hr_one('SELECT * FROM benefit_plans WHERE plan_id = ?', [$planId]);
    }

    /** Every plan with its number of active members, active plans first. */
    public function all(): array
    {
        return hr_all("SELECT p.*, (SELECT COUNT(*) FROM benefit_enrollments b WHERE b.plan_id = p.plan_id AND b.status = 'Active') AS members FROM benefit_plans p ORDER BY p.is_active DESC, p.name");
    }

    /** Names of the active benefit types. */
    public function activeTypes(): array
    {
        return array_column(hr_all('SELECT name FROM hr_benefit_types WHERE is_active = 1 ORDER BY name'), 'name');
    }

    /** Every benefit type with the number of plans that use it. */
    public function types(): array
    {
        return hr_all('SELECT t.*, (SELECT COUNT(*) FROM benefit_plans p WHERE p.type = t.name) AS used FROM hr_benefit_types t ORDER BY t.name');
    }

    public function findType(string $id): ?array
    {
        return hr_one('SELECT * FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
    }

    /** Adds a type ($id empty) or renames/(de)activates one; a type that plans use keeps its name. Returns the message. */
    public function saveType(string $id, string $name, bool $active): string
    {
        $name = trim(mb_substr($name, 0, 100));
        $before = $id !== '' ? $this->findType($id) : null;
        $used = $before ? (int) hr_val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$before['name']]) : 0;
        if ($name === '') {
            throw new ValidationException('Benefit type name is required.');
        }
        if (!$before && $id !== '') {
            throw new ValidationException('Benefit type not found.');
        }
        if ($used && $name !== $before['name']) {
            throw new ValidationException('This type is used by benefit plans, so its name is kept for those records. Add a new type instead.');
        }
        if (hr_val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND benefit_type_id <> ?', [$name, $id])) {
            throw new ValidationException('A benefit type with that name already exists.');
        }
        $active = $active ? 1 : 0;
        if ($before) {
            hr_exec('UPDATE hr_benefit_types SET name = ?, is_active = ? WHERE benefit_type_id = ?', [$name, $active, $id]);
            hr_audit('hr4.benefit_type.update', ['description' => 'Changed benefit type ' . $name, 'details' => ['benefit_type_id' => $id], 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);
            return 'Benefit type updated.';
        }
        $newId = hr_uuid();
        hr_exec('INSERT INTO hr_benefit_types (benefit_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active]);
        hr_audit('hr4.benefit_type.create', ['description' => 'Added benefit type ' . $name, 'details' => ['benefit_type_id' => $newId]]);
        return 'Benefit type added.';
    }

    /** Deletes an unused type, or deactivates one that plans use. Returns [flash type, message]. */
    public function deleteType(string $id): array
    {
        $type = $this->findType($id);
        if (!$type) {
            throw new ValidationException('Benefit type not found.');
        }
        $used = (int) hr_val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$type['name']]);
        if ($used) {
            hr_exec('UPDATE hr_benefit_types SET is_active = 0 WHERE benefit_type_id = ?', [$id]);
            hr_audit('hr4.benefit_type.deactivate', ['description' => 'Deactivated benefit type ' . $type['name'], 'details' => ['benefit_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
            return ['info', 'This type is used by benefit plans, so it was deactivated instead of deleted.'];
        }
        hr_exec('DELETE FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
        hr_audit('hr4.benefit_type.delete', ['description' => 'Deleted unused benefit type ' . $type['name'], 'details' => ['benefit_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
        return ['success', 'Benefit type deleted.'];
    }
}
