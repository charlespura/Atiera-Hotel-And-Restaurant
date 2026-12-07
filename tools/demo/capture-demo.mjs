/** Capture the real, already-authenticated UI. See docs/demonstration.md.
 * This recording-only browser tab rejects all non-GET requests and mutation
 * links. It never logs in, reads passwords, submits or approves business data.
 */
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { execFileSync, spawn } from 'node:child_process';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const args = process.argv.slice(2);
function option(name, fallback) { const i = args.indexOf(name); return i < 0 ? fallback : args[i + 1]; }
const cdp = option('--cdp', 'http://127.0.0.1:9238');
const base = option('--base', 'http://localhost/AtieraHotelAndRestaurant/');
const output = option('--output', '/tmp/hr3-real-capture');
const voices = option('--voices', '/tmp/hr3-demo-review/real-voices');
const only = option('--only', '').split(',').filter(Boolean);
const story = JSON.parse(await fs.readFile(path.join(root, 'tools/demo/storyboard.json'), 'utf8'));
const width = 1600, height = 900, fps = 8;
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
await fs.mkdir(output, { recursive: true });

const pages = await (await fetch(cdp + '/json')).json();
const loggedIn = pages.find(t => t.type === 'page' && new URL(t.url).origin === new URL(base).origin);
if (!loggedIn) throw Error('Open the local application and sign in in the recording browser first.');
const existing = new WebSocket(loggedIn.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { existing.onopen = resolve; existing.onerror = reject; });
const created = await new Promise((resolve, reject) => {
  existing.onmessage = event => { const m = JSON.parse(event.data); if (m.id === 1) m.error ? reject(m.error) : resolve(m.result); };
  existing.send(JSON.stringify({ id: 1, method: 'Target.createTarget', params: { url: 'about:blank', background: true } }));
});
existing.close();
const targets = await (await fetch(cdp + '/json')).json();
const target = targets.find(t => t.id === created.targetId);
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
let sequence = 0;
const pending = new Map(), blocked = [], warnings = [];
socket.onmessage = event => {
  const m = JSON.parse(event.data);
  if (m.id) {
    const job = pending.get(m.id); pending.delete(m.id);
    if (job) m.error ? job.reject(m.error) : job.resolve(m.result);
  } else if (m.method === 'Fetch.requestPaused') {
    const req = m.params.request;
    const mutation = req.method !== 'GET' && req.method !== 'HEAD' || /[?&](?:delete_id|delete|approve|reject|action|reset|disconnect)=/i.test(req.url) || /\/syncEmployee\.php/i.test(req.url);
    if (mutation) {
      blocked.push({ method: req.method, url: new URL(req.url).pathname });
      send('Fetch.failRequest', { requestId: m.params.requestId, errorReason: 'Aborted' }).catch(() => {});
    } else send('Fetch.continueRequest', { requestId: m.params.requestId }).catch(() => {});
  }
};
function send(method, params = {}) {
  return new Promise((resolve, reject) => {
    const id = ++sequence; pending.set(id, { resolve, reject });
    socket.send(JSON.stringify({ id, method, params }));
  });
}
async function evaluate(expression) {
  const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  if (result.exceptionDetails) throw Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
  return result.result.value;
}
async function wait(expression, timeout = 7000) {
  const end = Date.now() + timeout;
  while (Date.now() < end) { if (await evaluate(expression)) return; await pause(100); }
  throw Error('UI did not become ready: ' + expression);
}

