<?php
/**
 * Settings > Export protection (formerly "PDF Report Passwords").
 * Admins choose, per report, whether exported PDF / Excel / CSV files get a one-time password,
 * and can look up the password of a recent export. Fixed shared passwords are no longer used.
 * See app/Support/export.php and docs/report-exports.md.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
require_once HR3_ROOT . '/app/Support/export.php';

$canManage = hr_has_role('Super Admin', 'Admin');
$reports = hr_export_reports();
$ready = true;
$revealed = null;

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canManage) {
        hr_forbidden('Only administrators can change export protection.');
    }
    try {
        if (hr_in('action') === 'save') {
            $changed = [];
            foreach ((array) ($_POST['level'] ?? []) as $key => $level) {
                if (!isset($reports[$key]) || !isset(HR_EXPORT_LEVELS[$level])) {
                    continue;
                }
                $before = hr_export_level($key);
                if ($before === $level) {
                    continue;
                }
                hr_export_sql('INSERT INTO report_export_settings (report_key, protection, updated_by) VALUES (?, ?, ?)
                               ON DUPLICATE KEY UPDATE protection = VALUES(protection), updated_by = VALUES(updated_by)', [$key, $level, $_SESSION['user_id']]);
                $changed[$reports[$key][0]] = ['from' => HR_EXPORT_LEVELS[$before], 'to' => HR_EXPORT_LEVELS[$level]];
            }
            if ($changed) {
                hr_audit('export.settings.update', ['changes' => $changed], null,
                    ['description' => 'Changed export protection for ' . implode(', ', array_keys($changed))]);
                hr_flash('success', 'Export protection saved for ' . count($changed) . ' report(s).');
            } else {
                hr_flash('info', 'Nothing changed.');
            }
            hr_redirect(hr_self());
        }
        if (hr_in('action') === 'reveal') {
            $rows = hr_export_sql('SELECT export_id, report_label, exported_by_name, password_encrypted FROM report_exports WHERE export_id = ?', [hr_in('export_id')]);
            if ($rows && $rows[0]['password_encrypted']) {
                $revealed = ['id' => $rows[0]['export_id'], 'label' => $rows[0]['report_label'], 'by' => $rows[0]['exported_by_name'],
                    'password' => hr_decrypt($rows[0]['password_encrypted'])];
                hr_audit('export.password.view', ['export_id' => $rows[0]['export_id']], null,
                    ['description' => 'Looked up the password of ' . $rows[0]['export_id'] . ' (' . $rows[0]['report_label'] . ', exported by ' . $rows[0]['exported_by_name'] . ')']);
            }
        }
    } catch (Throwable $error) {
        error_log('Export protection page: ' . $error->getMessage());
        hr_flash('danger', 'Could not save. Import database/migrations/20261124_export_protection.sql first.');
        hr_redirect(hr_self());
    }
}

$levels = [];
$recent = [];
try {
    foreach (hr_export_sql('SELECT report_key, protection FROM report_export_settings') as $row) {
        $levels[$row['report_key']] = $row['protection'];
    }
    $search = hr_get('q');
    $recent = hr_export_sql("SELECT export_id, report_label, format, protection, row_count, exported_by_name, created_at, download_count,
                                    password_encrypted IS NOT NULL AS has_password, file_path IS NOT NULL AND expires_at > NOW() AS available
                               FROM report_exports
                              WHERE (? = '' OR export_id LIKE ? OR report_label LIKE ? OR exported_by_name LIKE ?)
                              ORDER BY created_at DESC LIMIT 100", [$search, "%$search%", "%$search%", "%$search%"]);
} catch (Throwable $error) {
    $ready = false;
}
$modules = ['HR1' => 'HR1 · Talent acquisition', 'HR2' => 'HR2 · Development', 'HR3' => 'HR3 · Operations', 'HR4' => 'HR4 · Payroll & HCM',
    'ESS' => 'Self-service', 'ADM' => 'Administrative', 'CORE1' => 'CORE1 · Hotel', 'CORE2' => 'CORE2 · Restaurant', 'LOG1' => 'LOG1 · Logistics', 'LOG2' => 'LOG2 · Fleet', 'FIN' => 'FIN · Financials', 'SYS' => 'System'];
$levelTone = ['none' => 'neutral', 'password' => 'info', 'confirm' => 'purple'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Settings | Export Protection</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="<?= hr_e(hr3_url('/assets/css/hr-modules.css')) ?>">
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4 hr-page">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Settings | Export Protection</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>
      <?php include __DIR__ . '/settingNavbar.php'; ?>
      <?php hr_render_flashes(); ?>

      <?php if (!$ready): ?>
        <div class="hr-alert hr-alert-warning">Import <strong>database/migrations/20261124_export_protection.sql</strong> to use export protection.
          Until then every report uses its default level below.</div>
      <?php endif; ?>

      <?php if ($revealed): ?>
        <div class="hr-alert hr-alert-info" role="status">Password of <strong><?= hr_e($revealed['id']) ?></strong>
          (<?= hr_e($revealed['label']) ?>, exported by <?= hr_e($revealed['by']) ?>):
          <code style="font-size:18px;letter-spacing:.06em"><?= hr_e($revealed['password'] ?? 'could not be decrypted') ?></code>
          <br><small>This lookup was recorded in the audit trail.</small></div>
      <?php endif; ?>

      <section class="hr-card">
        <div class="hr-card-title">How exports are protected</div>
        <ul style="margin:0;padding-left:18px;line-height:1.7">
          <li><strong>One-time password:</strong> every exported file gets its own new password, shown once to the person exporting it.
            Sharing it opens only that one file, never anyone's account.</li>
          <li><strong>Confirm identity:</strong> the person also re-enters their own login password first (valid for 10 minutes).</li>
          <li>PDF files are locked directly. Excel and CSV files come inside a ZIP locked with AES-256 (open with 7-Zip, WinRAR, The Unarchiver or Keka).</li>
          <li>Every file shows "Confidential", its export ID and who exported it. Every export is in the audit trail.</li>
        </ul>
      </section>

      <form method="post" class="hr-card">
        <?= hr_csrf_field() ?><input type="hidden" name="action" value="save">
        <div class="hr-card-title">Protection per report <small><?= $canManage ? 'Changes apply to the next export' : 'Only administrators can change these' ?></small></div>
        <div class="ui-table-scroll"><table class="ui-table" data-no-export><thead><tr><th>Report</th><th>Module</th><th>Where</th><th>Protection</th></tr></thead><tbody>
        <?php foreach ($reports as $key => [$label, $module, $default, $pages]): $current = $levels[$key] ?? $default; ?>
          <tr>
            <td data-label="Report"><strong><?= hr_e($label) ?></strong><?= $current !== $default ? '<br><small class="hr-muted">Default: ' . hr_e(HR_EXPORT_LEVELS[$default]) . '</small>' : '' ?></td>
            <td data-label="Module"><?= hr_e($modules[$module] ?? $module) ?></td>
            <td data-label="Where"><small class="hr-muted"><?= $pages ? hr_e(implode(', ', array_map(static fn ($p) => hr3_audit_humanize(basename($p, '.php')), $pages))) : 'Report buttons on its own page' ?></small></td>
            <td data-label="Protection">
              <?php if ($canManage): ?>
                <select class="hr-input" name="level[<?= hr_e($key) ?>]" aria-label="Protection for <?= hr_e($label) ?>"><?= hr_options_map(HR_EXPORT_LEVELS, $current) ?></select>
              <?php else: ?><span class="hr-badge hr-badge-<?= $levelTone[$current] ?>"><?= hr_e(HR_EXPORT_LEVELS[$current]) ?></span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ($canManage): ?><div style="margin-top:14px"><button class="ui-button ui-button-primary" type="submit">Save protection</button></div><?php endif; ?>
      </form>

      <section class="hr-card">
        <div class="hr-card-title" style="display:flex;flex-wrap:wrap;gap:8px;justify-content:space-between;align-items:center">
          <span>Recent exports <small>Last 100 · locked files can be downloaded by their creator for <?= HR_EXPORT_HOURS ?> hours</small></span>
          <form method="get" class="hr-inline-form"><input class="hr-input" name="q" value="<?= hr_e(hr_get('q')) ?>" placeholder="Export ID, report or name"><button class="ui-action">Search</button></form>
        </div>
        <div class="ui-table-scroll"><table class="ui-table" data-no-export><thead><tr><th>Export ID</th><th>Report</th><th>Exported by</th><th>When</th><th>File</th><th>Protection</th><th></th></tr></thead><tbody>
        <?php foreach ($recent as $row): ?>
          <tr>
            <td data-label="Export ID"><code><?= hr_e($row['export_id']) ?></code></td>
            <td data-label="Report"><?= hr_e($row['report_label']) ?></td>
            <td data-label="Exported by"><?= hr_e($row['exported_by_name']) ?></td>
            <td data-label="When"><?= hr_e(hr_datetime($row['created_at'])) ?></td>
            <td data-label="File"><?= hr_e(strtoupper($row['format'])) ?><?= $row['row_count'] !== null ? ' · ' . (int) $row['row_count'] . ' rows' : '' ?>
              <br><small class="hr-muted"><?= (int) $row['download_count'] ?> download(s)<?= $row['has_password'] && !$row['available'] ? ' · file removed' : '' ?></small></td>
            <td data-label="Protection"><span class="hr-badge hr-badge-<?= $levelTone[$row['protection']] ?? 'neutral' ?>"><?= hr_e(HR_EXPORT_LEVELS[$row['protection']] ?? $row['protection']) ?></span></td>
            <td data-label="">
              <?php if ($canManage && $row['has_password']): ?>
                <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reveal"><input type="hidden" name="export_id" value="<?= hr_e($row['export_id']) ?>">
                  <button class="ui-action" data-ui-confirm="Show the password of <?= hr_e($row['export_id']) ?>?" data-ui-confirm-message="Use this only when the person who received the file lost the password. The lookup is recorded in the audit trail." data-ui-confirm-accept="Show password" data-ui-confirm-tone="primary">Show password</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$recent) echo hr_empty(7, 'No exports yet.'); ?>
        </tbody></table></div>
      </section>
    </main>
  </div>
</div>
</body>
</html>
