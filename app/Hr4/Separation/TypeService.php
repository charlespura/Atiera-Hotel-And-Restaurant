<?php

namespace App\Hr4\Separation;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/**
 * HR4 Separation types (legacy app/Hr4/Separation/TypeService.php). A type that separations use keeps its name;
 * types a workflow needs (system_key) stay active and cannot be removed.
 */
final class TypeService
{
    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
    }

    /** How many separation records use the type called $name (its name is then locked). */
    public function use(string $name): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM separations WHERE type = ?', [$name]);
    }

    /** Adds ($id empty) or renames/(de)activates a type. Returns the message; throws when refused. */
    public function save(string $id, string $name, bool $active): string
    {
        $name = trim(mb_substr($name, 0, 100));
        $before = $id !== '' ? $this->find($id) : null;
        $used = $before ? $this->use($before['name']) : 0;
        if ($name === '') {
            throw new RuleViolation(__('Separation type name is required.'));
        }
        if (! $before && $id !== '') {
            throw new RuleViolation(__('Separation type not found.'));
        }
        if ($used && $name !== $before['name']) {
            throw new RuleViolation(__('This type is used by separation records, so its name is kept for history. Add a new type instead.'));
        }
        if (Db::val('SELECT 1 FROM hr_separation_types WHERE name = ? AND separation_type_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A separation type with that name already exists.'));
        }
        if ($before) {
            $active = $before['system_key'] ? 1 : ($active ? 1 : 0);
            Db::exec('UPDATE hr_separation_types SET name = ?, is_active = ? WHERE separation_type_id = ?', [$name, $active, $id]);
            $this->audit->log('hr4.separation_type.update', ['separation_type_id' => $id], ['description' => 'Changed separation type '.$name, 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);

            return 'Separation type updated.';
        }
        $newId = (string) Str::uuid();
        Db::exec('INSERT INTO hr_separation_types (separation_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active ? 1 : 0]);
        $this->audit->log('hr4.separation_type.create', ['separation_type_id' => $newId], ['description' => 'Added separation type '.$name]);

        return 'Separation type added.';
    }

    /**
     * Deletes an unused type, or deactivates one that separations use. Returns [flash type, message].
     *
     * @return array{string, string}
     */
    public function delete(string $id): array
    {
        $type = $this->find($id);
        if (! $type) {
            throw new RuleViolation(__('Separation type not found.'));
        }
        if ($type['system_key']) {
            throw new RuleViolation(__('This type is required by a Self-Service or HR workflow and cannot be removed.'));
        }
        if ($this->use($type['name'])) {
            Db::exec('UPDATE hr_separation_types SET is_active = 0 WHERE separation_type_id = ?', [$id]);
            $this->audit->log('hr4.separation_type.deactivate', ['separation_type_id' => $id], ['description' => 'Deactivated separation type '.$type['name'], 'before' => $type, 'after' => ['is_active' => 0]]);

            return ['info', 'This type is used by separation records, so it was deactivated instead of deleted.'];
        }
        Db::exec('DELETE FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
        $this->audit->log('hr4.separation_type.delete', ['separation_type_id' => $id], ['description' => 'Deleted unused separation type '.$type['name'], 'before' => $type, 'after' => ['deleted' => true]]);

        return ['success', 'Separation type deleted.'];
    }

    /**
     * Every type with how many separations use it; workflow types first.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all('SELECT t.*, (SELECT COUNT(*) FROM separations s WHERE s.type = t.name) AS used FROM hr_separation_types t ORDER BY t.system_key IS NULL, t.name');
    }
}