// Mask only the recording document. Source PHP, database values, application
// CSS and the user's original browser tab are never changed.
const recordingSetup = `(() => {
  localStorage.setItem('wakeWordEnabled', 'false');
  localStorage.setItem('sidebar_state', 'expanded');
  localStorage.setItem('nextEmployeeSync', new Date(Date.now() + 60000).toISOString());
  localStorage.removeItem('chatHistory');
  document.addEventListener('submit', e => {
    if ((e.target.method || 'get').toLowerCase() !== 'get') { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  document.addEventListener('click', e => {
    const link = e.target.closest('a[href]');
    if (link && /[?&](?:approve|reject|delete_id|delete|action|reset|disconnect)=/.test(link.href)) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  window.__demoMask = () => {
    const set = (e, value) => { if (e && e.textContent !== value) e.textContent = value; };
    set(document.querySelector('.sidebar-user-copy strong'), 'Demo Administrator');
    set(document.querySelector('.sidebar-avatar'), 'DA');
    set(document.querySelector('#userDropdownToggle .font-semibold'), 'Demo Administrator');
    document.querySelectorAll('#profileContainer img').forEach(img => {
      if (!img.src.endsWith('/picture/logo2.png')) img.src = ${JSON.stringify(new URL('picture/logo2.png', base).href)};
    });
    document.querySelectorAll('img[alt="QR Code"], img[src*="otpauth"], #qrcode, #recovery-codes').forEach(e => { e.style.visibility = 'hidden'; });
    document.querySelectorAll('table').forEach(table => {
      const labels = Array.from(table.querySelectorAll('thead tr:first-child th')).map(e => e.innerText.trim().toLowerCase());
      Array.from(table.querySelectorAll('tbody tr')).forEach((row, i) => {
        Array.from(row.cells).forEach((cell, j) => {
          const label = labels[j] || '';
          if (!label || /action|status|department|position|event/.test(label)) return;
          let value;
          if (/email/.test(label)) value = 'employee' + (i + 1) + '@example.com';
          else if (/phone|contact/.test(label)) value = '09•• ••• ••••';
          else if (/address/.test(label)) value = 'Sample address';
          else if (/reason|remarks|description/.test(label)) value = 'Sample supporting details';
          else if (/approved by|approver/.test(label)) value = 'Demo Administrator';
          else if (/reference|employee.?id|employee code|^code$|username/.test(label)) value = 'DEMO-' + String(i + 1).padStart(3, '0');
          else if (/first name/.test(label)) value = 'Demo';
          else if (/last name/.test(label)) value = 'Employee ' + (i + 1);
          else if (/employee|^name$|full name/.test(label)) value = 'Demo Employee ' + String(i + 1).padStart(2, '0');
          if (value !== undefined) {
            if (!cell.querySelector('a,button,input,select')) set(cell, value);
            else {
              const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
              const nodes = []; while (walker.nextNode()) if (walker.currentNode.textContent.trim()) nodes.push(walker.currentNode);
              if (nodes[0] && nodes[0].textContent !== value) nodes[0].textContent = value;
              nodes.slice(1).forEach(n => { if (n.parentElement.closest('button,a') === null && n.textContent !== '') n.textContent = ''; });
            }
          }
        });
      });
    });
    document.querySelectorAll('main img:not([alt="QR Code"])').forEach(img => {
      if (/uploads|reference|profile|attachment/.test(img.src) && !img.closest('#chatbotBox')) img.style.visibility = 'hidden';
    });
    document.querySelectorAll('#suggestions > div').forEach((e,i) => set(e, 'Demo Employee ' + String(i+1).padStart(2,'0')));
    const input = document.querySelector('#employeeInput[name="employee_id"]');
    if (input && document.querySelector('#employee_id') && input.value && input.value !== 'Demo Employee 01') input.value = 'Demo Employee 01';
    document.querySelectorAll('a[href*="discord.com/users/"]').forEach(e => set(e, 'Demo account connected'));
    if (location.pathname.endsWith('/employee-claims-detail.php')) {
      set(document.querySelector('main h3.text-2xl'), 'Demo Employee 01');
      document.querySelectorAll('main p').forEach(e => { if (e.textContent.trim().startsWith('Employee ID:')) set(e, 'Employee ID: DEMO-001'); });
    }
    if (location.pathname.endsWith('/setting.php')) {
      document.querySelectorAll('span.font-semibold').forEach(e => { if (/Connected/.test(e.textContent)) set(e, 'Demo account Connected'); });
    }
    if (location.pathname.endsWith('/timesheet-report.php')) {
      const employee = document.querySelector('input[list="employees"]');
      if (employee?.value && employee.value !== 'DEMO-001') employee.value = 'DEMO-001';
    }
  };
  document.addEventListener('DOMContentLoaded', () => {
    window.HRTheme?.set('dark');
    const style = document.createElement('style');
    style.textContent = '#demo-recording-cursor{position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;width:22px;height:28px;filter:drop-shadow(0 2px 3px #0008);transition:transform .6s ease;transform:translate(1440px,820px)}.sidebar-user-copy strong{font-size:12px}#userDropdownToggle .font-semibold{font-size:12px}';
    document.head.append(style);
    const cursor = document.createElement('div'); cursor.id = 'demo-recording-cursor';
    cursor.innerHTML = '<svg viewBox="0 0 22 28"><path d="M2 2v21l6-6 4 9 4-2-4-8h8Z" fill="white" stroke="#14213b" stroke-width="1.5"/></svg>';
    document.body.append(cursor);
    window.__demoMask();
    const observer = new MutationObserver(() => window.__demoMask());
    observer.observe(document.body, { childList: true, subtree: true });
    setInterval(window.__demoMask, 400);
  });
})();`;

