<?php

namespace App\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Diagnostic Scheduling setup (legacy app/Hr4/Diagnostics/SetupService.php): partner clinic branches (the list the
 * scheduling form offers and the email the referral slip goes to), check-up packages, and the referral slip
 * signatories and email copies. Each change throws RuleViolation with the message to show.
 */
final class SetupService
{
    public const BRANCH_FIELDS = ['branch_id', 'code', 'name', 'region', 'contact_no', 'email', 'address', 'is_active'];

    public const SETTING_KEYS = ['signatory_employee', 'signatory_signature', 'alt_signatory_name', 'alt_signatory_title', 'alt_signature', 'cc_emails', 'clinic_inbox', 'bill_to'];

    public function __construct(private Diagnostics $diagnostics, private AuditTrail $audit, private UploadStore $uploads) {}

    /**
     * Adds a branch, or updates the one $in['branch_id'] names; returns the message to show.
     *
     * @param array<string, string> $in
     */
    public function saveBranch(array $in): string
    {
        $fields = ['code' => strtoupper(mb_substr($in['code'], 0, 20)), 'name' => mb_substr($in['name'], 0, 120), 'region' => mb_substr($in['region'], 0, 80),
            'contact_no' => mb_substr($in['contact_no'], 0, 40), 'email' => mb_substr(strtolower($in['email']), 0, 160), 'address' => mb_substr($in['address'], 0, 255)];
        if (in_array('', $fields, true)) {
            throw new RuleViolation(__('All branch fields are required: code, name, region, contact number, recipient email and address.'));
        }
        if (! preg_match('/^[A-Z0-9][A-Z0-9-]*$/', $fields['code'])) {
            throw new RuleViolation(__('Use letters, numbers and dashes for the branch code, e.g. CF-CUBAO.'));
        }
        if (! filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid recipient email; the referral slip is sent there.'));
        }
        $active = $in['is_active'] === '0' ? 0 : 1;
        $existing = $in['branch_id'] !== '' ? $this->branch($in['branch_id']) : null;
        try {
            if ($existing) {
                Db::exec(
                    'UPDATE diag_branches SET code = ?, name = ?, region = ?, contact_no = ?, email = ?, address = ?, is_active = ? WHERE branch_id = ?',
                    [...array_values($fields), $active, $existing['branch_id']],
                );
            } else {
                Db::exec(
                    'INSERT INTO diag_branches (code, name, region, contact_no, email, address, is_active, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [...array_values($fields), $active, (string) Str::uuid()],
                );
            }
        } catch (QueryException) {
            throw new RuleViolation(__('Another branch already uses the code :value1.', ['value1' => $fields['code']]));
        }
        $this->audit->log(
            $existing ? 'diagnostics.branch.update' : 'diagnostics.branch.create',
            $fields + ['active' => $active],
            $existing ? ['before' => array_intersect_key($existing, $fields + ['is_active' => 1]), 'after' => $fields + ['is_active' => $active]] : [],
        );

        return 'Branch '.$fields['name'].' saved. The scheduling form and auto-referral email use it right away.';
    }

    /** Turns a branch on or off; returns the message to show, or null if there is no such branch. */
    public function setActive(string $branchId, bool $activate): ?string
    {
        $branch = $this->branch($branchId);
        if (! $branch) {
            return null;
        }
        Db::exec('UPDATE diag_branches SET is_active = ? WHERE branch_id = ?', [$activate ? 1 : 0, $branch['branch_id']]);
        $waiting = (int) Db::val('SELECT COUNT(*) FROM diag_requests WHERE branch_id = ? AND status IN (?, ?)', [$branch['branch_id'], Diagnostics::FOR_APPROVAL, Diagnostics::PENDING]);
        $this->audit->log('diagnostics.branch.'.($activate ? 'activate' : 'deactivate'), ['code' => $branch['code'], 'name' => $branch['name']]);

        return $branch['name'].($activate ? ' is active again.' : ' is deactivated and no longer offered on the form.')
            .(! $activate && $waiting ? " $waiting open request(s) still use it: return them or change their clinic." : '');
    }

