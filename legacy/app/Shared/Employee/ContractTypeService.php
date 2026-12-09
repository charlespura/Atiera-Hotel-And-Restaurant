<?php

namespace Atiera\Shared\Employee;

use Atiera\Exceptions\ValidationException;

/**
 * Employment (contract) types. A built-in type (system_key) is required by an HR workflow: it cannot be renamed or
 * deleted and its probation setting is fixed. A type already used by employees, requisitions or offers keeps its
 * probation setting, and is deactivated instead of deleted.
 */
final class ContractTypeService
{
    /** How many employees, job requisitions and job offers use a type. */
    public function usage(string $id): int
    {
        return (int) hr_val(
            'SELECT (SELECT COUNT(*) FROM employees WHERE contract_type_id = ?)
                  + (SELECT COUNT(*) FROM job_requisitions WHERE contract_type_id = ?)
                  + (SELECT COUNT(*) FROM job_offers WHERE contract_type_id = ?)',
            [$id, $id, $id]
        );
    }

    /** Add a type ($id '') or change type $id. Returns the message to show; refusals throw ValidationException. */
    public function save(string $id, string $name, string $description, bool $requestedProbationary, bool $active): string
    {
        $before = $id !== '' ? $this->find($id) : null;
        $used = $before ? $this->usage($id) : 0;
        $systemType = $before && !empty($before['system_key']);
        $nameChanged = $before && $name !== $before['name'];
        $probationChanged = $before && !$systemType && (int) $before['is_probationary'] !== (int) $requestedProbationary;

        if ($name === '') {
            throw new ValidationException('Employment type name is required.');
        }
        if ($id !== '' && !$before) {
            throw new ValidationException('Employment type not found.');
        }
        if ($systemType && $nameChanged) {
            throw new ValidationException('This built-in type is required by an HR workflow and cannot be renamed.');
        }
        if ($used && $probationChanged) {
            throw new ValidationException('This type is already in use, so its probation workflow setting is locked.');
        }
        if (hr_val('SELECT 1 FROM contract_types WHERE name = ? AND contract_type_id <> ?', [$name, $id])) {
            throw new ValidationException('An employment type with that name already exists.');
        }
        $isActive = $systemType ? 1 : ($active ? 1 : 0);
        $isProbationary = $systemType ? (int) $before['is_probationary'] : (int) $requestedProbationary;
        if ($before) {
            hr_exec(
                'UPDATE contract_types SET name = ?, description = ?, is_active = ?, is_probationary = ? WHERE contract_type_id = ?',
                [$name, $description !== '' ? $description : null, $isActive, $isProbationary, $id]
            );
            hr_audit('hr1.contract_type.update', ['description' => 'Updated employment type ' . $name, 'details' => ['contract_type_id' => $id], 'before' => $before,
                'after' => ['name' => $name, 'description' => $description, 'is_active' => $isActive, 'is_probationary' => $isProbationary]]);
            return 'Employment type updated.';
        }
        $newId = hr_uuid();
        hr_exec(
            'INSERT INTO contract_types (contract_type_id, name, description, is_active, is_probationary) VALUES (?, ?, ?, ?, ?)',
            [$newId, $name, $description !== '' ? $description : null, $isActive, $isProbationary]
        );
        hr_audit('hr1.contract_type.create', ['description' => 'Added employment type ' . $name, 'details' => ['contract_type_id' => $newId]]);
        return 'Employment type added.';
    }

    /**
     * Delete an unused type, or deactivate a used one. Returns [flash type, message]; refusals throw
     * ValidationException.
     */
    public function delete(string $id): array
    {
        $type = $this->find($id);
        if (!$type) {
            throw new ValidationException('Employment type not found.');
        }
        if (!empty($type['system_key'])) {
            throw new ValidationException('This built-in type is required by an HR workflow and cannot be deleted.');
        }
        if ($this->usage($id) > 0) {
            hr_exec('UPDATE contract_types SET is_active = 0 WHERE contract_type_id = ?', [$id]);
            hr_audit('hr1.contract_type.deactivate', ['description' => 'Deactivated employment type ' . $type['name'], 'details' => ['contract_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
            return ['info', 'This type is already used, so it was deactivated instead of deleted.'];
        }
        hr_exec('DELETE FROM contract_types WHERE contract_type_id = ?', [$id]);
        hr_audit('hr1.contract_type.delete', ['description' => 'Deleted unused employment type ' . $type['name'], 'details' => ['contract_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
        return ['success', 'Employment type deleted.'];
    }

    public function find(string $id): ?array
    {
        return hr_one('SELECT * FROM contract_types WHERE contract_type_id = ?', [$id]);
    }

    /** Every named type with how many employees, requisitions and offers use it. */
    public function all(): array
    {
        return hr_all(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM employees e WHERE e.contract_type_id = t.contract_type_id) AS employee_count,
                    (SELECT COUNT(*) FROM job_requisitions r WHERE r.contract_type_id = t.contract_type_id) AS requisition_count,
                    (SELECT COUNT(*) FROM job_offers o WHERE o.contract_type_id = t.contract_type_id) AS offer_count
               FROM contract_types t WHERE t.name <> '' ORDER BY t.name"
        );
    }
}