async function navigate(route) {
  const url = new URL(route, base);
  if (url.origin !== new URL(base).origin || /[?&](?:approve|reject|delete|action)=/.test(url.href)) throw Error('Not a read-only application route');
  await send('Page.navigate', { url: url.href });
  await wait(`document.readyState === 'complete'`);
  await pause(700);
  const current = await evaluate('location.pathname');
  if (current.endsWith('/index.php') && !url.pathname.endsWith('/index.php')) throw Error('Recording session expired. Sign in again.');
  await evaluate(`window.HRTheme?.set('dark');window.__demoMask?.();true`);
}
async function point(selector) {
  const position = await evaluate(`(() => { const e=document.querySelector(${JSON.stringify(selector)}); if(!e)return false;const b=e.getBoundingClientRect();const x=Math.max(2,Math.min(innerWidth-30,b.x+b.width*.55)),y=Math.max(2,Math.min(innerHeight-35,b.y+b.height*.6));const c=document.getElementById('demo-recording-cursor');if(c)c.style.transform='translate('+x+'px,'+y+'px)';return {x,y};})()`);
  if (!position) return false;
  await send('Input.dispatchMouseEvent', { type:'mouseMoved', ...position });
  return true;
}
async function click(selector) {
  await point(selector); await pause(650);
  return evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});if(!e)return false;if(e.type==='submit')throw Error('Refusing submit');e.click();return true;})()`);
}
async function scrollTo(selector, block = 'center') {
  await wait(`!!document.querySelector(${JSON.stringify(selector)})`, 2500);
  return evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});if(!e)return false;e.scrollIntoView({behavior:'smooth',block:${JSON.stringify(block)}});return true;})()`);
}
async function fill(selector, value, dispatch = true) {
  await point(selector);
  return evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});if(!e)return false;e.value=${JSON.stringify(value)};${dispatch ? "e.dispatchEvent(new Event('input',{bubbles:true}));" : ''}return true;})()`);
}
async function hover(selector) {
  await point(selector);
  const { root: document } = await send('DOM.getDocument');
  const { nodeId } = await send('DOM.querySelector', { nodeId:document.nodeId, selector });
  if (!nodeId) return false;
  await send('CSS.forcePseudoState', { nodeId, forcedPseudoClasses:['hover'] });
  return true;
}
async function choose(selector, label) {
  await point(selector);
  return evaluate(`(() => {const e=document.querySelector(${JSON.stringify(selector)});if(!e)return false;const o=Array.from(e.options).find(x=>x.textContent.toLowerCase().includes(${JSON.stringify(label.toLowerCase())}));if(!o)return false;e.value=o.value;e.dispatchEvent(new Event('change',{bubbles:true}));return true;})()`);
}

function stepsFor(id) {
  switch(id) {
    case 'login': return [[.15,()=>fill('#username','demo.administrator@example.com')],[.35,()=>fill('#password','DemonstrationOnly',false)],[.65,()=>point('#loginForm button[type="submit"]')]];
    case 'dashboard': return [[.35,()=>scrollTo('canvas:last-of-type')],[.76,()=>scrollTo('#main-content-title','start')]];
    case 'employee': return [[.22,()=>point('input[name="search_name"]')],[.46,()=>navigate('shared/employee/addemployee.php')],[.72,async()=>{await fill('#employee_code','DEMO-001');await fill('#first_name','Demo');await fill('#last_name','Employee');await scrollTo('#hire_date');}]];
    case 'attendance': return [[.2,()=>scrollTo('#attendanceTable')],[.48,()=>navigate('hr3/time-attendance/timeAnomaly.php')],[.76,()=>scrollTo('#anomaliesTable')]];
    case 'schedule': return [[.12,()=>choose('#departmentSelect','HR3')],[.28,()=>choose('#positionSelect','HR3 Admin')],[.5,()=>scrollTo('#scheduleContainer')],[.75,()=>point('#scheduleContainer select')]];
    case 'timesheet': return [[.13,()=>navigate('hr3/timesheet/timesheet.php?status=Pending')],[.3,()=>scrollTo('#timesheetTable')],[.46,()=>click('#timesheetTable tbody input[type="checkbox"]')],[.62,()=>scrollTo('#bulkForm','start')],[.78,()=>evaluate(`(() => {const e=document.querySelector('.timesheet-records');if(!e)return false;e.scrollTo({left:e.scrollWidth,behavior:'smooth'});return true;})()`)]];
    case 'leave': return [[.12,()=>scrollTo('#employeeInput')],[.23,async()=>{await fill('#employeeInput','a');await click('#suggestions > div');await choose('#leaveTypeSelect','Vacation');}],[.43,async()=>{await fill('input[name="start_date"]','2026-11-16',false);await fill('input[name="end_date"]','2026-11-17',false);await fill('textarea[name="reason"]','Sample family commitment');await scrollTo('textarea[name="reason"]');}],[.66,()=>scrollTo('#leaveTable')],[.85,()=>point('#leaveTable tbody tr td:last-child')]];
    case 'balances': return [[.25,()=>scrollTo('#balanceTable')],[.6,()=>point('#balanceTable thead')]];
    case 'claims': return [[.22,async()=>{await evaluate(`(() => {const e=document.getElementById('employeeSelect');e.add(new Option('Demo Employee 01','demo-recording-only',true,true));if(window.jQuery)jQuery(e).trigger('change');return true;})()`);await choose('select[name="event_type_id"]','Training');}],[.42,()=>choose('select[name="currency_code"]','Philippine')],[.6,()=>fill('textarea[name="remarks"]','Sample training expense with supporting receipts')],[.8,()=>point('button[name="create_claim"]')]];
    case 'claimreview': return [[.2,()=>scrollTo('#claimsTable')],[.43,async()=>{const url=await evaluate(`(() => {const rows=Array.from(document.querySelectorAll('#claimsTable tbody tr'));const row=rows.find(r=>Number(r.cells[6]?.textContent.trim())>0)||rows[0];return row?.querySelector('a[href*="employee-claims-detail.php"]')?.href;})()`);if(url)await navigate(url);}],[.65,()=>scrollTo('#claimsTable')],[.8,()=>evaluate(`(() => {const table=document.querySelector('#claimsTable');if(!table)return false;if(window.jQuery?.fn?.DataTable?.isDataTable(table))jQuery(table).DataTable().search('Paid').draw();window.__demoMask?.();return true;})()`)],[.9,()=>point('#claimsTable tbody tr:first-child')]];
    case 'assistant': return [[.1,()=>click('#chatbotToggle')],[.36,()=>fill('#userInput','Show my shift schedule')],[.65,()=>point('#chatMoreBtn')]];
    case 'security': return [[.2,()=>scrollTo('#usersTable')],[.45,()=>navigate('shared/user/setting.php')],[.76,()=>scrollTo('main h2:last-of-type')]];
    case 'reports': return [[.15,()=>point('#filterForm')],[.3,()=>hover('.export-dropdown')],[.52,()=>navigate('hr3/timesheet/timesheet-report.php')],[.68,async()=>{const id=await evaluate(`Array.from(document.querySelectorAll('#employees option')).find(e=>e.value && e.value !== '0')?.value`);if(!id)return false;await navigate('hr3/timesheet/timesheet-report.php?'+new URLSearchParams({employee_id:id,start_date:'2026-01-01',end_date:'2026-12-31'}));}],[.88,()=>scrollTo('main table.ui-table')]];
    case 'finish': return [[.15,()=>point('.sidebar-logout')],[.5,()=>navigate('index.php')],[.8,()=>point('#loginForm')]];
    default: return [];
  }
}

let manifest = [];
try { manifest = JSON.parse(await fs.readFile(path.join(output, 'capture.json'), 'utf8')); } catch {}
try {
  await send('Page.enable'); await send('Runtime.enable'); await send('DOM.enable'); await send('CSS.enable');
  await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
  await send('Page.addScriptToEvaluateOnNewDocument', { source: recordingSetup });
  await send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }] });
  for (const scene of story) {
    if (only.length && !only.includes(scene.id)) continue;
    console.log('Capture: ' + scene.chapter, { route: scene.route });
    await navigate(scene.route);
    const locked = await evaluate(`!!document.querySelector('#passwordModal') && getComputedStyle(document.querySelector('#passwordModal')).display!=='none'`);
    if (locked) throw Error('Claims requires verification in the original recording tab.');
    const duration = Math.ceil((Number(execFileSync('ffprobe', ['-v','error','-show_entries','format=duration','-of','csv=p=0',path.join(voices,scene.id+'.aiff')],{encoding:'utf8'})) + 1.1) * fps) / fps;
    const file = path.join(output, scene.id + '.mp4');
    const encoder = spawn('ffmpeg', ['-v','error','-y','-f','image2pipe','-vcodec','mjpeg','-framerate',String(fps),'-i','-','-an','-c:v','libx264','-preset','fast','-crf','19','-pix_fmt','yuv420p',file], {stdio:['pipe','ignore','pipe']});
    let error = ''; encoder.stderr.on('data', chunk => { error += chunk; });
    const complete = new Promise((resolve,reject) => { encoder.on('error',reject);encoder.on('close',code=>code===0?resolve():reject(Error(error))); });
    const steps = stepsFor(scene.id); let nextStep = 0;
    for (let frame = 0; frame < duration * fps; frame++) {
      const begin = performance.now();
      if (nextStep < steps.length && frame >= steps[nextStep][0] * duration * fps) {
        try { const ok = await steps[nextStep][1](); if (ok === false) warnings.push({ scene:scene.id, step:nextStep, detail:'Control unavailable' }); }
        catch(error) { warnings.push({ scene:scene.id, step:nextStep, detail:error.message }); }
        nextStep++;
      }
      await evaluate('window.__demoMask?.();true');
      const shot = await send('Page.captureScreenshot', { format:'jpeg', quality:88, captureBeyondViewport:false });
      const bytes = Buffer.from(shot.data,'base64');
      if (frame === 0) await fs.writeFile(path.join(output, scene.id + '.jpg'),bytes);
      if (!encoder.stdin.write(bytes)) await new Promise(resolve => encoder.stdin.once('drain',resolve));
      await pause(Math.max(0,1000/fps-(performance.now()-begin)));
    }
    encoder.stdin.end();await complete;
    manifest = manifest.filter(s=>s.id!==scene.id).concat([{id:scene.id,chapter:scene.chapter,file:scene.id+'.mp4',duration,width,height,fps}]);
    await fs.writeFile(path.join(output,'capture.json'),JSON.stringify(manifest,null,2));
    await fs.writeFile(path.join(output,'review.json'),JSON.stringify({warnings,blocked},null,2));
    console.log('Captured: ' + scene.id + ' (' + duration + 's)');
  }
} finally {
  await send('Fetch.disable').catch(()=>{});
  await send('Page.close').catch(()=>{});
  socket.close();
}
console.log(JSON.stringify({output,warnings,blockedRequests:blocked.length},null,2));
