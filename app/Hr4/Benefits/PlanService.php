<?php

namespace App\Hr4\Benefits;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/**
 * HR4 Benefit plans and benefit types (legacy app/Hr4/Benefits/PlanService.php). A type that plans use keeps its
 * name, and is deactivated instead of deleted.
 */
final class PlanService
{
    public function __construct(private AuditTrail $audit) {}

    /**
     * Saves a plan ($in: name, provider, type, coverage, employee_share, employer_share): updates $planId, or adds
     * one when it is empty. The type must be active, unless an edit keeps its current one. A duplicate name throws
     * the database's unique-key error, as in the old page.
     *
     * @param array<string, float|string> $in
     */
    public function save(string $planId, array $in, bool $active): void
    {
        if ($in['name'] === '') {
            throw new RuleViolation(__('Enter a plan name.'));
        }
        $type = $in['type'];
        $existingType = $planId !== '' ? Db::val('SELECT type FROM benefit_plans WHERE plan_id = ?', [$planId]) : null;
        if (! Db::val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND (is_active = 1 OR name = ?)', [$type, $existingType ?? ''])) {
            throw new RuleViolation(__('Choose an active benefit type.'));
        }
        $values = [$in['name'], $in['provider'] ?: null, $type,
            $in['coverage'] ?: null, max(0, $in['employee_share']), max(0, $in['employer_share']), $active ? 1 : 0];
        if ($planId !== '') {
            Db::exec('UPDATE benefit_plans SET name = ?, provider = ?, type = ?, coverage = ?, employee_share = ?, employer_share = ?, is_active = ? WHERE plan_id = ?', [...$values, $planId]);
        } else {
            Db::exec('INSERT INTO benefit_plans (name, provider, type, coverage, employee_share, employer_share, is_active, plan_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, (string) Str::uuid()]);
        }
    }

    /** @return array<string, mixed>|null */
    public function find(string $planId): ?array
    {
        return Db::one('SELECT * FROM benefit_plans WHERE plan_id = ?', [$planId]);
    }

    /**
     * Every plan with its number of active members, active plans first.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all("SELECT p.*, (SELECT COUNT(*) FROM benefit_enrollments b WHERE b.plan_id = p.plan_id AND b.status = 'Active') AS members FROM benefit_plans p ORDER BY p.is_active DESC, p.name");
    }

    /**
     * Names of the active benefit types.
     *
     * @return list<mixed>
     */
    public function activeTypes(): array
    {
        return array_column(Db::all('SELECT name FROM hr_benefit_types WHERE is_active = 1 ORDER BY name'), 'name');
    }

    /**
     * Every benefit type with the number of plans that use it.
     *
     * @return list<array<string, mixed>>
     */
    public function types(): array
    {
        return Db::all('SELECT t.*, (SELECT COUNT(*) FROM benefit_plans p WHERE p.type = t.name) AS used FROM hr_benefit_types t ORDER BY t.name');
    }

    /** @return array<string, mixed>|null */
    public function findType(string $id): ?array
    {
        return Db::one('SELECT * FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
    }

    /** How many plans use the type called $name (its name is then locked). */
    public function typeUse(string $name): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$name]);
    }

    /** Adds a type ($id empty) or renames/(de)activates one; a type that plans use keeps its name. Returns the message. */
    public function saveType(string $id, string $name, bool $active): string
    {
        $name = trim(mb_substr($name, 0, 100));
        $before = $id !== '' ? $this->findType($id) : null;
        $used = $before ? $this->typeUse($before['name']) : 0;
        if ($name === '') {
            throw new RuleViolation(__('Benefit type name is required.'));
        }
        if (! $before && $id !== '') {
            throw new RuleViolation(__('Benefit type not found.'));
        }
        if ($used && $name !== $before['name']) {
            throw new RuleViolation(__('This type is used by benefit plans, so its name is kept for those records. Add a new type instead.'));
        }
        if (Db::val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND benefit_type_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A benefit type with that name already exists.'));
        }
        $active = $active ? 1 : 0;
        if ($before) {
            Db::exec('UPDATE hr_benefit_types SET name = ?, is_active = ? WHERE benefit_type_id = ?', [$name, $active, $id]);
            $this->audit->log('hr4.benefit_type.update', ['benefit_type_id' => $id], ['description' => 'Changed benefit type '.$name, 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);

            return 'Benefit type updated.';
        }
        $newId = (string) Str::uuid();
        Db::exec('INSERT INTO hr_benefit_types (benefit_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active]);
        $this->audit->log('hr4.benefit_type.create', ['benefit_type_id' => $newId], ['description' => 'Added benefit type '.$name]);

        return 'Benefit type added.';
    }

    /**
     * Deletes an unused type, or deactivates one that plans use. Returns [flash type, message].
     *
     * @return array{string, string}
     */
    public function deleteType(string $id): array
    {
        $type = $this->findType($id);
        if (! $type) {
            throw new RuleViolation(__('Benefit type not found.'));
        }
        if ($this->typeUse($type['name'])) {
            Db::exec('UPDATE hr_benefit_types SET is_active = 0 WHERE benefit_type_id = ?', [$id]);
            $this->audit->log('hr4.benefit_type.deactivate', ['benefit_type_id' => $id], ['description' => 'Deactivated benefit type '.$type['name'], 'before' => $type, 'after' => ['is_active' => 0]]);

            return ['info', 'This type is used by benefit plans, so it was deactivated instead of deleted.'];
        }
        Db::exec('DELETE FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
        $this->audit->log('hr4.benefit_type.delete', ['benefit_type_id' => $id], ['description' => 'Deleted unused benefit type '.$type['name'], 'before' => $type, 'after' => ['deleted' => true]]);

        return ['success', 'Benefit type deleted.'];
    }
}
