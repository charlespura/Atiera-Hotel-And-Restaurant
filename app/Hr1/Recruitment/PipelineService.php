<?php

namespace Atiera\Hr1\Recruitment;

/**
 * HR1 Applicant lists: the pipeline board (applications by stage) and the job offers list.
 *
 * Needs app/Support/hr1/hr1.php.
 */
final class PipelineService
{
    /**
     * Applications in the signed-in person's scope, newest first (at most 500), for posting $postingId (empty = all)
     * matching $search (name, reference number or email). Returns stage => [applications].
     */
    public function byStage(string $postingId, string $search): array
    {
        [$scopeSql, $scopeParams] = hr1_application_scope();
        $where = [$scopeSql];
        $params = $scopeParams;
        if ($postingId !== '') {
            $where[] = 'a.posting_id = ?';
            $params[] = $postingId;
        }
        if ($search !== '') {
            $where[] = "(CONCAT(ap.first_name, ' ', ap.last_name) LIKE ? OR a.reference_no LIKE ? OR ap.email LIKE ?)";
            array_push($params, "%$search%", "%$search%", "%$search%");
        }
        $rows = hr_all(
            "SELECT a.application_id, a.reference_no, a.stage, a.created_at, a.answers, CONCAT(ap.first_name, ' ', ap.last_name) AS name,
                    jp.title, d.name AS department_name
               FROM applications a
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
              WHERE " . implode(' AND ', $where) . '
              ORDER BY a.created_at DESC LIMIT 500',
            $params
        );
        $byStage = array_fill_keys([...HR1_OPEN_STAGES, 'Hired', 'Rejected', 'Withdrawn'], []);
        foreach ($rows as $row) {
            $byStage[$row['stage']][] = $row;
        }
        return $byStage;
    }

    /** Every posting, newest first, for the pipeline filter. */
    public function postings(): array
    {
        return hr_all("SELECT jp.posting_id, jp.title, jp.status FROM job_postings jp ORDER BY jp.created_at DESC");
    }

    /**
     * Job offers for everyone ($departmentId null) or one department, with status $status (empty = any), the ones
     * waiting for approval first.
     */
    public function offers(?string $departmentId, string $status): array
    {
        $where = $departmentId === null ? '1 = 1' : 'jr.department_id = ?';
        $params = $departmentId === null ? [] : [$departmentId];
        if ($status !== '') {
            $where .= ' AND o.status = ?';
            $params[] = $status;
        }
        return hr_all(
            "SELECT o.*, a.application_id, a.reference_no, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, p.title AS position_title,
                    d.name AS department_name, u.username AS prepared_by
               FROM job_offers o
               JOIN applications a ON a.application_id = o.application_id
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
               LEFT JOIN positions p ON p.position_id = o.position_id
               LEFT JOIN users u ON u.user_id = o.created_by
              WHERE $where
              ORDER BY FIELD(o.status, 'Pending Approval', 'Sent', 'Accepted', 'Declined', 'Rejected', 'Withdrawn', 'Expired'), o.created_at DESC",
            $params
        );
    }
}
