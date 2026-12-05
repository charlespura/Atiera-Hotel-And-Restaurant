const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppCgi = '/Applications/XAMPP/xamppfiles/bin/php-cgi';
const phpCgi = process.env.PHP_CGI_BINARY || (fs.existsSync(xamppCgi) ? xamppCgi : 'php-cgi');
const csrfToken = 'offline-chatbot-csrf-token';

function serialize(value) {
    if (value === null) return 'N;';
    if (typeof value === 'boolean') return `b:${value ? 1 : 0};`;
    if (typeof value === 'string') return `s:${Buffer.byteLength(value)}:"${value}";`;
    if (Number.isInteger(value)) return `i:${value};`;
    if (Array.isArray(value)) return `a:${value.length}:{${value.map((item, index) => serialize(index) + serialize(item)).join('')}}`;
    if (typeof value === 'object') return `a:${Object.keys(value).length}:{${Object.entries(value).map(([key, item]) => serialize(key) + serialize(item)).join('')}}`;
    throw new Error('Unsupported local PHP session fixture value.');
}

function session(overrides = {}) {
    return {
        user_id: 'offline-test-user', employee_id: 'offline-test-employee',
        last_activity: Math.floor(Date.now() / 1000), chatbot_csrf: csrfToken,
        ...overrides,
    };
}

function request(t, {
    method = 'POST', sessionData = {},
    query = 'action=chatbot', fields = { message: 'Attendance today', csrf_token: csrfToken },
    json, csrfHeader, expectSuccess = false, allowServices = false,
    script = 'chatbotApi.php', accept, allowDatabase = false,
} = {}) {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr-chatbot-guard-'));
    try {
        const sessionContents = Object.entries(sessionData)
            .filter(([, value]) => value !== undefined)
            .map(([name, value]) => `${name}|${serialize(value)}`).join('');
        fs.writeFileSync(path.join(directory, 'sess_chatbotguardtest'), sessionContents);
        const prepend = path.join(directory, 'report-includes.php');
        fs.writeFileSync(prepend, `<?php
register_shutdown_function(static function () {
    file_put_contents(__DIR__ . '/included.json', json_encode(get_included_files()));
});
`);
        const body = method === 'POST' ? (json === undefined ? new URLSearchParams(fields).toString() : JSON.stringify(json)) : '';
        const response = spawnSync(phpCgi, [
            '-d', 'session.save_path=' + directory,
            '-d', 'session.serialize_handler=php',
            '-d', 'auto_prepend_file=' + prepend,
            '-d', 'log_errors=1', '-d', 'error_log=/dev/stderr',
        ], {
            encoding: 'utf8', input: body, timeout: 10000,
            env: {
                ...process.env,
                REDIRECT_STATUS: '200', GATEWAY_INTERFACE: 'CGI/1.1', SERVER_PROTOCOL: 'HTTP/1.1',
                REQUEST_METHOD: method, QUERY_STRING: query,
                SCRIPT_FILENAME: path.join(root, 'public/api', script), SCRIPT_NAME: '/AtieraHotelAndRestaurant/api/' + script,
                REQUEST_URI: '/AtieraHotelAndRestaurant/api/' + script + '?' + query,
                DOCUMENT_ROOT: path.dirname(root), SERVER_NAME: 'localhost', HTTP_HOST: 'localhost',
                HTTP_COOKIE: 'PHPSESSID=chatbotguardtest',
                CONTENT_TYPE: json === undefined ? 'application/x-www-form-urlencoded' : 'application/json',
                CONTENT_LENGTH: String(Buffer.byteLength(body)),
                ...(csrfHeader === undefined ? {} : { HTTP_X_CSRF_TOKEN: csrfHeader }),
                ...(accept === undefined ? {} : { HTTP_ACCEPT: accept }),
                GROQ_CHATBOT_STATE_DIR: directory,
            },
        });
        if (response.error?.code === 'ENOENT') {
            t.skip('PHP CGI is unavailable.');
            return null;
        }
        assert.equal(response.status, 0, response.stderr || 'PHP CGI did not exit successfully.');
        assert.equal(response.stderr, '', 'Guard requests must not emit server warnings or errors.');
        const [headers, ...bodyParts] = response.stdout.split(/\r?\n\r?\n/);
        const responseBody = bodyParts.join('\n\n');
        assert.match(headers, /^Content-Type: application\/json; charset=utf-8\r?$/im);
        assert.match(headers, /^Cache-Control: no-store(?:, [^\r\n]+)?\r?$/im);
        assert.doesNotMatch(responseBody, /(?:<html|<br|Warning:|Fatal error|Stack trace|mysqli|SQLSTATE|offline-test-user|offline-test-employee|offline-chatbot-csrf-token)/i);
        const parsed = JSON.parse(responseBody);
        assert.equal(parsed.success, expectSuccess);
        if (expectSuccess) assert.deepEqual(Object.keys(parsed), ['success']);
        else {
            assert.equal(typeof parsed.error, 'string');
            assert.ok(parsed.error.length > 0 && parsed.error.length < 250);
            assert.deepEqual(Object.keys(parsed).sort(), ['error', 'success']);
        }
        const included = JSON.parse(fs.readFileSync(path.join(directory, 'included.json'), 'utf8'));
        assert.ok(included.includes(path.join(root, 'app/Http/Controllers/Chat/AssistantController.php')));
        for (const file of included) {
            const forbidden = allowServices ? /\/config\/database\// : allowDatabase ? /(?:\/vendor\/|\/Services\/Chatbot\/)/ : /(?:\/config\/database\/|\/vendor\/|\/Services\/Chatbot\/|\.env$)/;
            assert.doesNotMatch(file, forbidden, 'A guarded request loaded unexpected database or provider setup.');
        }
        const events = fs.readdirSync(directory).filter(file => /^events-.*\.jsonl$/.test(file))
            .flatMap(file => fs.readFileSync(path.join(directory, file), 'utf8').trim().split('\n').map(JSON.parse));
        return { headers, body: parsed, events };
    } finally {
        fs.rmSync(directory, { recursive: true, force: true });
    }
}

