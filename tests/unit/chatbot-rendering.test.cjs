const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const component = fs.readFileSync(path.join(__dirname, '../../resources/views/components/chatbot.php'), 'utf8');
const helpers = component.slice(component.indexOf('function escapeChatHtml('), component.indexOf('function saveHistory('));

class Element {
    constructor(tag) { this.tagName = tag; this.children = []; this.textContent = ''; this.style = {}; this.attributes = {}; this.listeners = {}; }
    appendChild(child) { this.children.push(child); }
    get childElementCount() { return this.children.length; }
    set innerHTML(_) { throw new Error('Link labels and citations must use textContent.'); }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
}

function renderer(base = '/AtieraHotelAndRestaurant', scope = 'all', fetch = async () => ({ ok: true, json: async () => ({success: true}) }), environment = {}) {
    const routes = {
        help: ['Help', '/include/system-help.php'],
        timesheet: ['Timesheet', '/hr3/timesheet/timesheet-report.php'],
        schedule: ['Schedule', '/hr3/shift/shift-schedulereport.php'],
        ...(scope === 'self' ? {} : { no_shifts: ['Employees without shifts', '/hr3/shift/no-shift.php'] }),
    };
    const chatbotVerifiedLinks = Object.fromEntries(Object.entries(routes).map(([page, [title, route]]) => [page, { title, url: base + route }]));
    return vm.runInNewContext(helpers + '\n({linkify, verifiedChatUrl, appendChatLinks, appendChatSources, chatReplyForHistory, renderChatAnswer, appendChatAnswerMeta, appendChatFeedback, appendChatAction, appendChatReport, chatHistoryPayload, parseChatHistory})', {
        URL, URLSearchParams, chatbotVerifiedLinks,
        TextEncoder, AbortController, setTimeout, clearTimeout, fetch, apiUrl: '/AtieraHotelAndRestaurant/api/chatbot-api.php?action=chatbot', chatbotCsrfToken: 'offline-csrf', getReplyText: data => data.reply,
        window: { location: { origin: 'http://localhost' } },
        document: { createElement: tag => new Element(tag) },
        saveHistory() {},
        ...environment,
    });
}

test('chatbot makes verified current-installation routes clickable at root and subfolder deployments', () => {
    for (const base of ['', '/AtieraHotelAndRestaurant', '/nested/hr3']) {
        const { linkify, verifiedChatUrl } = renderer(base);
        const route = base + '/hr3/timesheet/timesheet-report.php';
        assert.equal(verifiedChatUrl(route), route);
        assert.equal(verifiedChatUrl('http://localhost' + route), route);
        assert.match(linkify(`Open ${route}.`), new RegExp(`href="${route.replaceAll('.', '\\.')}"`));
        assert.ok(linkify(`Open ${route}.`).endsWith('</a>.'));
        const wrongBase = base === '' ? '/AtieraHotelAndRestaurant' : '';
        assert.equal(verifiedChatUrl(wrongBase + '/hr3/timesheet/timesheet-report.php'), '');
    }
});

test('CSV reports download locally on click and never persist report rows in chat history', () => {
    const body = new Element('body');
    let downloaded = null, blob = null, revoked = null;
    class DownloadURL extends URL {
        static createObjectURL(value) { blob = value; return 'blob:test-report'; }
        static revokeObjectURL(value) { revoked = value; }
    }
    const view = renderer('/AtieraHotelAndRestaurant', 'all', () => { throw new Error('A report download must not make another API request'); }, {
        Blob, URL: DownloadURL, setTimeout: callback => { callback(); },
        document: { body, createElement: tag => { const node = new Element(tag); node.click = () => { downloaded = node; }; node.remove = () => {}; return node; } },
    });
    const container = new Element('div');
    const report = { filename: 'hr3-attendance-2026-11-01-2026-11-30.csv', csv: 'employee_name,hours\nSample One,8\n' };
    view.appendChatReport(container, report);
    assert.equal(downloaded, null);
    container.children[0].children[0].listeners.click();
    assert.equal(downloaded.download, report.filename);
    assert.equal(downloaded.href, 'blob:test-report');
    assert.equal(blob.type, 'text/csv;charset=utf-8');
    assert.equal(revoked, 'blob:test-report');
    assert.doesNotMatch(view.chatHistoryPayload({ reply: 'Report generated', report }), /Sample One|csv|filename/);
    const bad = new Element('div');
    view.appendChatReport(bad, { ...report, filename: 'https://example.com/report.csv' });
    assert.equal(bad.children.length, 0);
});

