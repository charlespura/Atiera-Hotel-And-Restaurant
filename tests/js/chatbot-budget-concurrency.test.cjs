// Ported from legacy/tests/unit: several PHP processes share one AI budget file (App\Services\Chatbot\ChatbotProviderBudget).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');
const test = require('node:test');
const php = process.env.PHP_BINARY || (fs.existsSync('/Applications/XAMPP/xamppfiles/bin/php') ? '/Applications/XAMPP/xamppfiles/bin/php' : 'php');
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));

test('AI queue preserves FIFO across separate PHP workers and rejects excess queued requests', {timeout:10000}, async t => {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hr3-budget-workers-'));
    const workers = [];
    const start = () => {
        const child = spawn(php, [path.join(__dirname, 'support/chatbot-budget-worker.php'), directory]);
        const worker = {child, output:'', error:'', exit:null};
        child.stdout.on('data', chunk => { worker.output += chunk; });
        child.stderr.on('data', chunk => { worker.error += chunk; });
        child.on('close', code => { worker.exit = code; });
        child.on('error', error => { worker.error = error.code; });
        workers.push(worker); return worker;
    };
    const wait = async predicate => {
        const deadline = Date.now() + 2500;
        while (Date.now() < deadline) { if (predicate()) return; await pause(10); }
        throw new Error('Worker condition timed out: ' + JSON.stringify(workers.map(({output,error,exit})=>({output,error,exit}))));
    };
    const queued = count => {
        const file = fs.readdirSync(directory).find(file => file.startsWith('budget-'));
        if (!file) return false;
        try { return Object.keys(JSON.parse(fs.readFileSync(path.join(directory, file), 'utf8')).waiting).length === count; }
        catch { return false; }
    };
    try {
        const first = start();
        await wait(() => first.output.includes('acquired') || first.error === 'ENOENT');
        if (first.error === 'ENOENT') { t.skip('PHP is unavailable.'); return; }
        const second = start(); await wait(() => queued(1));
        const third = start(); await wait(() => queued(2));
        const excess = start(); await wait(() => excess.output.includes('limited:queue'));
        first.child.stdin.end('release\n');
        await wait(() => second.output.includes('acquired'));
        assert.equal(third.output, '', 'The later worker must not pass the earlier queued worker.');
        second.child.stdin.end('release\n');
        await wait(() => third.output.includes('acquired'));
        third.child.stdin.end('release\n');
        await wait(() => workers.every(worker => worker.exit !== null));
        for (const worker of workers) { assert.equal(worker.exit, 0); assert.equal(worker.error, ''); }
        assert.equal(queued(0), true);
    } finally {
        for (const worker of workers) if (worker.exit === null) worker.child.kill();
        fs.rmSync(directory, {recursive:true, force:true});
    }
});