function expectStatus(response, status) {
    if (!response) return;
    assert.match(response.headers, new RegExp(`^Status: ${status}\\b`, 'm'));
}

test('chatbot GET requests are rejected before authentication and database setup', t => {
    const response = request(t, { method: 'GET', query: 'action=chatbot&user_id=spoofed' });
    expectStatus(response, 405);
    if (response) assert.match(response.headers, /^Allow: POST\r?$/m);
});

test('chatbot POST requires a logged-in user even with a supplied user_id', t => {
    const response = request(t, { query: 'action=chatbot&user_id=spoofed', fields: { message: 'Attendance today', user_id: 'spoofed', csrf_token: csrfToken } });
    expectStatus(response, 401);
});

test('chatbot POST requires an employee identity in the authenticated session', t => {
    expectStatus(request(t, { sessionData: session({ employee_id: undefined }) }), 401);
});

test('expired chatbot sessions are rejected before any chatbot service or provider setup', t => {
    // The database is allowed here: the Super Admin's timeout is read from it and the timed-out session is closed
    // in the session list (app/Support/session_timeout.php). Over the 60-minute maximum it is expired whatever the setting.
    expectStatus(request(t, { allowDatabase: true, sessionData: session({ last_activity: Math.floor(Date.now() / 1000) - 4000 }) }), 401);
});

test('people who must set up 2FA first cannot use the chatbot (forced 2FA, bootstrap/app.php)', t => {
    const response = request(t, { sessionData: session({ must_setup_2fa: ['Admin'] }) });
    expectStatus(response, 403);
    if (response) assert.match(response.body.error, /two-factor/);
});

test('chatbot rejects missing and incorrect CSRF tokens', t => {
    for (const fields of [{ message: 'Attendance today' }, { message: 'Attendance today', csrf_token: 'incorrect' }]) {
        const response = request(t, { sessionData: session(), fields });
        if (!response) return;
        expectStatus(response, 403);
    }
    expectStatus(request(t, { sessionData: session({ chatbot_csrf: undefined }) }), 403);
});

test('chatbot validates empty, non-string and oversized messages before loading services', t => {
    for (const message of ['', '  ', ['unexpected'], 'x'.repeat(4001)]) {
        const response = request(t, { sessionData: session(), json: { message }, csrfHeader: csrfToken });
        if (!response) return;
        expectStatus(response, 422);
    }
});

test('chatbot session rate limit stops provider and database work', t => {
    const now = Math.floor(Date.now() / 1000);
    const response = request(t, { sessionData: session({ chatbot_requests: Array(15).fill(now) }) });
    expectStatus(response, 429);
    if (response) assert.match(response.headers, /^Retry-After: 60\r?$/m);
});

test('HR action confirmation requires login, CSRF and a valid preview token before database setup', t => {
    const fields = { action: 'confirm_hr_action', action_token: 'a'.repeat(32), csrf_token: csrfToken };
    expectStatus(request(t, { fields }), 401);
    expectStatus(request(t, { sessionData: session(), fields: { ...fields, csrf_token: 'incorrect' } }), 403);
    for (const token of ['', 'made-up', 'A'.repeat(32), ['unexpected']]) {
        expectStatus(request(t, { sessionData: session(), json: { action: 'confirm_hr_action', action_token: token }, csrfHeader: csrfToken }), 422);
    }
    expectStatus(request(t, { query: '', sessionData: session(), fields: { action: 'confirm_hr_action', action_token: 'invalid', csrf_token: csrfToken } }), 422);
});

const responseId = 'a'.repeat(32);
const feedbackFields = {action: 'feedback', response_id: responseId, rating: 'helpful', csrf_token: csrfToken};
const issuedAnswer = {user_id: 'offline-test-user', employee_id: 'offline-test-employee', expires: Math.floor(Date.now() / 1000) + 3600};

test('feedback requires login and CSRF before loading storage or database code', t => {
    expectStatus(request(t, {fields: feedbackFields}), 401);
    expectStatus(request(t, {sessionData: session(), fields: {...feedbackFields, csrf_token: 'invalid'}}), 403);
});

