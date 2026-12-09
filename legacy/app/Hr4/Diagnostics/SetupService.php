<?php

namespace Atiera\Hr4\Diagnostics;

use mysqli_sql_exception;
use RuntimeException;

/**
 * Diagnostic Scheduling setup: partner clinic branches (the list the scheduling form offers and the email the
 * referral slip goes to), check-up packages, and the referral slip signatories and email copies.
 * Each change throws RuntimeException with the message to show.
 */
final class SetupService
{
    public const BRANCH_FIELDS = ['branch_id', 'code', 'name', 'region', 'contact_no', 'email', 'address', 'is_active'];

    public function __construct()
    {
        require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
    }

    /** Adds a branch, or updates the one $in['branch_id'] names; returns the message to show. */
    public function saveBranch(array $in): string
    {
        $fields = ['code' => strtoupper(mb_substr($in['code'], 0, 20)), 'name' => mb_substr($in['name'], 0, 120), 'region' => mb_substr($in['region'], 0, 80),
                   'contact_no' => mb_substr($in['contact_no'], 0, 40), 'email' => mb_substr(strtolower($in['email']), 0, 160), 'address' => mb_substr($in['address'], 0, 255)];
        if (in_array('', $fields, true)) {
            throw new RuntimeException('All branch fields are required: code, name, region, contact number, recipient email and address.');
        }
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]*$/', $fields['code'])) {
            throw new RuntimeException('Use letters, numbers and dashes for the branch code, e.g. CF-CUBAO.');
        }
        if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid recipient email; the referral slip is sent there.');
        }
        $active = $in['is_active'] === '0' ? 0 : 1;
        $existing = $in['branch_id'] !== '' ? $this->branch($in['branch_id']) : null;
        try {
            if ($existing) {
                hr_exec(
                    'UPDATE diag_branches SET code = ?, name = ?, region = ?, contact_no = ?, email = ?, address = ?, is_active = ? WHERE branch_id = ?',
                    [...array_values($fields), $active, $existing['branch_id']]
                );
            } else {
                hr_exec(
                    'INSERT INTO diag_branches (code, name, region, contact_no, email, address, is_active, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [...array_values($fields), $active, hr_uuid()]
                );
            }
        } catch (mysqli_sql_exception $error) {
            throw new RuntimeException('Another branch already uses the code ' . $fields['code'] . '.');
        }
        hr_audit(
            $existing ? 'diagnostics.branch.update' : 'diagnostics.branch.create',
            $fields + ['active' => $active],
            null,
            $existing ? ['before' => array_intersect_key($existing, $fields + ['is_active' => 1]), 'after' => $fields + ['is_active' => $active]] : []
        );

        return 'Branch ' . $fields['name'] . ' saved. The scheduling form and auto-referral email use it right away.';
    }

    /** Turns a branch on or off; returns the message to show, or null if there is no such branch. */
    public function setActive(string $branchId, bool $activate): ?string
    {
        $branch = $this->branch($branchId);
        if (!$branch) {
            return null;
        }
        $action = $activate ? 'activate' : 'deactivate';
        hr_exec('UPDATE diag_branches SET is_active = ? WHERE branch_id = ?', [$activate ? 1 : 0, $branch['branch_id']]);
        $waiting = (int) hr_val('SELECT COUNT(*) FROM diag_requests WHERE branch_id = ? AND status IN (?, ?)', [$branch['branch_id'], DIAG_FOR_APPROVAL, DIAG_PENDING]);
        hr_audit('diagnostics.branch.' . $action, ['code' => $branch['code'], 'name' => $branch['name']]);

        return $branch['name'] . ($activate ? ' is active again.' : ' is deactivated and no longer offered on the form.')
            . (!$activate && $waiting ? " $waiting open request(s) still use it: return them or change their clinic." : '');
    }

    /** Renames a package, replaces its tests (one per line) and turns it on or off. */
    public function savePackage(string $packageId, string $name, string $tests, bool $active): void
    {
        $package = hr_one('SELECT * FROM diag_packages WHERE package_id = ?', [$packageId]);
        $tests = implode("\n", diag_tests(mb_substr($tests, 0, 4000)));
        if (!$package || $name === '' || $tests === '') {
            throw new RuntimeException('Enter the package name and at least one test.');
        }
        hr_exec(
            'UPDATE diag_packages SET name = ?, tests = ?, is_active = ? WHERE package_id = ?',
            [mb_substr($name, 0, 120), $tests, $active ? 1 : 0, $package['package_id']]
        );
        hr_audit('diagnostics.package.update', ['code' => $package['code'], 'name' => $name, 'tests' => count(diag_tests($tests))]);
    }

    /**
     * Saves the referral slip signatories (and any new signature images, which replace the old files) and the
     * email settings. $in holds the form's text fields, $files the uploads keyed signature / alt_signature.
     */
    public function saveSignatories(array $in, array $files): void
    {
        $signatory = $in['signatory_employee'];
        if ($signatory !== '' && !hr_employee($signatory)) {
            throw new RuntimeException('Choose the signatory from the employee list.');
        }
        $cc = diag_email_list($in['cc_emails']);
        if (!$cc) {
            throw new RuntimeException('Enter at least one HR email to copy on referral emails.');
        }
        foreach (['signature' => 'signatory_signature', 'alt_signature' => 'alt_signature'] as $field => $key) {
            if (($files[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $old = diag_setting($key);
                diag_save_setting($key, hr_store_upload($files[$field], 'diagnostics', ['png', 'jpg', 'jpeg'], 2097152));
                if ($old !== '' && diag_signature_path($old)) {
                    @unlink(hr_private_path($old));
                }
            }
        }
        diag_save_setting('signatory_employee', $signatory);
        diag_save_setting('alt_signatory_name', mb_substr($in['alt_signatory_name'], 0, 120) ?: 'General Manager');
        diag_save_setting('alt_signatory_title', mb_substr($in['alt_signatory_title'], 0, 160) ?: 'General Manager');
        diag_save_setting('cc_emails', implode(', ', $cc));
        diag_save_setting('clinic_inbox', implode(', ', diag_email_list($in['clinic_inbox'])));
        diag_save_setting('bill_to', mb_substr($in['bill_to'], 0, 160) ?: 'ATIERA Hotel & Restaurant');
        hr_audit('diagnostics.settings.update', ['signatory_employee' => $signatory, 'cc_emails' => implode(', ', $cc)]);
    }

    public function branch(string $branchId): ?array
    {
        return hr_one('SELECT * FROM diag_branches WHERE branch_id = ?', [$branchId]);
    }

    public function activeCount(): int
    {
        return (int) hr_val('SELECT COUNT(*) FROM diag_branches WHERE is_active = 1');
    }

    /** Branches matching the search and the active / inactive filter, with how many requests each has. */
    public function branches(string $search, string $statusFilter): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(b.code LIKE ? OR b.name LIKE ? OR b.region LIKE ? OR b.address LIKE ?)';
            array_push($params, ...array_fill(0, 4, '%' . $search . '%'));
        }
        if ($statusFilter !== '') {
            $where[] = 'b.is_active = ?';
            $params[] = $statusFilter === 'active' ? 1 : 0;
        }

        return hr_all('SELECT b.*, (SELECT COUNT(*) FROM diag_requests r WHERE r.branch_id = b.branch_id) AS requests
                         FROM diag_branches b WHERE ' . implode(' AND ', $where) . ' ORDER BY b.is_active DESC, b.name', $params);
    }

    public function regions(): array
    {
        return hr_all('SELECT DISTINCT region FROM diag_branches ORDER BY region');
    }

    /** The stored signatory and email settings, by key. */
    public function settings(): array
    {
        $settings = [];
        foreach (['signatory_employee', 'signatory_signature', 'alt_signatory_name', 'alt_signatory_title', 'alt_signature', 'cc_emails', 'clinic_inbox', 'bill_to'] as $key) {
            $settings[$key] = diag_setting($key);
        }

        return $settings;
    }
}
