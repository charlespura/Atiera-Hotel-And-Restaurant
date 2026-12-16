import {
    chatHistoryPayload as historyPayload,
    getReplyText,
    linkify as linkText,
} from './chat-text';
import type { ChatbotContext } from './context';
import type { ChatAnswer, ChatLink, ChatReport, PendingAction } from './types';

/**
 * Showing an answer: the reply or record card, its links and sources, the time it was checked, a CSV download,
 * the Confirm change buttons and the Helpful / Incorrect feedback.
 */
export function createAnswerView(ctx: ChatbotContext) {
    const { scope, apiUrl, chatbotCsrfToken, verifiedChatUrl } = ctx;
    const { chatContent } = ctx.el;
    const saveHistory = (sender: string, message: string) =>
        ctx.parts.history.saveHistory(sender, message);
    const chatHistoryPayload = (data: ChatAnswer) =>
        historyPayload(data, verifiedChatUrl);
    const linkify = (text: string) => linkText(text, verifiedChatUrl);

    function appendChatLinks(
        container: HTMLElement,
        links: ChatLink[] | undefined,
    ) {
        if (!Array.isArray(links)) return;
        const list = document.createElement('div');
        list.className = 'chatbot-sources';
        const seen = new Set();
        links.forEach((item) => {
            if (!item || typeof item !== 'object') return;
            const url = verifiedChatUrl(item.url);
            if (!url || seen.has(url)) return;
            seen.add(url);
            const row = document.createElement('div');
            const link = document.createElement('a');
            link.href = url;
            link.textContent =
                typeof item.title === 'string'
                    ? item.title
                    : 'Open system page';
            link.className = 'underline text-blue-300';
            row.appendChild(link);
            list.appendChild(row);
        });
        if (list.childElementCount) container.appendChild(list);
    }

    function appendChatSources(
        container: HTMLElement,
        sources: ChatLink[] | undefined,
    ) {
        if (!Array.isArray(sources) || !sources.length) return;
        const list = document.createElement('div');
        list.className = 'chatbot-sources';
        sources.forEach((source) => {
            if (!source || typeof source !== 'object') return;
            const item = document.createElement('div');
            const title = `[${source.number}] ${source.title}`;
            const path = verifiedChatUrl(source.url);
            if (path) {
                const link = document.createElement('a');
                link.href = path;
                link.textContent = title;
                link.className = 'underline text-blue-300';
                item.appendChild(link);
            } else {
                item.textContent = title;
            }
            list.appendChild(item);
        });
        container.appendChild(list);
    }

    function renderChatAnswer(
        container: HTMLElement,
        data: ChatAnswer,
        saved = false,
    ) {
        const card = data.card;
        if (
            card &&
            typeof card.title === 'string' &&
            Array.isArray(card.items) &&
            card.items.length <= 25
        ) {
            const section = document.createElement('section');
            section.className = 'chatbot-card';
            const title = document.createElement('h3');
            title.textContent = card.title;
            section.appendChild(title);
            const summary = document.createElement('div');
            summary.className = 'chatbot-card-summary';
            summary.textContent = [card.date, card.scope, card.summary]
                .filter((value) => typeof value === 'string' && value)
                .join(' · ');
            section.appendChild(summary);
            card.items.forEach((item) => {
                if (!item || !Array.isArray(item.fields)) return;
                const row = document.createElement('div');
                row.className = 'chatbot-card-item';
                if (typeof item.heading === 'string' && item.heading) {
                    const heading = document.createElement('strong');
                    heading.textContent = item.heading;
                    row.appendChild(heading);
                }
                const fields = document.createElement('dl');
                item.fields.slice(0, 8).forEach((field) => {
                    if (
                        !field ||
                        typeof field.label !== 'string' ||
                        typeof field.value !== 'string'
                    )
                        return;
                    const label = document.createElement('dt');
                    const value = document.createElement('dd');
                    label.textContent = field.label;
                    value.textContent = field.value;
                    fields.appendChild(label);
                    fields.appendChild(value);
                });
                row.appendChild(fields);
                section.appendChild(row);
            });
            if (typeof card.note === 'string' && card.note) {
                const note = document.createElement('p');
                note.textContent = card.note;
                section.appendChild(note);
            }
            container.appendChild(section);
        } else container.innerHTML = linkify(getReplyText(data));
        appendChatLinks(container, data.links);
        appendChatSources(container, data.sources);
        appendChatAnswerMeta(container, data, saved);
        if (data.report && !saved) appendChatReport(container, data.report);
        if (data.pending_action && !saved)
            appendChatAction(container, data.pending_action);
        else if (saved && data.action_preview === true) {
            const note = document.createElement('p');
            note.textContent =
                'Saved preview. Ask again to prepare a new change.';
            container.appendChild(note);
        } else appendChatFeedback(container, data.response_id, data.feedback);
    }

    function appendChatReport(container: HTMLElement, report: ChatReport) {
        if (
            !report ||
            typeof report.csv !== 'string' ||
            typeof report.filename !== 'string' ||
            !/^hr3-(attendance|schedules|leave|timesheets)-\d{4}-\d{2}-\d{2}-\d{4}-\d{2}-\d{2}\.csv$/.test(
                report.filename,
            )
        )
            return;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'chatbot-action-confirm ui-button ui-button-primary';
        button.textContent = 'Download CSV';
        button.addEventListener('click', () => {
            const url = URL.createObjectURL(
                new Blob(['\uFEFF', report.csv], {
                    type: 'text/csv;charset=utf-8',
                }),
            );
            const link = document.createElement('a');
            link.href = url;
            link.download = report.filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        });
        const controls = document.createElement('div');
        controls.className = 'chatbot-action-controls';
        controls.appendChild(button);
        container.appendChild(controls);
    }

    function appendChatAction(container: HTMLElement, action: PendingAction) {
        if (
            !action ||
            typeof action.token !== 'string' ||
            !/^[a-f0-9]{32}$/.test(action.token)
        )
            return;
        const row = document.createElement('div');
        row.className = 'chatbot-action-controls';
        const confirm = document.createElement('button');
        confirm.type = 'button';
        confirm.className =
            'chatbot-action-confirm ui-button ui-button-primary';
        confirm.textContent = 'Confirm change';
        const cancel = document.createElement('button');
        cancel.type = 'button';
        cancel.textContent = 'Cancel';
        cancel.className = 'ui-button ui-button-secondary';
        const status = document.createElement('span');
        status.setAttribute('role', 'status');
        status.textContent =
            'Nothing has changed yet. This preview expires in 10 minutes.';
        let finished = false;
        let sending = false;
        let attempted = false;
        cancel.addEventListener('click', () => {
            if (sending || finished || attempted) return;
            finished = true;
            confirm.disabled = true;
            cancel.disabled = true;
            status.textContent = 'Cancelled. No changes were made.';
        });
        confirm.addEventListener('click', async () => {
            if (sending || finished) return;
            if (
                !Number.isFinite(action.expires_at) ||
                action.expires_at * 1000 <= Date.now()
            ) {
                finished = true;
                confirm.disabled = true;
                cancel.disabled = true;
                status.textContent =
                    'This preview expired. Ask for a new preview.';
                return;
            }
            sending = true;
            attempted = true;
            confirm.disabled = true;
            cancel.disabled = true;
            status.textContent = 'Applying your confirmed change…';
            const abort = new AbortController();
            const timeout = scope.later(() => abort.abort(), 30000);
            try {
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-Token': chatbotCsrfToken,
                    },
                    body: new URLSearchParams({
                        action: 'confirm_hr_action',
                        action_token: action.token,
                    }).toString(),
                    signal: AbortSignal.any([abort.signal, scope.signal]),
                });
                const result = await response.json();
                if (!response.ok || result.success !== true) {
                    finished = [401, 403, 409, 422].includes(response.status);
                    status.textContent =
                        typeof result.error === 'string'
                            ? result.error
                            : 'Could not confirm the change. Try again.';
                    return;
                }
                finished = true;
                status.textContent =
                    'Change saved. Refresh the related page to see the updated records.';
                const answer = document.createElement('div');
                answer.className = 'chat-bubble chat-bot';
                renderChatAnswer(answer, result);
                const target =
                    typeof chatContent === 'undefined'
                        ? container
                        : chatContent;
                target.appendChild(answer);
                target.scrollTop = target.scrollHeight;
                saveHistory('bot', chatHistoryPayload(result));
            } catch {
                status.textContent =
                    'Confirmation was interrupted. Retry this same button to check or finish it safely.';
            } finally {
                scope.cancel(timeout);
                sending = false;
                confirm.disabled = finished;
                cancel.disabled = finished || attempted;
            }
        });
        row.appendChild(confirm);
        row.appendChild(cancel);
        row.appendChild(status);
        container.appendChild(row);
    }

    function appendChatAnswerMeta(
        container: HTMLElement,
        data: ChatAnswer,
        saved = false,
    ) {
        const value = data.checked_at;
        if (
            typeof value !== 'string' ||
            !/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+]08:00$/.test(value)
        )
            return;
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return;
        const time = document.createElement('time');
        time.className = 'chatbot-answer-meta';
        time.dateTime = value;
        const formatted = new Intl.DateTimeFormat('en-PH', {
            timeZone: 'Asia/Manila',
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(date);
        const source =
            data.data_available === false
                ? 'Data unavailable'
                : data.provider === 'system'
                  ? 'Live records'
                  : 'AI answer';
        time.textContent = `${saved ? 'Saved answer · ' : ''}Checked at ${formatted} (Asia/Manila) · ${source}`;
        time.style.display = 'block';
        container.appendChild(time);
    }

    function appendChatFeedback(
        container: HTMLElement,
        responseId: string | undefined,
        feedback?: ChatAnswer['feedback'],
    ) {
        if (
            typeof responseId !== 'string' ||
            !/^[a-f0-9]{32}$/.test(responseId)
        )
            return;
        const row = document.createElement('div');
        row.className = 'chatbot-feedback';
        const status = document.createElement('span');
        status.setAttribute('role', 'status');
        status.textContent = feedback?.rating
            ? `You marked this answer ${feedback.rating === 'helpful' ? 'Helpful' : 'Incorrect'}.`
            : feedback?.available === false
              ? 'Feedback is no longer available for this answer.'
              : 'Was this helpful?';
        row.appendChild(status);
        const buttons: HTMLButtonElement[] = [];
        for (const [rating, label] of [
            ['helpful', 'Helpful'],
            ['incorrect', 'Incorrect'],
        ]) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.className = 'ui-action ui-button-secondary';
            button.disabled =
                Boolean(feedback?.rating) || feedback?.available === false;
            button.setAttribute(
                'aria-pressed',
                String(feedback?.rating === rating),
            );
            button.addEventListener('click', async () => {
                buttons.forEach((item) => {
                    item.disabled = true;
                });
                status.textContent = 'Saving feedback…';
                const abort = new AbortController();
                const timeout = scope.later(() => abort.abort(), 10000);
                try {
                    const response = await fetch(apiUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-CSRF-Token': chatbotCsrfToken,
                        },
                        body: new URLSearchParams({
                            action: 'feedback',
                            response_id: responseId,
                            rating,
                        }).toString(),
                        signal: AbortSignal.any([abort.signal, scope.signal]),
                    });
                    const result = await response.json();
                    if (!response.ok || result.success !== true) {
                        status.textContent = [401, 403].includes(
                            response.status,
                        )
                            ? 'Refresh the page or sign in again to leave feedback.'
                            : [404, 409].includes(response.status)
                              ? 'Feedback is already recorded or no longer available.'
                              : 'Could not save feedback. Try again.';
                        if (![401, 403, 404, 409].includes(response.status))
                            buttons.forEach((item) => {
                                item.disabled = false;
                            });
                        return;
                    }
                    button.setAttribute('aria-pressed', 'true');
                    status.textContent = 'Thank you for your feedback.';
                    if (rating === 'incorrect')
                        appendChatFeedbackDetail(container, responseId);
                } catch {
                    status.textContent = 'Could not save feedback. Try again.';
                    buttons.forEach((item) => {
                        item.disabled = false;
                    });
                } finally {
                    scope.cancel(timeout);
                }
            });
            buttons.push(button);
            row.appendChild(button);
        }
        container.appendChild(row);
        if (
            feedback?.rating === 'incorrect' &&
            feedback.available &&
            !feedback.detail_submitted
        )
            appendChatFeedbackDetail(container, responseId);
    }

    // After Incorrect: why it was wrong and, only if the box is ticked, share this one question and answer for review
    // (docs/chatbot.md, "Reviewing wrong answers"). The box starts unticked.
    const chatFeedbackReasons = [
        ['wrong_data', 'Wrong or missing data'],
        ['misunderstood', 'Misunderstood my question'],
        ['missing_policy', 'Did not know the policy or answer'],
        ['wrong_action', 'Wrong action or link'],
        ['other', 'Something else'],
    ];

    function appendChatFeedbackDetail(
        container: HTMLElement,
        responseId: string,
    ) {
        const form = document.createElement('div');
        form.className = 'chatbot-feedback-detail';
        const heading = document.createElement('strong');
        heading.textContent = 'What went wrong?';
        form.appendChild(heading);
        const reason = document.createElement('select');
        reason.className = 'ui-input';
        reason.setAttribute('aria-label', 'What went wrong?');
        for (const [value, label] of [
            ['', 'Choose a reason…'],
            ...chatFeedbackReasons,
        ]) {
            const option = document.createElement('option');
            option.value = value;
            option.textContent = label;
            reason.appendChild(option);
        }
        form.appendChild(reason);
        const note = document.createElement('textarea');
        note.className = 'ui-input';
        note.maxLength = 500;
        note.placeholder =
            'What should it have said? (optional, no passwords or ID numbers)';
        note.setAttribute(
            'aria-label',
            'What should the answer have said? (optional)',
        );
        form.appendChild(note);
        const shareLabel = document.createElement('label');
        shareLabel.className = 'chatbot-share';
        const share = document.createElement('input');
        share.type = 'checkbox';
        share.checked = false;
        const shareText = document.createElement('span');
        shareText.textContent =
            'Share this question and answer with the system admins so they can fix it. Your name, emails, phone, ID numbers and peso amounts are hidden first, admins do not see who sent it, and it is deleted after 90 days. You can delete it any time in Settings (profile menu).';
        shareLabel.appendChild(share);
        shareLabel.appendChild(shareText);
        form.appendChild(shareLabel);
        const buttons = document.createElement('div');
        buttons.className = 'chatbot-feedback-buttons';
        const send = document.createElement('button');
        send.type = 'button';
        send.className = 'ui-action ui-button-primary';
        send.textContent = 'Send';
        const skip = document.createElement('button');
        skip.type = 'button';
        skip.className = 'ui-action ui-button-secondary';
        skip.textContent = 'Skip';
        const status = document.createElement('span');
        status.setAttribute('role', 'status');
        buttons.appendChild(send);
        buttons.appendChild(skip);
        buttons.appendChild(status);
        form.appendChild(buttons);
        const controls = [reason, note, share, send, skip];
        let finished = false;
        skip.addEventListener('click', () => {
            if (!finished) {
                finished = true;
                form.hidden = true;
            }
        });
        send.addEventListener('click', async () => {
            if (finished) return;
            if (
                !chatFeedbackReasons.some(([value]) => value === reason.value)
            ) {
                status.textContent = 'Choose a reason first.';
                return;
            }
            controls.forEach((item) => {
                item.disabled = true;
            });
            status.textContent = 'Sending…';
            const abort = new AbortController();
            const timeout = scope.later(() => abort.abort(), 15000);
            try {
                const response = await fetch(apiUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-Token': chatbotCsrfToken,
                    },
                    body: new URLSearchParams({
                        action: 'feedback_detail',
                        response_id: responseId,
                        reason: reason.value,
                        note: String(note.value || '').slice(0, 500),
                        share: share.checked ? '1' : '0',
                    }).toString(),
                    signal: AbortSignal.any([abort.signal, scope.signal]),
                });
                const result = await response.json();
                if (!response.ok || result.success !== true) {
                    status.textContent =
                        typeof result.error === 'string'
                            ? result.error
                            : 'Could not send. Try again.';
                    if (response.status === 410) share.checked = false; // too old to share: it can still be sent without
                    finished = [401, 403, 404, 409].includes(response.status);
                    return;
                }
                finished = true;
                status.textContent = share.checked
                    ? 'Thank you. Shared for review.'
                    : 'Thank you. Your reason was saved (the answer was not shared).';
            } catch {
                status.textContent = 'Could not send. Try again.';
            } finally {
                scope.cancel(timeout);
                controls.forEach((item) => {
                    item.disabled = finished;
                });
            }
        });
        container.appendChild(form);
    }

    return { renderChatAnswer };
}
