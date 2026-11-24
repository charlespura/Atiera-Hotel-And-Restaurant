/** Browser review of actual period/detail templates with inert fixture data. */
import fs from 'node:fs/promises';
const base = process.env.HR3_REVIEW_URL || 'http://127.0.0.1:8791';
const cdp = process.env.HR3_REVIEW_CDP || 'http://127.0.0.1:9241';
const output = process.env.HR3_REVIEW_OUTPUT || '/private/tmp/hr3-timesheet-periods-review';
await fs.mkdir(output, {recursive:true});
const target = await (await fetch(cdp + '/json/new?about:blank', {method:'PUT'})).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
let sequence=0;
const pending=new Map(), events=[], checks=[];
socket.onmessage=event=>{const message=JSON.parse(event.data);if(message.id){const job=pending.get(message.id);pending.delete(message.id);message.error?job.reject(message.error):job.resolve(message.result);}else events.push(message);};
const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(result.exceptionDetails.exception?.description||result.exceptionDetails.text);return result.result.value;};
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const wait=async expression=>{for(let index=0;index<180;index++){try{if(await evaluate(expression))return;}catch{}await pause(40);}throw Error('Timed out: '+expression);};
const check=(pass,message,detail)=>{checks.push({pass:!!pass,message,...(detail===undefined?{}:{detail})});if(!pass)console.error('FAIL '+message+' '+JSON.stringify(detail));};
const assertBrowser=async(expression,message)=>check(await evaluate(expression),message);
const route=(query='')=>base+'/AtieraHotelAndRestaurant/timesheet/timesheet15day.php'+query;
const load=async(query='')=>{await send('Page.navigate',{url:route(query)});await wait(`document.readyState==='complete'&&!!window.HRNavigation&&!!window.HRUI`);await evaluate('HRNavigation.ready');await pause(80);await assertBrowser(`!/Fatal error:|Warning:|Notice:/.test(document.body.innerText)`,'fixture renders without PHP warnings');};
const partial=async(query)=>{check(await evaluate(`HRNavigation.navigate(${JSON.stringify(route(query))})`),'period page supports partial navigation '+query);await wait(`!!document.body&&!document.documentElement.classList.contains('hr-navigating')`);await pause(100);};
const click=async selector=>{
    const point=await evaluate(`(()=>{const el=document.querySelector(${JSON.stringify(selector)});if(!el)throw Error('Missing click target '+${JSON.stringify(selector)});el.scrollIntoView({block:'center',inline:'nearest'});const r=el.getBoundingClientRect();return{x:r.x+r.width/2,y:r.y+r.height/2};})()`);
    await send('Input.dispatchMouseEvent',{type:'mousePressed',...point,button:'left',clickCount:1});
    await send('Input.dispatchMouseEvent',{type:'mouseReleased',...point,button:'left',clickCount:1});
};
const key=async(key,modifiers=0)=>{await send('Input.dispatchKeyEvent',{type:'keyDown',key,code:key,windowsVirtualKeyCode:key==='Escape'?27:9,modifiers});await send('Input.dispatchKeyEvent',{type:'keyUp',key,code:key,windowsVirtualKeyCode:key==='Escape'?27:9,modifiers});};
const screenshot=async name=>{const {data}=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});await fs.writeFile(output+'/'+name+'.png',Buffer.from(data,'base64'));};
const viewSelector='#periodsTable tbody [data-ui-action="view"]';
await send('Page.enable');await send('Runtime.enable');await send('Network.enable');await send('Accessibility.enable');
await send('Network.clearBrowserCookies');
await send('Page.addScriptToEvaluateOnNewDocument',{source:`localStorage.setItem('wakeWordEnabled','false');window.__reviewDocumentIdentity=String(Math.random());window.__reviewConsoleErrors=[];const oldError=console.error;console.error=function(...args){window.__reviewConsoleErrors.push(args.map(String));oldError.apply(console,args)};`});
try {
    for (const width of [1440,390]) {
        await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<768});
        await load();
        await evaluate(`window.__reviewSidebar=document.getElementById('sidebar');window.__reviewIdentity=window.__reviewDocumentIdentity;true`);
        const accessibility=await send('Accessibility.getFullAXTree');
        check(accessibility.nodes.some(node=>node.role?.value==='table'&&node.name?.value==='Pay periods'),`${width}: responsive pay periods retain an accessible table role`);
        for (const theme of ['light','dark']) {
            await evaluate(`HRTheme.set(${JSON.stringify(theme)});true`);
            await pause(80);
            await assertBrowser(`document.documentElement.scrollWidth<=innerWidth+1&&document.querySelector('.app-page-content').scrollWidth<=document.querySelector('.app-page-content').clientWidth+1`,`${width}/${theme}: page has no horizontal viewport overflow`);
            await assertBrowser(`document.querySelectorAll('#periodsTable tbody tr').length===4`,`${width}/${theme}: all four status variants render`);
            await assertBrowser(`innerWidth<=640?getComputedStyle(document.querySelector('#periodsTable tbody tr')).display==='grid':[...document.querySelectorAll('#periodsTable tbody td')].every(td=>getComputedStyle(td).display==='table-cell')`,`${width}/${theme}: rows retain desktop table alignment and adapt to mobile cards`);
            await assertBrowser(`![...document.querySelectorAll('#periodsTable button')].some(button=>/[✅❌]/.test(button.textContent))`,`${width}/${theme}: row controls use consistent icons instead of emoji`);
            await assertBrowser(`[...document.querySelectorAll('#periodsTable button')].every(button=>!!(button.textContent.trim()||button.getAttribute('aria-label')))`,`${width}/${theme}: every row control has an accessible name`);
            await evaluate(`document.querySelector('.app-page-content').scrollTop=0;true`);
            await screenshot(`${width}-${theme}-periods`);
            await click(viewSelector);
            await wait(`document.getElementById('viewModal').getAttribute('aria-hidden')==='false'`);
            await wait(`document.getElementById('modalContent').textContent.includes('Alexandra Rivera')`);
            await assertBrowser(`document.getElementById('viewModal').contains(document.activeElement)`,`${width}/${theme}: opening details moves keyboard focus into the dialog`);
            await assertBrowser(`(()=>{const r=document.querySelector('#viewModal .ui-modal-panel').getBoundingClientRect();return r.left>=-1&&r.top>=-1&&r.right<=innerWidth+1&&r.bottom<=innerHeight+1})()`,`${width}/${theme}: details dialog stays inside the viewport`);
            await assertBrowser(`document.querySelectorAll('#modalContent tbody tr').length===2&&document.querySelector('#modalContent').textContent.includes('80.00')`,`${width}/${theme}: details show employee records and numeric totals`);
            await assertBrowser(`(()=>{const node=document.querySelector('#modalContent .ui-table-scroll');return innerWidth>=768||node.scrollWidth>node.clientWidth})()`,`${width}/${theme}: wide employee details scroll inside the mobile dialog`);
            await screenshot(`${width}-${theme}-details`);
            await evaluate(`document.getElementById('closeModal').focus();true`);
            await key('Tab',8);
            await assertBrowser(`document.getElementById('viewModal').contains(document.activeElement)`,`${width}/${theme}: Shift+Tab remains inside the modal`);
            await key('Escape');
            await wait(`document.getElementById('viewModal').classList.contains('hidden')&&document.getElementById('viewModal').getAttribute('aria-hidden')==='true'`);
            await assertBrowser(`document.activeElement.matches(${JSON.stringify(viewSelector)})`,`${width}/${theme}: Escape closes details and restores focus to View`);
        }
        await evaluate(`document.cookie='hr3_review_details=error; Path=/';true`);
        await click(viewSelector);
        await wait(`!!document.querySelector('#modalContent [role="alert"]')`);
        await assertBrowser(`document.getElementById('modalContent').getAttribute('aria-busy')==='false'&&/Try again/.test(document.querySelector('#modalContent button').textContent)`,`${width}: HTTP failures show a retry action and clear the busy state`);
        await screenshot(`${width}-details-error`);
        await evaluate(`document.cookie='hr3_review_details=; Max-Age=0; Path=/';true`);
        await click('#modalContent button');
        await wait(`document.getElementById('modalContent').textContent.includes('Alexandra Rivera')`);
        await assertBrowser(`!document.querySelector('#modalContent [role="alert"]')`,`${width}: retry replaces the error with current employee details`);
        await click('#closeModal');
        await wait(`document.getElementById('viewModal').getAttribute('aria-hidden')==='true'`);
        await click(viewSelector);
        await assertBrowser(`document.getElementById('modalContent').getAttribute('aria-busy')==='true'`,`${width}: opening details announces the loading state`);
        await evaluate(`document.querySelectorAll(${JSON.stringify(viewSelector)})[1].click();true`);
        await wait(`document.querySelector('#modalContent [data-review-period]')?.getAttribute('data-review-period')==='2026-02-01'`);
        await pause(240);
        await assertBrowser(`document.getElementById('timesheetDetailsPeriod').textContent==='Feb 1 – 15, 2026'&&document.querySelector('#modalContent [data-review-period]').getAttribute('data-review-period')==='2026-02-01'`,`${width}: rapidly switching periods keeps only the latest request content`);
        await key('Escape');
        await wait(`document.getElementById('viewModal').getAttribute('aria-hidden')==='true'`);
        await click(viewSelector);
        await wait(`document.getElementById('viewModal').getAttribute('aria-hidden')==='false'`);
        await key('Escape');
        await wait(`document.getElementById('viewModal').getAttribute('aria-hidden')==='true'`);
        await pause(240);
        await assertBrowser(`document.getElementById('modalContent').getAttribute('aria-busy')==='false'&&/Loading employee/.test(document.getElementById('modalContent').textContent)`,`${width}: Escape during loading aborts the request without inserting hidden stale records`);
        await partial('?role=Employee');
        await assertBrowser(`document.querySelectorAll('#periodsTable form').length===0&&document.querySelectorAll('#periodsTable [data-ui-action="view"]').length===4`,`${width}: employee presentation only exposes View`);
        await assertBrowser(`document.getElementById('sidebar')===window.__reviewSidebar&&window.__reviewIdentity===window.__reviewDocumentIdentity`,`${width}: role presentation navigation retains the sidebar and document`);
        await partial('?empty=1');
        await assertBrowser(`document.querySelectorAll('#periodsTable form').length===0&&/No timesheet periods/i.test(document.querySelector('.app-page-content').textContent)`,`${width}: empty state explains that there are no periods`);
        await screenshot(`${width}-empty`);
    }
    // Actual native POST submissions terminate at the inert fixture, preserving
    // field names, values, method, and the native navigation contract.
    for(const action of ['Approved','Rejected']) {
        await load();
        const expected=await evaluate(`(()=>{const form=[...document.querySelectorAll('#periodsTable form')].find(form=>form.querySelector('[name="timesheet_action"]').value===${JSON.stringify(action)});return Object.fromEntries(new FormData(form))})()`);
        await evaluate(`(()=>{const form=[...document.querySelectorAll('#periodsTable form')].find(form=>form.querySelector('[name="timesheet_action"]').value===${JSON.stringify(action)});form.querySelector('button[type="submit"]').click();return true})()`);
        await wait(`document.contentType==='application/json'`);
        const received=await evaluate(`JSON.parse(document.body.innerText)`);
        check(received.method==='POST'&&JSON.stringify(received.post)===JSON.stringify(expected),`${action}: actual button submits exactly the original period/action payload`,received);
    }
    const exceptions=events.filter(event=>event.method==='Runtime.exceptionThrown');
    check(exceptions.length===0,'period and details interactions produce no JavaScript exceptions',exceptions.map(event=>event.params.exceptionDetails.exception?.description||event.params.exceptionDetails.text));
    const errors=events.filter(event=>event.method==='Runtime.consoleAPICalled'&&event.params.type==='error');
    check(errors.length===0,'period and details interactions produce no console errors',errors.map(event=>event.params.args));
    const failures=events.filter(event=>event.method==='Network.responseReceived'&&event.params.response.status>=400&&!(event.params.response.status===503&&event.params.response.url.includes('/fetch_timesheet_details.php')));
    check(failures.length===0,'local preview assets and details load without HTTP errors',failures.map(event=>({url:event.params.response.url,status:event.params.response.status})));
    await fs.writeFile(output+'/results.json',JSON.stringify({passed:checks.filter(item=>item.pass).length,failed:checks.filter(item=>!item.pass).length,checks,exceptions,errors},null,2));
    console.log(JSON.stringify({passed:checks.filter(item=>item.pass).length,failed:checks.filter(item=>!item.pass).length,output}));
    if(checks.some(item=>!item.pass))process.exitCode=1;
} catch(error) {
    await fs.writeFile(output+'/results.json',JSON.stringify({error:error.stack,checks,exceptions:events.filter(event=>event.method==='Runtime.exceptionThrown'),errors:events.filter(event=>event.method==='Runtime.consoleAPICalled'&&event.params.type==='error')},null,2));
    throw error;
} finally {await send('Page.close');socket.close();}
