<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr1.php';
hr_require_any('recruitment.offer.create', 'recruitment.offer.approve');

$me = hr_me();
$scope = hr_scope('recruitment.offer.approve') === 'all' || hr_scope('recruitment.offer.create') === 'all' ? 'all' : 'department';
$where = $scope === 'all' ? '1 = 1' : 'jr.department_id = ?';
$params = $scope === 'all' ? [] : [$me['department_id'] ?? ''];
$status = hr_get('status');
if ($status !== '') {
    $where .= ' AND o.status = ?';
    $params[] = $status;
}
$offers = hr_all(
    "SELECT o.*, a.application_id, a.reference_no, CONCAT(ap.first_name, ' ', ap.last_name) AS applicant, p.title AS position_title,
            d.name AS department_name, u.username AS prepared_by
       FROM job_offers o
       JOIN applications a ON a.application_id = o.application_id
       JOIN applicants ap ON ap.applicant_id = a.applicant_id
       JOIN job_postings jp ON jp.posting_id = a.posting_id
       JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
       LEFT JOIN departments d ON d.department_id = jr.department_id
       LEFT JOIN positions p ON p.position_id = o.position_id
       LEFT JOIN " . hr_main() . ".users u ON u.user_id = o.created_by
      WHERE $where
      ORDER BY FIELD(o.status, 'Pending Approval', 'Sent', 'Accepted', 'Declined', 'Rejected', 'Withdrawn', 'Expired'), o.created_at DESC LIMIT 200",
    $params
);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Job offers'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Applicants', 'applicants'); ?>

<section class="hr-card">
  <div class="hr-card-title">Job offers <small>Offers need approval by someone other than the person who prepared them</small></div>
  <div class="hr-pills" style="margin-bottom:12px">
    <?php foreach (['' => 'All', 'Pending Approval' => 'Needs approval', 'Sent' => 'Sent', 'Accepted' => 'Accepted', 'Declined' => 'Declined'] as $value => $label): ?>
      <a class="hr-pill<?= $status === $value ? ' is-active' : '' ?>" href="<?= hr_e(hr_self($value === '' ? [] : ['status' => $value])) ?>"><?= hr_e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Applicant</th><th>Position</th><th>Salary</th><th>Start</th><th>Prepared by</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($offers as $o): ?>
    <tr>
      <td data-label="Applicant"><?= hr_e($o['applicant']) ?><br><small class="hr-muted"><?= hr_e($o['reference_no']) ?></small></td>
      <td data-label="Position"><?= hr_e($o['position_title']) ?><br><small class="hr-muted"><?= hr_e($o['department_name']) ?></small></td>
      <td data-label="Salary" class="hr-num"><?= hr_money($o['salary_amount']) ?></td>
      <td data-label="Start"><?= hr_date($o['start_date']) ?></td>
      <td data-label="Prepared by"><?= hr_e($o['prepared_by']) ?><br><small class="hr-muted"><?= hr_date($o['created_at']) ?></small></td>
      <td data-label="Status"><?= hr_badge($o['status']) ?></td>
      <td data-label=""><a class="ui-action<?= $o['status'] === 'Pending Approval' && $o['created_by'] !== $me['user_id'] ? ' ui-action-edit' : '' ?>"
             href="<?= hr_e(hr3_url('/applicants/application.php?id=' . rawurlencode($o['application_id']))) ?>"><?= $o['status'] === 'Pending Approval' && $o['created_by'] !== $me['user_id'] && hr_can('recruitment.offer.approve') ? 'Review' : 'Open' ?></a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$offers) echo hr_empty(7, 'No offers.'); ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
