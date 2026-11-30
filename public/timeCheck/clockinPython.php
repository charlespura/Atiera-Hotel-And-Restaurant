<?php
/**
 * Face Recognition: the main clock-in / clock-out kiosk, backed by the Python face service (python/face_service).
 * Same steps as the old clockin.php (location check, clock, weather, camera, live check, Clock In / Clock Out);
 * clockin.php and verify.php are kept as they are and still work on their own ("Old Face++ page" in the footer).
 *
 * Browser: public/assets/js/face-clock-python.js (MediaPipe Face Landmarker finds the face, a blink and a head turn).
 * Server:  verifyPython.php -> Python service on this computer (live check again + who it is, no cloud) -> clock in/out.
 */
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/navigation.php';

$hrFaceScript = HR3_PUBLIC_ROOT . '/assets/js/face-clock-python.js';
$hrFaceScriptUrl = hr3_url('/assets/js/face-clock-python.js') . '?v=' . (is_file($hrFaceScript) ? filemtime($hrFaceScript) : '1');

// MediaPipe (about 14 MB) from this computer when python/face_service/start.sh has downloaded it into
// assets/vendor/mediapipe, so the page does not wait minutes on a slow connection; otherwise from the internet.
$hrVisionDir = HR3_PUBLIC_ROOT . '/assets/vendor/mediapipe';
$hrVisionLocal = is_file($hrVisionDir . '/vision_bundle.js') && is_file($hrVisionDir . '/wasm/vision_wasm_internal.wasm')
    && is_file($hrVisionDir . '/face_landmarker.task');
