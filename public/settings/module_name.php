<?php
/**
 * Settings → System status (administrators). Replaces the old "Module Status" heartbeat list, which called a
 * module OFFLINE whenever nobody had opened its page for five minutes and compared MySQL times with PHP's clock.
 * It now shows, for all ten departments and the guest website: whether the database tables are installed (and
 * which SQL file to import), when something last changed (audit trail), email and Discord delivery, and the
 * .env settings a live server needs. Logic: app/Support/system_status.php.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/system_status.php';
require_once HR3_ROOT . '/app/Support/backup.php';

include HR3_ROOT . '/config/database/main.php';
$Main = $conn;

$departments = hr3_system_department_status($Main);
$email = hr3_system_email_status($Main);
$discord = hr3_system_discord_status($Main);
$settings = hr3_system_setting_checks();
$visits = hr3_system_page_visits($Main);
$backupHealth = backup_health();
$backupStatus = backup_status();
$backupFiles = backup_list();

$ready = count(array_filter($departments, static fn ($d) => $d['state'] === 'ready'));
$changesThisWeek = array_sum(array_column($departments, 'week_changes'));
// Email has a queue, so "ok" means it is really sending. Discord has none: "ok" only means it is set up without failures.
$deliveryLabel = ['ok' => ['Working', 'success'], 'warning' => ['Needs attention', 'warning'], 'off' => ['Not set up', 'neutral']];
$discordLabel = ['ok' => ['Set up', 'success']] + $deliveryLabel;
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Settings | System status</title>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
  <link rel="stylesheet" href="<?= hr3_url() ?>/assets/css/hr-modules.css">
  <style>
    .status-table td, .status-table th { vertical-align: top; }
    .status-dept { display: flex; gap: 10px; align-items: baseline; }
    .status-code { min-width: 48px; font-size: 12px; font-weight: 700; letter-spacing: .04em; color: var(--muted); }
    .status-files code { font-size: 12px; }
    .status-checks { list-style: none; margin: 0; padding: 0; display: grid; gap: 14px; }
    .status-checks li { display: grid; grid-template-columns: auto 1fr; gap: 4px 12px; align-items: start; }
    .status-checks p { grid-column: 2; margin: 0; font-size: 13px; color: var(--muted); }
    .status-visits summary { cursor: pointer; font-weight: 600; color: var(--text); }
    .status-delivery .hr-alert { margin-bottom: 14px; }
    @media (max-width: 1100px) { .status-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } .status-grid-2 { grid-template-columns: 1fr; } }
    @media (max-width: 640px) { .status-grid-4 { grid-template-columns: 1fr; } }
  </style>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<div class="flex h-full">
  <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4">Settings | System status</h2>
        <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
      </div>

      <?php include __DIR__ . '/../user/settingNavbar.php'; ?>

      <div class="hr-page" style="max-width:none;margin-top:24px">
        <section class="hr-grid hr-grid-4 status-grid-4" aria-label="Summary">
          <div class="hr-stat">
            <div class="hr-stat-label">Departments ready</div>
            <div class="hr-stat-value"><?= $ready ?> of <?= count($departments) ?></div>
            <div class="hr-stat-note"><?= $ready === count($departments) ? 'Every department is installed.' : (count($departments) - $ready) . ' need setup, see below.' ?></div>
          </div>
          <div class="hr-stat">
            <div class="hr-stat-label">Changes this week</div>
            <div class="hr-stat-value"><?= $changesThisWeek ?></div>
            <div class="hr-stat-note">Recorded in the audit trail.</div>
          </div>
          <?php foreach ([['Email', $email, $email['waiting'] . ' waiting · ' . $email['sent'] . ' sent this week', $deliveryLabel],
                          ['Discord', $discord, $discord['sent'] . ' sent this week', $discordLabel]] as [$label, $delivery, $note, $labels]):
              [$text, $tone] = $labels[$delivery['state']]; ?>
            <div class="hr-stat">
              <div class="hr-stat-label"><?= $label ?></div>
              <div class="hr-stat-value" style="font-size:22px"><span class="hr-badge hr-badge-<?= $tone ?>" style="font-size:14px;padding:4px 12px"><?= $text ?></span></div>
              <div class="hr-stat-note"><?= $e($note) ?></div>
            </div>
          <?php endforeach; ?>
        </section>

        <section class="hr-card">
          <h3 class="hr-card-title">Departments
            <small>Setup is checked against the database tables. Last change comes from the audit trail; viewing a page is not a change.</small>
          </h3>
          <div class="ui-table-scroll">
            <table class="ui-table status-table">
              <thead><tr><th>Department</th><th>Setup</th><th>Last change</th><th><span class="sr-only">Open</span></th></tr></thead>
              <tbody>
                <?php foreach ($departments as $d): ?>
                  <tr>
                    <td><div class="status-dept"><span class="status-code"><?= $e($d['code']) ?></span><strong><?= $e($d['name']) ?></strong></div></td>
                    <td>
                      <?php if ($d['state'] === 'ready'): ?>
                        <span class="hr-badge hr-badge-success">Ready</span>
                      <?php elseif ($d['state'] === 'setup'): ?>
                        <span class="hr-badge hr-badge-warning">Needs setup</span>
                        <div class="status-files hr-muted" style="margin-top:6px">Import <?php foreach ($d['files'] as $i => $file): ?><?= $i ? ', then ' : '' ?><code><?= $e($file) ?></code><?php endforeach; ?>.
                          Missing: <?= $e(implode(', ', $d['missing'])) ?>.</div>
                      <?php else: ?>
                        <span class="hr-badge hr-badge-danger">Unavailable</span>
                        <div class="hr-muted" style="margin-top:6px"><?= $e($d['error']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?= $e(hr3_status_ago($d['last_change'])) ?>
                      <?php if ($d['week_changes'] > 0): ?><div class="hr-muted"><?= (int) $d['week_changes'] ?> change<?= $d['week_changes'] === 1 ? '' : 's' ?> this week</div><?php endif; ?>
                    </td>
                    <td><?php if ($d['state'] === 'ready'): ?><a class="hr-link" href="<?= $e(hr3_url($d['page'])) ?>">Open</a><?php endif; ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="hr-card">
          <?php [$backupText, $backupBadge] = ['ok' => ['Protected', 'success'], 'warning' => ['Needs attention', 'warning'], 'off' => ['Not set up', 'neutral']][$backupHealth['state']];
                $lastTest = $backupStatus['restore_test'] ?? null; ?>
          <h3 class="hr-card-title">Database backups <span class="hr-badge hr-badge-<?= $backupBadge ?>"><?= $backupText ?></span>
            <small>Encrypted daily copies of <?= $e(backup_config()['db']) ?>; each one is restored into a test database to prove it works.</small></h3>
          <?php foreach ($backupHealth['messages'] as $message): ?>
            <div class="hr-alert hr-alert-warning" style="margin-bottom:10px"><?= $e($message) ?></div>
          <?php endforeach; ?>
          <dl class="hr-kv">
            <dt>Newest copy</dt><dd><?= $backupFiles ? $e(hr3_status_ago(time() - $backupFiles[0]['time']) . ' · ' . backup_size($backupFiles[0]['bytes'])) : 'None yet' ?></dd>
            <dt>Copies kept</dt><dd><?= count(array_filter($backupFiles, static fn ($f) => $f['folder'] === 'daily')) ?> daily (up to <?= BACKUP_KEEP_DAILY ?>) · <?= count(array_filter($backupFiles, static fn ($f) => $f['folder'] === 'weekly')) ?> weekly (up to <?= BACKUP_KEEP_WEEKLY ?>)</dd>
            <dt>Last restore test</dt><dd><?= $lastTest ? $e(($lastTest['ok'] ? 'Passed' : 'Failed') . ' · ' . hr3_status_ago(time() - (int) strtotime($lastTest['at'])) . ' · ' . $lastTest['tables'] . ' tables, ' . number_format((int) $lastTest['rows']) . ' rows') : 'Not run yet' ?></dd>
          </dl>
          <p class="hr-muted" style="margin:12px 0 0">Back up now, test a restore or download the newest copy on <a class="hr-link" href="system_health.php">Monitoring &amp; Maintenance</a>.
            Daily job: <code>php tools/cron/backup_database.php</code>.</p>
        </section>

        <div class="hr-grid hr-grid-2 status-grid-2">
          <section class="hr-card status-delivery">
            <h3 class="hr-card-title">Email and Discord delivery</h3>
            <h4 class="hr-section-title" style="margin-top:0">Email</h4>
            <?php if ($email['missing']): ?>
              <div class="hr-alert hr-alert-info">Add <?= $e(implode(', ', $email['missing'])) ?> to <code>.env</code> to send notification emails.</div>
            <?php elseif ($email['stuck']): ?>
              <div class="hr-alert hr-alert-warning"><?= (int) $email['waiting'] ?> notification<?= $email['waiting'] === 1 ? ' has' : 's have' ?> waited <?= $e(str_replace(' ago', '', hr3_status_ago($email['oldest_waiting']))) ?> for email.
                The scheduled job <code>tools/cron/email_notifications.php</code> is probably not running. You can send them now on <a class="hr-link" href="emailNotification.php">Email Settings</a>.</div>
            <?php endif; ?>
            <dl class="hr-kv">
              <dt>Waiting</dt><dd><?= (int) $email['waiting'] ?></dd>
              <dt>Sent this week</dt><dd><?= (int) $email['sent'] ?></dd>
              <dt>Failed this week</dt><dd><?= (int) $email['failed'] ?><?php if ($email['last_error']): ?> <span class="hr-muted">· last error: <?= $e(mb_strimwidth($email['last_error'], 0, 120, '…')) ?></span><?php endif; ?></dd>
              <dt>Last email</dt><dd><?= $e(hr3_status_ago($email['last_attempt'])) ?></dd>
            </dl>
            <h4 class="hr-section-title">Discord</h4>
            <?php if (!$discord['configured']): ?>
              <div class="hr-alert hr-alert-info">Add DISCORD_BOT_TOKEN to <code>.env</code> to send shift and schedule messages on Discord.</div>
            <?php endif; ?>
            <dl class="hr-kv">
              <dt>Sent this week</dt><dd><?= (int) $discord['sent'] ?></dd>
              <dt>Failed this week</dt><dd><?= (int) $discord['failed'] ?></dd>
              <dt>Last message</dt><dd><?= $e(hr3_status_ago($discord['last_attempt'])) ?></dd>
            </dl>
          </section>

          <section class="hr-card">
            <h3 class="hr-card-title">Server settings <small>From .env. Values are never shown.</small></h3>
            <ul class="status-checks">
              <?php foreach ($settings as [$label, $ok, $note]): ?>
                <li>
                  <span class="hr-badge hr-badge-<?= $ok ? 'success' : 'danger' ?>"><?= $ok ? 'OK' : 'Fix' ?></span>
                  <strong><?= $e($label) ?></strong>
                  <p><?= $e($note) ?></p>
                </li>
              <?php endforeach; ?>
            </ul>
            <p class="hr-muted" style="margin:18px 0 0">Disk, memory, database connections and backups are on <a class="hr-link" href="system_health.php">Monitoring &amp; Maintenance</a>.</p>
          </section>
        </div>

        <details class="hr-card status-visits">
          <summary>HR3 page visits</summary>
          <p class="hr-muted" style="margin:12px 0">When each older HR3 page was last opened by anyone. This is information only: a page nobody opened recently still works.</p>
          <div class="ui-table-scroll">
            <table class="ui-table">
              <thead><tr><th>Page</th><th>Last opened</th></tr></thead>
              <tbody>
                <?php foreach ($visits as [$name, $age]): ?>
                  <tr><td><?= $e($name) ?></td><td><?= $e(hr3_status_ago($age)) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$visits): ?><tr><td colspan="2" class="hr-empty">No page visits recorded yet.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </details>
      </div>
    </main>
  </div>
</div>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
