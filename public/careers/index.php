<?php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

$all = careers_open_postings();
$q = mb_substr(hr_get('q'), 0, 80);
$dept = hr_get('dept');
$type = hr_get('type');
$sort = hr_get('sort') === 'closing' ? 'closing' : 'newest';

// Filter options come from what is actually open.
$departments = array_unique(array_filter(array_column($all, 'department_name', 'department_id')));
asort($departments);
$types = array_values(array_unique(array_filter(array_column($all, 'contract_name'))));
sort($types);

$jobs = array_values(array_filter($all, static function (array $job) use ($q, $dept, $type): bool {
    if ($dept !== '' && (string) $job['department_id'] !== $dept) {
        return false;
    }
    if ($type !== '' && $job['contract_name'] !== $type) {
        return false;
    }
    if ($q !== '') {
        $haystack = mb_strtolower($job['title'] . ' ' . $job['description'] . ' ' . $job['qualifications'] . ' ' . $job['department_name'] . ' ' . $job['location']);
        foreach (preg_split('/\s+/', mb_strtolower($q)) as $word) {
            if ($word !== '' && !str_contains($haystack, $word)) {
                return false;
            }
        }
    }
    return true;
}));
usort($jobs, static fn ($a, $b) => $sort === 'closing'
    ? strcmp($a['closes_at'] ?? '9999-12-31', $b['closes_at'] ?? '9999-12-31')
    : strcmp($b['opens_at'], $a['opens_at']));

$selectedId = hr_get('id');
$selected = null;
foreach ($all as $job) {
    if ($job['posting_id'] === $selectedId) {
        $selected = $job;
    }
}
if ($selectedId !== '' && !$selected) {
    hr_flash('warning', 'That job is no longer open. Here are the jobs that are.');
}
$selected ??= $jobs[0] ?? null;
$detailOnly = $selectedId !== '' && $selected; // phones: a direct link shows the detail first

$applicant = careers_applicant();
$applied = $applicant ? array_column(hr_all('SELECT posting_id FROM applications WHERE applicant_id = ?', [$applicant['applicant_id']]), 'posting_id') : [];
$facts = careers_company_facts();
$keep = array_filter(['q' => $q, 'dept' => $dept, 'type' => $type, 'sort' => $sort === 'newest' ? '' : $sort]);
$jobUrl = static fn (string $id) => app_url('/careers/index.php') . '?' . http_build_query($keep + ['id' => $id]) . '#job';
$snippet = static fn (string $text) => mb_strimwidth(preg_replace('/\s+/', ' ', $text), 0, 150, '…');
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head($selected && $selectedId !== '' ? $selected['title'] . ' job' : 'Hotel and restaurant jobs'); ?>
<meta name="description" content="Open jobs at ATIERA Hotel & Restaurant: kitchen, guest service, housekeeping and operations."></head>
<body class="careers-body">
<?php careers_open(); ?>

<section class="cj-hero" aria-labelledby="cj-hero-title">
  <h1 id="cj-hero-title">Find your next role at ATIERA</h1>
  <p>Hotel and restaurant careers in guest service, kitchen, housekeeping and operations.</p>
  <form class="cj-search" method="get" action="<?= hr_e(app_url('/careers/index.php')) ?>" role="search">
    <label class="cj-search-field cj-search-what">
      <span>What</span>
      <input name="q" value="<?= hr_e($q) ?>" placeholder="Job title, skill or keyword" autocomplete="off">
    </label>
    <label class="cj-search-field">
      <span>Department</span>
      <select name="dept"><?= hr_options_map(['' => 'All departments'] + $departments, $dept) ?></select>
    </label>
    <label class="cj-search-field">
      <span>Job type</span>
      <select name="type"><?= hr_options_map(['' => 'All job types'] + array_combine($types, $types), $type) ?></select>
    </label>
    <button class="ui-button ui-button-primary cj-search-button" type="submit"><i data-lucide="search"></i>Search</button>
  </form>
</section>

