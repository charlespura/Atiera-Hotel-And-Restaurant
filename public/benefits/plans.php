<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('benefits.manage');

$me = hr_me();

$formError = '';
$formValues = [];
$formPlanId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'save_plan') {
        $formPlanId = hr_in('plan_id');
        foreach (['name', 'provider', 'type', 'coverage', 'employee_share', 'employer_share'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_active'] = isset($_POST['is_active']);
    }
    try {
        if ($action === 'save_plan') {
            if (hr_in('name') === '') {
                throw new RuntimeException('Enter a plan name.');
            }
            $planId = hr_in('plan_id');
            $type = hr_in('type');
            $existingType = $planId !== '' ? hr_val('SELECT type FROM benefit_plans WHERE plan_id = ?', [$planId]) : null;
            if (!hr_val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND (is_active = 1 OR name = ?)', [$type, $existingType ?? ''])) {
                throw new RuntimeException('Choose an active benefit type.');
            }
            $values = [hr_in('name'), hr_in('provider') ?: null, $type,
                hr_in('coverage') ?: null, max(0, hr_num('employee_share')), max(0, hr_num('employer_share')), isset($_POST['is_active']) ? 1 : 0];
            if ($planId !== '') {
                hr_exec('UPDATE benefit_plans SET name = ?, provider = ?, type = ?, coverage = ?, employee_share = ?, employer_share = ?, is_active = ? WHERE plan_id = ?', [...$values, $planId]);
            } else {
                hr_exec('INSERT INTO benefit_plans (name, provider, type, coverage, employee_share, employer_share, is_active, plan_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
            }
            hr_flash('success', 'Plan saved.');
        }
        if (in_array($action, ['approve', 'reject', 'cancel'], true)) {
            $row = hr_one('SELECT b.*, e.user_id, p.name FROM benefit_enrollments b JOIN employees e ON e.employee_id = b.employee_id JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.enrollment_id = ?', [hr_in('enrollment_id')]);
            if ($row) {
                $status = ['approve' => 'Active', 'reject' => 'Rejected', 'cancel' => 'Cancelled'][$action];
                hr_exec('UPDATE benefit_enrollments SET status = ?, decided_by = ?, decided_at = NOW() WHERE enrollment_id = ?', [$status, $me['user_id'], $row['enrollment_id']]);
                if ($row['user_id']) {
                    hr_notify('employee', $row['user_id'], null, 'benefit_enrollments', $row['enrollment_id'], 'Benefit enrollment ' . strtolower($status), $row['name'] . ' is now ' . strtolower($status) . '.');
                }
                hr_flash('success', 'Enrollment ' . strtolower($status) . ($status === 'Active' ? '. The employee share is deducted from the next payroll.' : '.'));
            }
        }
        if ($action === 'enroll') {
            if (hr_in('employee_id') === '' || hr_in('plan_id') === '') {
                throw new RuntimeException('Choose an employee and a plan.');
            }
            hr_exec(
                "INSERT INTO benefit_enrollments (enrollment_id, plan_id, employee_id, dependents, status, decided_by, decided_at) VALUES (?, ?, ?, ?, 'Active', ?, NOW())
                     ON DUPLICATE KEY UPDATE status = 'Active', dependents = VALUES(dependents), decided_by = VALUES(decided_by), decided_at = NOW()",
                [hr_uuid(), hr_in('plan_id'), hr_in('employee_id'), max(0, (int) hr_in('dependents')), $me['user_id']]
            );
            hr_flash('success', 'Employee enrolled.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save_plan') {
            $formError = 'A plan with that name already exists.';
        } else {
            hr_flash('danger', 'A plan with that name already exists.');
        }
    } catch (RuntimeException $error) {
        if ($action === 'save_plan') {
            $formError = $error->getMessage();
        } else {
            hr_flash('danger', $error->getMessage());
        }
    }
    if ($action !== 'save_plan' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$plans = hr_all("SELECT p.*, (SELECT COUNT(*) FROM benefit_enrollments b WHERE b.plan_id = p.plan_id AND b.status = 'Active') AS members FROM benefit_plans p ORDER BY p.is_active DESC, p.name");
$benefitTypes = array_column(hr_all('SELECT name FROM hr_benefit_types WHERE is_active = 1 ORDER BY name'), 'name');
$enrollments = hr_all("SELECT b.*, p.name AS plan_name, p.employee_share, CONCAT(e.first_name, ' ', e.last_name) AS employee FROM benefit_enrollments b
                        JOIN benefit_plans p ON p.plan_id = b.plan_id JOIN employees e ON e.employee_id = b.employee_id
                       ORDER BY b.status = 'Pending' DESC, b.requested_at DESC");
$editing = $formPlanId !== '' ? hr_one('SELECT * FROM benefit_plans WHERE plan_id = ?', [$formPlanId]) : (!hr_is_post() && hr_get('edit') !== '' ? hr_one('SELECT * FROM benefit_plans WHERE plan_id = ?', [hr_get('edit')]) : null);
$planForm = $formValues ?: ($editing ?? []);
$planTypes = $benefitTypes;
if (!empty($planForm['type']) && !in_array($planForm['type'], $planTypes, true)) {
    $planTypes[] = $planForm['type'];
}
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$planValues = static fn (array $p): array => ['plan_id' => $p['plan_id'] ?? '', 'name' => $p['name'] ?? '', 'provider' => $p['provider'] ?? '',
    'type' => $p['type'] ?? ($benefitTypes[0] ?? ''), 'coverage' => $p['coverage'] ?? '', 'employee_share' => (string) ($p['employee_share'] ?? '0'),
    'employer_share' => (string) ($p['employer_share'] ?? '0'), 'is_active' => (int) ($p['is_active'] ?? 1)];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Benefit plans'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Benefits', 'benefits'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">HMO and benefit plans <small>Employee share is deducted from payroll (half per semi-monthly payslip)</small></div><button class="ui-button ui-button-primary" type="button" id="addPlanButton"<?= hr_edit_attrs('planModal', 'Add plan', $planValues([])) ?>>Add plan</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Plan</th><th>Type</th><th class="hr-num">Employee / employer per month</th><th>Members</th><th></th></tr></thead><tbody>
      <?php foreach ($plans as $p): ?>
        <tr><td data-label="Plan"><strong><?= hr_e($p['name']) ?></strong> <?= $p['is_active'] ? '' : hr_badge('Archived') ?><br><small class="hr-muted"><?= hr_e($p['provider']) ?> · <?= hr_e($p['coverage']) ?></small></td>
          <td data-label="Type"><?= hr_e($p['type']) ?></td><td data-label="Shares" class="hr-num"><?= hr_money($p['employee_share']) ?> / <?= hr_money($p['employer_share']) ?></td>
          <td data-label="Members"><?= (int) $p['members'] ?></td><td data-label=""><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($p['name']) ?>" title="Edit <?= hr_e($p['name']) ?>"<?= hr_edit_attrs('planModal', 'Edit plan: ' . $p['name'], $planValues($p)) ?>></button></td></tr>
      <?php endforeach; ?>
      <?php if (!$plans) {
          echo hr_empty(5, 'No plans yet.');
      } ?>
      </tbody></table></div>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Enrollments</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Plan</th><th>Dependents</th><th>Requested</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($enrollments as $b): ?>
        <tr><td data-label="Employee"><?= hr_e($b['employee']) ?></td><td data-label="Plan"><?= hr_e($b['plan_name']) ?></td><td data-label="Dependents"><?= (int) $b['dependents'] ?></td>
          <td data-label="Requested"><?= hr_date($b['requested_at']) ?></td><td data-label="Status"><?= hr_badge($b['status']) ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="enrollment_id" value="<?= hr_e($b['enrollment_id']) ?>">
            <?php if ($b['status'] === 'Pending'): ?><button class="ui-action ui-action-approve" name="action" value="approve">Approve</button><button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            <?php elseif ($b['status'] === 'Active'): ?><button class="ui-action" name="action" value="cancel">Cancel</button><?php endif; ?></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$enrollments) {
          echo hr_empty(6, 'No enrollments yet.');
      } ?>
      </tbody></table></div>
    </section>
  </div>
  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Enroll an employee</div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="enroll">
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
        <label class="hr-field"><span>Plan</span><select name="plan_id" required><?= hr_options_map(array_column(array_filter($plans, static fn ($p) => $p['is_active']), 'name', 'plan_id'), null, true) ?></select></label>
        <label class="hr-field"><span>Dependents</span><input type="number" name="dependents" min="0" max="10" value="0"></label>
        <button class="ui-button ui-button-primary" type="submit">Enroll (active now)</button>
      </form>
    </section>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php hr_edit_modal_open('planModal', $formPlanId !== '' || ($editing && !empty($editing['plan_id'])) ? 'Edit plan: ' . ($planForm['name'] ?? '') : 'Add plan', $formError !== '' || is_array($editing), $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_plan"><input type="hidden" name="plan_id" id="plan_id" value="<?= hr_e($formPlanId ?: ($editing['plan_id'] ?? '')) ?>">
  <label class="hr-field"><span>Name</span><input name="name" id="plan_name" required maxlength="128" value="<?= hr_e($planForm['name'] ?? '') ?>"></label>
  <div class="hr-form-row"><label class="hr-field"><span>Provider</span><input name="provider" id="plan_provider" maxlength="128" value="<?= hr_e($planForm['provider'] ?? '') ?>"></label>
    <label class="hr-field"><span>Type<?php if (hr_can('benefits.manage') && hr_scope('benefits.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/benefits/types.php')) ?>">Manage types</a><?php endif; ?></span><select name="type" id="plan_type" required><?= hr_options($planTypes, $planForm['type'] ?? ($benefitTypes[0] ?? '')) ?></select>
      <?php if (!$benefitTypes): ?><small>No active types are configured.</small><?php endif; ?></label></div>
  <label class="hr-field"><span>Coverage</span><textarea name="coverage" id="plan_coverage" rows="2"><?= hr_e($planForm['coverage'] ?? '') ?></textarea></label>
  <div class="hr-form-row"><label class="hr-field"><span>Employee share / month</span><input type="number" step="0.01" min="0" name="employee_share" id="plan_employee_share" value="<?= hr_e($planForm['employee_share'] ?? '0') ?>"></label>
    <label class="hr-field"><span>Employer share / month</span><input type="number" step="0.01" min="0" name="employer_share" id="plan_employer_share" value="<?= hr_e($planForm['employer_share'] ?? '0') ?>"></label></div>
  <label class="hr-check"><input type="checkbox" name="is_active" id="plan_is_active" value="1" <?= array_key_exists('is_active', $formValues) ? ($formValues['is_active'] ? 'checked' : '') : (($planForm['is_active'] ?? 1) ? 'checked' : '') ?>> Open for enrollment</label>
  <?= hr_edit_modal_footer(hr_self(), 'Save') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
