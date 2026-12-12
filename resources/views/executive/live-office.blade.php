<!DOCTYPE html>
{{-- Live Office (legacy shared/executive/live-office.php): a full page, not an Inertia page, so the 3D scene in
     public/assets/js/live-office.js keeps its own timers and listeners. Markup and styles are the legacy page's. --}}
<html lang="en" @class(['dark' => ($appearance ?? 'system') === 'dark']) @if(($appearance ?? 'system') === 'dark') data-theme="dark" @endif>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Live Office · ATIERA</title>
<link rel="icon" href="/favicon.ico" sizes="any">
<script>
  (function () {
    var appearance = @json($appearance ?? 'system');
    if (appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
      document.documentElement.classList.add('dark');
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  })();
</script>
<style>
  /* The legacy theme tokens the page uses (assets/css/theme.css), light and dark. */
  :root { --app-bg: #f4f6fa; --surface: #ffffff; --surface-muted: #eef2f7; --surface-hover: #e7edf6; --text: #17243b; --muted: #5c6c82;
    --border: #dce3ed; --accent: #244b85; --accent-strong: #183867; --shadow-panel: 0 4px 24px rgba(20, 39, 68, .05);
    --info-bg: #edf3ff; --info-text: #315b9f; --purple-bg: #f3eefc; --purple-text: #7040a6; --success-bg: #eaf7ef; --success-text: #20653d;
    --warning-bg: #fff5dc; --warning-text: #805b10; }
  :root[data-theme="dark"] { --app-bg: #0c1220; --surface: #151e2f; --surface-muted: #1c283b; --surface-hover: #26344b; --text: #e6edf7; --muted: #a6b4c8;
    --border: #2a384d; --accent: #94b9f4; --accent-strong: #bad3ff; --shadow-panel: 0 4px 24px rgba(0, 0, 0, .12);
    --info-bg: #203350; --info-text: #a5c6ff; --purple-bg: #302641; --purple-text: #d0b4f0; --success-bg: #16372d; --success-text: #94dbb1;
    --warning-bg: #3b3020; --warning-text: #f2cf83; }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--app-bg); color: var(--text); font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  .lo-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; }
  .lo-top h1 { margin: 0; font-size: 20px; font-weight: 700; }
  .lo-page { padding: 0 16px 16px; }
  .hr-link { color: var(--accent); text-decoration: none; font-weight: 600; }
  .hr-link:hover { text-decoration: underline; }
  .ui-button { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 40px; padding: 8px 14px; border: 1px solid var(--border);
    border-radius: 8px; background: var(--surface); color: var(--text); font: inherit; font-weight: 600; text-decoration: none; white-space: nowrap; cursor: pointer; }
  .ui-button-secondary:hover { background: var(--surface-muted); }
  .ui-button-primary { background: #244b85; color: #fff; border-color: #244b85; }
  .ui-button-primary:hover { background: #183867; border-color: #183867; }
  .ui-icon-button { display: inline-grid; place-items: center; width: 40px; height: 40px; padding: 8px; border: 1px solid transparent; border-radius: 8px;
    background: transparent; color: var(--muted); cursor: pointer; }
  .ui-icon-button:hover { background: var(--surface-muted); color: var(--text); }
  .ui-icon-button:focus-visible, .ui-button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
  .ui-icon-button svg { width: 18px; height: 18px; }
</style>
<script type="importmap">
{ "imports": {
  "three": "https://cdn.jsdelivr.net/npm/three@0.160.0/build/three.module.js",
  "three/addons/": "https://cdn.jsdelivr.net/npm/three@0.160.0/examples/jsm/"
} }
</script>
<style>
  .lo {
    --lo-surface: var(--surface, #fff); --lo-soft: var(--surface-muted, #eef2f7); --lo-hover: var(--surface-hover, #e7edf6);
    --lo-line: var(--border, #dce3ed); --lo-text: var(--text, #17243b); --lo-muted: var(--muted, #5c6c82); --lo-accent: var(--accent, #244b85);
    --lo-live: #dc2626; --lo-view: #64748b; --lo-demo: #6366f1; --lo-demo-soft: #eef2ff; --lo-demo-text: #4338ca;
    --lo-sky-top: #f1f5fa; --lo-sky-bottom: #d6dfea; --lo-ring: rgb(15 23 42 / .08);
    display: grid; grid-template-columns: minmax(0, 1fr) 330px; gap: 16px; height: calc(100vh - 150px); min-height: 560px;
    color: var(--lo-text); font-family: inherit;
  }
  [data-theme="dark"] .lo {
    --lo-live: #f87171; --lo-demo-soft: rgb(129 140 248 / .16); --lo-demo-text: #c7d2fe;
    --lo-sky-top: #1a2437; --lo-sky-bottom: #0d1422; --lo-ring: rgb(255 255 255 / .2);
  }
  .lo [hidden] { display: none !important; }
  .lo:fullscreen { height: 100vh; padding: 12px; background: var(--app-bg, var(--lo-surface)); }

  /* Floor card: toolbar, stage, department legend */
  .lo-main { display: flex; flex-direction: column; min-width: 0; min-height: 0; background: var(--lo-surface); border: 1px solid var(--lo-line); border-radius: 16px; box-shadow: var(--shadow-panel, none); overflow: hidden; }
  .lo-toolbar { display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap; padding: 10px 12px 10px 16px; border-bottom: 1px solid var(--lo-line); }
  .lo-spacer { flex: 1; }
  .lo-view-actions { display: flex; gap: 8px; margin-left: auto; }
  .lo-field { display: inline-flex; align-items: center; gap: 8px; font-size: 12.5px; font-weight: 600; color: var(--lo-muted); }
  .lo-btn { flex: 0 0 auto; }
  .lo-full-exit, .lo:fullscreen .lo-full-enter { display: none; }
  .lo:fullscreen .lo-full-exit { display: block; }
  .lo-switch { display: inline-flex; align-items: center; gap: 9px; font: inherit; font-size: 13px; font-weight: 600; color: var(--lo-text); background: none; border: 0; padding: 4px 2px; cursor: pointer; }
  .lo-switch-track { position: relative; width: 36px; height: 20px; flex: none; border-radius: 999px; background: var(--lo-line); transition: background .2s; }
  .lo-switch-track::after { content: ""; position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgb(0 0 0 / .3); transition: transform .2s; }
  .lo-switch[aria-checked="true"] .lo-switch-track { background: var(--lo-demo); }
  .lo-switch[aria-checked="true"] .lo-switch-track::after { transform: translateX(16px); }
  .lo-seg { display: inline-flex; gap: 2px; padding: 3px; background: var(--lo-soft); border: 1px solid var(--lo-line); border-radius: 10px; }
  .lo-seg button { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 6px; font: inherit; font-size: 12px; font-weight: 600; line-height: 1; color: var(--lo-muted); background: transparent; border: 0; border-radius: 7px; padding: 6px 10px; cursor: pointer; white-space: nowrap; }
  .lo-seg button:hover { color: var(--lo-text); }
  .lo-seg button[aria-pressed="true"] { background: var(--lo-surface); color: var(--lo-text); box-shadow: 0 1px 2px rgb(15 23 42 / .14); }
  .lo-seg-count { font-size: 10.5px; font-weight: 700; color: var(--lo-muted); background: var(--lo-soft); border-radius: 999px; padding: 2px 6px; font-variant-numeric: tabular-nums; }
  .lo-seg button[aria-pressed="true"] .lo-seg-count { background: var(--lo-soft); }
  .lo-zonebar { display: flex; align-items: center; gap: 8px 12px; flex-wrap: wrap; padding: 10px 12px 10px 16px; border-top: 1px solid var(--lo-line); }
  .lo-zonebar-label { font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--lo-muted); }
  .lo-zones { display: flex; gap: 6px; flex-wrap: wrap; flex: 1; min-width: 0; }
  .lo-chip { display: inline-flex; align-items: center; gap: 6px; font: inherit; font-size: 12px; font-weight: 600; line-height: 1; color: var(--lo-text); background: var(--lo-surface); border: 1px solid var(--lo-line); border-radius: 999px; padding: 5px 6px 5px 9px; cursor: pointer; transition: background .15s, border-color .15s; }
  .lo-chip:hover { border-color: var(--zone); }
  .lo-chip[aria-pressed="true"] { border-color: var(--zone); background: color-mix(in srgb, var(--zone) 14%, var(--lo-surface)); }
  .lo-chip-count { min-width: 20px; text-align: center; font-size: 10.5px; font-weight: 700; color: var(--lo-muted); background: var(--lo-soft); border-radius: 999px; padding: 2px 6px; font-variant-numeric: tabular-nums; }
  .lo-dot { width: 8px; height: 8px; border-radius: 50%; flex: none; background: var(--zone); box-shadow: 0 0 0 1px var(--lo-ring); }
  .lo-chip:focus-visible, .lo-seg button:focus-visible, .lo-switch:focus-visible, .lo-log-item:focus-visible, .lo-sign:focus-visible { outline: 2px solid var(--lo-accent); outline-offset: 2px; }

  /* Stage: the 3D floor. The canvas is transparent, so the sky gradient follows the theme and the hour. */
  .lo-stage { position: relative; flex: 1; min-height: 340px; overflow: hidden; background: linear-gradient(180deg, var(--lo-sky-top), var(--lo-sky-bottom)); }
  .lo-stage[data-sky="dusk"] { --lo-sky-top: #fbe3c8; --lo-sky-bottom: #eab68c; }
  [data-theme="dark"] .lo-stage[data-sky="dusk"] { --lo-sky-top: #2e2533; --lo-sky-bottom: #17131e; }
  .lo-stage[data-sky="night"] { --lo-sky-top: #18223a; --lo-sky-bottom: #090f1c; }
  .lo-stage canvas { display: block; width: 100%; height: 100%; }
  .lo-labels { position: absolute; inset: 0; touch-action: none; }
  .lo-hud { position: absolute; left: 12px; bottom: 12px; display: flex; gap: 6px; flex-wrap: wrap; z-index: 2; pointer-events: none; max-width: calc(100% - 24px); }
  .lo-pill { font-size: 12px; font-weight: 600; line-height: 1; color: #fff; background: rgb(15 23 42 / .72); backdrop-filter: blur(6px); padding: 7px 10px; border-radius: 999px; }
  .lo-pill.is-hint { font-weight: 500; color: rgb(255 255 255 / .88); }
  .lo-loading, .lo-session { position: absolute; inset: 0; z-index: 5; display: grid; place-items: center; padding: 24px; text-align: center; font-size: 14px; font-weight: 600; color: var(--lo-text); background: color-mix(in srgb, var(--lo-surface) 88%, transparent); backdrop-filter: blur(4px); }
  .lo-loading p, .lo-session p { margin: 12px 0 0; }
  .lo-spinner { display: block; width: 34px; height: 34px; margin: 0 auto; border-radius: 50%; border: 3px solid var(--lo-line); border-top-color: var(--lo-accent); animation: lo-spin .9s linear infinite; }
  .lo-loading.is-error .lo-spinner { display: none; }
  .lo-session-icon { width: 42px; height: 42px; margin: 0 auto; display: grid; place-items: center; border-radius: 50%; background: var(--warning-bg, #fff5dc); color: var(--warning-text, #805b10); }
  .lo-session-icon svg { width: 20px; height: 20px; }

  /* Room signs (clickable) and the plain floor labels */
  .lo-sign { display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 0; border: 0; background: none; font: inherit; cursor: pointer; }
  .lo-sign.is-plain { cursor: default; pointer-events: none; }
  .lo-sign-tag { font-size: 10px; font-weight: 700; line-height: 1; letter-spacing: .04em; color: #fff; background: var(--zone); padding: 3px 6px; border-radius: 5px; box-shadow: 0 1px 2px rgb(0 0 0 / .25); }
  .lo-sign-name { font-size: 10px; font-weight: 600; line-height: 1.15; white-space: nowrap; color: #1f2937; background: rgb(255 255 255 / .9); padding: 2px 6px; border-radius: 5px; box-shadow: 0 1px 2px rgb(0 0 0 / .14); }
  .lo-sign:hover .lo-sign-name { background: #fff; }
  .lo.is-zoomed .lo-sign:not(.is-plain) { flex-direction: row; gap: 0; }
  .lo.is-zoomed .lo-sign-tag { font-size: 11px; padding: 5px 7px; border-radius: 6px 0 0 6px; }
  .lo.is-zoomed .lo-sign-name { font-size: 11.5px; padding: 4px 8px; border-radius: 0 6px 6px 0; }
  .lo.is-zoomed .lo-sign.is-plain .lo-sign-name { border-radius: 6px; }
  /* Narrow stage (phone): only the color tags until the user zooms in, so the names do not collide. */
  .lo.is-compact:not(.is-zoomed) .lo-sign:not(.is-plain) .lo-sign-name, .lo.is-compact:not(.is-zoomed) .lo-sign.is-plain { display: none; }

  /* People's name tags and speech bubbles */
  .lo-tag { pointer-events: none; display: flex; flex-direction: column; align-items: center; gap: 3px; }
  .lo-name { font-size: 10px; font-weight: 600; line-height: 1; background: rgb(15 23 42 / .74); color: #fff; padding: 3px 6px; border-radius: 6px; white-space: nowrap; opacity: 0; transition: opacity .2s; }
  .lo-tag.is-hover .lo-name, .lo-tag.is-selected .lo-name { opacity: 1; }
  .lo-tag.is-selected .lo-name { background: #ca8a04; }
  .lo-bubble { position: relative; max-width: 190px; font-size: 11px; font-weight: 500; line-height: 1.3; text-align: center; color: #0f172a; background: #fff; border: 1px solid #dbe2ea; border-radius: 10px; padding: 5px 9px; box-shadow: 0 3px 10px rgb(15 23 42 / .16); }
  .lo-bubble::after { content: ""; position: absolute; left: 50%; bottom: -5px; width: 8px; height: 8px; background: inherit; border-right: 1px solid #dbe2ea; border-bottom: 1px solid #dbe2ea; transform: translateX(-50%) rotate(45deg); }
  .lo-bubble.is-live { border-color: #dc2626; }
  .lo-bubble.is-live::after { border-color: #dc2626; }
  .lo-bubble.is-live b { color: #fff; background: #dc2626; border-radius: 4px; padding: 1px 4px; font-size: 9px; margin-right: 3px; }
  .lo-bubble.is-view { border-color: #94a3b8; }
  .lo-bubble.is-view::after { border-color: #94a3b8; }
  .lo-bubble.is-view b { color: #fff; background: #64748b; border-radius: 4px; padding: 1px 4px; font-size: 9px; margin-right: 3px; }
  .lo-bubble.is-fun { background: #fef9c3; border-color: #fde68a; }
  .lo-bubble.is-fun::after { border-color: #fde68a; }
  .lo:not(.is-zoomed) .lo-bubble { font-size: 9px; max-width: 130px; padding: 3px 6px; }
  .lo:not(.is-zoomed) .lo-bubble.is-fun { display: none; }

  /* Person card */
  .lo-card { position: absolute; right: 12px; bottom: 12px; z-index: 3; width: 290px; max-width: calc(100% - 24px); font-size: 13px; color: var(--lo-text); background: var(--lo-surface); border: 1px solid var(--lo-line); border-radius: 16px; padding: 14px; box-shadow: 0 14px 36px rgb(15 23 42 / .22); }
  .lo-card-top { display: grid; grid-template-columns: 40px minmax(0, 1fr) auto; gap: 10px; align-items: center; }
  .lo-card h3 { margin: 0; font-size: 15px; font-weight: 600; line-height: 1.25; overflow-wrap: anywhere; }
  .lo-card-role { margin-top: 2px; font-size: 12px; color: var(--lo-muted); }
  .lo-card dl { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 7px 12px; margin: 12px 0 14px; padding-top: 12px; border-top: 1px solid var(--lo-line); font-size: 12.5px; }
  .lo-card dt { color: var(--lo-muted); }
  .lo-card dd { margin: 0; }
  .lo-card-actions { display: flex; gap: 8px; }
  .lo-card-actions .lo-btn { flex: 1; }
  .lo-status { display: inline-flex; align-items: center; gap: 6px; margin-top: 12px; font-size: 12px; font-weight: 600; line-height: 1; padding: 5px 10px; border-radius: 999px; color: var(--lo-muted); background: var(--lo-soft); }
  .lo-status::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
  .lo-status[data-status="in"] { color: var(--success-text, #20653d); background: var(--success-bg, #eaf7ef); }
  .lo-status[data-status="break"] { color: var(--warning-text, #805b10); background: var(--warning-bg, #fff5dc); }
  .lo-status[data-status="online"] { color: var(--info-text, #315b9f); background: var(--info-bg, #edf3ff); }
  .lo-status[data-status="leave"] { color: var(--purple-text, #7040a6); background: var(--purple-bg, #f3eefc); }

  /* Avatars and badges (panel and card) */
  .lo-avatar { width: 32px; height: 32px; flex: none; display: grid; place-items: center; border-radius: 50%; font-size: 11.5px; font-weight: 700; letter-spacing: .02em; color: #fff; background: var(--zone, #64748b); box-shadow: inset 0 0 0 1px rgb(255 255 255 / .18), 0 0 0 1px var(--lo-ring); }
  .lo-avatar.is-lg { width: 40px; height: 40px; font-size: 14px; }
  .lo-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 9.5px; font-weight: 700; line-height: 1; letter-spacing: .05em; padding: 3px 6px; border-radius: 5px; color: var(--lo-demo-text); background: var(--lo-demo-soft); vertical-align: 1px; }
  .lo-badge.is-live { color: #fff; background: #dc2626; }
  .lo-badge.is-view { color: #fff; background: var(--lo-view); }
  .lo-badge.is-live::before { content: ""; width: 5px; height: 5px; border-radius: 50%; background: #fff; animation: lo-pulse 1.8s ease-in-out infinite; }

  /* Activity panel */
  .lo-panel { display: flex; flex-direction: column; min-height: 0; background: var(--lo-surface); border: 1px solid var(--lo-line); border-radius: 16px; box-shadow: var(--shadow-panel, none); overflow: hidden; }
  .lo-panel-head { display: grid; gap: 12px; padding: 14px 16px 12px; border-bottom: 1px solid var(--lo-line); }
  .lo-panel-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
  .lo-panel-title h3 { margin: 0; font-size: 16px; font-weight: 600; }
  .lo-conn { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; line-height: 1; padding: 5px 9px; border-radius: 999px; color: var(--success-text, #20653d); background: var(--success-bg, #eaf7ef); }
  .lo-conn::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; animation: lo-pulse 2s ease-in-out infinite; }
  .lo-conn.is-wait { color: var(--lo-muted); background: var(--lo-soft); }
  .lo-conn.is-off { color: var(--warning-text, #805b10); background: var(--warning-bg, #fff5dc); }
  .lo-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
  .lo-stat { position: relative; background: var(--lo-soft); border-radius: 12px; padding: 10px 11px 9px; }
  .lo-stat svg { position: absolute; top: 10px; right: 10px; width: 14px; height: 14px; color: var(--lo-muted); }
  .lo-stat b { display: block; font-size: 22px; font-weight: 700; line-height: 1.1; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
  .lo-stat span { display: block; margin-top: 3px; font-size: 11.5px; color: var(--lo-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .lo-stat.is-live svg { color: var(--lo-live); }
  .lo-seg.is-full { display: flex; }
  .lo-log { list-style: none; margin: 0; padding: 6px 8px; overflow-y: auto; flex: 1; min-height: 0; }
  .lo-log-item { position: relative; display: grid; grid-template-columns: 32px minmax(0, 1fr); gap: 10px; padding: 10px; border-radius: 12px; cursor: pointer; transition: background .15s; }
  .lo-log-item + .lo-log-item { margin-top: 2px; }
  .lo-log-item:hover { background: var(--lo-soft); }
  .lo-log-item.is-live .lo-avatar { box-shadow: 0 0 0 2px var(--lo-surface), 0 0 0 4px var(--lo-live); }
  .lo-log-item.is-new { animation: lo-arrive .5s ease-out, lo-flash 2.6s ease-out; }
  .lo-log-head { display: flex; align-items: baseline; gap: 8px; min-width: 0; }
  .lo-log-head strong { font-size: 13px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .lo-log-head time { margin-left: auto; font-size: 11.5px; color: var(--lo-muted); white-space: nowrap; font-variant-numeric: tabular-nums; }
  .lo-log-item p { margin: 2px 0 6px; font-size: 12.5px; line-height: 1.4; color: var(--lo-muted); }
  .lo-log-meta { display: flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 600; color: var(--lo-muted); }
  .lo-empty { flex: 1; display: grid; place-content: center; gap: 4px; padding: 24px; text-align: center; font-size: 13px; color: var(--lo-muted); }
  .lo-empty strong { color: var(--lo-text); font-size: 14px; }
  .lo-legend { display: grid; gap: 6px; margin: 0; padding: 10px 16px 12px; border-top: 1px solid var(--lo-line); font-size: 12px; color: var(--lo-muted); }
  .lo-legend > div { display: flex; align-items: center; gap: 8px; }
  .lo-legend .lo-badge { min-width: 40px; justify-content: center; }
  .lo-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

  /* Story mode: menu under the toolbar button and the caption bar on the stage */
  .lo-story-wrap { position: relative; }
  .lo-btn[aria-pressed="true"] { background: var(--lo-accent) !important; border-color: var(--lo-accent) !important; color: #fff !important; }
  .lo-story-menu { position: absolute; top: calc(100% + 6px); left: 0; z-index: 6; width: 300px; max-width: calc(100vw - 32px); display: grid; gap: 2px; padding: 6px; background: var(--lo-surface); border: 1px solid var(--lo-line); border-radius: 12px; box-shadow: 0 14px 36px rgb(15 23 42 / .22); }
  .lo-story-menu button { display: grid; gap: 3px; text-align: left; font: inherit; color: var(--lo-text); background: none; border: 0; border-radius: 8px; padding: 9px 10px; cursor: pointer; }
  .lo-story-menu button:hover, .lo-story-menu button:focus-visible { background: var(--lo-soft); outline: none; }
  .lo-story-menu strong { font-size: 13px; font-weight: 600; }
  .lo-story-menu span { font-size: 11.5px; color: var(--lo-muted); line-height: 1.35; }
  .lo-caption { position: absolute; top: 12px; left: 50%; transform: translateX(-50%); z-index: 4; width: min(560px, calc(100% - 24px)); color: var(--lo-text); background: var(--lo-surface); border: 1px solid var(--lo-line); border-left: 4px solid var(--zone, var(--lo-accent)); border-radius: 12px; padding: 10px 12px; box-shadow: 0 10px 28px rgb(15 23 42 / .2); }
  .lo-cap-top { display: flex; align-items: center; gap: 8px; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--lo-muted); }
  .lo-cap-top .lo-icon-btn { margin-left: auto; }
  .lo-caption h4 { margin: 4px 0 2px; font-size: 15px; font-weight: 600; }
  .lo-caption p { margin: 0; font-size: 12.5px; line-height: 1.4; color: var(--lo-muted); }
  .lo-cap-module { display: inline-block; margin-top: 6px; font-size: 11px; font-weight: 600; color: var(--zone, var(--lo-accent)); }
  .lo-cap-note { margin-top: 4px !important; color: var(--warning-text, #805b10) !important; }
  .lo-cap-dots { display: flex; gap: 4px; margin-top: 8px; }
  .lo-cap-dots span { flex: 1; height: 4px; border-radius: 2px; background: var(--lo-line); }
  .lo-cap-dots span.is-done { background: var(--lo-muted); }
  .lo-cap-dots span.is-now { background: var(--zone, var(--lo-accent)); }
  .lo-badge.is-story { color: #fff; background: #0d9488; }
  @keyframes lo-spin { to { transform: rotate(360deg); } }
  @keyframes lo-pulse { 50% { opacity: .35; } }
  @keyframes lo-arrive { from { opacity: 0; transform: translateY(-6px); } }
  @keyframes lo-flash { from { background: color-mix(in srgb, var(--zone) 24%, var(--lo-surface)); } }
  @media (prefers-reduced-motion: reduce) {
    .lo *, .lo *::before, .lo *::after { animation: none !important; transition: none !important; }
  }
  /* Stacked layout: the stage keeps the floor's shape instead of a fixed height, so there are no empty bands. */
  @media (max-width: 1100px) {
    .lo { grid-template-columns: 1fr; height: auto; min-height: 0; }
    .lo-stage { flex: none; aspect-ratio: 4 / 3; max-height: 72vh; min-height: 300px; }
    .lo-panel { max-height: 520px; }
  }
  @media (max-width: 640px) {
    .lo-toolbar, .lo-zonebar { padding-left: 12px; }
    .lo-btn-text, .lo-zonebar-label, .lo-pill.is-hint { display: none; }
    .lo-stage { aspect-ratio: 1 / 1; }
  }
</style>

</head>
<body>
<header class="lo-top">
  <h1>Live Office</h1>
  <a class="hr-link" href="/shared/executive/dashboard">← GM dashboard</a>
</header>
<main class="lo-page">
<div class="lo" id="lo-root">
  <section class="lo-main" aria-label="Office floor">
    <div class="lo-toolbar">
      <button type="button" class="lo-switch" role="switch" aria-checked="true" data-lo-demo title="Sample workflows of every department, marked DEMO">
        <span class="lo-switch-track" aria-hidden="true"></span>Demo workflows
      </button>
      <div class="lo-field">
        <span id="lo-speed-label">Speed</span>
        <div class="lo-seg" role="group" aria-labelledby="lo-speed-label">
          <button type="button" data-lo-speed="1" aria-pressed="true">1×</button>
          <button type="button" data-lo-speed="2" aria-pressed="false">2×</button>
          <button type="button" data-lo-speed="3" aria-pressed="false">3×</button>
        </div>
      </div>
      <div class="lo-story-wrap" data-lo-story-wrap>
        <button type="button" class="ui-button ui-button-secondary lo-btn" data-lo-story aria-haspopup="menu" aria-expanded="false" aria-pressed="false" title="Follow one process across departments">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>          <span class="lo-btn-text">Story</span>
        </button>
        <div class="lo-story-menu" role="menu" aria-label="Stories" data-lo-story-menu hidden></div>
      </div>
      <span class="lo-spacer"></span>
      <div class="lo-view-actions">
        <button type="button" class="ui-button ui-button-secondary lo-btn" data-lo-reset title="Show the whole floor">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><rect x="7" y="8" width="10" height="8" rx="1"/></svg>          <span class="lo-btn-text">Whole floor</span>
        </button>
        <button type="button" class="ui-button ui-button-secondary lo-btn" data-lo-full aria-pressed="false" title="Full screen">
          <span class="lo-full-enter"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg></span>
          <span class="lo-full-exit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M8 3v3a2 2 0 0 1-2 2H3"/><path d="M21 8h-3a2 2 0 0 1-2-2V3"/><path d="M3 16h3a2 2 0 0 1 2 2v3"/><path d="M16 21v-3a2 2 0 0 1 2-2h3"/></svg></span>
          <span class="lo-btn-text" data-lo-full-label>Full screen</span>
        </button>
      </div>
    </div>

    <div class="lo-stage" data-lo-stage data-sky="day">
      <div class="lo-hud" aria-hidden="true">
        <span class="lo-pill" data-lo-daylight>☀️ Day shift</span>
        <span class="lo-pill is-hint" data-lo-hint>Drag to rotate · Scroll to zoom · Right-drag to move</span>
      </div>
      <div class="lo-caption" data-lo-caption hidden role="region" aria-label="Story">
        <div class="lo-cap-top"><span data-cap-story></span><span aria-hidden="true">·</span><span data-cap-step></span>
          <button type="button" class="ui-icon-button lo-icon-btn" data-cap-stop aria-label="Stop the story" title="Stop the story"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="6" y="6" width="12" height="12" rx="1"/></svg></button></div>
        <h4 data-cap-title></h4>
        <p data-cap-text></p>
        <p class="lo-cap-note" data-cap-note hidden></p>
        <span class="lo-cap-module" data-cap-module></span>
        <div class="lo-cap-dots" data-cap-dots aria-hidden="true"></div>
      </div>
      <div class="lo-card" data-lo-card hidden role="dialog" aria-label="Person details">
        <div class="lo-card-top">
          <span class="lo-avatar is-lg" data-card-avatar aria-hidden="true"></span>
          <div>
            <h3 data-card-name></h3>
            <div class="lo-card-role" data-card-role></div>
          </div>
          <button type="button" class="ui-icon-button lo-icon-btn" data-card-close aria-label="Close" title="Close (Esc)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></button>
        </div>
        <span class="lo-status" data-card-status></span>
        <dl>
          <dt>Now</dt><dd><span class="lo-badge" data-card-kind hidden></span> <span data-card-now></span></dd>
          <dt>Live actions today</dt><dd data-card-count></dd>
        </dl>
        <div class="lo-card-actions">
          <button type="button" class="ui-button ui-button-primary lo-btn" data-card-follow>Follow</button>
        </div>
      </div>
      <div class="lo-loading" data-lo-loading>
        <div><span class="lo-spinner" aria-hidden="true"></span><p data-lo-loading-text>Building the office floor…</p></div>
      </div>
      <div class="lo-session" data-lo-session hidden>
        <div>
          <span class="lo-session-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
          <p>Your session ended, so the Live Office stopped.</p>
          <p><a class="hr-link" href="/index.php">Sign in again</a></p>
        </div>
      </div>
    </div>

    <div class="lo-zonebar">
      <span class="lo-zonebar-label" aria-hidden="true">Departments</span>
      <div class="lo-zones" data-lo-zones role="group" aria-label="Go to a department"></div>
    </div>
  </section>

  <aside class="lo-panel" aria-label="Activity">
    <div class="lo-panel-head">
      <div class="lo-panel-title">
        <h3>Activity</h3>
        <span class="lo-conn is-wait" data-lo-conn role="status">Connecting…</span>
      </div>
      <div class="lo-stats">
        <div class="lo-stat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><b data-lo-count-floor>0</b><span>On the floor</span></div>
        <div class="lo-stat"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg><b data-lo-count-duty>0</b><span>Clocked in</span></div>
        <div class="lo-stat is-live"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg><b data-lo-count-live>0</b><span>Live actions</span></div>
      </div>
      <div class="lo-seg is-full" role="group" aria-label="Show">
        <button type="button" data-lo-filter="all" aria-pressed="true">All <span class="lo-seg-count" data-lo-filter-count="all">0</span></button>
        <button type="button" data-lo-filter="live" aria-pressed="false">Live <span class="lo-seg-count" data-lo-filter-count="live">0</span></button>
        <button type="button" data-lo-filter="demo" aria-pressed="false">Demo <span class="lo-seg-count" data-lo-filter-count="demo">0</span></button>
      </div>
    </div>
    <ul class="lo-log" data-lo-log></ul>
    <div class="lo-empty" data-lo-empty hidden><strong data-lo-empty-title>No activity yet</strong><span data-lo-empty-text>Actions show up here as people work.</span></div>
    <div class="lo-legend">
      <div><span class="lo-badge is-live">LIVE</span>Real action from the audit trail</div>
      <div><span class="lo-badge is-view">VIEWING</span>Page someone has open (not logged)</div>
      <div><span class="lo-badge">DEMO</span>Sample workflow of a department</div>
      <div><span class="lo-badge is-story">STORY</span>One process followed across departments</div>
      <div>Click a person or a row to follow them.</div>
    </div>
    <div class="lo-sr" aria-live="polite" data-lo-announce></div>
  </aside>
</div>
<noscript><p>The Live Office needs JavaScript.</p></noscript>
</main>
<script type="application/json" id="lo-config">@json($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)</script>
<script type="module" src="/assets/js/live-office.js?v={{ $version }}"></script>
</body>
</html>
