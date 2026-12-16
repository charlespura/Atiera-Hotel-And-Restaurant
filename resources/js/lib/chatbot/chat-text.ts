import type { ChatAnswer, ChatLink, StreamFinal } from './types';

/**
 * ATIERAbot's text rules, with no page elements: the link check, turning a reply into safe HTML, the saved-history
 * format and reading a streamed answer. tests/react/chatbot-text.test.tsx covers them.
 */

/** Gives back the address when it is one of the chatbot's known pages, else ''. */
export type LinkCheck = (value: unknown) => string;

export function getReplyText(data: ChatAnswer) {
    if (!data) return 'No response';
    if (data.reply) return data.reply;
    if (data.answer) return data.answer;
    if (data.message) return data.message;
    if (data.error) {
        if (typeof data.error === 'string') return `Error: ${data.error}`;
        if (data.error.message) return `Error: ${data.error.message}`;
        return `Error: ${JSON.stringify(data.error)}`;
    }
    return JSON.stringify(data);
}

export function escapeChatHtml(text: string) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

// Model output and saved conversations cannot introduce new clickable routes.
export function createLinkCheck(
    chatbotVerifiedLinks: Record<string, { url: string }>,
    origin: () => string,
): LinkCheck {
    return function verifiedChatUrl(value: unknown) {
        if (
            typeof value !== 'string' ||
            /[\\<>"'%]/.test(value) ||
            Array.from(value).some(
                (c) => c.charCodeAt(0) <= 32 || c.charCodeAt(0) === 127,
            )
        )
            return '';
        let path = value;
        if (/^https?:\/\//.test(value)) {
            let parsed;
            try {
                parsed = new URL(value);
            } catch {
                return '';
            }
            if (
                parsed.origin !== origin() ||
                parsed.username ||
                parsed.password
            )
                return '';
            const pathStart = value.indexOf('/', value.indexOf('://') + 3);
            if (pathStart < 0) return '';
            path = value.slice(pathStart);
            // Reject dot segments or other URL normalization instead of repairing them.
            if (path !== parsed.pathname + parsed.search + parsed.hash)
                return '';
        }
        if (!path.startsWith('/') || path.startsWith('//')) return '';
        const parts = path.match(
            /^([^?#]+)(\?[^#]*)?(#[A-Za-z][A-Za-z0-9_-]{0,79})?$/,
        );
        if (!parts) return '';
        const page = Object.keys(chatbotVerifiedLinks).find(
            (key) => chatbotVerifiedLinks[key].url === parts[1],
        );
        if (!page) return '';
        if (parts[2]) {
            if (
                page !== 'no_shifts' ||
                !/^\?(?:start_date=\d{4}-\d{2}-\d{2}&end_date=\d{4}-\d{2}-\d{2}|end_date=\d{4}-\d{2}-\d{2}&start_date=\d{4}-\d{2}-\d{2})$/.test(
                    parts[2],
                )
            )
                return '';
            const dates = new URLSearchParams(parts[2]);
            const start = dates.get('start_date');
            const end = dates.get('end_date');
            const validDate = (date: string | null): date is string => {
                if (!date) return false;
                if (date.startsWith('0000-')) return false;
                const parsed = new Date(date + 'T00:00:00Z');
                return (
                    !Number.isNaN(parsed.getTime()) &&
                    parsed.toISOString().slice(0, 10) === date
                );
            };
            if (!validDate(start) || !validDate(end) || start > end) return '';
        }
        return path;
    };
}

export function linkify(text: string, verifiedChatUrl: LinkCheck) {
    // Keep output readable when the model includes simple Markdown markers.
    const readable = String(text)
        .replace(/\[([^\]\n]+)\]\(([^)\n]+)\)/g, '$1 ($2)')
        .replace(/\*\*([^*\n]+)\*\*/g, '$1');
    const tokens = /https?:\/\/[^\s<>"']+|\/[^\s<>"']+/g;
    let html = '';
    let end = 0;
    for (const match of readable.matchAll(tokens)) {
        html += escapeChatHtml(readable.slice(end, match.index));
        const candidate = match[0].replace(/[),.;!?]+$/, '');
        const url = verifiedChatUrl(candidate);
        html += url
            ? `<a href="${escapeChatHtml(url)}" target="_blank" rel="noopener noreferrer" class="underline text-blue-300">${escapeChatHtml(candidate)}</a>${escapeChatHtml(match[0].slice(candidate.length))}`
            : escapeChatHtml(match[0]);
        end = match.index + match[0].length;
    }
    return html + escapeChatHtml(readable.slice(end));
}

export function chatReplyForHistory(
    reply: string,
    sources: ChatLink[] | undefined,
    links: ChatLink[] | undefined,
    verifiedChatUrl: LinkCheck,
) {
    const details: string[] = [];
    const seen = new Set();
    if (Array.isArray(links))
        links.forEach((link) => {
            if (!link || typeof link !== 'object') return;
            const url = verifiedChatUrl(link.url);
            if (url && !seen.has(url)) {
                seen.add(url);
                details.push(
                    `${typeof link.title === 'string' ? link.title : 'Open system page'}: ${url}`,
                );
            }
        });
    if (Array.isArray(sources))
        sources.forEach((source) => {
            if (!source || typeof source !== 'object') return;
            const url = verifiedChatUrl(source.url);
            details.push(
                `[${source.number}] ${source.title}${url ? ' ' + url : ''}`,
            );
        });
    return String(reply) + (details.length ? '\n\n' + details.join('\n') : '');
}

export function chatHistoryPayload(
    data: ChatAnswer,
    verifiedChatUrl: LinkCheck,
) {
    const stored = {
        hr3_chat: 2,
        reply: getReplyText(data),
        card: data.card,
        checked_at: data.checked_at,
        provider: data.provider,
        response_id: data.response_id,
        data_available: data.data_available,
        action_preview: data.intent === 'action_preview',
        links: Array.isArray(data.links)
            ? data.links.filter((link) => link && verifiedChatUrl(link.url))
            : [],
        sources: data.sources,
    };
    const json = JSON.stringify(stored);
    return new TextEncoder().encode(json).length < 60000
        ? json
        : chatReplyForHistory(
              stored.reply,
              stored.sources,
              stored.links,
              verifiedChatUrl,
          );
}

export function parseChatHistory(message: string) {
    if (typeof message !== 'string') return null;
    try {
        const data = JSON.parse(message);
        return data && data.hr3_chat === 2 && typeof data.reply === 'string'
            ? data
            : null;
    } catch {
        return null;
    }
}

// Reads a streamed answer (progress lines, then one final line) or a plain JSON reply.
export async function readChatResponse(
    res: Response,
    onProgress: (text: string) => void,
) {
    const type =
        (res.headers &&
            typeof res.headers.get === 'function' &&
            res.headers.get('Content-Type')) ||
        '';
    if (
        !String(type).includes('application/x-ndjson') ||
        !res.body ||
        typeof res.body.getReader !== 'function'
    ) {
        const retry =
            res.headers && typeof res.headers.get === 'function'
                ? res.headers.get('Retry-After')
                : null;
        return {
            status: res.status,
            data: (await res.json()) as ChatAnswer,
            retryAfter: retry,
        };
    }
    const reader = res.body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    const stream: { final?: StreamFinal } = {};
    const handle = (line: string) => {
        if (line.trim() === '') return;
        const event = JSON.parse(line);
        if (event && event.type === 'progress') onProgress(event.text);
        else if (event && event.type === 'final') stream.final = event;
    };
    for (;;) {
        const { value, done } = await reader.read();
        buffer += decoder.decode(value || new Uint8Array(), {
            stream: !done,
        });
        let newline;
        while ((newline = buffer.indexOf('\n')) >= 0) {
            handle(buffer.slice(0, newline));
            buffer = buffer.slice(newline + 1);
        }
        if (done) break;
    }
    handle(buffer);
    const { final } = stream;
    if (!final || typeof final.body !== 'object' || final.body === null)
        throw new Error('The answer was interrupted.');
    return {
        status: Number(final.status) || 200,
        data: final.body,
        retryAfter: final.body.retry_after,
    };
}
