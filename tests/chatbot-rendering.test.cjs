const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const component = fs.readFileSync(path.join(__dirname, '../resources/views/components/chatbot.php'), 'utf8');
const helpers = component.slice(component.indexOf('function escapeChatHtml('), component.indexOf('function saveHistory('));

class Element {
    constructor(tag) { this.tagName = tag; this.children = []; this.textContent = ''; this.style = {}; this.attributes = {}; this.listeners = {}; }
    appendChild(child) { this.children.push(child); }
    get childElementCount() { return this.children.length; }
    set innerHTML(_) { throw new Error('Link labels and citations must use textContent.'); }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
}

function renderer(base = '/public_html', scope = 'all', fetch = async () => ({ ok: true, json: async () => ({success: true}) })) {
    const routes = {
        help: ['Help', '/include/systemHelp.php'],
        timesheet: ['Timesheet', '/timesheet/timesheetReport.php'],
        schedule: ['Schedule', '/shift/shiftSchedulereport.php'],
        ...(scope === 'self' ? {} : { no_shifts: ['Employees without shifts', '/shift/noShift.php'] }),
    };
    const chatbotVerifiedLinks = Object.fromEntries(Object.entries(routes).map(([page, [title, route]]) => [page, { title, url: base + route }]));
    return vm.runInNewContext(helpers + '\n({linkify, verifiedChatUrl, appendChatLinks, appendChatSources, chatReplyForHistory, renderChatAnswer, appendChatAnswerMeta, appendChatFeedback, chatHistoryPayload, parseChatHistory})', {
        URL, URLSearchParams, chatbotVerifiedLinks,
        TextEncoder, AbortController, setTimeout, clearTimeout, fetch, apiUrl: '/public_html/api/chatbotApi.php?action=chatbot', chatbotCsrfToken: 'offline-csrf', getReplyText: data => data.reply,
        window: { location: { origin: 'http://localhost' } },
        document: { createElement: tag => new Element(tag) },
    });
}

test('chatbot makes verified current-installation routes clickable at root and subfolder deployments', () => {
    for (const base of ['', '/public_html', '/nested/hr3']) {
        const { linkify, verifiedChatUrl } = renderer(base);
        const route = base + '/timesheet/timesheetReport.php';
        assert.equal(verifiedChatUrl(route), route);
        assert.equal(verifiedChatUrl('http://localhost' + route), route);
        assert.match(linkify(`Open ${route}.`), new RegExp(`href="${route.replaceAll('.', '\\.')}"`));
        assert.ok(linkify(`Open ${route}.`).endsWith('</a>.'));
        const wrongBase = base === '' ? '/public_html' : '';
        assert.equal(verifiedChatUrl(wrongBase + '/timesheet/timesheetReport.php'), '');
    }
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
    const { appendChatFeedback } = renderer('/public_html', 'all', async (url, options) => { sent.push({url, options}); return { ok: true, json: async () => ({success: true}) }; });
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
    const expired = renderer('/public_html', 'all', async () => ({ok: false, status: 404, json: async () => ({success:false})}));
    const old = new Element('div');
    expired.appendChatFeedback(old, 'b'.repeat(32));
    await old.children[0].children[2].listeners.click();
    assert.match(old.children[0].children[0].textContent, /no longer available/);
    assert.equal(old.children[0].children[1].disabled, true);
});

test('chatbot keeps invented external URLs and unknown or malformed paths as plain text', () => {
    const { linkify, verifiedChatUrl } = renderer();
    for (const value of [
        'https://hr3.example.com/shift_requests',
        'https://hr3.example.com/public_html/shift/noShift.php',
        '//example.com/public_html/shift/noShift.php',
        'http://localhost:8080/public_html/shift/noShift.php',
        'http://attacker@localhost/public_html/shift/noShift.php',
        '/public_html/shift/nonexistent.php',
        '/public_html/api/chatbotApi.php',
        '/public_html/shift/../shift/noShift.php',
        '/public_html/shift/%6eoShift.php',
        'http://localhost/public_html/shift/../shift/noShift.php',
        '/public_html/shift/noShift.php?redirect=https://example.com',
        '/public_html/include/systemHelp.php#bad?fragment',
        '/public_html/shift/noShift.php\\example.com',
    ]) {
        assert.equal(verifiedChatUrl(value), '', value);
        assert.doesNotMatch(linkify(value), /<a\s/, value);
    }
});

