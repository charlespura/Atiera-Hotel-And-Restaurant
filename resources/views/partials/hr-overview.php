<?php
/**
 * Dashboard: department snapshot. Expects $dashCards from dash_overview() (app/Support/dashboard.php): one figure per
 * card for every department the person has a permission in; counts follow the permission scope.
 * The chips filter the cards by department group; the choice is remembered in this browser (dashboard script).
 */
if (empty($dashCards)) {
    return;
}
$dashGroupCounts = array_count_values(array_column($dashCards, 'group'));
?>
<section aria-labelledby="dash-snapshot-title">
  <div class="dash-section-head">
    <div>
      <h3 class="dash-section-title" id="dash-snapshot-title"><i data-lucide="layout-grid"></i>Department snapshot</h3>
      <p class="dash-section-note">Live figures from the departments you work with. Open a card to act on it.</p>
    </div>
    <?php if (count($dashGroupCounts) > 1): ?>
      <div class="dash-chips" role="group" aria-label="Show departments">
        <button type="button" class="dash-chip" data-dash-chip="all" aria-pressed="true">All <small><?= count($dashCards) ?></small></button>
        <?php foreach (DASH_GROUPS as $dashKey => [$dashLabel]): if (empty($dashGroupCounts[$dashKey])) continue; ?>
          <button type="button" class="dash-chip" data-dash-chip="<?= hr_e($dashKey) ?>" aria-pressed="false"><?= hr_e($dashLabel) ?> <small><?= (int) $dashGroupCounts[$dashKey] ?></small></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <div class="dash-tiles">
    <?php foreach ($dashCards as $dashCard): ?>
      <a href="<?= hr_e($dashCard['href']) ?>" class="dash-tile<?= $dashCard['alert'] ? ' is-alert' : '' ?>" data-dash-group="<?= hr_e($dashCard['group']) ?>">
        <div class="dash-tile-top">
          <span class="dash-icon tone-<?= hr_e($dashCard['tone']) ?>" aria-hidden="true"><i data-lucide="<?= hr_e($dashCard['icon']) ?>"></i></span>
          <span class="dash-tag" title="Department"><?= hr_e($dashCard['dept']) ?></span>
        </div>
        <div>
          <div class="dash-tile-label"><?= hr_e($dashCard['label']) ?></div>
          <div class="dash-tile-value<?= mb_strlen($dashCard['value']) > 10 ? ' is-long' : '' ?>" title="<?= hr_e($dashCard['value']) ?>"><?= hr_e($dashCard['value']) ?></div>
        </div>
        <div class="dash-tile-note"><?= hr_e($dashCard['note']) ?></div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php unset($dashGroupCounts, $dashKey, $dashLabel, $dashCard); ?>
