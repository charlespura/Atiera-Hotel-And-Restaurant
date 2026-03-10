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
</style>

</head>

<body class="h-screen overflow-hidden bg-gray-50">

<div class="flex h-full">

<?php include __DIR__.'/sidebar.php'; ?>

<div class="flex-1 relative bg-gray-100">

<div id="spa-loader" class="hidden absolute inset-0 z-20 flex items-center justify-center">
<div class="h-10 w-10 rounded-full border-4 border-gray-200 border-t-blue-500 animate-spin"></div>
</div>

<iframe
id="spa-frame"
name="spa-frame"
src="<?= htmlspecialchars($initialSrc, ENT_QUOTES) ?>"
class="w-full h-full border-0 bg-white"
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