test('HR action buttons require a click, block duplicates, and send only the server token with CSRF', async () => {
    let finish;
    const sent = [];
    const view = renderer('/AtieraHotelAndRestaurant', 'all', (url, options) => {
        sent.push({ url, options });
        return new Promise(resolve => { finish = resolve; });
    });
    const container = new Element('div');
    const action = { token: 'c'.repeat(32), summary: 'Create Shift D', expires_at: Math.floor(Date.now() / 1000) + 600 };
    view.appendChatAction(container, action);
    assert.equal(sent.length, 0, 'Rendering a preview must not commit anything.');
    const [confirm, cancel, status] = container.children[0].children;
    const pending = confirm.listeners.click();
    await confirm.listeners.click();
    await cancel.listeners.click();
    assert.equal(sent.length, 1);
    assert.equal(confirm.disabled, true);
    assert.equal(cancel.disabled, true);
    assert.equal(sent[0].options.headers['X-CSRF-Token'], 'offline-csrf');
    const payload = new URLSearchParams(sent[0].options.body);
    assert.deepEqual([...payload.keys()], ['action', 'action_token']);
    assert.equal(payload.get('action'), 'confirm_hr_action');
    assert.equal(payload.get('action_token'), action.token);
    finish({ ok: true, json: async () => ({ success: true, reply: 'Completed.', provider: 'system', card: { title: 'Completed', items: [] } }) });
    await pending;
    assert.equal(confirm.disabled, true);
    assert.match(status.textContent, /Change saved/);
    assert.equal(container.children.length, 2);
    const saved = view.chatHistoryPayload({ reply: 'Preview', intent: 'action_preview', pending_action: action });
    assert.doesNotMatch(saved, /cccccccc|pending_action|expires_at/);
    assert.equal(view.parseChatHistory(saved).action_preview, true);
});

test('HR action cancellation, expiry and stale permissions never trigger a write or automatic retry', async () => {
    const sent = [];
    const view = renderer('/AtieraHotelAndRestaurant', 'all', async (url, options) => {
        sent.push(options);
        return { ok: false, status: 409, json: async () => ({ success: false, error: 'The records changed. Ask for a new preview.' }) };
    });
    const action = { token: 'd'.repeat(32), expires_at: Math.floor(Date.now() / 1000) + 600 };
    const cancelled = new Element('div');
    view.appendChatAction(cancelled, action);
    await cancelled.children[0].children[1].listeners.click();
    await cancelled.children[0].children[0].listeners.click();
    assert.equal(sent.length, 0);
    assert.match(cancelled.children[0].children[2].textContent, /Cancelled/);
    const expired = new Element('div');
    view.appendChatAction(expired, { ...action, expires_at: 1 });
    await expired.children[0].children[0].listeners.click();
    assert.equal(sent.length, 0);
    assert.match(expired.children[0].children[2].textContent, /expired/);
    const stale = new Element('div');
    view.appendChatAction(stale, action);
    await stale.children[0].children[0].listeners.click();
    await stale.children[0].children[0].listeners.click();
    assert.equal(sent.length, 1);
    assert.equal(stale.children[0].children[0].disabled, true);
    assert.match(stale.children[0].children[2].textContent, /records changed/);
});

test('interrupted confirmation can be retried with the same token without falsely claiming cancellation', async () => {
    const tokens = [];
    const view = renderer('/AtieraHotelAndRestaurant', 'all', async (url, options) => {
        tokens.push(new URLSearchParams(options.body).get('action_token'));
        throw new Error('Connection interrupted after server may have committed');
    });
    const container = new Element('div');
    view.appendChatAction(container, { token: 'e'.repeat(32), expires_at: Math.floor(Date.now() / 1000) + 600 });
    const [confirm, cancel, status] = container.children[0].children;
    await confirm.listeners.click();
    assert.equal(confirm.disabled, false);
    assert.equal(cancel.disabled, true);
    await cancel.listeners.click();
    assert.match(status.textContent, /Retry this same button/);
    await confirm.listeners.click();
    assert.deepEqual(tokens, ['e'.repeat(32), 'e'.repeat(32)]);
});