<div class="cj-toolbar">
  <p><strong><?= count($jobs) ?></strong> job<?= count($jobs) === 1 ? '' : 's' ?><?= $q !== '' ? ' for “' . hr_e($q) . '”' : '' ?>
    <?php if ($q !== '' || $dept !== '' || $type !== ''): ?> · <a class="hr-link" href="<?= hr_e(app_url('/careers/index.php')) ?>">Clear filters</a><?php endif; ?></p>
  <form method="get" class="cj-sort">
    <?php foreach (['q' => $q, 'dept' => $dept, 'type' => $type] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= hr_e($v) ?>"><?php endif; endforeach; ?>
    <label>Sort by <select name="sort" onchange="this.form.submit()"><?= hr_options_map(['newest' => 'Newest', 'closing' => 'Closing soon'], $sort) ?></select></label>
    <noscript><button class="ui-action" type="submit">Sort</button></noscript>
  </form>
</div>

<div class="cj-layout<?= $detailOnly ? ' cj-show-detail' : '' ?>">
  <section class="cj-list" aria-label="Job results">
    <?php foreach ($jobs as $job): $isSelected = $selected && $job['posting_id'] === $selected['posting_id']; ?>
      <a class="cj-card<?= $isSelected ? ' is-selected' : '' ?>" href="<?= hr_e($jobUrl($job['posting_id'])) ?>"<?= $isSelected ? ' aria-current="true"' : '' ?>>
        <div class="cj-card-head">
          <img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="40" height="40" class="cj-logo">
          <div>
            <h2 class="cj-card-title"><?= hr_e($job['title']) ?></h2>
            <p class="cj-company">ATIERA Hotel &amp; Restaurant · <?= hr_e($job['department_name']) ?></p>
          </div>
          <?php if (in_array($job['posting_id'], $applied, true)): ?><span class="cj-chip cj-chip-success">Applied</span><?php endif; ?>
        </div>
        <ul class="cj-facts">
          <li><i data-lucide="map-pin"></i><?= hr_e($job['location'] ?: 'Manila') ?></li>
          <li><i data-lucide="briefcase"></i><?= hr_e($job['contract_name'] ?: 'Full time') ?></li>
          <?php if ($job['show_salary'] && $job['salary_min']): ?><li><i data-lucide="banknote"></i><?= hr_money($job['salary_min']) ?> – <?= hr_money($job['salary_max']) ?> a month</li><?php endif; ?>
        </ul>
        <p class="cj-snippet"><?= hr_e($snippet($job['description'])) ?></p>
        <p class="cj-meta"><?= hr_e(careers_posted($job['opens_at'])) ?><?= $job['closes_at'] ? ' · ' . hr_e(careers_closing($job['closes_at'])) : '' ?><?= $job['slots'] > 1 ? ' · ' . (int) $job['slots'] . ' openings' : '' ?></p>
      </a>
    <?php endforeach; ?>
    <?php if (!$jobs): ?>
      <div class="cj-empty">
        <i data-lucide="search-x"></i>
        <h2>No jobs match your search</h2>
        <p><?= $all ? 'Try other keywords or clear the filters.' : 'There are no open jobs right now. Please check again soon.' ?></p>
        <?php if ($all): ?><a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/careers/index.php')) ?>">Show all jobs</a><?php endif; ?>
      </div>
    <?php endif; ?>
  </section>

  <?php if ($selected): $hasApplied = in_array($selected['posting_id'], $applied, true);
      $questions = json_decode((string) $selected['screening_questions'], true) ?: []; ?>
  <article class="cj-detail" id="job" aria-labelledby="cj-detail-title">
    <a class="cj-back hr-link" href="<?= hr_e(app_url('/careers/index.php') . ($keep ? '?' . http_build_query($keep) : '')) ?>">← All jobs</a>
    <header class="cj-detail-head">
      <img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="56" height="56" class="cj-logo cj-logo-lg">
      <div>
        <h2 id="cj-detail-title"><?= hr_e($selected['title']) ?></h2>
        <p class="cj-company">ATIERA Hotel &amp; Restaurant</p>
      </div>
    </header>
    <ul class="cj-facts cj-facts-lg">
      <li><i data-lucide="building-2"></i><?= hr_e($selected['department_name']) ?></li>
      <li><i data-lucide="map-pin"></i><?= hr_e($selected['location'] ?: 'Manila') ?></li>
      <li><i data-lucide="briefcase"></i><?= hr_e($selected['contract_name'] ?: 'Full time') ?></li>
      <?php if ($selected['show_salary'] && $selected['salary_min']): ?><li><i data-lucide="banknote"></i><?= hr_money($selected['salary_min']) ?> – <?= hr_money($selected['salary_max']) ?> a month</li><?php endif; ?>
      <li><i data-lucide="users"></i><?= (int) $selected['slots'] ?> opening<?= $selected['slots'] > 1 ? 's' : '' ?></li>
      <li><i data-lucide="clock"></i><?= hr_e(careers_posted($selected['opens_at'])) ?><?= $selected['closes_at'] ? ' · apply by ' . hr_date($selected['closes_at']) : '' ?></li>
    </ul>
    <div class="cj-apply">
      <?php if ($hasApplied): ?>
        <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/careers/my-applications.php')) ?>"><i data-lucide="check-circle"></i>You applied · view status</a>
      <?php else:
          $applyUrl = app_url('/careers/apply.php?posting=' . rawurlencode($selected['posting_id']));
          $quick = $applicant && $applicant['email_verified_at'] ? careers_quick_apply_status($applicant, $questions) : null;
          $quickId = 'cj-quick-' . substr(md5($selected['posting_id']), 0, 8); ?>
        <?php if ($quick && $quick['ready']): ?>
          <button type="button" class="ui-button ui-button-primary" data-quick-toggle aria-expanded="false" aria-controls="<?= $quickId ?>"><i data-lucide="zap"></i>Quick apply</button>
          <a class="ui-button ui-button-secondary" href="<?= hr_e($applyUrl) ?>">Apply with full form</a>
        <?php else: ?>
          <a class="ui-button ui-button-primary" href="<?= hr_e($applyUrl) ?>"><i data-lucide="send"></i>Apply now</a>
          <span class="hr-muted"><?php
              if (!$applicant) {
                  echo 'Free account · takes about 5 minutes';
              } elseif ($quick && !in_array('a saved resume', $quick['missing'], true)) {
                  echo hr_e('Your resume is filled in · answer ' . implode(', ', $quick['missing']));
              } else {
                  echo 'Takes about 5 minutes · <a class="hr-link" href="' . hr_e(app_url('/careers/profile.php#resume')) . '">save a resume</a> to use Quick apply';
              } ?></span>
        <?php endif; ?>
        <?php if ($quick && $quick['ready']): ?>
          <div class="cj-quick" id="<?= $quickId ?>" hidden>
            <h3>Send this application?</h3>
            <p class="hr-muted">Quick apply sends what is saved on <a class="hr-link" href="<?= hr_e(app_url('/careers/profile.php')) ?>">My profile</a>:</p>
            <dl class="cj-quick-list">
              <dt>Resume</dt>
              <dd><?= hr_e($applicant['resume_name'] ?: 'Resume') ?> · <a class="hr-link" href="<?= hr_e(app_url('/careers/file.php?saved=resume')) ?>" target="_blank" rel="noopener" data-native-navigation>Open</a></dd>
              <dt>Cover letter</dt>
              <dd><?php
                  $cover = [];
            if (careers_is_private_path($applicant['cover_letter_path'])) {
                $cover[] = hr_e($applicant['cover_letter_name'] ?: 'File');
            }
            if (trim((string) $applicant['cover_letter_text']) !== '') {
                $cover[] = 'typed letter (' . hr_e(mb_strimwidth(preg_replace('/\s+/', ' ', $applicant['cover_letter_text']), 0, 60, '…')) . ')';
            }
            echo $cover ? implode(' and ', $cover) : 'None';
            ?></dd>
              <dt>Contact</dt>
              <dd><?= hr_e($applicant['email']) ?><?= $applicant['phone'] ? ' · ' . hr_e($applicant['phone']) : '' ?></dd>
              <?php foreach ($quick['answers'] as $question => $answer): ?>
                <dt><?= hr_e($question) ?></dt><dd><?= hr_e($answer) ?></dd>
              <?php endforeach; ?>
            </dl>
            <form method="post" action="<?= hr_e($applyUrl) ?>" class="hr-actions" data-native-navigation>
              <?= hr_csrf_field() ?><input type="hidden" name="posting" value="<?= hr_e($selected['posting_id']) ?>"><input type="hidden" name="quick" value="1">
              <button class="ui-button ui-button-primary" type="submit"><i data-lucide="send"></i>Send application</button>
              <a class="ui-button ui-button-secondary" href="<?= hr_e($applyUrl) ?>">Change something first</a>
            </form>
            <p class="hr-muted" style="font-size:13px;margin:10px 0 0">By applying you agree that ATIERA may use your details to process this application, under the Data Privacy Act of 2012.</p>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <section class="cj-section"><h3>About the role</h3><div class="careers-prose"><?= hr_e($selected['description']) ?></div></section>
    <section class="cj-section"><h3>What we're looking for</h3><div class="careers-prose"><?= hr_e($selected['qualifications']) ?></div></section>
    <?php if ($questions): ?>
      <section class="cj-section"><h3>You'll be asked</h3>
        <ul class="cj-questions"><?php foreach ($questions as $question): ?><li><?= hr_e($question['q']) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>
    <section class="cj-section"><h3>How hiring works</h3>
      <ol class="cj-steps"><?php foreach (CAREERS_STEPS as $i => [$step, $text]): ?><li><span class="cj-step-no"><?= $i + 1 ?></span><div><strong><?= hr_e($step) ?></strong><p><?= hr_e($text) ?></p></div></li><?php endforeach; ?></ol>
    </section>
    <section class="cj-section cj-company-card"><h3>About ATIERA Hotel &amp; Restaurant</h3>
      <p>A hotel and restaurant team in Manila serving guests across our rooms, restaurant and banquet events.</p>
      <ul class="cj-benefits">
        <?php foreach ($facts['benefits'] as $benefit): ?><li><i data-lucide="check"></i><?= hr_e($benefit) ?></li><?php endforeach; ?>
        <?php if ($facts['courses']): ?><li><i data-lucide="check"></i><?= (int) $facts['courses'] ?> online training course<?= $facts['courses'] > 1 ? 's' : '' ?> with certificates</li><?php endif; ?>
        <li><i data-lucide="check"></i>Regularization review within 6 months</li>
      </ul>
    </section>
  </article>
  <?php endif; ?>
</div>

<?php careers_close(); ?>
<script>
if (window.lucide) { lucide.createIcons(); }
// Quick apply: show the review panel (delegated, so it also works after the detail panel is swapped).
document.addEventListener('click', (event) => {
  const toggle = event.target.closest('[data-quick-toggle]');
  if (!toggle) return;
  const panel = document.getElementById(toggle.getAttribute('aria-controls'));
  if (!panel) return;
  panel.hidden = !panel.hidden;
  toggle.setAttribute('aria-expanded', String(!panel.hidden));
  if (!panel.hidden) panel.querySelector('button[type="submit"]').focus();
});
// Wide screens: open a job in the right panel without reloading the page (links still work without JS).
(() => {
  const layout = document.querySelector('.cj-layout');
  const wide = window.matchMedia('(min-width: 961px)');
  if (!layout || !window.fetch || !window.DOMParser) return;
  layout.addEventListener('click', async (event) => {
    const card = event.target.closest('a.cj-card');
    if (!card || !wide.matches || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const url = card.href.replace(/#.*$/, '');
    try {
      const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const fresh = page.querySelector('.cj-detail');
      const current = layout.querySelector('.cj-detail');
      if (!fresh || !current) throw new Error('No job details');
      current.replaceWith(fresh);
      layout.classList.add('cj-show-detail');
      layout.querySelectorAll('a.cj-card').forEach((item) => {
        item.classList.toggle('is-selected', item === card);
        if (item === card) item.setAttribute('aria-current', 'true'); else item.removeAttribute('aria-current');
      });
      history.pushState(null, '', url);
      document.title = page.title;
      if (window.lucide) lucide.createIcons();
      const title = fresh.querySelector('h2');
      if (title) { title.tabIndex = -1; title.focus({ preventScroll: true }); }
      if (fresh.getBoundingClientRect().top < 0) fresh.scrollIntoView({ block: 'start' });
    } catch (error) {
      window.location.href = card.href;
    }
  });
  window.addEventListener('popstate', () => window.location.reload());
})();
</script>
</body>
</html>
