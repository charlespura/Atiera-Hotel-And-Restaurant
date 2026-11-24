/** Real legacy page scripts in the isolated partial-navigation fixture. */
import fs from 'node:fs/promises';
const base = process.env.HR3_REVIEW_URL || 'http://127.0.0.1:8784';
const cdp = process.env.HR3_REVIEW_CDP || 'http://127.0.0.1:9234';
const output = process.env.HR3_REVIEW_OUTPUT || '/private/tmp/hr3-partial-review/actual-results.json';
const target = await (await fetch(cdp + '/json/new?about:blank', {method:'PUT'})).json();
const socket = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
let sequence=0;
const pending=new Map(), events=[], checks=[];
socket.onmessage=event=>{const message=JSON.parse(event.data);if(message.id){const job=pending.get(message.id);pending.delete(message.id);message.error?job.reject(message.error):job.resolve(message.result);}else events.push(message);};
const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(result.exceptionDetails.exception?.description||result.exceptionDetails.text);return result.result.value;};
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const wait=async expression=>{for(let index=0;index<160;index++){try{if(await evaluate(expression))return;}catch{}await pause(40);}throw Error('Timed out: '+expression);};
const check=(pass,message,detail)=>{checks.push({pass:!!pass,message,...(detail===undefined?{}:{detail})});if(!pass)console.error('FAIL '+message+' '+JSON.stringify(detail));};
const assertBrowser=async(expression,message)=>check(await evaluate(expression),message);
const click=selector=>evaluate(`document.querySelector(${JSON.stringify(selector)}).click();true`);
const navigate=async route=>{const success=await evaluate(`HRNavigation.navigate(${JSON.stringify(base+'/AtieraHotelAndRestaurant/'+route+'?actual=1')})`);check(success,'actual '+route+' completes partial navigation');await wait(`!document.documentElement.classList.contains('hr-navigating')`);await pause(100);if(await evaluate(`/Fatal error:|Warning:|Notice:/.test(document.body.innerText)`))throw Error('PHP fixture error in '+route);};
await send('Page.enable');await send('Runtime.enable');await send('Network.enable');
await send('Page.addScriptToEvaluateOnNewDocument',{source:`window.__reviewDocumentIdentity=String(Math.random());localStorage.setItem('wakeWordEnabled','false');`});
try {
    for(const width of [1440,390]){
        await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<768});
        await send('Page.navigate',{url:base+'/AtieraHotelAndRestaurant/employee/employee.php?actual=1'});
        await wait(`document.readyState==='complete'&&!!window.HRNavigation&&!!jQuery.fn.dataTable&&jQuery.fn.DataTable.isDataTable('#employeeTable')`);
        await evaluate(`HRNavigation.ready`);
        await evaluate(`window.__actualShellToken=window.__reviewDocumentIdentity;window.__actualSidebar=document.getElementById('sidebar');window.__actualChat=document.getElementById('chatbotBox');true`);
        for(let visit=0;visit<2;visit++){
            if(visit)await navigate('employee/employee.php');
            await assertBrowser(`jQuery('#employeeTable').DataTable().page.info().recordsTotal===15`,`${width}/${visit}: actual employee DataTable renders records`);
            await click('#employeeTable tbody [data-ui-action="delete"]');
            await wait(`document.getElementById('deleteModal').getAttribute('aria-hidden')==='false'`);
            await assertBrowser(`document.getElementById('deleteMessage').textContent.includes('permanently deleted')&&document.getElementById('deleteModal').contains(document.activeElement)`,`${width}/${visit}: employee delete callback opens a focused confirmation`);
            await click('#deleteModal [data-ui-modal-close]');
            await wait(`document.getElementById('deleteModal').classList.contains('hidden')`);
            await click('#selectAll');
            await pause(80);
            await assertBrowser(`!document.getElementById('deleteSelectedBtnContainer').classList.contains('hidden')&&document.getElementById('selectedCount').textContent==='10'`,`${width}/${visit}: actual employee bulk-selection handlers work`);

            await navigate('user/userProfile.php');
            await wait(`jQuery.fn.DataTable.isDataTable('#usersTable')`);
            await assertBrowser(`jQuery('#usersTable').DataTable().page.info().recordsTotal===3`,`${width}/${visit}: actual user DataTable initializes after employee table`);
            await click('#usersTable tbody [data-ui-action="edit"]');
            await wait(`document.getElementById('editModal').getAttribute('aria-hidden')==='false'`);
            await assertBrowser(`document.getElementById('edit_user_id').value==='USER-1'&&document.getElementById('edit_first_name').value==='Alexandra'`,`${width}/${visit}: actual user edit modal has the selected record`);
            await click('#editModal [data-ui-modal-close]');
            await wait(`document.getElementById('editModal').classList.contains('hidden')`);

            await navigate('user/changePassword.php');
            await click('#generatePassword');
            await assertBrowser(`document.getElementById('new_password').value.length>=12&&document.getElementById('new_password').value===document.getElementById('confirm_password').value`,`${width}/${visit}: actual password generator and confirmation callbacks work`);
            await click('#toggleAllPasswordsBtn');
            await assertBrowser(`document.getElementById('new_password').type===document.getElementById('current_password').type`,`${width}/${visit}: actual password visibility callback works`);

            await navigate('user/createUser.php');
            await evaluate(`document.getElementById('employeeInput').value='Alex';document.getElementById('employeeInput').dispatchEvent(new Event('input',{bubbles:true}));true`);
            await wait(`document.querySelectorAll('#suggestions [role="option"]').length>0`);
            await click('#suggestions [role="option"]');
            await assertBrowser(`document.getElementById('employee_id').value==='sample-1'&&document.getElementById('email').value==='alexandra@example.com'`,`${width}/${visit}: actual employee autocomplete retains row selection callbacks`);

            await navigate('employee/addemployee.php');
            await evaluate(`document.getElementById('first_name').value='Invalid123';document.getElementById('first_name').dispatchEvent(new Event('input',{bubbles:true}));true`);
            await assertBrowser(`document.getElementById('first_name').getAttribute('aria-invalid')==='true'`,`${width}/${visit}: actual add-employee validation binds to the current form`);

            await navigate('shift/assignShift.php');
            await wait(`!!document.getElementById('scheduleTable')&&typeof window.openZoom==='function'`);
            await click('[aria-label="Expand schedule"]');
            await wait(`document.getElementById('zoomModal').getAttribute('aria-hidden')==='false'`);
            await assertBrowser(`!!document.querySelector('#zoomContent #scheduleTable')`,`${width}/${visit}: actual schedule expansion retains the live table`);
            await click('#zoomContent [aria-label="Edit shift note"]');
            await wait(`document.getElementById('noteModal').getAttribute('aria-hidden')==='false'`);
            await assertBrowser(`document.getElementById('noteText').value==='Keep the existing note'`,`${width}/${visit}: actual expanded-schedule note callback has its record state`);
            await evaluate(`document.getElementById('noteText').value='Updated isolated note';window.saveNote();window.closeZoom();true`);
            await assertBrowser(`window.scheduleFixtureSavedNotes.length===1&&window.scheduleFixtureSavedNotes[0].employee==='sample-1'`,`${width}/${visit}: note save callback retains lexical employee/date state`);
            await click('[aria-label="Expand schedule"]');
            await navigate('timeAndattendance/time.php');
            await wait(`!!jQuery.fn.select2&&!!document.querySelector('.select2-selection')`);
            await assertBrowser(`!document.getElementById('zoomModal')&&!document.getElementById('noteModal')`,`${width}/${visit}: leaving an expanded schedule removes page-owned body dialogs`);
            await evaluate(`jQuery('#employee-select').select2('open');true`);
            await wait(`!!document.querySelector('.select2-results__option')`);
            const optionPoint=await evaluate(`(()=>{const option=[...document.querySelectorAll('.select2-results__option')].find(node=>node.textContent==='Amanda Mitchell');option.scrollIntoView({block:'center'});const rect=option.getBoundingClientRect();return {x:rect.x+rect.width/2,y:rect.y+rect.height/2};})()`);
            await send('Input.dispatchMouseEvent',{type:'mousePressed',...optionPoint,button:'left',clickCount:1});
            await send('Input.dispatchMouseEvent',{type:'mouseReleased',...optionPoint,button:'left',clickCount:1});
            await assertBrowser(`!!jQuery('#employee-select').val()`,`${width}/${visit}: actual searchable employee dropdown selects a record`);
            await evaluate(`jQuery('#employee-select').select2('open');true`);
            await navigate('timesheet/employee_dashboard.php');
            await assertBrowser(`!!document.getElementById('attendanceChart')&&!!document.getElementById('leaveDonut')`,`${width}/${visit}: actual employee dashboard initializes its chart scripts`);
            await assertBrowser(`!document.querySelector('.select2-container--open')`,`${width}/${visit}: navigating away cleans up an open Select2 portal`);
            await assertBrowser(`window.__actualShellToken===window.__reviewDocumentIdentity&&window.__actualSidebar===document.getElementById('sidebar')&&window.__actualChat===document.getElementById('chatbotBox')`,`${width}/${visit}: all actual module visits retain the original shell`);
            await assertBrowser(`jQuery.fn.dataTable.settings.length===0`,`${width}/${visit}: removed actual DataTables do not retain plugin instances`);
        }
    }
    const exceptions=events.filter(event=>event.method==='Runtime.exceptionThrown');
    check(exceptions.length===0,'actual legacy pages produce no runtime errors after repeated navigation',exceptions.map(event=>event.params.exceptionDetails.exception?.description||event.params.exceptionDetails.text));
    const failures=events.filter(event=>event.method==='Network.responseReceived'&&event.params.response.status>=400);
    check(failures.length===0,'actual template fixture assets load without 404s',failures.map(event=>({url:event.params.response.url,status:event.params.response.status})));
    await fs.writeFile(output,JSON.stringify({passed:checks.filter(item=>item.pass).length,failed:checks.filter(item=>!item.pass).length,checks,exceptions,console:events.filter(event=>event.method==='Runtime.consoleAPICalled'&&event.params.type==='error')},null,2));
    console.log(JSON.stringify({passed:checks.filter(item=>item.pass).length,failed:checks.filter(item=>!item.pass).length,output}));
    if(checks.some(item=>!item.pass))process.exitCode=1;
}catch(error){await fs.writeFile(output,JSON.stringify({error:error.stack,checks,exceptions:events.filter(event=>event.method==='Runtime.exceptionThrown')},null,2));throw error;}finally{await send('Page.close');socket.close();}