test('answer cards render HR values as text and preserve Manila timestamps and cards in saved history', () => {
    const { renderChatAnswer, chatHistoryPayload, parseChatHistory } = renderer();
    const data = { reply: 'Your current shift', provider: 'system', checked_at: '2026-11-08T10:24:00+08:00', card: {
        title: 'Your shift', scope: 'Your records', date: '2026-11-08', summary: '1 record',
        items: [{ heading: '<img src=x>', fields: [{label: 'Shift', value: '<script>alert(1)</script>'}, {label: 'Time', value: '8:00 AM – 4:00 PM'}] }], note: 'Scheduled',
    } };
    const saved = chatHistoryPayload(data);
    const reopened = parseChatHistory(saved);
    assert.equal(reopened.checked_at, data.checked_at);
    const container = new Element('div');
    renderChatAnswer(container, reopened, true);
    const section = container.children[0];
    assert.equal(section.tagName, 'section');
    assert.equal(section.children[2].children[0].textContent, '<img src=x>');
    assert.equal(section.children[2].children[1].children[1].textContent, '<script>alert(1)</script>');
    assert.match(container.children[1].textContent, /Saved answer.*Checked at.*2026.*Asia\/Manila.*System data/);
    assert.equal(container.children[1].dateTime, data.checked_at);
    assert.equal(parseChatHistory('Older plain conversation'), null);
    assert.equal(parseChatHistory('{"hr3_chat":2,"reply":42}'), null);
});

test('feedback sends an authenticated vote once and handles expired ownership without losing the answer', async () => {
    const sent = [];
    const { appendChatFeedback } = renderer('/AtieraHotelAndRestaurant', 'all', async (url, options) => { sent.push({url, options}); return { ok: true, json: async () => ({success: true}) }; });
    const container = new Element('div');
    appendChatFeedback(container, 'a'.repeat(32));
    const row = container.children[0];
    const helpful = row.children[1];
    await helpful.listeners.click();
    assert.equal(sent.length, 1);
    assert.equal(sent[0].options.headers['X-CSRF-Token'], 'offline-csrf');
    assert.equal(new URLSearchParams(sent[0].options.body).get('rating'), 'helpful');
    assert.equal(helpful.disabled, true);
    assert.equal(helpful.attributes['aria-pressed'], 'true');
    assert.equal(row.children[0].textContent, 'Thank you for your feedback.');
    const expired = renderer('/AtieraHotelAndRestaurant', 'all', async () => ({ok: false, status: 404, json: async () => ({success:false})}));
    const old = new Element('div');
    expired.appendChatFeedback(old, 'b'.repeat(32));
    await old.children[0].children[2].listeners.click();
    assert.match(old.children[0].children[0].textContent, /no longer available/);
    assert.equal(old.children[0].children[1].disabled, true);
});

test('after Incorrect, the reason form shares the answer only when the unticked box is ticked', async () => {
    const sent = [];
    const reply = {ok: true, status: 200, json: async () => ({success: true})};
    const { appendChatFeedback } = renderer('/AtieraHotelAndRestaurant', 'all', async (url, options) => { sent.push(new URLSearchParams(options.body)); return reply; });
    const container = new Element('div');
    appendChatFeedback(container, 'c'.repeat(32));
    await container.children[0].children[2].listeners.click(); // Incorrect
    assert.equal(sent[0].get('rating'), 'incorrect');
    const form = container.children[1];
    assert.equal(form.className, 'chatbot-feedback-detail');
    const [, reason, note, shareLabel, buttons] = form.children;
    const share = shareLabel.children[0];
    const [send, skip, status] = buttons.children;
    assert.equal(share.checked, false, 'Sharing must start unticked.');
    assert.match(shareLabel.children[1].textContent, /hidden.*deleted after 90 days/);
    assert.deepEqual(reason.children.map(option => option.value), ['', 'wrong_data', 'misunderstood', 'missing_policy', 'wrong_action', 'other']);
    await send.listeners.click();
    assert.equal(sent.length, 1, 'No reason chosen: nothing is sent.');
    assert.equal(status.textContent, 'Choose a reason first.');
    reason.value = 'missing_policy'; note.value = 'It is in the handbook';
    await send.listeners.click();
    assert.equal(sent[1].get('action'), 'feedback_detail');
    assert.equal(sent[1].get('reason'), 'missing_policy');
    assert.equal(sent[1].get('note'), 'It is in the handbook');
    assert.equal(sent[1].get('share'), '0');
    assert.match(status.textContent, /not shared/);
    assert.equal(send.disabled, true);
    assert.equal(skip.listeners.click(), undefined);
    assert.notEqual(form.hidden, true, 'A sent form stays visible with its thank-you.');

    const shared = [];
    const view = renderer('/AtieraHotelAndRestaurant', 'all', async (url, options) => { shared.push(new URLSearchParams(options.body)); return reply; });
    const other = new Element('div');
    view.appendChatFeedback(other, 'd'.repeat(32));
    await other.children[0].children[2].listeners.click();
    const detail = other.children[1];
    detail.children[1].value = 'wrong_data';
    detail.children[3].children[0].checked = true;
    await detail.children[4].children[0].listeners.click();
    assert.equal(shared[1].get('share'), '1');
    assert.match(detail.children[4].children[2].textContent, /Shared for review/);

    const skipped = new Element('div');
    view.appendChatFeedback(skipped, 'e'.repeat(32));
    await skipped.children[0].children[2].listeners.click();
    skipped.children[1].children[4].children[1].listeners.click();
    assert.equal(skipped.children[1].hidden, true);

    const helpful = new Element('div');
    view.appendChatFeedback(helpful, 'f'.repeat(32));
    await helpful.children[0].children[1].listeners.click();
    assert.equal(helpful.children.length, 1, 'Helpful asks nothing more.');
});

