<?php

namespace App\Hr4\Loans;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/**
 * HR4 Loan types (legacy app/Hr4/Loans/LoanTypeService.php): company loans post to a non-cash Asset receivable
 * account, government loans to a Liability account of their agency. A type that loans use keeps its name, agency
 * and account; only its availability changes, and deleting it deactivates it instead.
 */
final class LoanTypeService
{
    public const CATEGORIES = ['Company', 'Government'];

    public function __construct(private AuditTrail $audit) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one('SELECT * FROM hr_loan_types WHERE loan_type_id = ?', [$id]);
    }

    /** How many loans use the type's name. */
    public function usage(string $name): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM employee_loans WHERE loan_type = ?', [$name]);
    }

    /**
     * Adds ($id empty) or changes a loan type ($in: name, category, agency, account_code). Returns the message; throws when refused.
     *
     * @param array<string, string> $in
     */
    public function save(string $id, array $in, bool $active): string
    {
        $before = $id !== '' ? $this->find($id) : null;
        $used = $before ? $this->usage($before['name']) : 0;
        $active = $active ? 1 : 0;
        if (! $before && $id !== '') {
            throw new RuleViolation(__('Loan type not found.'));
        }
        if ($before && $used) {
            // Existing loan labels drive payroll, final pay and accounting. Only availability may change.
            Db::exec('UPDATE hr_loan_types SET is_active = ? WHERE loan_type_id = ?', [$active, $id]);
            $this->audit->log('hr4.loan_type.update', ['loan_type_id' => $id], ['description' => 'Changed availability of loan type '.$before['name'], 'before' => $before, 'after' => ['is_active' => $active]]);

            return 'Loan type availability updated. Its accounting and agency settings are locked because it is already in use.';
        }
        $name = trim(mb_substr((string) ($in['name'] ?? ''), 0, 100));
        $category = (string) ($in['category'] ?? '');
        $agency = $category === 'Company' ? 'None' : trim(mb_substr((string) ($in['agency'] ?? ''), 0, 100));
        if (strcasecmp($agency, 'SSS') === 0) {
            $agency = 'SSS';
        } elseif (preg_replace('/[\s-]+/u', '', mb_strtolower($agency)) === 'pagibig') {
            $agency = 'Pag-IBIG';
        }
        $accountCode = (string) ($in['account_code'] ?? '');
        $account = Db::one('SELECT account_code, name, type, is_cash FROM fin_accounts WHERE account_code = ? AND is_active = 1', [$accountCode]);
        $expectedAccountType = $category === 'Company' ? 'Asset' : 'Liability';
        $validAgency = $category === 'Company' ? $agency === 'None' : ($agency !== '' && $agency !== 'None');
        if ($name === '') {
            throw new RuleViolation(__('Loan type name is required.'));
        }
        if (! in_array($category, self::CATEGORIES, true) || ! $validAgency) {
            throw new RuleViolation(__('Choose a company or government loan type and a matching agency.'));
        }
        if (! $account || $account['type'] !== $expectedAccountType || ($category === 'Company' && (int) $account['is_cash'])) {
            throw new RuleViolation(($category === 'Company' ? __('Choose an active non-cash Asset receivable account for this loan type.') : __('Choose an active Liability account for this loan type.')));
        }
        if (Db::val('SELECT 1 FROM hr_loan_types WHERE name = ? AND loan_type_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A loan type with that name already exists.'));
        }
        if ($before) {
            $after = ['name' => $name, 'category' => $category, 'agency' => $agency, 'account_code' => $accountCode, 'is_active' => $active];
            Db::exec('UPDATE hr_loan_types SET name = ?, category = ?, agency = ?, account_code = ?, is_active = ? WHERE loan_type_id = ?', [...array_values($after), $id]);
            $this->audit->log('hr4.loan_type.update', ['loan_type_id' => $id], ['description' => 'Changed loan type '.$name, 'before' => $before, 'after' => $after]);

            return 'Loan type updated.';
        }
        $newId = (string) Str::uuid();
        Db::exec(
            'INSERT INTO hr_loan_types (loan_type_id, name, category, agency, account_code, is_active) VALUES (?, ?, ?, ?, ?, ?)',
            [$newId, $name, $category, $agency, $accountCode, $active]
        );
        $this->audit->log('hr4.loan_type.create', ['loan_type_id' => $newId, 'category' => $category, 'agency' => $agency, 'account_code' => $accountCode], ['description' => 'Added loan type '.$name]);

        return 'Loan type added.';
    }

    /**
     * Deletes an unused type, or deactivates one that loans use. Returns [flash type, message].
     *
     * @return array{string, string}
     */
    public function delete(string $id): array
    {
        $type = $this->find($id);
        if (! $type) {
            throw new RuleViolation(__('Loan type not found.'));
        }
        if ($this->usage($type['name'])) {
            Db::exec('UPDATE hr_loan_types SET is_active = 0 WHERE loan_type_id = ?', [$id]);
            $this->audit->log('hr4.loan_type.deactivate', ['loan_type_id' => $id], ['description' => 'Deactivated loan type '.$type['name'], 'before' => $type, 'after' => ['is_active' => 0]]);

            return ['info', 'This type is used by loan records, so it was deactivated instead of deleted.'];
        }
        Db::exec('DELETE FROM hr_loan_types WHERE loan_type_id = ?', [$id]);
        $this->audit->log('hr4.loan_type.delete', ['loan_type_id' => $id], ['description' => 'Deleted unused loan type '.$type['name'], 'before' => $type, 'after' => ['deleted' => true]]);

        return ['success', 'Loan type deleted.'];
    }

    /**
     * Every loan type with its account name and usage.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all('SELECT t.*, a.name AS account_name,
                              (SELECT COUNT(*) FROM employee_loans l WHERE l.loan_type = t.name) AS used
                         FROM hr_loan_types t JOIN fin_accounts a ON a.account_code = t.account_code
                        ORDER BY t.category, t.agency, t.name');
    }

    /**
     * Active accounts a loan type may post to (non-cash assets and liabilities), plus $keepCode's account when it is inactive.
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(?string $keepCode): array
    {
        $accounts = Db::all("SELECT account_code, name, type, is_active FROM fin_accounts WHERE is_active = 1 AND ((type = 'Asset' AND is_cash = 0) OR type = 'Liability') ORDER BY type, account_code");
        if ($keepCode !== null && ! in_array($keepCode, array_column($accounts, 'account_code'), true)) {
            $inactiveAccount = Db::one('SELECT account_code, name, type, is_active FROM fin_accounts WHERE account_code = ?', [$keepCode]);
            if ($inactiveAccount) {
                array_unshift($accounts, $inactiveAccount);
            }
        }

        return $accounts;
    }
}
