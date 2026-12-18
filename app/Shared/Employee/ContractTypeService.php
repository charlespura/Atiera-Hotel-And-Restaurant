<?php

namespace App\Shared\Employee;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/**
 * Employment (contract) types (legacy app/Shared/Employee/ContractTypeService.php). A built-in type (system_key) is
 * required by an HR workflow: it cannot be renamed or deleted and its probation setting is fixed. A type already used
 * by employees, requisitions or offers keeps its probation setting and is deactivated instead of deleted.
 */
final class ContractTypeService
{
    public function __construct(private AuditTrail $audit) {}

    /** How many employees, job requisitions and job offers use a type. */
    public function usage(string $id): int
    {
        return (int) Db::val('SELECT (SELECT COUNT(*) FROM employees WHERE contract_type_id = ?)
                                   + (SELECT COUNT(*) FROM job_requisitions WHERE contract_type_id = ?)
                                   + (SELECT COUNT(*) FROM job_offers WHERE contract_type_id = ?)', [$id, $id, $id]);
    }

    /** Add a type ($id '') or change type $id. Returns the message to show. */
    public function save(string $id, string $name, string $description, bool $requestedProbationary, bool $active): string
    {
        $before = $id !== '' ? $this->find($id) : null;
        $used = $before ? $this->usage($id) : 0;
        $systemType = $before && ! empty($before['system_key']);
        $nameChanged = $before && $name !== $before['name'];
        $probationChanged = $before && ! $systemType && (int) $before['is_probationary'] !== (int) $requestedProbationary;

        if ($name === '') {
            throw new RuleViolation(__('Employment type name is required.'));
        }
        if ($id !== '' && ! $before) {
            throw new RuleViolation(__('Employment type not found.'));
        }
        if ($systemType && $nameChanged) {
            throw new RuleViolation(__('This built-in type is required by an HR workflow and cannot be renamed.'));
        }
        if ($used && $probationChanged) {
            throw new RuleViolation(__('This type is already in use, so its probation workflow setting is locked.'));
        }
        if (Db::val('SELECT 1 FROM contract_types WHERE name = ? AND contract_type_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('An employment type with that name already exists.'));
        }
        $isActive = $systemType ? 1 : ($active ? 1 : 0);
        $isProbationary = $systemType ? (int) $before['is_probationary'] : (int) $requestedProbationary;
        if ($before) {
            Db::exec('UPDATE contract_types SET name = ?, description = ?, is_active = ?, is_probationary = ? WHERE contract_type_id = ?',
                [$name, $description !== '' ? $description : null, $isActive, $isProbationary, $id]);
            $this->audit->log('hr1.contract_type.update', ['contract_type_id' => $id], ['description' => 'Updated employment type '.$name, 'before' => $before,
                'after' => ['name' => $name, 'description' => $description, 'is_active' => $isActive, 'is_probationary' => $isProbationary]]);

            return 'Employment type updated.';
        }
        $newId = (string) Str::uuid();
        Db::exec('INSERT INTO contract_types (contract_type_id, name, description, is_active, is_probationary) VALUES (?, ?, ?, ?, ?)',
            [$newId, $name, $description !== '' ? $description : null, $isActive, $isProbationary]);
        $this->audit->log('hr1.contract_type.create', ['contract_type_id' => $newId], ['description' => 'Added employment type '.$name]);

        return 'Employment type added.';
    }

    /** @return array{0: string, 1: string} delete an unused type, or deactivate a used one: [flash type, message] */
    public function delete(string $id): array
    {
        $type = $this->find($id);
        if (! $type) {
            throw new RuleViolation(__('Employment type not found.'));
        }
        if (! empty($type['system_key'])) {
            throw new RuleViolation(__('This built-in type is required by an HR workflow and cannot be deleted.'));
        }
        if ($this->usage($id) > 0) {
            Db::exec('UPDATE contract_types SET is_active = 0 WHERE contract_type_id = ?', [$id]);
            $this->audit->log('hr1.contract_type.deactivate', ['contract_type_id' => $id], ['description' => 'Deactivated employment type '.$type['name'],
                'before' => $type, 'after' => ['is_active' => 0]]);

            return ['info', 'This type is already used, so it was deactivated instead of deleted.'];
        }
        Db::exec('DELETE FROM contract_types WHERE contract_type_id = ?', [$id]);
        $this->audit->log('hr1.contract_type.delete', ['contract_type_id' => $id], ['description' => 'Deleted unused employment type '.$type['name'],
            'before' => $type, 'after' => ['deleted' => true]]);

        return ['success', 'Employment type deleted.'];
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM contract_types WHERE contract_type_id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> every named type with how many employees, requisitions and offers use it */
    public function all(): array
    {
        return Db::all("SELECT t.*,
                               (SELECT COUNT(*) FROM employees e WHERE e.contract_type_id = t.contract_type_id) AS employee_count,
                               (SELECT COUNT(*) FROM job_requisitions r WHERE r.contract_type_id = t.contract_type_id) AS requisition_count,
                               (SELECT COUNT(*) FROM job_offers o WHERE o.contract_type_id = t.contract_type_id) AS offer_count
                          FROM contract_types t WHERE t.name <> '' ORDER BY t.name");
    }
}