test('chatbot validates no-shift filter dates and preserves their actual report route', () => {
    const { verifiedChatUrl, linkify } = renderer();
    const route = '/public_html/shift/noShift.php';
    const valid = route + '?start_date=2026-11-08&end_date=2026-11-08';
    assert.equal(verifiedChatUrl(valid), valid);
    assert.match(linkify(valid), /href="\/public_html\/shift\/noShift.php\?start_date=2026-11-08&amp;end_date=2026-11-08"/);
    assert.equal(verifiedChatUrl(route + '?end_date=2026-11-08&start_date=2026-11-01'), route + '?end_date=2026-11-08&start_date=2026-11-01');
    for (const query of [
        'start_date=2026-02-30&end_date=2026-03-01',
        'start_date=2026-11-09&end_date=2026-11-08',
        'start_date=0000-01-01&end_date=0000-01-01',
        'start_date=2026-11-08',
        'start_date=2026-11-08&end_date=2026-11-08&start_date=2026-11-07',
        'start_date=2026-11-08&end_date=2026-11-08&employee_id=other',
    ]) assert.equal(verifiedChatUrl(route + '?' + query), '', query);
    assert.equal(verifiedChatUrl('/public_html/include/systemHelp.php?start_date=2026-11-08&end_date=2026-11-08'), '');
    assert.equal(renderer('/public_html', 'self').verifiedChatUrl(valid), '');
});

test('chatbot escapes message HTML and quote injection while making simple Markdown readable', () => {
    const { linkify } = renderer();
    const html = linkify('**Schedule** [open schedule](/public_html/shift/shiftSchedulereport.php) <img src=x onerror="alert(1)"> \'quote\' & text');
    assert.doesNotMatch(html, /<img|onerror="|\*\*|\[open schedule\]/);
    assert.match(html, /Schedule open schedule \(<a href="\/public_html\/shift\/shiftSchedulereport.php"/);
    assert.match(html, /&lt;img src=x onerror=&quot;alert\(1\)&quot;&gt;/);
    assert.match(html, /&#39;quote&#39; &amp; text/);
    const crafted = linkify('/public_html/shift/noShift.php\' onclick=\'alert(1)');
    assert.match(crafted, /<a href="\/public_html\/shift\/noShift.php"/);
    assert.doesNotMatch(crafted, /onclick='/);
    assert.match(crafted, /&#39; onclick=&#39;/);
});

test('chatbot renders deduplicated server link cards only for verified destinations with text labels', () => {
    const { appendChatLinks } = renderer();
    const container = new Element('div');
    appendChatLinks(container, [
        { page: 'no_shifts', title: '<img src=x onerror=alert(1)>', url: '/public_html/shift/noShift.php' },
        { title: 'Duplicate', url: '/public_html/shift/noShift.php' },
        { title: 'Invented', url: 'https://hr3.example.com/shift_requests' },
        { title: 'Wrong path', url: '/public_html/missing.php' },
        null,
    ]);
    assert.equal(container.children.length, 1);
    const rows = container.children[0].children;
    assert.equal(rows.length, 1);
    assert.equal(rows[0].children[0].href, '/public_html/shift/noShift.php');
    assert.equal(rows[0].children[0].textContent, '<img src=x onerror=alert(1)>');
});

test('chatbot preserves citation labels and verified links after saving and reopening history', () => {
    const { appendChatSources, chatReplyForHistory, linkify } = renderer();
    const container = new Element('div');
    const sources = [
        { number: 1, title: 'System Help', url: '/public_html/include/systemHelp.php#shift' },
        { number: 2, title: '<script>policy</script>', url: 'https://example.com/fake' },
        { number: 3, title: 'Local handbook', url: '/public_html/resources/chatbot/knowledge/handbook.md' },
    ];
    appendChatSources(container, sources);
    const rows = container.children[0].children;
    assert.equal(rows[0].children[0].href, '/public_html/include/systemHelp.php#shift');
    assert.equal(rows[1].textContent, '[2] <script>policy</script>');
    assert.equal(rows[1].children.length, 0);
    assert.equal(rows[2].textContent, '[3] Local handbook');
    const saved = chatReplyForHistory('See guide [1].', sources, [
        { title: 'No-shift report', url: '/public_html/shift/noShift.php?start_date=2026-11-08&end_date=2026-11-08' },
        { title: 'Bad report', url: 'https://hr3.example.com/shift_requests' },
    ]);
    assert.match(saved, /\[1\] System Help \/public_html\/include\/systemHelp.php#shift/);
    assert.match(saved, /\[3\] Local handbook/);
    assert.doesNotMatch(saved, /example.com|handbook.md/);
    const reopened = linkify(saved);
    assert.equal((reopened.match(/<a /g) || []).length, 2);
    assert.doesNotMatch(reopened, /<script>/);
    assert.match(reopened, /&lt;script&gt;policy&lt;\/script&gt;/);
});
