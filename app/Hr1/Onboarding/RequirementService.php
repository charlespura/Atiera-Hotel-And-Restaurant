<?php

namespace App\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use Illuminate\Support\Facades\DB as LaravelDB;

final class RequirementService
{
    public const STATUSES = ['Submitted', 'Pending', 'Rejected', 'Verified', 'Waived'];

    public const DOCUMENTS = [
        'NBI' => 'NBI clearance',
        'SSS' => 'SSS number / E-1 form',
        'PhilHealth' => 'PhilHealth number / MDR',
        'PagIBIG' => 'Pag-IBIG MID number',
        'TIN' => 'TIN (BIR Form 1902 or ID)',
        'BirthCertificate' => 'PSA birth certificate',
        'Medical' => 'Medical certificate',
        'HealthCard' => 'Health card',
        'Diploma' => 'Diploma',
        'Photo' => '2x2 ID photo',
    ];

    public function __construct(private FieldCrypto $crypto, private AuditTrail $audit) {}

    /** @return array<string, int> */
    public function counts(): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach (Db::all(
            "SELECT d.status, COUNT(*) AS total
               FROM applicant_documents d
               JOIN applications a ON a.application_id = d.application_id
              WHERE a.stage NOT IN ('Rejected', 'Withdrawn')
              GROUP BY d.status",
        ) as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @return list<array<string, mixed>> */
    public function documents(string $status): array
    {
        $rows = Db::all(
            "SELECT d.*, a.application_id, a.reference_no, a.stage,
                    CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title
               FROM applicant_documents d
               JOIN applications a ON a.application_id = d.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
              WHERE d.status = ? AND a.stage NOT IN ('Rejected', 'Withdrawn')
              ORDER BY d.updated_at DESC",
            [$status],
        );

        foreach ($rows as &$row) {
            $row['id_number'] = $this->crypto->decrypt($row['id_number'] ?? null);
            $row['document_label'] = self::DOCUMENTS[$row['doc_type']] ?? $row['doc_type'];
        }
        unset($row);

        return $rows;
    }

    public function review(string $documentId, string $decision, string $remarks, User $user): string
    {
        $doc = Db::one(
            'SELECT d.*, a.stage FROM applicant_documents d
               JOIN applications a ON a.application_id = d.application_id
              WHERE d.document_id = ?',
            [$documentId],
        );
        if (! $doc) {
            throw new RuleViolation(__('Document not found.'));
        }

        $status = [
            'verify' => 'Verified',
            'reject' => 'Rejected',
            'waive' => 'Waived',
        ][$decision] ?? null;
        if (! $status) {
            throw new RuleViolation(__('Unknown decision.'));
        }
        if ($status === 'Verified' && ! $doc['file_path']) {
            throw new RuleViolation(__('Nothing was uploaded yet. Waive it or wait for the applicant.'));
        }
        if ($status === 'Rejected' && trim($remarks) === '') {
            throw new RuleViolation(__('Tell the applicant what to fix when rejecting a document.'));
        }
        if ($doc['stage'] === 'Hired') {
            throw new RuleViolation(__('Requirements cannot be changed after the applicant is hired.'));
        }

        LaravelDB::transaction(function () use ($documentId, $status, $remarks, $user): void {
            Db::exec(
                'UPDATE applicant_documents SET status = ?, remarks = ?, verified_by = ?, updated_at = CURRENT_TIMESTAMP WHERE document_id = ?',
                [$status, trim($remarks) !== '' ? mb_substr(trim($remarks), 0, 255) : null, $user->user_id, $documentId],
            );
        });
        $this->audit->log('hr1.requirement.'.strtolower($status), ['document_id' => $documentId]);

        return $status;
    }
}
