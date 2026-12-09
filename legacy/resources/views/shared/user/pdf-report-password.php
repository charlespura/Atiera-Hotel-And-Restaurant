<?php
/**
 * shared/user/pdf-report-password.php, drawn by app/Http/Controllers/Shared/User/PdfReportPasswordController.php.
 *
 * Values from the controller: $canManage, $default, $label, $levelTone, $levels, $module, $modules, $pages, $ready, $recent, $reports, $revealed.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Settings | Export Protection'); ?>
<link rel="stylesheet" href="<?= hr_e(app_url('/assets/css/hr-modules.css')) ?>">
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Settings | Export Protection', 'settings'); ?>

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
            <td data-label="Where"><small class="hr-muted"><?= $pages ? hr_e(implode(', ', array_map(static fn ($p) => app_audit_humanize(basename($p, '.php')), $pages))) : 'Report buttons on its own page' ?></small></td>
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
        <?php if (!$recent) {
            echo hr_empty(7, 'No exports yet.');
        } ?>
        </tbody></table></div>
      </section>
    <?php hr_shell_close(); ?>
</div>
</body>
</html>
