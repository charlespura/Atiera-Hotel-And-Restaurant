<?php

namespace Atiera\Hr1\Onboarding;

/**
 * HR1 Pre-employment requirements: the documents applicants send, for HR to verify, reject or waive
 * (hr1_review_document() in app/Support/hr1/hr1.php). Documents of rejected or withdrawn applications are left out.
 */
final class RequirementService
{
    public const STATUSES = ['Submitted', 'Pending', 'Rejected', 'Verified', 'Waived'];

    /** How many documents have each status: status => count. */
    public function counts(): array
    {
        return array_column(hr_all("SELECT d.status, COUNT(*) n FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id
                                     WHERE a.stage NOT IN ('Rejected','Withdrawn') GROUP BY d.status"), 'n', 'status');
    }

    /** The documents with $status, last changed first. */
    public function documents(string $status): array
    {
        return hr_all(
            "SELECT d.*, a.application_id, a.reference_no, a.stage, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, jp.title
               FROM applicant_documents d
               JOIN applications a ON a.application_id = d.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
              WHERE d.status = ? AND a.stage NOT IN ('Rejected','Withdrawn')
              ORDER BY d.updated_at DESC",
            [$status]
        );
    }
}