test('a too-old answer cannot be shared but its reason can still be sent', async () => {
    let calls = 0;
    const view = renderer('/AtieraHotelAndRestaurant', 'all', async () => (++calls === 1
        ? {ok: true, status: 200, json: async () => ({success: true})}
        : {ok: false, status: 410, json: async () => ({success: false, error: 'This answer is too old to share. Send it without sharing, or ask again.'})}));
    const container = new Element('div');
    view.appendChatFeedback(container, 'a'.repeat(32));
    await container.children[0].children[2].listeners.click();
    const form = container.children[1];
    form.children[1].value = 'other';
    form.children[3].children[0].checked = true;
    await form.children[4].children[0].listeners.click();
    assert.match(form.children[4].children[2].textContent, /too old to share/);
    assert.equal(form.children[3].children[0].checked, false);
    assert.equal(form.children[4].children[0].disabled, false, 'It can be sent again without sharing.');
});

test('chatbot keeps invented external URLs and unknown or malformed paths as plain text', () => {
    const { linkify, verifiedChatUrl } = renderer();
    for (const value of [
        'https://hr3.example.com/shift_requests',
        'https://hr3.example.com/AtieraHotelAndRestaurant/hr3/shift/no-shift.php',
        '//example.com/AtieraHotelAndRestaurant/hr3/shift/no-shift.php',
        'http://localhost:8080/AtieraHotelAndRestaurant/hr3/shift/no-shift.php',
        'http://attacker@localhost/AtieraHotelAndRestaurant/hr3/shift/no-shift.php',
        '/AtieraHotelAndRestaurant/hr3/shift/nonexistent.php',
        '/AtieraHotelAndRestaurant/api/chatbot-api.php',
        '/AtieraHotelAndRestaurant/hr3/shift/../shift/no-shift.php',
        '/AtieraHotelAndRestaurant/hr3/shift/%6eoShift.php',
        'http://localhost/AtieraHotelAndRestaurant/hr3/shift/../shift/no-shift.php',
        '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php?redirect=https://example.com',
        '/AtieraHotelAndRestaurant/include/system-help.php#bad?fragment',
        '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php\\example.com',
    ]) {
        assert.equal(verifiedChatUrl(value), '', value);
        assert.doesNotMatch(linkify(value), /<a\s/, value);
    }
});

test('chatbot validates no-shift filter dates and preserves their actual report route', () => {
    const { verifiedChatUrl, linkify } = renderer();
    const route = '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php';
    const valid = route + '?start_date=2026-11-08&end_date=2026-11-08';
    assert.equal(verifiedChatUrl(valid), valid);
    assert.match(linkify(valid), /href="\/AtieraHotelAndRestaurant\/hr3\/shift\/no-shift.php\?start_date=2026-11-08&amp;end_date=2026-11-08"/);
    assert.equal(verifiedChatUrl(route + '?end_date=2026-11-08&start_date=2026-11-01'), route + '?end_date=2026-11-08&start_date=2026-11-01');
    for (const query of [
        'start_date=2026-02-30&end_date=2026-03-01',
        'start_date=2026-11-09&end_date=2026-11-08',
        'start_date=0000-01-01&end_date=0000-01-01',
        'start_date=2026-11-08',
        'start_date=2026-11-08&end_date=2026-11-08&start_date=2026-11-07',
        'start_date=2026-11-08&end_date=2026-11-08&employee_id=other',
    ]) assert.equal(verifiedChatUrl(route + '?' + query), '', query);
    assert.equal(verifiedChatUrl('/AtieraHotelAndRestaurant/include/system-help.php?start_date=2026-11-08&end_date=2026-11-08'), '');
    assert.equal(renderer('/AtieraHotelAndRestaurant', 'self').verifiedChatUrl(valid), '');
});

