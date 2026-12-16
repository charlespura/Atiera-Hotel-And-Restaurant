import type { ChatbotContext } from './context';

/** Opening, closing and expanding the chat panel. */
export function createPanel(ctx: ChatbotContext) {
    const { scope } = ctx;
    const { box, userInput, toggleBtn, zoomBtn, wakeWordEnabled } = ctx.el;
    const loadChatHistory = () => ctx.parts.history.loadChatHistory();
    const updateWakeWordVisibility = () =>
        ctx.parts.wake.updateWakeWordVisibility();
    const startWakeWordDetection = () =>
        ctx.parts.wake.startWakeWordDetection();
    const stopManualVoice = () => ctx.parts.voice.stopManualVoice();

    function syncChatLayout() {
        const modal =
            isChatOpen() &&
            (window.innerWidth < 768 ||
                box.classList.contains('chatbot-expanded'));
        document.body.classList.toggle('chat-open', modal);
        if (modal) box.setAttribute('aria-modal', 'true');
        else box.removeAttribute('aria-modal');
    }

    function setChatExpanded(expanded: boolean) {
        box.classList.toggle('chatbot-expanded', expanded);
        zoomBtn.setAttribute('aria-pressed', String(expanded));
        zoomBtn.setAttribute(
            'aria-label',
            expanded ? 'Restore assistant size' : 'Expand assistant',
        );
        zoomBtn.title = expanded
            ? 'Restore assistant size'
            : 'Expand assistant';
        syncChatLayout();
    }

    // Open chat with animation
    function openChat() {
        box.inert = false;
        box.setAttribute('aria-hidden', 'false');
        toggleBtn.setAttribute('aria-expanded', 'true');
        box.classList.add('open');
        syncChatLayout();
        void loadChatHistory();

        scope.later(() => {
            if (isChatOpen()) userInput.focus({ preventScroll: true });
        }, 300);

        // Hide wake word indicator
        updateWakeWordVisibility();
    }

    // Close chat with animation
    function closeChat() {
        if (box.contains(document.activeElement)) toggleBtn.focus();
        box.inert = true;
        box.setAttribute('aria-hidden', 'true');
        toggleBtn.setAttribute('aria-expanded', 'false');
        box.classList.remove('open');
        setChatExpanded(false);
        stopManualVoice();

        // Show wake word indicator again after closing
        scope.later(() => {
            updateWakeWordVisibility();
        }, 300);

        // Restart wake word detection
        if (wakeWordEnabled.checked && !ctx.parts.wake.isPaused()) {
            scope.later(() => {
                startWakeWordDetection();
            }, 500);
        }
    }

    // Toggle chat
    function toggleChat() {
        if (box.classList.contains('open')) {
            closeChat();
        } else {
            openChat();
        }
    }

    // Check if chat is open
    function isChatOpen() {
        return box.classList.contains('open');
    }

    // Force open chat (alias)
    function forceOpenChat() {
        openChat();
    }

    return {
        syncChatLayout,
        setChatExpanded,
        openChat,
        closeChat,
        toggleChat,
        isChatOpen,
        forceOpenChat,
    };
}
