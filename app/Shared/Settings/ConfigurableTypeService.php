<?php

namespace Atiera\Shared\Settings;

use mysqli_sql_exception;
use RuntimeException;

/**
 * The options of one configurable dropdown (hr_configurable_types, one group as hr_configurable_type_groups()
 * describes it). Renaming an option also renames it where it is used; a group with a mirror table (shift request
 * types) keeps that table in step. Built-in options keep their name, used options keep their classification.
 */
final class ConfigurableTypeService
{
    public function __construct(private string $groupKey, private array $spec)
    {
    }

    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM hr_configurable_types WHERE group_key = ? AND type_id = ?', [$this->groupKey, $id]);
    }

    /** Every option of the group in its order, each with how many records use it. */
    public function types(): array
    {
        $types = hr_all('SELECT * FROM hr_configurable_types WHERE group_key = ? ORDER BY sort_order, name', [$this->groupKey]);
        foreach ($types as &$type) {
            $type['used'] = hr_configurable_type_usage($this->groupKey, $type['name']);
        }
        unset($type);

        return $types;
    }

    public function usage(string $name): int
    {
        return hr_configurable_type_usage($this->groupKey, $name);
    }

    /**
     * Adds an option ($id '') or updates one. $in holds the form's name, description, behavior_key and sort_order;
     * $activeTicked whether "active" was ticked. Throws RuntimeException with the message for the form; returns
     * the message to show after saving.
     */
    public function save(string $id, array $in, bool $activeTicked): string
    {
        $spec = $this->spec;
        $groupKey = $this->groupKey;
        try {
            $maxLength = max(1, min(100, (int) ($spec['max_length'] ?? 100)));
            $name = trim(mb_substr($in['name'], 0, $maxLength));
            $description = !empty($spec['description']) ? mb_substr(trim($in['description']), 0, 255) : null;
            $before = $id !== '' ? $this->find($id) : null;
            $used = $before ? hr_configurable_type_usage($groupKey, $before['name']) : 0;
            $systemType = $before && !empty($before['system_key']);
            $behaviorOptions = $spec['behaviors'] ?? [];
            $behavior = $behaviorOptions ? $in['behavior_key'] : null;
            $behavior = $behaviorOptions && !array_key_exists($behavior, $behaviorOptions) ? (string) array_key_first($behaviorOptions) : $behavior;
            $nameChanged = $before && $name !== $before['name'];
            $behaviorChanged = $before && !$systemType && $before['behavior_key'] !== $behavior;

            if ($name === '') {
                throw new RuntimeException('Type name is required.');
            } elseif ($id !== '' && !$before) {
                throw new RuntimeException('Type not found.');
            } elseif ($systemType && $nameChanged) {
                throw new RuntimeException('This built-in type is required by a system workflow and cannot be renamed or deactivated.');
            } elseif ($used && $behaviorChanged) {
                throw new RuntimeException('This type is already used, so its workflow classification is locked.');
            } elseif (hr_val('SELECT 1 FROM hr_configurable_types WHERE group_key = ? AND name = ? AND type_id <> ?', [$groupKey, $name, $id])) {
                throw new RuntimeException('A type with that name already exists in this dropdown.');
            }
            $inactiveBehavior = in_array((string) $behavior, $spec['inactive_behaviors'] ?? [], true);
            $isActive = $systemType ? 1 : ($inactiveBehavior ? 0 : ($activeTicked ? 1 : 0));
            $sortOrder = max(0, min(9999, (int) $in['sort_order']));
            if ($before) {
                hr_tx(function () use ($spec, $before, $name, $description, $behavior, $systemType, $isActive, $sortOrder, $id, $groupKey, $nameChanged) {
                    if ($nameChanged) {
                        foreach ($spec['uses'] as [$table, $column]) {
                            // These identifiers come only from hr_configurable_type_groups().
                            hr_exec("UPDATE `$table` SET `$column` = ? WHERE `$column` = ?", [$name, $before['name']]);
                        }
                    }
                    $savedBehavior = $systemType ? $before['behavior_key'] : $behavior;
                    hr_exec(
                        'UPDATE hr_configurable_types SET name = ?, description = ?, behavior_key = ?, is_active = ?, sort_order = ? WHERE type_id = ? AND group_key = ?',
                        [$name, $description, $savedBehavior, $isActive, $sortOrder, $id, $groupKey]
                    );
                    if (!empty($spec['mirror'])) {
                        $mirror = $spec['mirror'];
                        $sets = ["`{$mirror['name']}` = ?", "`{$mirror['active']}` = ?"];
                        $values = [$name, $isActive];
                        if (isset($mirror['description'])) {
                            $sets[] = "`{$mirror['description']}` = ?";
                            $values[] = $description;
                        }
                        if (isset($mirror['behavior'])) {
                            $sets[] = "`{$mirror['behavior']}` = ?";
                            $values[] = $savedBehavior;
                        }
                        if (isset($mirror['updated_at'])) {
                            $sets[] = "`{$mirror['updated_at']}` = NOW()";
                        }
                        $values[] = $id;
                        hr_exec('UPDATE `' . $mirror['table'] . '` SET ' . implode(', ', $sets) . ' WHERE `' . $mirror['id'] . '` = ?', $values);
                    }
                });
                hr_audit('configurable_type.update', ['description' => 'Updated ' . $spec['label'] . ' option ' . $name,
                    'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $before,
                    'after' => ['name' => $name, 'description' => $description, 'behavior_key' => $behavior, 'is_active' => $isActive, 'sort_order' => $sortOrder]]);

                return 'Dropdown type updated.';
            }
            $id = hr_uuid();
            $sortOrder = $sortOrder ?: ((int) hr_val('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM hr_configurable_types WHERE group_key = ?', [$groupKey]));
            $isActive = $inactiveBehavior ? 0 : ($activeTicked ? 1 : 0);
            hr_tx(function () use ($spec, $id, $groupKey, $name, $description, $behavior, $isActive, $sortOrder) {
                hr_exec(
                    'INSERT INTO hr_configurable_types (type_id, group_key, name, description, behavior_key, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$id, $groupKey, $name, $description, $behavior, $isActive, $sortOrder]
                );
                if (!empty($spec['mirror'])) {
                    $mirror = $spec['mirror'];
                    $columns = [$mirror['id'], $mirror['name'], $mirror['active']];
                    $values = [$id, $name, $isActive];
                    if (isset($mirror['description'])) {
                        $columns[] = $mirror['description'];
                        $values[] = $description;
                    }
                    if (isset($mirror['behavior'])) {
                        $columns[] = $mirror['behavior'];
                        $values[] = $behavior;
                    }
                    if (isset($mirror['updated_at'])) {
                        $columns[] = $mirror['updated_at'];
                        $values[] = date('Y-m-d H:i:s');
                    }
                    if (isset($mirror['created_at'])) {
                        $columns[] = $mirror['created_at'];
                        $values[] = date('Y-m-d H:i:s');
                    }
                    $quoted = array_map(static fn ($column): string => '`' . $column . '`', $columns);
                    hr_exec('INSERT INTO `' . $mirror['table'] . '` (' . implode(', ', $quoted) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')', $values);
                }
            });
            hr_audit('configurable_type.create', ['description' => 'Added ' . $spec['label'] . ' option ' . $name, 'details' => ['group' => $groupKey, 'type_id' => $id]]);

            return 'Dropdown type added.';
        } catch (mysqli_sql_exception $error) {
            if ((int) $error->getCode() !== 1062) {
                throw $error;
            }
            throw new RuntimeException('A type with that name already exists in this dropdown.');
        }
    }

    /**
     * Removes an option: a used one is only deactivated (kept in history), a built-in one stays.
     * Returns [flash type, message].
     */
    public function remove(string $id): array
    {
        $spec = $this->spec;
        $groupKey = $this->groupKey;
        $type = $this->find($id);
        if (!$type) {
            return ['danger', 'Type not found.'];
        }
        if (!empty($type['system_key'])) {
            return ['danger', 'This built-in type is required by a system workflow and cannot be removed.'];
        }
        if (hr_configurable_type_usage($groupKey, $type['name']) > 0) {
            hr_tx(function () use ($spec, $id): void {
                hr_exec('UPDATE hr_configurable_types SET is_active = 0 WHERE type_id = ?', [$id]);
                if (!empty($spec['mirror'])) {
                    $mirror = $spec['mirror'];
                    hr_exec('UPDATE `' . $mirror['table'] . '` SET `' . $mirror['active'] . '` = 0' . (isset($mirror['updated_at']) ? ', `' . $mirror['updated_at'] . '` = NOW()' : '') . ' WHERE `' . $mirror['id'] . '` = ?', [$id]);
                }
            });
            hr_audit('configurable_type.deactivate', ['description' => 'Deactivated ' . $spec['label'] . ' option ' . $type['name'],
                'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);

            return ['info', 'This type is in use, so it was deactivated and kept in history.'];
        }
        hr_tx(function () use ($spec, $id): void {
            if (!empty($spec['mirror'])) {
                $mirror = $spec['mirror'];
                hr_exec('DELETE FROM `' . $mirror['table'] . '` WHERE `' . $mirror['id'] . '` = ?', [$id]);
            }
            hr_exec('DELETE FROM hr_configurable_types WHERE type_id = ?', [$id]);
        });
        hr_audit('configurable_type.delete', ['description' => 'Deleted unused ' . $spec['label'] . ' option ' . $type['name'],
            'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);

        return ['success', 'Unused type deleted.'];
    }
}
