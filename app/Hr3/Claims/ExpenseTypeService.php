<?php

namespace App\Hr3\Claims;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;

/**
 * HR3 Claim expense types: the kinds of expense a claim line can be, with the most allowed per line and whether a
 * receipt is required (app/Hr3/Claims/claims.php checks both). A type used in claims is switched off, not deleted.
 */
final class ExpenseTypeService
{
    public function __construct(private AuditTrail $audit) {}

    /**
     * The form's values ($input: field => text as typed), cleaned into the claim_expense_types columns.
     *
     * @param array<mixed> $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $in = static fn (string $key): string => (string) ($input[$key] ?? '');

        return [
            'expense_name' => mb_substr($in('expense_name'), 0, 100),
            'description' => mb_substr($in('description'), 0, 255),
            'is_active' => $in('is_active') !== '' ? 1 : 0,
            'max_amount' => $in('max_amount') !== '' ? max(0, (float) $in('max_amount')) : null,
            'receipt_required' => $in('receipt_required') !== '' ? 1 : 0,
        ];
    }

    /**
     * Save a cleaned type (clean()): changes type $id when it exists, otherwise adds it. Returns the message to show.
     * Refused (RuleViolation) without a name or with another type's name.
     *
     * @param array<string, mixed> $row
     */
    public function save(string $id, array $row): string
    {
        $before = $id !== '' ? Db::one('SELECT expense_name, description, is_active, max_amount, receipt_required FROM claim_expense_types WHERE expense_type_id = ?', [$id]) : null;
        if ($row['expense_name'] === '') {
            throw new RuleViolation(__('Expense name is required.'));
        }
        if (Db::val('SELECT 1 FROM claim_expense_types WHERE expense_name = ? AND expense_type_id <> ?', [$row['expense_name'], $id])) {
            throw new RuleViolation(__('An expense type with the same name already exists.'));
        }
        if ($before) {
            Db::exec('UPDATE claim_expense_types SET expense_name = ?, description = ?, is_active = ?, max_amount = ?, receipt_required = ? WHERE expense_type_id = ?', [...array_values($row), $id]);
            $this->record('claims.expense_type.update', ['description' => 'Changed the claim expense type '.$row['expense_name'], 'details' => ['expense_type_id' => $id], 'before' => $before, 'after' => $row]);

            return 'Expense type updated.';
        }
        Db::exec(
            'INSERT INTO claim_expense_types (expense_type_id, expense_name, description, is_active, max_amount, receipt_required, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())',
            [uniqid(), ...array_values($row)]
        );
        $this->record('claims.expense_type.create', ['description' => 'Added the claim expense type '.$row['expense_name']]);

        return 'Expense type '.$row['expense_name'].' added.';
    }

    /** Delete a type, or switch it off when claims use it. Returns the message to show. */
    public function delete(string $id): string
    {
        $type = $this->find($id);
        if (! $type) {
            throw new RuleViolation(__('Expense type not found.'));
        }
        // Used in claims: keep it for the record and switch it off instead.
        $inUse = (int) Db::val('SELECT COUNT(*) FROM claim_expenses WHERE expense_type_id = ?', [$id]);
        Db::exec($inUse ? 'UPDATE claim_expense_types SET is_active = 0 WHERE expense_type_id = ?' : 'DELETE FROM claim_expense_types WHERE expense_type_id = ?', [$id]);
        $this->record($inUse ? 'claims.expense_type.deactivate' : 'claims.expense_type.delete', ['description' => ($inUse ? 'Switched off the claim expense type ' : 'Deleted the claim expense type ').$type['expense_name'],
            'details' => ['expense_type_id' => $id]]);

        return $inUse ? 'This expense type is used in claims, so it was switched off instead of deleted.' : 'Expense type deleted.';
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM claim_expense_types WHERE expense_type_id = ?', [$id]);
    }

    /**
     * Every type, newest first, with how many claim lines use it.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all('SELECT t.*, (SELECT COUNT(*) FROM claim_expenses x WHERE x.expense_type_id = t.expense_type_id) AS used FROM claim_expense_types t ORDER BY t.created_at DESC');
    }

    /** @param array<string, mixed> $options */
    private function record(string $action, array $options): void
    {
        $details = $options['details'] ?? [];
        unset($options['details']);
        $this->audit->log($action, $details, $options);
    }
}
