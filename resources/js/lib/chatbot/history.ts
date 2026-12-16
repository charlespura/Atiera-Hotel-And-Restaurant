import { linkify as linkText, parseChatHistory } from './chat-text';
import type { ChatbotContext } from './context';
import type { ChatAnswer } from './types';

/** The saved conversation: storing each message and showing it again when the chat opens. */
export function createChatHistory(ctx: ChatbotContext) {
    const { scope, chatbotBasePath, chatbotCsrfToken, chatRequestState } = ctx;
    const { chatContent } = ctx.el;
    const renderChatAnswer = (
        container: HTMLElement,
        data: ChatAnswer,
        saved: boolean,
    ) => ctx.parts.answers.renderChatAnswer(container, data, saved);
    const linkify = (text: string) => linkText(text, ctx.verifiedChatUrl);

    function saveHistory(sender: string, message: string) {
        fetch(`${chatbotBasePath}/save-chat-history.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-Token': chatbotCsrfToken,
            },
            body:
                'sender=' +
                encodeURIComponent(sender) +
                '&message=' +
                encodeURIComponent(message),
            credentials: 'same-origin',
        }).catch(() => {});
    }

    async function loadChatHistory() {
        const initialCount = chatContent.children.length;
        try {
            const res = await fetch(`${chatbotBasePath}/get-chat-history.php`, {
                signal: scope.signal,
            });
            const history = await res.json();
            // A fast shortcut click while history loads must keep its new message.
            if (
                chatRequestState.sending ||
                chatContent.children.length !== initialCount
            )
                return;
            if (!Array.isArray(history)) return;
            chatContent.innerHTML = '';
            history.forEach((msg) => {
                const div = document.createElement('div');
                div.className =
                    msg.sender === 'user'
                        ? 'chat-bubble chat-user'
                        : 'chat-bubble chat-bot';
                if (msg.sender === 'user') div.textContent = msg.message;
                else {
                    const saved = parseChatHistory(msg.message);
                    if (saved)
                        renderChatAnswer(
                            div,
                            {
                                ...saved,
                                feedback: msg.feedback ?? {
                                    available: false,
                                    detail_submitted: false,
                                },
                            },
                            true,
                        );
                    else div.innerHTML = linkify(msg.message);
                }
                chatContent.appendChild(div);
            });
            chatContent.scrollTop = chatContent.scrollHeight;
        } catch (e) {
            console.log('Error loading history:', e);
        }
    }

    return { saveHistory, loadChatHistory };
}
