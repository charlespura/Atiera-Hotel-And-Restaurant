/**
 * Browser regression suite for tests/browser/partial-navigation-fixture.php.
 * Start an isolated PHP server with that router, and Chrome with a temporary
 * --remote-debugging-port profile. Override HR3_REVIEW_URL / HR3_REVIEW_CDP /
 * HR3_REVIEW_OUTPUT when needed. The fixture never runs application controllers.
 */
import fs from 'node:fs/promises';

const base = process.env.HR3_REVIEW_URL || 'http://127.0.0.1:8784';
const cdp = process.env.HR3_REVIEW_CDP || 'http://127.0.0.1:9234';
const output = process.env.HR3_REVIEW_OUTPUT || '/private/tmp/hr3-partial-review/results.json';
const target = await (await fetch(cdp + '/json/new?about:blank', { method: 'PUT' })).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let sequence = 0;
const pending = new Map(), events = [], checks = [];
socket.onmessage = event => {
    const message = JSON.parse(event.data);
    if (message.id) {
        const job = pending.get(message.id);
        pending.delete(message.id);
        message.error ? job.reject(message.error) : job.resolve(message.result);
    } else events.push(message);
};
const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence; pending.set(id, { resolve, reject });
    socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
    const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
    return result.result.value;
};
const pause = milliseconds => new Promise(resolve => setTimeout(resolve, milliseconds));
const wait = async expression => {
    let lastError;
    for (let index = 0; index < 160; index++) {
        try { if (await evaluate(expression)) return true; } catch (error) { lastError = error; }
        await pause(40);
    }
    throw new Error('Timed out: ' + expression + (lastError ? '\n' + lastError.message : ''));
};
const check = (pass, message, detail) => {
    checks.push({ pass: !!pass, message, ...(detail === undefined ? {} : { detail }) });
    if (!pass) console.error('FAIL: ' + message + (detail === undefined ? '' : ' ' + JSON.stringify(detail)));
};
const assertBrowser = async (expression, message) => check(await evaluate(expression), message);
const ready = page => wait(`document.readyState==='complete' && document.querySelector('#review-page')?.dataset.page===${JSON.stringify(page)} && document.querySelector('#review-page')?.dataset.ready==='true' && !!window.HRTheme && !!window.HRUI`);
const fullNavigate = async route => { await send('Page.navigate', { url: base + '/AtieraHotelAndRestaurant/' + route }); await ready(route.split('/').at(-1).split('.php')[0]); await pause(80); };
const click = async selector => { await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`); };
const snapshotShell = () => evaluate(`window.__reviewSidebar=document.getElementById('sidebar');window.__reviewChat=document.getElementById('chatbotBox');window.__reviewShellToken=window.__reviewDocumentIdentity;true`);
const assertShell = label => assertBrowser(`window.__reviewShellToken===window.__reviewDocumentIdentity && window.__reviewSidebar===document.getElementById('sidebar') && window.__reviewChat===document.getElementById('chatbotBox')`, label);
const requestsSince = index => events.slice(index).filter(event => event.method === 'Network.requestWillBeSent').map(event => ({ url: event.params.request.url, type: event.params.type, method: event.params.request.method }));

await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('Log.enable');
await send('Page.addScriptToEvaluateOnNewDocument', { source: `window.__reviewDocumentIdentity=String(Math.random());localStorage.setItem('wakeWordEnabled','false');localStorage.setItem('sidebar_state','expanded');` });
try {
    for (const width of [1440, 390]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 768 });
        await fullNavigate('hr3/timesheet/dashboard.php');
        await snapshotShell();
        await evaluate(`HRTheme.set('dark');document.getElementById('userInput').value='Keep my assistant draft';document.getElementById('chatContent').insertAdjacentHTML('beforeend','<p id="review-preserved-message">Preserved sample message</p>')`);
        if (width >= 768) await click('#sidebar-toggle');
        else await click('#mobile-menu-button');
        await click('.sidebar-link[href$="/shared/employee/employee.php"]'); await ready('employee');
        await assertShell(`${width}: sidebar and assistant keep the exact DOM nodes after a module click`);
        await assertBrowser(`document.getElementById('userInput').value==='Keep my assistant draft' && !!document.getElementById('review-preserved-message')`, `${width}: assistant conversation and draft survive navigation`);
        await assertBrowser(`document.documentElement.dataset.theme==='dark' || document.documentElement.classList.contains('dark')`, `${width}: selected dark theme survives navigation`);
        if (width >= 768) await assertBrowser(`document.documentElement.classList.contains('sidebar-collapsed')`, `${width}: collapsed sidebar stays collapsed`);
        else await assertBrowser(`!document.documentElement.classList.contains('mobile-navigation-open') && document.getElementById('mobile-menu-overlay').hidden`, `${width}: choosing a page closes the mobile drawer`);
        await assertBrowser(`document.querySelector('.sidebar-link[aria-current="page"]')?.getAttribute('href').endsWith('/shared/employee/employee.php')`, `${width}: sidebar active state follows the destination`);
        await assertBrowser(`document.title==='Review Employee' && document.getElementById('main-content-title').textContent==='Review Employee'`, `${width}: title and account header refresh`);
        await wait(`document.getElementById('review-fetch-result').textContent==='/AtieraHotelAndRestaurant/shared/employee/review-data.json'`);
        await assertBrowser(`getComputedStyle(document.getElementById('review-relative-style')).color==='rgb(13, 97, 135)' && window.review.assets.some(url=>url.includes('/shared/employee/review-relative.js'))`, `${width}: relative page scripts, stylesheet, and fetch use the new module directory`);
        await assertBrowser(`jQuery.fn.DataTable.isDataTable('#review-table') && jQuery('#review-table').DataTable().page.info().recordsTotal===15`, `${width}: actual DataTables initialize on new page content`);
        await click('#review-inline-action');
        await assertBrowser(`document.getElementById('review-action-count').textContent==='1'`, `${width}: inline edit callback resolves the destination page's functions`);
        await click('#review-open-modal');
        await wait(`document.getElementById('review-dialog').getAttribute('aria-hidden')==='false'`);
        await assertBrowser(`document.getElementById('review-dialog').contains(document.activeElement)`, `${width}: newly inserted dialog receives focus`);
        await click('#review-dialog [data-ui-modal-close]');
        await wait(`document.getElementById('review-dialog').getAttribute('aria-hidden')==='true'`);
        await click('[data-module-nav-toggle]');
        await assertBrowser(`document.querySelector('[data-module-nav-toggle]').getAttribute('aria-expanded')==='true'`, `${width}: Configure menu works after replacement`);
        await evaluate(`document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))`);
        await assertBrowser(`document.querySelector('[data-module-nav-toggle]').getAttribute('aria-expanded')==='false'`, `${width}: Configure menu closes with Escape`);
        await click('#review-relative-link'); await ready('addemployee');
        await assertShell(`${width}: relative module links also preserve the sidebar`);
        await assertBrowser(`location.pathname==='/AtieraHotelAndRestaurant/shared/employee/addemployee.php' && location.search==='?filter=active'`, `${width}: relative module link pushes the correct URL`);
        await click('#review-query-link');
        await wait(`location.search==='?filter=approved&department=HR3&tag=one&tag=two' && document.getElementById('review-page').dataset.query===location.search.slice(1)`);
        await assertShell(`${width}: query-only record filters preserve the sidebar`);
        const hashIndex = events.length;
        await click('#review-hash-link'); await wait(`location.hash==='#review-bottom'`);
        check(!requestsSince(hashIndex).some(request => request.type === 'Fetch'), `${width}: same-document hash links retain native anchor behavior`);
        await evaluate(`history.back()`); await wait(`location.hash===''`);
        await evaluate(`history.back()`); await wait(`location.search==='?filter=active' && document.querySelector('#review-page').dataset.query==='filter=active'`);
        await assertShell(`${width}: browser Back restores content without replacing the shell`);
        await evaluate(`history.forward()`); await wait(`location.search.includes('filter=approved') && document.querySelector('#review-page').dataset.query.includes('filter=approved')`);
        await assertShell(`${width}: browser Forward restores the matching content and URL`);
        await evaluate(`document.getElementById('review-filter').requestSubmit(document.querySelector('#review-filter button'))`);
        await wait(`new URLSearchParams(location.search).get('search')==='Alexandra & Rivera' && document.getElementById('review-page').dataset.query===location.search.slice(1)`);
        await assertBrowser(`new URLSearchParams(location.search).getAll('tag').join(',')==='one,two' && new URLSearchParams(location.search).get('apply')==='yes'`, `${width}: GET filter retains duplicate fields, encoding, and clicked submitter`);
        await assertShell(`${width}: GET filtering only replaces page content`);
        await evaluate(`document.getElementById('review-filter-input').value='Programmatic filter';document.getElementById('review-filter').submit();true`);
        await wait(`new URLSearchParams(location.search).get('search')==='Programmatic filter' && document.getElementById('review-page').dataset.query===location.search.slice(1)`);
        await assertShell(`${width}: programmatic GET form.submit also preserves the sidebar`);

        // Return to the same declarations repeatedly; old closures must stop firing.
        for (let visit = 0; visit < 3; visit++) {
            await click('.sidebar-link[href$="/hr3/timesheet/timesheet.php"]'); await ready('timesheet');
            await click('.sidebar-link[href$="/shared/employee/employee.php"]'); await ready('employee');
            await click('#review-inline-action');
            await assertBrowser(`document.getElementById('review-action-count').textContent==='1'`, `${width}: repeat visit ${visit + 1} resets lexical state and keeps callbacks usable`);
        }
        await pause(120);
        const before = await evaluate(`JSON.parse(JSON.stringify({ticks:review.ticks,documents:review.documents,windows:review.windows,jquery:review.jquery}))`);
        await evaluate(`document.dispatchEvent(new Event('reviewProbe'));window.dispatchEvent(new Event('reviewProbe'));jQuery(window).trigger('reviewJqueryProbe');true`);
        await pause(180);
        const after = await evaluate(`JSON.parse(JSON.stringify({ticks:review.ticks,documents:review.documents,windows:review.windows,jquery:review.jquery}))`);
        for (const name of ['documents', 'windows', 'jquery']) {
            check((after[name].employee || 0) === (before[name].employee || 0) + 1 && Object.keys(after[name]).filter(key => key !== 'employee').every(key => (after[name][key] || 0) === (before[name][key] || 0)), `${width}: ${name} handlers from old pages are cleaned up`, { before: before[name], after: after[name] });
        }
        check(after.ticks.employee > before.ticks.employee && Object.keys(after.ticks).filter(key => key !== 'employee').every(key => after.ticks[key] === before.ticks[key]), `${width}: page intervals stop when their content is removed`, { before: before.ticks, after: after.ticks });
        await assertShell(`${width}: repeated navigation retains the original sidebar and assistant`);
        await click('#review-slow-link'); await pause(80);
        await click('.sidebar-link[href$="/hr3/timesheet/timesheet.php"]'); await ready('timesheet'); await pause(900);
        await assertBrowser(`location.pathname==='/AtieraHotelAndRestaurant/hr3/timesheet/timesheet.php' && document.getElementById('review-page').dataset.page==='timesheet'`, `${width}: a slower previous request cannot overwrite the most recent page`);
        await assertShell(`${width}: cancelled navigation preserves the shell`);
        await assertBrowser(`document.querySelectorAll('#sidebar').length===1 && document.querySelectorAll('#chatbotBox').length===1 && document.querySelectorAll('iframe').length===0`, `${width}: no duplicated shell or iframe is introduced`);
        await assertBrowser(`document.documentElement.scrollWidth<=innerWidth`, `${width}: page replacement remains inside the viewport`);
    }

    // Native fallbacks protect form semantics, actions, and non-shell documents.
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
    await fullNavigate('shared/employee/employee.php');
    await send('Browser.setDownloadBehavior', {behavior:'deny'});
    const downloadToken=await evaluate(`window.__reviewDocumentIdentity`), downloadEvents=events.length;
    await click('#review-download-link');await pause(180);
    check(!requestsSince(downloadEvents).some(request=>request.type==='Fetch'&&request.url.includes('download=1'))&&await evaluate(`window.__reviewDocumentIdentity`)===downloadToken,'download links bypass page fetching and leave the visible page intact');
    const prePostToken = await evaluate(`window.__reviewDocumentIdentity`);
    const postEvents = events.length;
    await evaluate(`document.getElementById('review-post').requestSubmit(document.querySelector('#review-post button'))`);
    await wait(`document.getElementById('review-page')?.dataset.method==='POST'`);
    check(await evaluate(`window.__reviewDocumentIdentity`) !== prePostToken, 'POST form follows native navigation rather than replaying a mutation through fetch');
    await assertBrowser(`JSON.parse(document.getElementById('review-page').dataset.post).note==='Keep these exact fields' && JSON.parse(document.getElementById('review-page').dataset.post).save==='record'`, 'native POST preserves values and submitter');
    check(requestsSince(postEvents).some(request => request.type === 'Document' && request.method === 'POST') && !requestsSince(postEvents).some(request => request.type === 'Fetch' && request.method === 'POST'), 'POST is submitted once as an actual document request');
    for (const [selector, marker, label] of [['#review-mutation-link', '#review-standalone', 'mutation endpoint'], ['#review-standalone-link', '#review-standalone', 'standalone destination'], ['#review-login-link', '#review-standalone', 'server redirect to login'], ['#review-404-link', '#review-404', '404 response']]) {
        await fullNavigate('shared/employee/employee.php');
        const token = await evaluate(`window.__reviewDocumentIdentity`);
        const index = events.length;
        await click(selector); await wait(`!!document.querySelector(${JSON.stringify(marker)})`);
        check(await evaluate(`window.__reviewDocumentIdentity`) !== token, `${label} uses a full native document fallback`);
        if (selector === '#review-login-link') await assertBrowser(`location.pathname==='/AtieraHotelAndRestaurant/index.php' && location.search==='?expired=1'`, 'login fallback honors the final server redirect URL');
        if (selector === '#review-mutation-link') check(!requestsSince(index).some(request => request.type === 'Fetch' && request.url.includes('delete-employee.php')), 'mutation links are never prefetched or fetched as page navigation');
    }

    const exceptions = events.filter(event => event.method === 'Runtime.exceptionThrown');
    check(exceptions.length === 0, 'no browser application exceptions, including lexical redeclarations or stale callbacks', exceptions.map(event => event.params.exceptionDetails.exception?.description || event.params.exceptionDetails.text));
    await fs.writeFile(output, JSON.stringify({ passed: checks.filter(item => item.pass).length, failed: checks.filter(item => !item.pass).length, checks, exceptions }, null, 2));
    console.log(JSON.stringify({ passed: checks.filter(item => item.pass).length, failed: checks.filter(item => !item.pass).length, output }));
    if (checks.some(item => !item.pass)) process.exitCode = 1;
} catch (error) {
    await fs.writeFile(output, JSON.stringify({ error: error.stack, checks, exceptions: events.filter(event => event.method === 'Runtime.exceptionThrown') }, null, 2));
    throw error;
} finally {
    await send('Page.close'); socket.close();
}
