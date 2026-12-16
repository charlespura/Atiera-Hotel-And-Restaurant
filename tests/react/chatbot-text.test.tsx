import { describe, expect, it } from 'vitest';
import {
    chatHistoryPayload,
    createLinkCheck,
    escapeChatHtml,
    getReplyText,
    linkify,
    parseChatHistory,
    readChatResponse,
} from '@/lib/chatbot/chat-text';

// ATIERAbot's page-free rules (resources/js/lib/chatbot/chat-text.ts): which links an answer may show, how a reply
// becomes safe HTML, the saved-history format and reading a streamed answer.
const links = {
    my_shift: { url: '/hr3/shift/my-shift' },
    no_shifts: { url: '/hr3/shift/no-shifts' },
};
const check = createLinkCheck(links, () => 'https://atiera.test');

describe('chatbot link check', () => {
    it('allows only the known pages, on this site', () => {
        expect(check('/hr3/shift/my-shift')).toBe('/hr3/shift/my-shift');
        expect(check('https://atiera.test/hr3/shift/my-shift')).toBe(
            '/hr3/shift/my-shift',
        );
        expect(check('/hr3/shift/my-shift#today')).toBe(
            '/hr3/shift/my-shift#today',
        );
        expect(check('/hr4/payroll')).toBe('');
        expect(check('https://evil.test/hr3/shift/my-shift')).toBe('');
        expect(check('https://user:pw@atiera.test/hr3/shift/my-shift')).toBe(
            '',
        );
        expect(check('//evil.test/hr3/shift/my-shift')).toBe('');
        expect(check('https://atiera.test/hr3/x/../shift/my-shift')).toBe('');
        expect(check('/hr3/shift/my-shift%20')).toBe('');
        expect(check('/hr3/shift/my-shift"onclick')).toBe('');
        expect(check(42)).toBe('');
    });

    it('allows a date range only on the no-shifts page, with real dates in order', () => {
        const range = '?start_date=2026-12-01&end_date=2026-12-15';
        expect(check('/hr3/shift/no-shifts' + range)).toBe(
            '/hr3/shift/no-shifts' + range,
        );
        expect(check('/hr3/shift/my-shift' + range)).toBe('');
        const backwards = '?start_date=2026-12-15&end_date=2026-12-01';
        expect(check('/hr3/shift/no-shifts' + backwards)).toBe('');
        const noSuchDay = '?start_date=2026-02-30&end_date=2026-03-01';
        expect(check('/hr3/shift/no-shifts' + noSuchDay)).toBe('');
        expect(check('/hr3/shift/no-shifts?page=2')).toBe('');
    });
});

describe('chatbot reply text', () => {
    it('escapes HTML and links only known pages', () => {
        expect(escapeChatHtml(`<b>"Tom's" & co</b>`)).toBe(
            '&lt;b&gt;&quot;Tom&#39;s&quot; &amp; co&lt;/b&gt;',
        );
        const html = linkify(
            'See /hr3/shift/my-shift. Not /hr4/payroll <script>x</script>',
            check,
        );
        expect(html).toContain(
            '<a href="/hr3/shift/my-shift" target="_blank" rel="noopener noreferrer" class="underline text-blue-300">/hr3/shift/my-shift</a>.',
        );
        expect(html).toContain('Not /hr4/payroll &lt;script&gt;');
        expect(html).not.toContain('<script>');
        expect(linkify('**Open** [my shift](/hr3/shift/my-shift)', check)).toBe(
            'Open my shift (<a href="/hr3/shift/my-shift" target="_blank" rel="noopener noreferrer" class="underline text-blue-300">/hr3/shift/my-shift</a>)',
        );
    });

    it('picks the reply text the way the panel always has', () => {
        expect(getReplyText({ reply: 'Hi', answer: 'No' })).toBe('Hi');
        expect(getReplyText({ answer: 'A' })).toBe('A');
        expect(getReplyText({ error: 'Busy' })).toBe('Error: Busy');
        expect(getReplyText({ error: { message: 'Down' } })).toBe(
            'Error: Down',
        );
    });

    it('saves an answer for history and reads it back, dropping unknown links', () => {
        const saved = chatHistoryPayload(
            {
                reply: 'Your shift',
                provider: 'system',
                intent: 'action_preview',
                links: [
                    { url: '/hr3/shift/my-shift', title: 'My shift' },
                    { url: '/hr4/payroll', title: 'Payroll' },
                ],
            },
            check,
        );
        const data = parseChatHistory(saved);
        expect(data).toMatchObject({
            hr3_chat: 2,
            reply: 'Your shift',
            provider: 'system',
            action_preview: true,
            links: [{ url: '/hr3/shift/my-shift', title: 'My shift' }],
        });
        expect(parseChatHistory('plain old message')).toBeNull();
        expect(parseChatHistory('{"reply":"no version"}')).toBeNull();
    });
});

describe('chatbot answer reader', () => {
    it('reads a plain JSON reply with its Retry-After', async () => {
        const res = new Response(JSON.stringify({ reply: 'Hi' }), {
            status: 429,
            headers: { 'Content-Type': 'application/json', 'Retry-After': '9' },
        });
        await expect(readChatResponse(res, () => {})).resolves.toEqual({
            status: 429,
            data: { reply: 'Hi' },
            retryAfter: '9',
        });
    });

    it('reads progress lines and then the final answer from a stream', async () => {
        const lines =
            '{"type":"progress","text":"Checking records"}\n' +
            '{"type":"final","status":200,"body":{"reply":"Done","retry_after":0}}\n';
        const res = new Response(lines, {
            headers: { 'Content-Type': 'application/x-ndjson' },
        });
        const progress: string[] = [];
        const result = await readChatResponse(res, (text) =>
            progress.push(text),
        );
        expect(progress).toEqual(['Checking records']);
        expect(result).toEqual({
            status: 200,
            data: { reply: 'Done', retry_after: 0 },
            retryAfter: 0,
        });
    });

    it('fails when a stream ends without its final answer', async () => {
        const res = new Response('{"type":"progress","text":"Checking"}\n', {
            headers: { 'Content-Type': 'application/x-ndjson' },
        });
        await expect(readChatResponse(res, () => {})).rejects.toThrow(
            'The answer was interrupted.',
        );
    });
});
