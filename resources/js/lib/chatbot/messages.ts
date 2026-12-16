import { ChatbotRetry } from '../chatbot-retry';
import {
    chatHistoryPayload as historyPayload,
    readChatResponse,
} from './chat-text';
import { control, type ChatbotContext } from './context';
import type { ChatAnswer } from './types';

/** Sending a question: the loading bubble, busy and failure notices, the Retry button and the automatic retry. */
export function createMessages(ctx: ChatbotContext) {
    const { scope, apiUrl, chatbotCsrfToken, chatRequestState } = ctx;
    const { box, chatContent, userInput, sendBtn, voiceBtn } = ctx.el;
    const saveHistory = (sender: string, message: string) =>
        ctx.parts.history.saveHistory(sender, message);
    const renderChatAnswer = (container: HTMLElement, data: ChatAnswer) =>
        ctx.parts.answers.renderChatAnswer(container, data);
    const chatHistoryPayload = (data: ChatAnswer) =>
        historyPayload(data, ctx.verifiedChatUrl);

    const automaticRetry = new ChatbotRetry(
        (callback, delay) => scope.later(callback, delay),
        (timer) => scope.cancel(timer),
    );

    // ==================== MESSAGE FUNCTIONS ====================

    function showLoadingIndicator() {
        control('chatStatus').hidden = true;
        const loadingDiv = document.createElement('div');
        loadingDiv.id = 'loadingIndicator';
        loadingDiv.className = 'chat-bubble chat-bot loading-text';
        loadingDiv.innerHTML =
            '<span class="loading-spinner"></span> <span class="loading-label">Checking your question…</span>';
        chatContent.appendChild(loadingDiv);
        chatContent.scrollTop = chatContent.scrollHeight;
    }

    function removeLoadingIndicator() {
        const loadingIndicator = document.getElementById('loadingIndicator');
        if (!loadingIndicator) return;
        loadingIndicator.remove();
        control('chatStatus').hidden = !control('chatNotice').hidden;
    }

    function disableInputs(disabled = true) {
        userInput.disabled = disabled;
        sendBtn.disabled = disabled;
        voiceBtn.disabled = disabled;
        box.querySelectorAll<HTMLButtonElement>('[data-chat-question]').forEach(
            (button) => {
                button.disabled = disabled;
            },
        );
        chatContent.setAttribute('aria-busy', String(disabled));

        if (disabled) {
            userInput.classList.add('opacity-50');
            sendBtn.classList.add('opacity-50');
            voiceBtn.classList.add('opacity-50');
        } else {
            userInput.classList.remove('opacity-50');
            sendBtn.classList.remove('opacity-50');
            voiceBtn.classList.remove('opacity-50');
            userInput.focus();
        }
    }

    function clearChatNotice() {
        automaticRetry.cancel();
        control('chatCancelRetryBtn').hidden = true;
        if (chatRequestState.retryTimer !== null)
            scope.cancel(chatRequestState.retryTimer);
        chatRequestState.retryTimer = null;
        control('chatNotice').hidden = true;
    }

    function updateChatRetry() {
        const remaining = Math.max(
            0,
            Math.ceil((chatRequestState.retryAt - Date.now()) / 1000),
        );
        const button = control<HTMLButtonElement>('chatRetryBtn');
        button.disabled = remaining > 0 || chatRequestState.sending;
        button.textContent =
            remaining > 0 ? `Retry in ${remaining}s` : 'Retry question';
        // Keep the announcement stable; only the button carries the ticking timer.
        if (remaining === 0 && chatRequestState.retryTimer !== null) {
            scope.cancel(chatRequestState.retryTimer);
            chatRequestState.retryTimer = null;
        }
    }

    function showChatFailure(
        message: string,
        question: string,
        retryAfter = 0,
    ) {
        clearChatNotice();
        chatRequestState.failedMessage = question;
        chatRequestState.retryAt =
            Date.now() +
            Math.min(86400, Math.max(0, Number(retryAfter) || 0)) * 1000;
        control('chatNotice').dataset.tone = retryAfter > 0 ? 'busy' : 'error';
        control('chatNoticeText').textContent = message;
        control('chatNotice').hidden = false;
        updateChatRetry();
        if (chatRequestState.retryAt > Date.now())
            chatRequestState.retryTimer = scope.repeat(updateChatRetry, 1000);
    }

    // Show the server's fixed progress text (never model output) while an AI answer is prepared.
    function showChatProgress(text: string) {
        if (typeof text !== 'string' || text === '') return;
        const label = text.slice(0, 80);
        const indicator = document.getElementById('loadingIndicator');
        const target =
            indicator && indicator.querySelector
                ? indicator.querySelector('.loading-label')
                : null;
        if (target) target.textContent = label;
    }

    async function sendMessage(
        question: string | null = null,
        isRetry = false,
    ) {
        if (chatRequestState.sending) return;
        const msg = (
            typeof question === 'string' ? question : userInput.value
        ).trim();
        if (!msg) return;
        chatRequestState.sending = true;
        if (!isRetry) automaticRetry.reset();
        clearChatNotice();
        disableInputs(true);
        if (!isRetry) {
            const userDiv = document.createElement('div');
            userDiv.className = 'chat-bubble chat-user';
            userDiv.textContent = msg;
            chatContent.appendChild(userDiv);
            chatContent.scrollTop = chatContent.scrollHeight;
            saveHistory('user', msg);
        }

        userInput.value = '';
        showLoadingIndicator();
        const askedAt = Date.now();
        const abort = new AbortController();
        const timeout = scope.later(() => abort.abort(), 110000);

        try {
            const res = await fetch(apiUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    Accept: 'application/x-ndjson, application/json',
                    'X-CSRF-Token': chatbotCsrfToken,
                },
                body: 'message=' + encodeURIComponent(msg) + '&action=chatbot',
                credentials: 'same-origin',
                signal: AbortSignal.any([abort.signal, scope.signal]),
            });

            const { status, data, retryAfter } = await readChatResponse(
                res,
                showChatProgress,
            );
            if (status >= 400 || data.success === false) {
                const message =
                    typeof data.error === 'string'
                        ? data.error
                        : 'The assistant could not complete this question. Please try again.';
                showChatFailure(
                    message,
                    msg,
                    status === 429
                        ? data.retry_after || Number(retryAfter) || 60
                        : 0,
                );
                const wait = Number(data.retry_after || retryAfter || 0);
                const scheduled = automaticRetry.schedule(
                    status,
                    wait,
                    data.retryable === true,
                    () => {
                        if (
                            !scope.signal.aborted &&
                            chatRequestState.failedMessage === msg &&
                            !chatRequestState.sending
                        ) {
                            void sendMessage(msg, true);
                        }
                    },
                );
                control('chatCancelRetryBtn').hidden = !scheduled;
                if (scheduled) {
                    control('chatNoticeText').textContent =
                        `Sandali lang, busy ang assistant. Susubukan ulit nang isang beses pagkatapos ng ${wait} segundo. You can cancel or ask another question.`;
                }
                control('chatStatus').textContent = scheduled
                    ? 'Waiting to retry your question once. Direct system queries remain available.'
                    : status === 429
                      ? 'AI capacity is temporarily unavailable. You can still use direct system queries and module pages.'
                      : 'Question unsuccessful. Your question is available to retry.';
                return;
            }

            // A live-record answer is instant; a short "thinking" pause keeps the chat natural instead of popping up.
            const pause = 900 - (Date.now() - askedAt);
            if (data.provider === 'system' && pause > 0) {
                await new Promise((resolve) =>
                    window.setTimeout(resolve, pause),
                );
            }
            removeLoadingIndicator();

            const botDiv = document.createElement('div');
            botDiv.className = 'chat-bubble chat-bot chat-bot-arrive';
            renderChatAnswer(botDiv, data);
            chatContent.appendChild(botDiv);
            saveHistory('bot', chatHistoryPayload(data));
            control('chatStatus').textContent =
                data.provider === 'system'
                    ? 'Checked against your live records · Asia/Manila'
                    : 'AI answer · Review the supporting records and sources.';
        } catch (err) {
            showChatFailure(
                err instanceof Error && err.name === 'AbortError'
                    ? 'The request took too long. Please retry your question.'
                    : 'Could not reach the assistant. Check your connection and retry.',
                msg,
            );
            control('chatStatus').textContent =
                'Question unsuccessful. Your question is available to retry.';
        } finally {
            scope.cancel(timeout);
            removeLoadingIndicator();
            chatRequestState.sending = false;
            disableInputs(false);
            updateChatRetry();
            chatContent.scrollTop = chatContent.scrollHeight;
        }
    }

    return {
        automaticRetry,
        sendMessage,
    };
}
