<?php
/**
 * Dashboard: department snapshot. Expects $dashCards from dash_overview() (app/Support/shared/dashboard.php): one figure per
 * card for every department the person has a permission in; counts follow the permission scope.
 * Compact rows retain every figure while controls filter by department or search text.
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
      <p class="dash-section-note">All figures in one compact list. Select a row to open its page.</p>
    </div>
    <div class="dash-snapshot-controls">
      <label class="dash-snapshot-search"><i data-lucide="search" aria-hidden="true"></i><span class="sr-only">Search department figures</span>
        <input type="search" data-dash-search placeholder="Find a figure…" autocomplete="off">
      </label>
    <?php if (count($dashGroupCounts) > 1): ?>
      <div class="dash-chips" role="group" aria-label="Show departments">
        <button type="button" class="dash-chip" data-dash-chip="all" aria-pressed="true">All <small><?= count($dashCards) ?></small></button>
        <?php foreach (DASH_GROUPS as $dashKey => [$dashLabel]): if (empty($dashGroupCounts[$dashKey])) {
            continue;
        } ?>
          <button type="button" class="dash-chip" data-dash-chip="<?= hr_e($dashKey) ?>" aria-pressed="false"><?= hr_e($dashLabel) ?> <small><?= (int) $dashGroupCounts[$dashKey] ?></small></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    </div>
  </div>
  <div class="dash-snapshot-table-wrap">
    <table class="dash-snapshot-table">
      <thead><tr><th scope="col">Department figure</th><th scope="col" class="dash-snapshot-number">Current</th><th scope="col">Details</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
      <tbody>
      <?php foreach ($dashCards as $dashCard):
          $searchText = strtolower($dashCard['dept'] . ' ' . $dashCard['label'] . ' ' . $dashCard['value'] . ' ' . $dashCard['note']); ?>
        <tr class="dash-row<?= $dashCard['alert'] ? ' is-alert' : '' ?>" data-dash-group="<?= hr_e($dashCard['group']) ?>" data-dash-search-text="<?= hr_e($searchText) ?>">
          <td>
            <a class="dash-snapshot-name" href="<?= hr_e($dashCard['href']) ?>">
              <span class="dash-snapshot-icon tone-<?= hr_e($dashCard['tone']) ?>" aria-hidden="true"><i data-lucide="<?= hr_e($dashCard['icon']) ?>"></i></span>
              <span><?= hr_e($dashCard['label']) ?></span><span class="dash-tag" title="Department"><?= hr_e($dashCard['dept']) ?></span>
            </a>
          </td>
          <td class="dash-snapshot-number"><strong><?= hr_e($dashCard['value']) ?></strong></td>
          <td class="dash-snapshot-detail" title="<?= hr_e($dashCard['note']) ?>"><?= hr_e($dashCard['note']) ?></td>
          <td class="dash-snapshot-open"><a href="<?= hr_e($dashCard['href']) ?>" aria-label="Open <?= hr_e($dashCard['label']) ?>"><i data-lucide="arrow-up-right" aria-hidden="true"></i></a></td>
        </tr>
    <?php endforeach; ?>
        <tr data-dash-no-results hidden><td colspan="4">No figures match this search.</td></tr>
      </tbody>
    </table>
  </div>
</section>
<?php unset($dashGroupCounts, $dashKey, $dashLabel, $dashCard); ?>
