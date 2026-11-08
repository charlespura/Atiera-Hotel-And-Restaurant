const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.resolve(__dirname, '..');
const xamppPhp = '/Applications/XAMPP/xamppfiles/bin/php';
const php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');

for (const [fixture, description] of [
    ['chatbot-groq-client.php', 'chatbot validates Groq responses and safely handles provider failures offline'],
    ['chatbot-knowledge.php', 'chatbot retrieves relevant local evidence and rejects unsafe document sources'],
    ['chatbot-assistant.php', 'chatbot completes bounded tool calls, preserves date ranges and cites supplied evidence'],
    ['chatbot-clock.php', 'chatbot reads the current Manila clock independently of the model and host timezone'],
    ['chatbot-navigation.php', 'chatbot routes exist and reject invented pages, traversal, and unsupported filters'],
    ['chatbot-reply-guard.php', 'chatbot removes invented reply links and replaces generated clock claims with verified time'],
    ['chatbot-quick-replies.php', 'common HR questions read fresh self-scoped records without Groq, including during cooldown'],
    ['chatbot-quality.php', 'English and Tagalog reference questions preserve dates, statuses, scopes and readable answer cards'],
    ['chatbot-provider-budget.php', 'shared AI budgets coordinate sessions, bound queue waits, recover leases and exclude private data from metrics'],
]) {
    test(description, t => {
        const result = spawnSync(php, [path.join(__dirname, fixture)], {
            cwd: root, encoding: 'utf8', timeout: 10000,
        });
        if (result.error?.code === 'ENOENT') return t.skip('PHP is unavailable.');
        assert.equal(result.status, 0, result.stderr || result.stdout);
        assert.equal(result.stderr, '');
        assert.match(result.stdout, /checks passed/);
    });
}
