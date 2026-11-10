<?php
/** Local, read-only product walkthrough. Safe to render before authentication. */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
$demoDocumentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$demoProjectRoot = realpath(HR3_ROOT);
$demoBase = '/public_html';
if ($demoDocumentRoot && $demoProjectRoot && ($demoProjectRoot === $demoDocumentRoot || strpos($demoProjectRoot, rtrim($demoDocumentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0)) {
    $demoBase = str_replace(DIRECTORY_SEPARATOR, '/', substr($demoProjectRoot, strlen(rtrim($demoDocumentRoot, DIRECTORY_SEPARATOR))));
}
$demoEscape = static function ($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); };
$demoLibrary = [
    'story' => ['label' => 'Story demo · 2:38', 'directory' => 'demo-preview', 'file' => 'atiera-hr3-story-preview.mp4', 'download' => 'Atiera-HR3-Story.mp4', 'captions' => false],
    'original' => ['label' => 'Full walkthrough · 4:00', 'directory' => 'demo', 'file' => 'atiera-hr3-demo.mp4', 'download' => 'Atiera-HR3-Demonstration.mp4', 'captions' => true],
];
foreach ($demoLibrary as &$demoVariant) {
    $demoPath = 'assets/media/' . $demoVariant['directory'] . '/';
    $demoVersion = filemtime(hr3_path($demoPath . $demoVariant['file']));
    $demoVariant['source'] = $demoBase . '/' . $demoPath . $demoVariant['file'] . '?v=' . $demoVersion;
    $demoVariant['poster'] = $demoBase . '/' . $demoPath . 'poster.jpg?v=' . $demoVersion;
    $demoVariant['track'] = $demoVariant['captions'] ? $demoBase . '/' . $demoPath . 'captions.vtt?v=' . $demoVersion : '';
    $demoVariant['chapters'] = json_decode(file_get_contents(hr3_path($demoPath . 'chapters.json')), true) ?: [];
}
unset($demoVariant);
$demoDefault = $demoLibrary['story'];
?>
<link rel="stylesheet" href="<?= $demoEscape($demoBase) ?>/assets/css/system-demo.css?v=<?= filemtime(hr3_path('assets/css/system-demo.css')) ?>">
<dialog id="system-demo" class="system-demo" aria-labelledby="system-demo-title">
  <div class="system-demo-heading">
    <div>
      <p class="system-demo-eyebrow">ATIERA HOTEL &amp; RESTAURANT / HR3</p>
      <h2 id="system-demo-title">See your workspace in action.</h2>
      <p>A narrated walkthrough of the actual system · Names masked · Forms shown without submitting</p>
    </div>
    <button class="system-demo-close" type="button" data-demo-close aria-label="Close demonstration" autofocus>✕</button>
  </div>
  <div class="system-demo-versions" role="group" aria-label="Choose demonstration">
    <?php foreach ($demoLibrary as $demoKey => $demoVariant): ?>
      <button type="button" data-demo-version="<?= $demoKey ?>" aria-pressed="<?= $demoKey === 'story' ? 'true' : 'false' ?>"><?= $demoEscape($demoVariant['label']) ?></button>
    <?php endforeach; ?>
  </div>
  <video id="system-demo-video" class="system-demo-video" controls playsinline preload="none" poster="<?= $demoEscape($demoDefault['poster']) ?>">
    <source src="<?= $demoEscape($demoDefault['source']) ?>" type="video/mp4">
    Your browser does not support this video. <a data-demo-download href="<?= $demoEscape($demoDefault['source']) ?>">Download the demonstration</a>.
  </video>
  <div hidden data-demo-library="<?= $demoEscape(json_encode($demoLibrary)) ?>"></div>
  <p class="system-demo-status" data-demo-status role="status"></p>
  <?php foreach ($demoLibrary as $demoKey => $demoVariant): ?>
  <div data-demo-panel="<?= $demoKey ?>"<?= $demoKey === 'story' ? '' : ' hidden' ?>>
    <nav class="system-demo-chapters" aria-label="<?= $demoEscape($demoVariant['label']) ?> chapters">
      <?php foreach ($demoVariant['chapters'] as $demoIndex => $demoChapter): ?>
        <button type="button" data-demo-seek="<?= (float) $demoChapter['start'] ?>"<?= $demoIndex === 0 ? ' aria-current="true"' : '' ?>>
          <span><?= sprintf('%02d', $demoIndex + 1) ?></span><?= $demoEscape($demoChapter['chapter']) ?>
        </button>
      <?php endforeach; ?>
    </nav>
    <div class="system-demo-footer">
      <details class="system-demo-transcript">
        <summary>Read the transcript</summary>
        <?php foreach ($demoVariant['chapters'] as $demoChapter): ?>
          <h3><?= $demoEscape($demoChapter['chapter']) ?></h3>
          <p><?= $demoEscape($demoChapter['narration']) ?></p>
        <?php endforeach; ?>
      </details>
      <a href="<?= $demoEscape($demoVariant['source']) ?>" download="<?= $demoEscape($demoVariant['download']) ?>" data-native-navigation>Download this video ↗</a>
    </div>
  </div>
  <?php endforeach; ?>
</dialog>
<script src="<?= $demoEscape($demoBase) ?>/assets/js/system-demo.js?v=<?= filemtime(hr3_path('assets/js/system-demo.js')) ?>" defer></script>
<?php unset($demoDocumentRoot, $demoProjectRoot, $demoBase, $demoEscape, $demoLibrary, $demoDefault, $demoVariant, $demoKey, $demoPath, $demoVersion, $demoChapter, $demoIndex); ?>
