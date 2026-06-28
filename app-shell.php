<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| CONFIG
|--------------------------------------------------------------------------
*/

$siteRoot = __DIR__; // /public_html
$defaultInternal = '/timesheet/dashboard.php';

$modules = [
    'shift',
    'leave',
    'claims',
    'timesheet',
    'timeAndattendance',
    'timeCheck',
    'employee',
    'settings',
    'user',
    'include'
];

/*
|--------------------------------------------------------------------------
| GET REQUESTED PAGE
|--------------------------------------------------------------------------
*/

$requestedPage = $_GET['page'] ?? $defaultInternal;

/* Clean path */
$requestedPage = '/' . trim($requestedPage, '/');

/* Security: block traversal or external URLs */
if (
    strpos($requestedPage, '..') !== false ||
    filter_var($requestedPage, FILTER_VALIDATE_URL)
) {
    $requestedPage = $defaultInternal;
}

/*
|--------------------------------------------------------------------------
| BYPASS SHELL FOR SPECIFIC PAGES (e.g., clock-in)
|--------------------------------------------------------------------------
*/
$bypassPages = [
    '/public_html/timeCheck/clockin.php',
    '/timeCheck/clockin.php',
    '/timeCheck/clockin'
];

if (in_array($requestedPage, $bypassPages, true)) {
    header("Location: /public_html/timeCheck/clockin.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| RESOLVE FILE
|--------------------------------------------------------------------------
*/

$candidates = [];

/* direct path */
$candidates[] = $requestedPage;

/* try /user shorthand */
if (strpos($requestedPage, '/user/') !== 0) {
    $candidates[] = '/user' . $requestedPage;
}

/* try module folders */
$baseName = basename($requestedPage);

foreach ($modules as $module) {
    $candidates[] = "/$module/$baseName";
}

/*
|--------------------------------------------------------------------------
| FIND VALID FILE
|--------------------------------------------------------------------------
*/

$resolvedInternal = $defaultInternal;

foreach ($candidates as $candidate) {

    $abs = realpath($siteRoot . $candidate);

    if (
        $abs &&
        strpos($abs, $siteRoot) === 0 &&
        is_file($abs)
    ) {
        $resolvedInternal = str_replace($siteRoot, '', $abs);
        break;
    }
}

/*
|--------------------------------------------------------------------------
| BUILD IFRAME URL
|--------------------------------------------------------------------------
*/

$requestedPage = '/public_html' . $resolvedInternal;
$initialSrc = $requestedPage . '?embed=1';
?>

<?php 
$themeSyncPath = dirname(__DIR__) . '/include/theme-sync.php';
if (file_exists($themeSyncPath)) {
    include $themeSyncPath;
} else {
    // Fallback for different server structures
    $themeSyncPath = __DIR__ . '/../include/theme-sync.php';
    if (file_exists($themeSyncPath)) {
        include $themeSyncPath;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>App Shell</title>

<script src="https://cdn.tailwindcss.com"></script>

<link rel="icon" type="image/png" href="picture/logo2.png">
<link rel="stylesheet" href="/public_html/src/output.css">

<style>
#spa-loader{
    background:rgba(17,24,39,.1);
    backdrop-filter:blur(2px);
}

:root {
    --shell-bg: #f1f5f9;
    --shell-panel: #ffffff;
    --shell-text: #0f172a;
    --shell-muted: #475569;
    --shell-border: rgba(15,23,42,0.1);
    --shell-toggle-bg: #ffffff;
    --shell-toggle-text: #0f172a;
    --shell-toggle-shadow: 0 8px 30px rgba(15,23,42,0.15);
    color-scheme: light;
}

:root[data-theme='dark'] {
    --shell-bg: #020817;
    --shell-panel: #0f172a;
    --shell-text: #f8fafc;
    --shell-muted: #cbd5f5;
    --shell-border: rgba(248,250,252,0.08);
    --shell-toggle-bg: #1f2937;
    --shell-toggle-text: #f8fafc;
    --shell-toggle-shadow: 0 8px 25px rgba(2,6,23,0.7);
    color-scheme: dark;
}

body {
    background-color: var(--shell-bg);
    color: var(--shell-text);
    transition: background-color 0.3s ease, color 0.3s ease;
}

#spa-frame {
    background-color: var(--shell-panel);
    transition: background-color 0.3s ease, color 0.3s ease;
}


.theme-toggle-btn {
    border: 1px solid var(--shell-border);
    color: var(--shell-toggle-text);
    background-color: var(--shell-toggle-bg);
    padding: 0.45rem 0.9rem;
    border-radius: 999px;
    box-shadow: var(--shell-toggle-shadow);
    font-size: 0.85rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    transition: transform 0.2s ease, background-color 0.2s ease, color 0.2s ease;
}

.theme-toggle-btn:hover {
    transform: translateY(-1px);
}

.theme-toggle-btn:focus-visible {
    outline: 2px solid rgba(96,165,250,0.8);
    outline-offset: 2px;
}
</style>

</head>

<body class="h-screen overflow-hidden">
<?php include_once __DIR__ . '/include/accessibilityMenu.php'; ?>

<div class="flex h-full relative">
  <!-- <div class="absolute top-4 right-4 z-30">
    <button id="themeToggleBtn" type="button" class="theme-toggle-btn" aria-label="Toggle dark mode">
      🌙 Dark
    </button>
  </div> -->

<?php include __DIR__.'/sidebar.php'; ?>

<div class="flex-1 relative bg-gray-100">

<div id="spa-loader" class="hidden absolute inset-0 z-20 flex items-center justify-center">
<div class="h-10 w-10 rounded-full border-4 border-gray-200 border-t-blue-500 animate-spin"></div>
</div>

<iframe
id="spa-frame"
name="spa-frame"
src="<?= htmlspecialchars($initialSrc, ENT_QUOTES) ?>"
class="w-full h-full border-0"
style="background: var(--shell-panel);"
allowfullscreen
title="Content"
></iframe>

</div>
</div>

<script>

(function(){

const frame = document.getElementById('spa-frame');
const loader = document.getElementById('spa-loader');

const navLinks = document.querySelectorAll('#sidebar a.sidebar-link, .bottom-nav a');

const defaultTarget = "<?= addslashes($requestedPage) ?>";
const bypassPages = [
    '/public_html/timeCheck/clockin.php',
    '/timeCheck/clockin.php',
    '/timeCheck/clockin'
];

/* normalize url */

const normalizeUrl = (url)=>{
    const u = new URL(url, window.location.origin);
    return u.pathname + u.search;
};

const themeStorageKey = 'app-shell-theme';
const themeToggleBtn = document.getElementById('themeToggleBtn');
const rootElement = document.documentElement;
let activeTheme = 'light';

const normalizeTheme = (value)=>{
    return value === 'dark' ? 'dark' : 'light';
};

const updateThemeButton = (theme)=>{
    if(!themeToggleBtn) return;
    const next = theme === 'dark' ? 'light' : 'dark';
    const icon = next === 'dark' ? '🌙' : '☀️';
    const label = next === 'dark' ? 'Dark mode' : 'Light mode';
    themeToggleBtn.innerHTML = `${icon} ${label}`;
    themeToggleBtn.setAttribute('aria-label', `Switch to ${next} theme`);
};

const applyTheme = (value, persist=false)=>{
    const normalized = normalizeTheme(value);
    activeTheme = normalized;
    rootElement.dataset.theme = normalized;
    rootElement.classList.remove('theme-light','theme-dark');
    rootElement.classList.add(`theme-${normalized}`);
    document.body.dataset.theme = normalized;
    updateThemeButton(normalized);
    if(persist){
        try {
            localStorage.setItem(themeStorageKey, normalized);
        } catch (err) {
            console.error('Unable to persist theme preference', err);
        }
    }
};

const sendThemeToFrame = ()=>{
    if(!frame?.contentWindow) return;
    frame.contentWindow.postMessage({ type:'theme', value: activeTheme }, window.location.origin);
};

const initTheme = ()=>{
    const storedTheme = (()=>{
        try {
            return localStorage.getItem(themeStorageKey);
        } catch {
            return null;
        }
    })();
    const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
    const initial = storedTheme || (prefersDark ? 'dark' : 'light');
    applyTheme(initial);
    sendThemeToFrame();
};

if(themeToggleBtn){
    themeToggleBtn.addEventListener('click', ()=>{
        const nextTheme = activeTheme === 'dark' ? 'light' : 'dark';
        applyTheme(nextTheme, true);
        sendThemeToFrame();
    });
}

window.addEventListener('storage',(event)=>{
    if(event.key === themeStorageKey && event.newValue){
        applyTheme(event.newValue);
        sendThemeToFrame();
    }
});

window.addEventListener('message',(event)=>{
    if(event.data?.type === 'request-theme'){
        sendThemeToFrame();
    }

    if(event.data?.type === 'toggle-theme'){
        const next = activeTheme === 'dark' ? 'light' : 'dark';
        applyTheme(next, true);
        sendThemeToFrame();
    }
});

initTheme();

/* embed parameter */

const withEmbed = (url)=>{
    const u = new URL(url, window.location.origin);
    u.searchParams.set('embed','1');
    return u.toString();
};

/* active link highlight */

const setActiveLinkByUrl = (targetUrl)=>{

const target = new URL(targetUrl, window.location.origin);

document.querySelectorAll('#sidebar a.sidebar-link').forEach(link=>{

link.classList.remove('bg-gray-700','font-semibold');

const linkUrl = new URL(link.href, window.location.origin);

if(linkUrl.pathname === target.pathname){
link.classList.add('bg-gray-700','font-semibold');
}

});

document.querySelectorAll('.bottom-nav a').forEach(link=>{

link.classList.remove('active');

const linkUrl = new URL(link.href, window.location.origin);

if(linkUrl.pathname === target.pathname){
link.classList.add('active');
}

});

};

/* load iframe */

const loadTarget = (url,pushHistory=true)=>{

const normalized = normalizeUrl(url);

/* Open bypass pages in a new tab instead of the shell */
if(bypassPages.includes(normalized)){
    loader?.classList.add('hidden');
    window.open(normalized,'_blank');
    return;
}

loader?.classList.remove('hidden');

frame.src = withEmbed(normalized);

setActiveLinkByUrl(normalized);

if(pushHistory){

const params = new URLSearchParams(window.location.search);

params.set('page',normalized);

history.pushState(
{target:normalized},
'',
`${window.location.pathname}?${params.toString()}`
);

}

};

/* sidebar navigation */

navLinks.forEach(link=>{

link.addEventListener('click',(e)=>{

if(
e.metaKey ||
e.ctrlKey ||
e.shiftKey ||
e.altKey ||
link.target === '_blank'
) return;

e.preventDefault();

loadTarget(link.href);

});

});

/* intercept iframe links */

const attachFrameInterceptors = ()=>{

const doc = frame?.contentDocument;

if(!doc) return;

/* Hijack fullscreen button inside iframe to fullscreen the shell (keep sidebar visible) */
const bindFullscreen = ()=>{
const btn = doc.getElementById('fullscreenBtn');
if(!btn || btn.dataset.shellFsBound) return;
btn.dataset.shellFsBound = '1';
btn.addEventListener('click',(e)=>{
e.preventDefault();
e.stopPropagation();
if(!document.fullscreenElement){
document.documentElement.requestFullscreen().catch(()=>{});
}else{
document.exitFullscreen().catch(()=>{});
}
},true);
};

bindFullscreen();

doc.addEventListener('click',(e)=>{

if(e.defaultPrevented) return;

const anchor = e.target.closest('a');

if(!anchor) return;

const href = anchor.getAttribute('href');

if(
!href ||
href.startsWith('#') ||
href.startsWith('mailto:') ||
href.startsWith('tel:') ||
href.startsWith('javascript:')
) return;

const base = doc.location.href;

const url = new URL(href, base);

if(url.origin !== window.location.origin) return;

e.preventDefault();

loadTarget(url.toString());

},true);

};

/* sync page title */

const syncShellTitle = ()=>{

const doc = frame?.contentDocument;

const childTitle = doc?.title?.trim();

if(childTitle){
document.title = childTitle;
}


};

/* iframe load */

frame?.addEventListener('load',()=>{

loader?.classList.add('hidden');

attachFrameInterceptors();

syncShellTitle();
sendThemeToFrame();

});

/* browser back button */

window.addEventListener('popstate',(event)=>{

const target = event.state?.target || defaultTarget;

loadTarget(target,false);

});

/* initial load */

const params = new URLSearchParams(window.location.search);

const initialPage = params.get('page');

if(initialPage && initialPage !== defaultTarget){
loadTarget(initialPage,false);
}else{
setActiveLinkByUrl(defaultTarget);
}

})();

</script>

</body>
</html>
