<?php
/**
 * hr3/leave/calendar.php, drawn by app/Http/Controllers/Hr3/Leave/CalendarController.php.
 *
 * Values from the controller: $all, $blackouts, $byDate, $departmentId, $departments, $first, $headcount, $holidays, $last, $limit, $month, $next, $previous, $query.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave calendar'); ?>
<style>
  .leave-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
  .leave-cal-head { font-size: 12px; font-weight: 700; color: var(--muted); text-align: center; padding: 4px 0; }
  .leave-cal-day { min-height: 110px; border: 1px solid var(--border); border-radius: 10px; padding: 6px; background: var(--surface); display: flex; flex-direction: column; gap: 4px; min-width: 0; }
  .leave-cal-day.is-out { visibility: hidden; }
  .leave-cal-day.is-blackout { border-color: var(--danger-border); background: color-mix(in srgb, var(--danger-bg) 45%, var(--surface)); }
  .leave-cal-day.is-today { outline: 2px solid var(--accent); outline-offset: -1px; }
  .leave-cal-date { display: flex; justify-content: space-between; gap: 4px; font-size: 12px; font-weight: 700; color: var(--text); }
  .leave-cal-count { font-weight: 600; color: var(--muted); }
  .leave-cal-count.is-high { color: var(--warning-text); }
  .leave-chip { font-size: 11px; line-height: 1.3; padding: 2px 6px; border-radius: 6px; background: var(--info-bg); color: var(--info-text); border: 1px solid var(--info-border);
                white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .leave-chip.is-pending { background: transparent; border-style: dashed; }
  .leave-cal-note { font-size: 11px; color: var(--muted); }
  @media (max-width: 760px) { .leave-cal { grid-template-columns: minmax(0, 1fr); } .leave-cal-head, .leave-cal-day.is-out { display: none; } .leave-cal-day { min-height: 0; } }
</style>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Month</span><input type="month" name="month" value="<?= hr_e($month) ?>" onchange="this.form.submit()"></label>
    <?php if ($all): ?>
      <label class="hr-field"><span>Department</span><select name="department" onchange="this.form.submit()"><option value="">Everyone</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>" <?= $departmentId === $d['department_id'] ? 'selected' : '' ?>><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <div class="hr-actions"><a class="ui-action" href="<?= hr_e($query($previous)) ?>">← <?= hr_e(date('M', strtotime("$previous-01"))) ?></a>
      <a class="ui-action" href="<?= hr_e($query($next)) ?>"><?= hr_e(date('M', strtotime("$next-01"))) ?> →</a></div>
  </form>
  <p class="hr-muted" style="margin:10px 0 0">Solid = approved, dashed = waiting for approval. Each day shows how many of the <?= $headcount ?> <?= $departmentId !== '' ? 'in the department' : 'staff' ?> are off;
    it turns amber above <?= hr_e(rtrim(rtrim(number_format($limit, 1), '0'), '.')) ?>%. Red days are blackout dates.</p>
</section>

<?php if ($blackouts): ?>
  <div class="hr-alert hr-alert-warning">Blackout dates this month: <?= hr_e(implode('; ', array_map(static fn (array $b): string => $b['name'] . ' (' . hr3n_dates_text($b['start_date'], $b['end_date']) . ')', $blackouts))) ?>.
    Planned leave cannot be filed then.</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title"><?= hr_e(date('F Y', strtotime($first))) ?></div>
  <div class="leave-cal">
    <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $day): ?><div class="leave-cal-head"><?= $day ?></div><?php endforeach; ?>
    <?php for ($i = 1; $i < (int) date('N', strtotime($first)); $i++): ?><div class="leave-cal-day is-out" aria-hidden="true"></div><?php endfor; ?>
    <?php for ($d = strtotime($first); $d <= strtotime($last); $d = strtotime('+1 day', $d)):
        $date = date('Y-m-d', $d);
        $people = $byDate[$date] ?? [];
        $approved = count(array_filter($people, static fn (array $p): bool => $p['status'] === 'Approved' && !$p['half_day']));
        $blocked = array_filter($blackouts, static fn (array $b): bool => $date >= $b['start_date'] && $date <= $b['end_date']);
        $holiday = $holidays[$date];
        $high = $headcount > 0 && $approved / $headcount * 100 > $limit; ?>
      <div class="leave-cal-day<?= $blocked ? ' is-blackout' : '' ?><?= $date === date('Y-m-d') ? ' is-today' : '' ?>">
        <div class="leave-cal-date"><span><?= date('D j', $d) ?></span><?php if ($people): ?><span class="leave-cal-count<?= $high ? ' is-high' : '' ?>"><?= $approved ?> off</span><?php endif; ?></div>
        <?php if ($holiday): ?><div class="leave-cal-note"><?= hr_e($holiday['holiday_name']) ?></div><?php endif; ?>
        <?php foreach (array_slice($people, 0, 5) as $p): ?>
          <div class="leave-chip<?= $p['status'] === 'Pending' ? ' is-pending' : '' ?>" title="<?= hr_e($p['name'] . ' · ' . $p['leave_name'] . ($p['half_day'] ? ' (' . $p['half_day'] . ' half day)' : '') . ' · ' . $p['status']) ?>">
            <?= hr_e($p['name']) ?><?= $p['half_day'] ? ' ½' : '' ?></div>
        <?php endforeach; ?>
        <?php if (count($people) > 5): ?><div class="leave-cal-note">+<?= count($people) - 5 ?> more</div><?php endif; ?>
      </div>
    <?php endfor; ?>
  </div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