    /** Renames a package, replaces its tests (one per line) and turns it on or off. */
    public function savePackage(string $packageId, string $name, string $tests, bool $active): void
    {
        $package = Db::one('SELECT * FROM diag_packages WHERE package_id = ?', [$packageId]);
        $tests = implode("\n", Diagnostics::tests(mb_substr($tests, 0, 4000)));
        if (! $package || $name === '' || $tests === '') {
            throw new RuleViolation(__('Enter the package name and at least one test.'));
        }
        Db::exec(
            'UPDATE diag_packages SET name = ?, tests = ?, is_active = ? WHERE package_id = ?',
            [mb_substr($name, 0, 120), $tests, $active ? 1 : 0, $package['package_id']],
        );
        $this->audit->log('diagnostics.package.update', ['code' => $package['code'], 'name' => $name, 'tests' => count(Diagnostics::tests($tests))]);
    }

    /**
     * Saves the referral slip signatories (new signature images replace the old files) and the email settings.
     *
     * @param  array<string, UploadedFile|null>  $files  keyed signature / alt_signature
     * @param array<string, string> $in
     */
    public function saveSignatories(array $in, array $files): void
    {
        $signatory = $in['signatory_employee'];
        if ($signatory !== '' && ! $this->diagnostics->employee($signatory)) {
            throw new RuleViolation(__('Choose the signatory from the employee list.'));
        }
        $cc = Diagnostics::emailList($in['cc_emails']);
        if (! $cc) {
            throw new RuleViolation(__('Enter at least one HR email to copy on referral emails.'));
        }
        foreach (['signature' => 'signatory_signature', 'alt_signature' => 'alt_signature'] as $field => $key) {
            if (($files[$field] ?? null) instanceof UploadedFile) {
                $old = $this->diagnostics->setting($key);
                $this->diagnostics->saveSetting($key, $this->uploads->store($files[$field], 'diagnostics', ['png', 'jpg', 'jpeg'], 2097152));
                if ($old !== '' && $this->diagnostics->signaturePath($old)) {
                    $this->diagnostics->forget($old);
                }
            }
        }
        $this->diagnostics->saveSetting('signatory_employee', $signatory);
        $this->diagnostics->saveSetting('alt_signatory_name', mb_substr($in['alt_signatory_name'], 0, 120) ?: 'General Manager');
        $this->diagnostics->saveSetting('alt_signatory_title', mb_substr($in['alt_signatory_title'], 0, 160) ?: 'General Manager');
        $this->diagnostics->saveSetting('cc_emails', implode(', ', $cc));
        $this->diagnostics->saveSetting('clinic_inbox', implode(', ', Diagnostics::emailList($in['clinic_inbox'])));
        $this->diagnostics->saveSetting('bill_to', mb_substr($in['bill_to'], 0, 160) ?: 'ATIERA Hotel & Restaurant');
        $this->audit->log('diagnostics.settings.update', ['signatory_employee' => $signatory, 'cc_emails' => implode(', ', $cc)]);
    }

    /** @return array<string, mixed>|null */
    public function branch(string $branchId): ?array
    {
        return Db::one('SELECT * FROM diag_branches WHERE branch_id = ?', [$branchId]);
    }

    public function activeCount(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM diag_branches WHERE is_active = 1');
    }

    /**
     * Branches matching the search and the active / inactive filter, with how many requests each has.
     *
     * @return list<array<string, mixed>>
     */
    public function branches(string $search, string $statusFilter): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($search !== '') {
            $where[] = '(b.code LIKE ? OR b.name LIKE ? OR b.region LIKE ? OR b.address LIKE ?)';
            array_push($params, ...array_fill(0, 4, '%'.$search.'%'));
        }
        if ($statusFilter !== '') {
            $where[] = 'b.is_active = ?';
            $params[] = $statusFilter === 'active' ? 1 : 0;
        }

        return Db::all('SELECT b.*, (SELECT COUNT(*) FROM diag_requests r WHERE r.branch_id = b.branch_id) AS requests
                          FROM diag_branches b WHERE '.implode(' AND ', $where).' ORDER BY b.is_active DESC, b.name', $params);
    }

    /** @return list<mixed> */
    public function regions(): array
    {
        return array_column(Db::all('SELECT DISTINCT region FROM diag_branches ORDER BY region'), 'region');
    }

    /**
     * The stored signatory and email settings, by key.
     *
     * @return array<string, string>
     */
    public function settings(): array
    {
        $settings = [];
        foreach (self::SETTING_KEYS as $key) {
            $settings[$key] = $this->diagnostics->setting($key);
        }

        return $settings;
    }
}
