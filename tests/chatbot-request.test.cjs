const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const component = fs.readFileSync(path.join(__dirname, '../resources/views/components/chatbot.php'), 'utf8');
const requests = component.slice(component.indexOf('const chatRequestState ='), component.indexOf('function escapeChatHtml('));

function ui(fetch) {
    const nodes = new Map();
    class Element {
        constructor() {
            this.children = []; this.textContent = ''; this.value = ''; this.disabled = false; this.hidden = true;
            this.classList = { add() {}, remove() {} };
        }
        appendChild(child) { this.children.push(child); if (child.id) nodes.set(child.id, child); }
        setAttribute(name, value) { this[name] = value; }
        remove() { nodes.delete(this.id); }
    }
    for (const id of ['userInput', 'sendBtn', 'voiceBtn', 'chatStatus', 'chatContent', 'chatNotice', 'chatNoticeText', 'chatRetryBtn']) nodes.set(id, new Element());
    const shortcuts = [new Element(), new Element()];
    const saved = [];
    const intervals = new Set();
    const context = {
        document: { createElement: () => new Element(), getElementById: id => nodes.get(id) },
        box: { querySelectorAll: () => shortcuts },
        userInput: nodes.get('userInput'), sendBtn: nodes.get('sendBtn'), voiceBtn: nodes.get('voiceBtn'), chatContent: nodes.get('chatContent'),
        fetch, apiUrl: '/AtieraHr3/api/chatbotApi.php?action=chatbot', chatbotCsrfToken: 'offline-token',
        saveHistory: (sender, text) => saved.push({ sender, text }),
        linkify: text => text, appendChatLinks() {}, appendChatSources() {}, chatReplyForHistory: text => text,
        renderChatAnswer: (element, data) => { element.textContent = data.reply; }, chatHistoryPayload: data => data.reply,
        AbortController, setTimeout, clearTimeout,
        setInterval: fn => { intervals.add(fn); return fn; }, clearInterval: fn => intervals.delete(fn),
    };
    const helpers = vm.runInNewContext(requests + '\n({sendMessage, updateChatRetry, chatRequestState})', context);
    nodes.get('userInput').focus = () => {};
    return { ...helpers, nodes, saved, shortcuts, intervals };
}

const response = (status, data, retry = null) => ({ ok: status < 400, status, json: async () => data, headers: { get: () => retry } });

test('chatbot sends only one request on repeated clicks and renders direct answers immediately', async () => {
    let finish;
    let calls = 0;
    const app = ui(() => { calls++; return new Promise(resolve => { finish = resolve; }); });
    app.nodes.get('userInput').value = 'My shift today';
    const pending = app.sendMessage();
    assert.equal(app.nodes.get('sendBtn').disabled, true);
    assert.ok(app.shortcuts.every(button => button.disabled));
    await app.sendMessage('My attendance today');
    assert.equal(calls, 1);
    finish(response(200, { success: true, reply: 'Morning 08:00 – 16:00', provider: 'system' }));
    await pending;
    assert.equal(app.nodes.get('sendBtn').disabled, false);
    assert.ok(app.shortcuts.every(button => !button.disabled));
    assert.equal(app.nodes.get('chatContent')['aria-busy'], 'false');
    assert.equal(app.nodes.get('chatStatus').textContent, 'Answered directly from the system · Asia/Manila');
    assert.deepEqual(app.saved.map(row => row.sender), ['user', 'bot']);
    assert.equal(app.nodes.has('loadingIndicator'), false);
});

test('Groq limit errors show a countdown without becoming saved answers and leave quick actions available', async () => {
    let calls = 0;
    const app = ui(async () => {
        calls++;
        return calls === 1
            ? response(429, { success: false, error: 'AI is busy. Use quick actions.', retry_after: 23, limit_source: 'provider' })
            : response(200, { success: true, reply: 'Your current shift', provider: 'system' });
    });
    await app.sendMessage('Explain the attendance policy');
    assert.equal(app.nodes.get('chatNotice').hidden, false);
    assert.equal(app.nodes.get('chatRetryBtn').disabled, true);
    assert.match(app.nodes.get('chatRetryBtn').textContent, /^Retry in 23s$/);
    assert.equal(app.chatRequestState.failedMessage, 'Explain the attendance policy');
    assert.match(app.nodes.get('chatStatus').textContent, /quick actions/);
    assert.deepEqual(app.saved.map(row => row.sender), ['user']);
    assert.ok(app.shortcuts.every(button => !button.disabled));
    assert.equal(calls, 1, 'Countdown must not automatically resend a provider request.');
    app.chatRequestState.retryAt = Date.now() - 1;
    app.updateChatRetry();
    assert.equal(app.nodes.get('chatRetryBtn').disabled, false);
    assert.equal(app.intervals.size, 0);
    await app.sendMessage('My shift today');
    assert.equal(app.nodes.get('chatNotice').hidden, true);
    assert.equal(calls, 2);
});

test('local throttle uses Retry-After and network failures keep a retryable question without leaking errors', async () => {
    const app = ui(async () => response(429, { success: false, error: 'Please wait a minute.' }, '60'));
    await app.sendMessage('My leave balance');
    assert.match(app.nodes.get('chatRetryBtn').textContent, /^Retry in 60s$/);
    assert.doesNotMatch(app.nodes.get('chatStatus').textContent, /quick actions above still/);
    const offline = ui(async () => { throw new Error('PRIVATE_NETWORK_DETAIL'); });
    await offline.sendMessage('My shift today');
    assert.equal(offline.nodes.get('chatNotice').hidden, false);
    assert.equal(offline.nodes.get('chatRetryBtn').disabled, false);
    assert.equal(offline.chatRequestState.failedMessage, 'My shift today');
    assert.doesNotMatch(offline.nodes.get('chatNoticeText').textContent, /PRIVATE/);
    assert.deepEqual(offline.saved.map(row => row.sender), ['user']);
});

test('local token-budget failures are distinguished from Groq account limits', async () => {
    const app = ui(async () => response(429, {
        success: false, error: 'The chatbot is temporarily at its local processing limit.',
        retry_after: 12, limit_source: 'budget'
    }));
    await app.sendMessage('Who is Sample Person?');
    assert.match(app.nodes.get('chatStatus').textContent, /local token budget/);
    assert.doesNotMatch(app.nodes.get('chatStatus').textContent, /Groq|account|quota/i);
    assert.match(app.nodes.get('chatRetryBtn').textContent, /^Retry in 12s$/);
    assert.ok(app.shortcuts.every(button => !button.disabled));
    assert.deepEqual(app.saved.map(row => row.sender), ['user']);
});
