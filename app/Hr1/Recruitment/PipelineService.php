<?php

namespace App\Hr1\Recruitment;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Me;

/** HR1 applicant pipeline: stage buckets filtered to the user's all, department, or interview-panel scope. */
final class PipelineService
{
    private const OPEN_STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer'];
    private const CLOSED_STAGES = ['Hired', 'Rejected', 'Withdrawn'];

    public function __construct(private Access $access)
    {
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function byStage(User $user, string $postingId, string $search): array
    {
        $me = Me::of($user);
        $panel = 'EXISTS (
            SELECT 1 FROM interviews i
            JOIN interview_panel ip ON ip.interview_id = i.interview_id
            WHERE i.application_id = a.application_id AND ip.employee_id = ?
        )';
        $scope = $this->access->scope($user, 'recruitment.application.view');

        if ($scope === 'all') {
            $where = ['1 = 1'];
            $params = [];
        } elseif ($scope === 'department') {
            $where = ['(jr.department_id = ? OR ' . $panel . ')'];
            $params = [$me['department_id'] ?? '', $me['employee_id'] ?? ''];
        } elseif ($scope === 'own') {
            $where = [$panel];
            $params = [$me['employee_id'] ?? ''];
        } else {
            $where = ['1 = 0'];
            $params = [];
        }

        if ($postingId !== '') {
            $where[] = 'a.posting_id = ?';
            $params[] = $postingId;
        }
        if ($search !== '') {
            $where[] = "(CONCAT(ap.first_name, ' ', ap.last_name) LIKE ? OR a.reference_no LIKE ? OR ap.email LIKE ?)";
            array_push($params, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
        }

        $rows = Db::all(
            'SELECT a.application_id, a.reference_no, a.stage, a.created_at, a.answers,
                    CONCAT(ap.first_name, \' \', ap.last_name) AS name, jp.title, d.name AS department_name
               FROM applications a
               JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id
               JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN departments d ON d.department_id = jr.department_id
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY a.created_at DESC LIMIT 500',
            $params,
        );

        $byStage = array_fill_keys([...self::OPEN_STAGES, ...self::CLOSED_STAGES], []);
        foreach ($rows as $row) {
            if (!array_key_exists($row['stage'], $byStage)) {
                continue;
            }
            $answers = json_decode((string) $row['answers'], true);
            $row['has_knockout_flags'] = !empty($answers['knockout_flags']);
            unset($row['answers']);
            $byStage[$row['stage']][] = $row;
        }

        return $byStage;
    }

    /** @return list<array{posting_id: string, title: string, status: string}> */
    public function postings(): array
    {
        return Db::all('SELECT posting_id, title, status FROM job_postings ORDER BY created_at DESC');
    }
}