test('chatbot escapes message HTML and quote injection while making simple Markdown readable', () => {
    const { linkify } = renderer();
    const html = linkify('**Schedule** [open schedule](/AtieraHotelAndRestaurant/hr3/shift/shift-schedulereport.php) <img src=x onerror="alert(1)"> \'quote\' & text');
    assert.doesNotMatch(html, /<img|onerror="|\*\*|\[open schedule\]/);
    assert.match(html, /Schedule open schedule \(<a href="\/AtieraHotelAndRestaurant\/hr3\/shift\/shift-schedulereport.php"/);
    assert.match(html, /&lt;img src=x onerror=&quot;alert\(1\)&quot;&gt;/);
    assert.match(html, /&#39;quote&#39; &amp; text/);
    const crafted = linkify('/AtieraHotelAndRestaurant/hr3/shift/no-shift.php\' onclick=\'alert(1)');
    assert.match(crafted, /<a href="\/AtieraHotelAndRestaurant\/hr3\/shift\/no-shift.php"/);
    assert.doesNotMatch(crafted, /onclick='/);
    assert.match(crafted, /&#39; onclick=&#39;/);
});

test('chatbot renders deduplicated server link cards only for verified destinations with text labels', () => {
    const { appendChatLinks } = renderer();
    const container = new Element('div');
    appendChatLinks(container, [
        { page: 'no_shifts', title: '<img src=x onerror=alert(1)>', url: '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php' },
        { title: 'Duplicate', url: '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php' },
        { title: 'Invented', url: 'https://hr3.example.com/shift_requests' },
        { title: 'Wrong path', url: '/AtieraHotelAndRestaurant/missing.php' },
        null,
    ]);
    assert.equal(container.children.length, 1);
    const rows = container.children[0].children;
    assert.equal(rows.length, 1);
    assert.equal(rows[0].children[0].href, '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php');
    assert.equal(rows[0].children[0].textContent, '<img src=x onerror=alert(1)>');
});

test('chatbot preserves citation labels and verified links after saving and reopening history', () => {
    const { appendChatSources, chatReplyForHistory, linkify } = renderer();
    const container = new Element('div');
    const sources = [
        { number: 1, title: 'System Help', url: '/AtieraHotelAndRestaurant/include/system-help.php#shift' },
        { number: 2, title: '<script>policy</script>', url: 'https://example.com/fake' },
        { number: 3, title: 'Local handbook', url: '/AtieraHotelAndRestaurant/resources/chatbot/knowledge/handbook.md' },
    ];
    appendChatSources(container, sources);
    const rows = container.children[0].children;
    assert.equal(rows[0].children[0].href, '/AtieraHotelAndRestaurant/include/system-help.php#shift');
    assert.equal(rows[1].textContent, '[2] <script>policy</script>');
    assert.equal(rows[1].children.length, 0);
    assert.equal(rows[2].textContent, '[3] Local handbook');
    const saved = chatReplyForHistory('See guide [1].', sources, [
        { title: 'No-shift report', url: '/AtieraHotelAndRestaurant/hr3/shift/no-shift.php?start_date=2026-11-08&end_date=2026-11-08' },
        { title: 'Bad report', url: 'https://hr3.example.com/shift_requests' },
    ]);
    assert.match(saved, /\[1\] System Help \/AtieraHotelAndRestaurant\/include\/system-help.php#shift/);
    assert.match(saved, /\[3\] Local handbook/);
    assert.doesNotMatch(saved, /example.com|handbook.md/);
    const reopened = linkify(saved);
    assert.equal((reopened.match(/<a /g) || []).length, 2);
    assert.doesNotMatch(reopened, /<script>/);
    assert.match(reopened, /&lt;script&gt;policy&lt;\/script&gt;/);
});