$hrVision = $hrVisionLocal
    ? ['bundle' => hr3_url('/assets/vendor/mediapipe/vision_bundle.js'), 'wasm' => hr3_url('/assets/vendor/mediapipe/wasm'),
       'model' => hr3_url('/assets/vendor/mediapipe/face_landmarker.task')]
    : ['bundle' => 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/vision_bundle.mjs',
       'wasm' => 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14/wasm',
       'model' => 'https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Time Clock · ATIERA</title>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* Colours come from the app theme (assets/css/theme.css), so light and dark mode follow the user's choice. */
        .fk-body { margin: 0; min-height: 100vh; background: var(--app-bg, #f4f6fa); color: var(--text, #17243b);
            font-family: 'Inter', system-ui, -apple-system, sans-serif; -webkit-font-smoothing: antialiased; }
        .fk-app { min-height: 100vh; display: flex; flex-direction: column; }

        /* Top bar */
        .fk-top { display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 10px clamp(16px, 3vw, 32px); background: var(--surface, #fff); border-bottom: 1px solid var(--border, #dce3ed); }
        .fk-brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
        .fk-brand img { width: 40px; height: 40px; border-radius: 50%; padding: 6px; box-sizing: border-box;
            background: var(--accent-soft, #eaf0fa); object-fit: contain; }
        .fk-brand strong { display: block; font-size: 15px; letter-spacing: .16em; }
        .fk-brand small { display: block; font-size: 12px; color: var(--muted, #5c6c82); letter-spacing: .03em; }
        .fk-top-actions { display: flex; align-items: center; gap: 8px; }
        .fk-chip { display: inline-flex; align-items: center; gap: 8px; padding: 6px 12px; border-radius: 999px; font-size: 13px;
            font-weight: 600; border: 1px solid var(--border, #dce3ed); background: var(--surface-muted, #eef2f7);
            color: var(--muted, #5c6c82); white-space: nowrap; }
        .fk-chip::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        .fk-chip.is-ok { background: var(--success-bg); color: var(--success-text); border-color: var(--success-border); }
        .fk-chip.is-wait { background: var(--warning-bg); color: var(--warning-text); border-color: var(--warning-border); }
        .fk-chip.is-off { background: var(--danger-bg); color: var(--danger-text); border-color: var(--danger-border); }
        .fk-icon-btn { width: 38px; height: 38px; display: inline-grid; place-items: center; border-radius: 10px; cursor: pointer;
            border: 1px solid var(--border, #dce3ed); background: var(--surface, #fff); color: var(--text, #17243b); }
        .fk-icon-btn:hover { background: var(--surface-hover, #e7edf6); }
        .fk-icon-btn:focus-visible, .fk-action:focus-visible, .fk-foot a:focus-visible { outline: 3px solid var(--focus-ring); outline-offset: 2px; }
        .fk-icon-btn svg { width: 18px; height: 18px; }

        /* Main: camera first, panel beside it */
        .fk-main { flex: 1; width: 100%; max-width: 1480px; margin: 0 auto; box-sizing: border-box; display: grid; align-items: start; align-content: center;
            grid-template-columns: minmax(0, 1.6fr) minmax(300px, 1fr); gap: clamp(16px, 2.2vw, 28px); padding: clamp(16px, 2.2vw, 28px); }

        .fk-camera { position: relative; width: min(100%, calc((100vh - 150px) * 4 / 3)); aspect-ratio: 4 / 3; margin: 0 auto;
            border-radius: 22px; overflow: hidden; background: #0b1220; box-shadow: var(--shadow-panel); isolation: isolate; }
        /* A mirror, like a selfie: turning left moves left on screen. The frames sent to the server are not mirrored. */
        .fk-camera video, .fk-camera canvas { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; transform: scaleX(-1); }
        .fk-guide { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
        .fk-guide-shade { fill: rgba(6, 12, 24, .42); }
        .fk-guide-ring { fill: none; stroke: rgba(255, 255, 255, .85); stroke-width: 3; stroke-dasharray: 7 6; transition: stroke .25s, stroke-width .25s; }
        .fk-camera.is-face .fk-guide-ring { stroke: #60a5fa; stroke-dasharray: none; }
        .fk-camera.is-ready .fk-guide-ring { stroke: #34d399; stroke-dasharray: none; stroke-width: 5; }
        .fk-camera.is-problem .fk-guide-ring { stroke: #fbbf24; stroke-dasharray: none; }

        .fk-placeholder { position: absolute; inset: 0; z-index: 2; display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 14px; padding: 24px; text-align: center; color: #cbd5e1; font-weight: 600;
            background: radial-gradient(circle at 50% 40%, #1e293b 0%, #0b1220 70%); }
        .fk-placeholder[hidden] { display: none; }
        .fk-spinner { width: 42px; height: 42px; border-radius: 50%; border: 4px solid rgba(255, 255, 255, .18); border-top-color: #fff;
            animation: fk-spin 1s linear infinite; box-sizing: border-box; }
        .fk-placeholder.is-error .fk-spinner { display: none; }

        .fk-pill { position: absolute; left: 50%; bottom: 18px; z-index: 3; transform: translateX(-50%); width: max-content;
            max-width: calc(100% - 32px); box-sizing: border-box; padding: 10px 20px; border-radius: 999px; text-align: center;
            font-size: clamp(15px, 1.55vw, 19px); font-weight: 700; line-height: 1.3; color: #fff;
            background: rgba(15, 23, 42, .74); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); box-shadow: 0 8px 24px rgba(0, 0, 0, .28); }
        .fk-pill.is-ok { background: rgba(4, 120, 87, .92); }
        .fk-pill.is-bad { background: rgba(185, 28, 28, .9); }
        .fk-pill.is-warn { background: rgba(180, 83, 9, .92); }

        .fk-result { position: absolute; inset: 0; z-index: 4; display: grid; place-items: center; padding: 20px; cursor: pointer;
            background: rgba(6, 12, 24, .55); backdrop-filter: blur(5px); -webkit-backdrop-filter: blur(5px); animation: fk-fade .2s ease-out; }
        .fk-result[hidden] { display: none; }
        .fk-result-card { position: relative; overflow: hidden; width: min(420px, 100%); box-sizing: border-box; padding: 28px 24px 24px;
            border-radius: 22px; text-align: center; background: var(--surface, #fff); color: var(--text, #17243b);
            box-shadow: 0 24px 60px rgba(0, 0, 0, .38); animation: fk-pop .28s cubic-bezier(.2, .9, .3, 1.2); }
        .fk-result-face { position: relative; width: 96px; height: 96px; margin: 0 auto 14px; }
        .fk-result-face[hidden], .fk-result-icon[hidden] { display: none; }
        .fk-result-face img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; transform: scaleX(-1);
            border: 4px solid var(--success-border); box-sizing: border-box; }
        .fk-result-face span { position: absolute; right: -2px; bottom: -2px; width: 32px; height: 32px; border-radius: 50%; display: grid;
            place-items: center; font-size: 17px; font-weight: 800; color: #fff; background: #16a34a; border: 3px solid var(--surface, #fff); }
        .fk-result-icon { width: 64px; height: 64px; margin: 0 auto 14px; border-radius: 50%; display: grid; place-items: center;
            font-size: 30px; font-weight: 800; }
        .fk-result.is-error .fk-result-icon { background: var(--danger-bg); color: var(--danger-text); }
        .fk-result.is-info .fk-result-icon { background: var(--info-bg); color: var(--info-text); }
        .fk-result h2 { margin: 0 0 6px; font-size: 24px; font-weight: 800; line-height: 1.25; letter-spacing: -.01em; color: var(--text, #17243b); }
        .fk-result p { margin: 0; color: var(--muted, #5c6c82); font-size: 15px; line-height: 1.45; }
        .fk-result .fk-result-meta { margin-top: 12px; display: inline-block; padding: 6px 12px; border-radius: 999px; font-size: 14px;
            font-weight: 700; color: var(--success-text); background: var(--success-bg); }
        .fk-result .fk-result-meta:empty { display: none; }
        .fk-result-bar { position: absolute; left: 0; right: 0; bottom: 0; height: 4px; background: var(--surface-muted, #eef2f7); }
        .fk-result-bar span { display: block; height: 100%; background: var(--accent, #244b85); transform-origin: left; }

        .fk-debug { margin: 10px auto 0; max-width: 100%; font: 12px ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--muted); text-align: center; }

        /* Side panel */
        .fk-panel { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
        .fk-time-card { border-radius: 22px; padding: 22px 24px; color: #fff; box-shadow: var(--shadow-panel);
            background: linear-gradient(135deg, #142038 0%, #20406f 100%); }
        .fk-clock { font-size: clamp(44px, 5.2vw, 72px); font-weight: 800; line-height: 1; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
        .fk-date { margin-top: 10px; font-size: 16px; font-weight: 600; color: #e4c477; }
        .fk-weather { margin-top: 14px; padding-top: 14px; border-top: 1px solid rgba(255, 255, 255, .14); display: flex; flex-wrap: wrap;
            align-items: baseline; gap: 4px 10px; font-size: 14px; color: rgba(255, 255, 255, .78); }
        .fk-weather #weatherTemp { font-size: 18px; font-weight: 700; color: #fff; }

        .fk-banner { border-radius: 14px; padding: 12px 14px; font-size: 14px; line-height: 1.5; border: 1px solid; }
        .fk-banner[hidden] { display: none; }
        .fk-banner.is-off { background: var(--warning-bg); color: var(--warning-text); border-color: var(--warning-border); }
        .fk-banner.is-wait { background: var(--info-bg); color: var(--info-text); border-color: var(--info-border); }
        .fk-banner code { font-size: 13px; padding: 1px 6px; border-radius: 6px; background: rgba(0, 0, 0, .07); }
        .fk-banner a { color: inherit; font-weight: 700; }

        .fk-steps { list-style: none; margin: 0; padding: 6px; display: grid; gap: 4px; border-radius: 18px;
            background: var(--surface, #fff); border: 1px solid var(--border, #dce3ed); }
        .fk-step { display: flex; align-items: center; gap: 14px; padding: 12px 14px; border-radius: 12px; transition: background .2s; }
        .fk-step strong { display: block; font-size: 16px; color: var(--text, #17243b); }
        .fk-step small { display: block; margin-top: 2px; font-size: 13px; color: var(--muted, #5c6c82); }
        .fk-step-mark { position: relative; flex: none; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center;
            font-weight: 800; font-size: 15px; box-sizing: border-box; color: var(--muted); background: var(--surface-muted); border: 2px solid var(--border); }
        .fk-step.is-next { background: var(--accent-soft, #eaf0fa); }
        .fk-step.is-next .fk-step-mark { color: var(--surface, #fff); background: var(--accent, #244b85); border-color: var(--accent, #244b85);
            animation: fk-pulse 1.8s ease-out infinite; }
        .fk-step.is-done .fk-step-mark { color: transparent; background: #16a34a; border-color: #16a34a; }
        .fk-step.is-done .fk-step-mark::after { content: '✓'; position: absolute; color: #fff; font-size: 17px; }
        .fk-step.is-done strong { color: var(--success-text); }

        .fk-action { display: flex; align-items: center; justify-content: center; gap: 12px; width: 100%; min-height: 62px; padding: 0 20px;
            border: 0; border-radius: 16px; font: inherit; font-size: 19px; font-weight: 800; color: #fff; cursor: pointer;
            background: #16a34a; box-shadow: 0 12px 26px rgba(22, 163, 74, .32); transition: filter .15s, transform .1s, background .2s; }
        .fk-action:hover:not(:disabled) { filter: brightness(1.07); }
        .fk-action:active:not(:disabled) { transform: scale(.99); }
        .fk-action:disabled { cursor: not-allowed; color: var(--muted); background: var(--surface-muted); box-shadow: none;
            outline: 1px dashed var(--border); outline-offset: -1px; }
        .fk-action kbd { font: inherit; font-size: 12px; font-weight: 700; padding: 3px 8px; border-radius: 6px; background: rgba(255, 255, 255, .22); }
        .fk-action:disabled kbd { background: var(--surface); }
        .fk-action .fk-spinner { width: 20px; height: 20px; border-width: 3px; }
        .fk-hint { margin: -6px 0 0; font-size: 13px; text-align: center; color: var(--muted, #5c6c82); }

        .fk-foot { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 18px; padding: 4px 16px 18px; font-size: 13px; color: var(--muted); }
        .fk-foot a { color: inherit; text-decoration: underline; text-underline-offset: 3px; }

        /* Shown instead of the page when the location check fails */
        .fk-denied { min-height: 100vh; display: grid; place-items: center; padding: 24px; box-sizing: border-box; }
        .fk-denied-card { max-width: 440px; padding: 32px 28px; text-align: center; border-radius: 22px; background: var(--surface, #fff);
            border: 1px solid var(--border, #dce3ed); box-shadow: var(--shadow-panel); }
        .fk-denied-card .fk-result-icon { background: var(--danger-bg); color: var(--danger-text); }
        .fk-denied-card h1 { margin: 0 0 8px; font-size: 22px; }
        .fk-denied-card p { margin: 0 0 20px; color: var(--muted); line-height: 1.5; }
        .fk-denied-card .fk-action { min-height: 52px; font-size: 16px; background: var(--accent); color: var(--surface); box-shadow: none; }

        @keyframes fk-spin { to { transform: rotate(360deg); } }
        @keyframes fk-fade { from { opacity: 0; } }
        @keyframes fk-pop { from { opacity: 0; transform: translateY(12px) scale(.96); } }
        @keyframes fk-pulse { 0% { box-shadow: 0 0 0 0 var(--focus-ring); } 100% { box-shadow: 0 0 0 10px transparent; } }
        @keyframes fk-countdown { from { transform: scaleX(1); } to { transform: scaleX(0); } }

        @media (max-width: 960px) {
            .fk-main { grid-template-columns: 1fr; }
            .fk-camera { width: 100%; }
            .fk-time-card { order: 4; display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 16px; padding: 16px 18px; }
            .fk-clock { font-size: 36px; }
            .fk-date { margin-top: 0; }
            .fk-weather { width: 100%; margin-top: 6px; padding-top: 10px; }
        }
        @media (max-width: 560px) {
            .fk-chip span { display: none; }
            .fk-brand small { display: none; }
            .fk-step { padding: 10px; }
            .fk-pill { bottom: 12px; padding: 8px 14px; }
        }
        @media (hover: none) { .fk-action kbd { display: none; } }
        @media (prefers-reduced-motion: reduce) {
            .fk-step.is-next .fk-step-mark, .fk-result, .fk-result-card { animation: none; }
        }
    </style>
</head>
<body class="fk-body">
<div class="fk-app">
    <header class="fk-top">
        <div class="fk-brand">
            <img src="../picture/logo2.png" alt="">
            <div><strong>ATIERA</strong><small>Time Clock · Face Recognition</small></div>
        </div>
        <div class="fk-top-actions">
            <span id="serviceChip" class="fk-chip is-wait" role="status" title="Python face service on this computer"><span id="serviceChipText">Checking face service…</span></span>
            <button type="button" class="fk-icon-btn" data-theme-toggle aria-label="Switch light or dark mode" title="Light / dark mode">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
            </button>
            <button type="button" id="fullscreenBtn" class="fk-icon-btn" aria-label="Full screen" title="Full screen (kiosk)">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3"/></svg>
            </button>
        </div>
    </header>

    <main class="fk-main">
        <section aria-label="Camera">
            <div id="cameraBox" class="fk-camera">
                <video id="video" autoplay muted playsinline></video>
                <canvas id="overlay" aria-hidden="true"></canvas>
                <svg class="fk-guide" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <mask id="fkGuideMask"><rect width="100" height="100" fill="white"/><ellipse cx="50" cy="46" rx="20" ry="33" fill="black"/></mask>
                    </defs>
                    <rect class="fk-guide-shade" width="100" height="100" mask="url(#fkGuideMask)"/>
                    <ellipse class="fk-guide-ring" cx="50" cy="46" rx="20" ry="33" vector-effect="non-scaling-stroke"/>
                </svg>
                <div id="cameraPlaceholder" class="fk-placeholder"><span class="fk-spinner"></span><span id="placeholderText">Starting camera…</span></div>
                <div id="status" class="fk-pill is-wait" role="status" aria-live="polite">Loading face model…</div>
                <div id="result" class="fk-result" role="alert" hidden>
                    <div class="fk-result-card">
                        <div id="resultFace" class="fk-result-face" hidden><img id="resultPhoto" alt=""><span aria-hidden="true">✓</span></div>
                        <div id="resultIcon" class="fk-result-icon" aria-hidden="true">!</div>
                        <h2 id="resultTitle"></h2>
                        <p id="resultText"></p>
                        <p id="resultMeta" class="fk-result-meta"></p>
                        <div class="fk-result-bar"><span id="resultBar"></span></div>
                    </div>
                </div>
            </div>
            <p id="debug" class="fk-debug" hidden></p>
        </section>

        <aside class="fk-panel" aria-label="Clock in or out">
            <div class="fk-time-card">
                <div id="clock" class="fk-clock">--:--:--</div>
                <div id="date" class="fk-date"></div>
                <div class="fk-weather"><span id="weatherTemp">Loading weather…</span><span id="weatherDesc"></span></div>
            </div>

            <div id="serviceBanner" class="fk-banner" role="status" hidden></div>

            <ol class="fk-steps" aria-label="Live check steps">
                <li id="stepFace" class="fk-step"><span class="fk-step-mark">1</span><span><strong>Look at the camera</strong><small>Put your face in the oval, eyes open</small></span></li>
                <li id="stepBlink" class="fk-step"><span class="fk-step-mark">2</span><span><strong>Blink once</strong><small>Close your eyes for a moment</small></span></li>
                <li id="stepMove" class="fk-step"><span class="fk-step-mark">3</span><span><strong>Turn your head a little</strong><small>Slowly to the left or right</small></span></li>
            </ol>

            <button type="button" id="snap" class="fk-action" disabled>
                <span id="snapLabel">Clock In / Clock Out</span><kbd>Enter</kbd>
            </button>
            <p id="actionHint" class="fk-hint">The button turns green when the three steps are done.</p>
        </aside>
    </main>

    <footer class="fk-foot">
        <span>🔒 Faces are checked on this computer only; no photo goes to an outside company.</span>
        <a href="clockin.php">Old Face++ page</a>
    </footer>
</div>

<script>
window.FACE_PY = {
    endpoint: 'verifyPython.php',
    geo: 'geoLocation.php',
    bundle: <?= json_encode($hrVision['bundle'], JSON_UNESCAPED_SLASHES) ?>,
    wasm: <?= json_encode($hrVision['wasm'], JSON_UNESCAPED_SLASHES) ?>,
    model: <?= json_encode($hrVision['model'], JSON_UNESCAPED_SLASHES) ?>,
    local: <?= $hrVisionLocal ? 'true' : 'false' ?>,
    fallback: 'clockin.php'
};
</script>
<script src="<?= htmlspecialchars($hrFaceScriptUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
