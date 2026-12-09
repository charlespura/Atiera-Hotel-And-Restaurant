<?php

namespace Atiera\Hr4\Separation;

use Atiera\Exceptions\ValidationException;

/**
 * HR4 Separation types. A type that separations use keeps its name; types a workflow needs (system_key) stay
 * active and cannot be removed.
 */
final class TypeService
{
    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
    }

    /** Adds ($id empty) or renames/(de)activates a type. Returns the message; throws when refused. */
    public function save(string $id, string $name, bool $active): string
    {
        $name = trim(mb_substr($name, 0, 100));
        $before = $id !== '' ? $this->find($id) : null;
        $used = $before ? (int) hr_val('SELECT COUNT(*) FROM separations WHERE type = ?', [$before['name']]) : 0;
        if ($name === '') {
            throw new ValidationException('Separation type name is required.');
        }
        if (!$before && $id !== '') {
            throw new ValidationException('Separation type not found.');
        }
        if ($used && $name !== $before['name']) {
            throw new ValidationException('This type is used by separation records, so its name is kept for history. Add a new type instead.');
        }
        if (hr_val('SELECT 1 FROM hr_separation_types WHERE name = ? AND separation_type_id <> ?', [$name, $id])) {
            throw new ValidationException('A separation type with that name already exists.');
        }
        if ($before) {
            $active = $before['system_key'] ? 1 : ($active ? 1 : 0);
            hr_exec('UPDATE hr_separation_types SET name = ?, is_active = ? WHERE separation_type_id = ?', [$name, $active, $id]);
            hr_audit('hr4.separation_type.update', ['description' => 'Changed separation type ' . $name, 'details' => ['separation_type_id' => $id], 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);
            return 'Separation type updated.';
        }
        $newId = hr_uuid();
        $active = $active ? 1 : 0;
        hr_exec('INSERT INTO hr_separation_types (separation_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active]);
        hr_audit('hr4.separation_type.create', ['description' => 'Added separation type ' . $name, 'details' => ['separation_type_id' => $newId]]);
        return 'Separation type added.';
    }

    /** Deletes an unused type, or deactivates one that separations use. Returns [flash type, message]. */
    public function delete(string $id): array
    {
        $type = $this->find($id);
        if (!$type) {
            throw new ValidationException('Separation type not found.');
        }
        if ($type['system_key']) {
            throw new ValidationException('This type is required by a Self-Service or HR workflow and cannot be removed.');
        }
        $used = (int) hr_val('SELECT COUNT(*) FROM separations WHERE type = ?', [$type['name']]);
        if ($used) {
            hr_exec('UPDATE hr_separation_types SET is_active = 0 WHERE separation_type_id = ?', [$id]);
            hr_audit('hr4.separation_type.deactivate', ['description' => 'Deactivated separation type ' . $type['name'], 'details' => ['separation_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
            return ['info', 'This type is used by separation records, so it was deactivated instead of deleted.'];
        }
        hr_exec('DELETE FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
        hr_audit('hr4.separation_type.delete', ['description' => 'Deleted unused separation type ' . $type['name'], 'details' => ['separation_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
        return ['success', 'Separation type deleted.'];
    }

    /** Every type with how many separations use it; workflow types first. */
    public function all(): array
    {
        return hr_all("SELECT t.*, (SELECT COUNT(*) FROM separations s WHERE s.type = t.name) AS used FROM hr_separation_types t ORDER BY t.system_key IS NULL, t.name");
    }
}