test('feedback rejects malformed votes, unknown answers, expired answers and answers owned by another login', t => {
    expectStatus(request(t, {sessionData: session(), fields: {...feedbackFields, rating:'arbitrary'}}), 422);
    expectStatus(request(t, {sessionData: session(), fields: feedbackFields}), 404);
    for (const issued of [{...issuedAnswer, expires:1}, {...issuedAnswer, user_id:'other-user'}, {...issuedAnswer, employee_id:'other-employee'}]) {
        expectStatus(request(t, {sessionData: session({chatbot_responses:{[responseId]:issued}}), fields:feedbackFields}), 404);
    }
});

test('feedback records only operational metadata and works without HR database or AI calls', t => {
    const response = request(t, {
        sessionData: session({chatbot_responses:{[responseId]:issuedAnswer}, chatbot_requests:Array(15).fill(Math.floor(Date.now()/1000))}),
        fields:feedbackFields, expectSuccess:true, allowServices:true,
    });
    if (!response) return;
    assert.equal(response.events.length, 1);
    assert.equal(response.events[0].rating, 'helpful');
    assert.equal(response.events[0].response_id, responseId);
    assert.deepEqual(Object.keys(response.events[0]).sort(), ['at','event','rating','response_id']);
});

test('duplicate feedback is idempotent and changing an already recorded vote is rejected', t => {
    const sessionData = session({chatbot_responses:{[responseId]:{...issuedAnswer,rating:'helpful'}}});
    const response = request(t, {sessionData, fields:feedbackFields, expectSuccess:true});
    if (response) assert.equal(response.events.length, 0);
    expectStatus(request(t, {sessionData, fields:{...feedbackFields,rating:'incorrect'}}), 409);
});

const detailFields = {action: 'feedback_detail', response_id: responseId, reason: 'wrong_data', note: '', share: '0', csrf_token: csrfToken};
const reviewText = {question: 'How many leave days do I have?', answer: 'You have 3 days.', intent: 'ai', provider: 'groq', sources: [], role: 'Employee'};

test('the reason after Incorrect needs login, CSRF, a known reason and an answer marked Incorrect in this session', t => {
    expectStatus(request(t, {fields: detailFields}), 401);
    expectStatus(request(t, {sessionData: session(), fields: {...detailFields, csrf_token: 'invalid'}}), 403);
    const incorrect = {...issuedAnswer, rating: 'incorrect', review: reviewText};
    for (const fields of [{reason: 'made_up'}, {reason: ''}, {share: 'yes'}, {note: 'x'.repeat(2001)}]) {
        expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: incorrect}}), fields: {...detailFields, ...fields}}), 422);
    }
    expectStatus(request(t, {sessionData: session(), fields: detailFields}), 404);
    expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: {...incorrect, user_id: 'other-user'}}}), fields: detailFields}), 404);
    // Not marked Incorrect (or marked Helpful), or already answered: refused.
    expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: {...issuedAnswer, review: reviewText}}}), fields: detailFields}), 409);
    expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: {...issuedAnswer, rating: 'helpful'}}}), fields: detailFields}), 409);
    expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: {...incorrect, detail: 'reason'}}}), fields: detailFields}), 409);
    // Sharing needs the question and answer still in the session (the newest 20 answers keep it).
    expectStatus(request(t, {sessionData: session({chatbot_responses: {[responseId]: {...issuedAnswer, rating: 'incorrect'}}}), fields: {...detailFields, share: '1'}}), 410);
});

test('a reason sent without sharing records only the reason and never opens the database', t => {
    const response = request(t, {
        sessionData: session({chatbot_responses: {[responseId]: {...issuedAnswer, rating: 'incorrect', review: reviewText}}}),
        fields: {...detailFields, note: 'It should say 5 days'}, expectSuccess: true, allowServices: true,
    });
    if (!response) return;
    assert.equal(response.events.length, 1);
    assert.deepEqual(response.events[0], {...response.events[0], event: 'feedback_reason', reason: 'wrong_data', outcome: 'not_shared', response_id: responseId});
    assert.deepEqual(Object.keys(response.events[0]).sort(), ['at', 'event', 'outcome', 'reason', 'response_id']);
});

test('the dedicated chatbot endpoint applies the same guards as the legacy route', t => {
    expectStatus(request(t, { script: 'chatbot.php', query: '', method: 'GET' }), 405);
    expectStatus(request(t, { script: 'chatbot.php', query: '' }), 401);
    expectStatus(request(t, { script: 'chatbot.php', query: '', sessionData: session(), fields: { message: 'Attendance today', csrf_token: 'incorrect' } }), 403);
});

test('requests asking for streamed progress still get plain JSON errors with real HTTP statuses before any work starts', t => {
    const accept = 'application/x-ndjson, application/json';
    expectStatus(request(t, { script: 'chatbot.php', query: '', accept }), 401);
    expectStatus(request(t, { script: 'chatbot.php', query: '', accept, sessionData: session(), fields: { message: 'Attendance today' } }), 403);
    expectStatus(request(t, { script: 'chatbot.php', query: '', accept, sessionData: session(), json: { message: '' }, csrfHeader: csrfToken }), 422);
});
