import { screenScope } from './screen-scope';
import { bindCommandAutocomplete } from './chatbot/autocomplete';
import { createAnswerView } from './chatbot/answer-view';
import { createLinkCheck } from './chatbot/chat-text';
import {
    chatbotElements,
    type ChatbotContext,
    type ChatbotParts,
} from './chatbot/context';
import { bindChatbotEvents } from './chatbot/events';
import { createChatHistory } from './chatbot/history';
import { createMessages } from './chatbot/messages';
import { createPanel } from './chatbot/panel';
import type { ChatbotConfig } from './chatbot/types';
import { createManualVoice } from './chatbot/voice';
import { createWakeWord } from './chatbot/wake-word';

export type { ChatbotConfig };

/**
 * ATIERAbot's behaviour: chat history, the question box, autocomplete, voice and the "Hey Chatbot" wake word.
 * Moved out of the Blade widget as it was, so it binds to the elements chatbot-widget.tsx renders (same ids).
 * Each job is its own file in lib/chatbot/: panel, wake-word, voice, autocomplete, messages, answer-view, history,
 * the page-free text rules (chat-text) and the event wiring (events).
 */

/** Binds the panel to its elements and returns a function that stops the timers and the microphone. */
export default function mountChatbot(config: ChatbotConfig): () => void {
    const scope = screenScope();
    const el = chatbotElements();
    const chatbotBasePath = config.basePath;
    const origin = () => window.location.origin;
    const ctx: ChatbotContext = {
        scope,
        el,
        chatbotBasePath,
        apiUrl: `${chatbotBasePath}/api/chatbot.php`,
        chatbotCsrfToken: config.csrfToken,
        verifiedChatUrl: createLinkCheck(config.links, origin),
        chatRequestState: {
            sending: false,
            failedMessage: '',
            retryAt: 0,
            retryTimer: null,
        },
        // Filled in just below; no part calls another while it is being made.
        parts: {} as ChatbotParts,
    };
    const parts: ChatbotParts = {
        panel: createPanel(ctx),
        wake: createWakeWord(ctx),
        voice: createManualVoice(ctx),
        messages: createMessages(ctx),
        answers: createAnswerView(ctx),
        history: createChatHistory(ctx),
    };
    ctx.parts = parts;

    const { wakeWordEnabled, wakeWordIndicator } = el;
    const { loadWakeWordSetting, startWakeWordDetection } = parts.wake;
    const { stopWakeWordDetection, updateWakeWordVisibility } = parts.wake;
    const isWakeWordListening = parts.wake.isListening;
    const isPaused = parts.wake.isPaused;
    const manualVoiceActive = parts.voice.isActive;
    const { stopManualVoice } = parts.voice;
    const { isChatOpen } = parts.panel;

    bindCommandAutocomplete(ctx);
    bindChatbotEvents(ctx);

    // ==================== INITIALIZATION ====================

    // Initialize on page load
    const onReady = () => {
        // Load saved setting - this already sets the checkbox
        loadWakeWordSetting();

        // Only request permission and start if enabled
        if (wakeWordEnabled.checked && navigator.mediaDevices?.getUserMedia) {
            navigator.mediaDevices
                .getUserMedia({ audio: true })
                .then((stream) => {
                    stream.getTracks().forEach((track) => track.stop());
                    startWakeWordDetection();
                })
                .catch(() => {
                    console.log('Microphone permission needed');
                    wakeWordIndicator.textContent =
                        '🎤 Click the gear icon to enable voice';
                    wakeWordIndicator.classList.add('show');

                    // Auto-hide after 5 seconds
                    scope.later(() => {
                        if (!wakeWordEnabled.checked) {
                            wakeWordIndicator.classList.remove('show');
                        }
                    }, 5000);
                });
        } else {
            // The saved default needs no toast on every native page navigation.
            wakeWordIndicator.classList.remove('show', 'listening', 'error');
        }
    };
    // The panel is mounted after the page loaded, so run this now instead of waiting for DOMContentLoaded.
    onReady();

    // Periodic check for wake word detection and visibility
    scope.repeat(() => {
        updateWakeWordVisibility();

        // Only restart if enabled AND not listening AND not paused AND not in manual mode AND chat is closed
        if (
            wakeWordEnabled.checked &&
            !isWakeWordListening() &&
            !isPaused() &&
            !manualVoiceActive() &&
            !isChatOpen()
        ) {
            startWakeWordDetection();
        } else if (!wakeWordEnabled.checked && isWakeWordListening()) {
            // If disabled but somehow still listening, force stop
            stopWakeWordDetection();
        }
    }, 5000);

    // Clean up on page unload
    const onUnload = () => {
        stopWakeWordDetection();
        stopManualVoice();
    };
    window.addEventListener('beforeunload', onUnload);

    return () => {
        scope.dispose();
        window.removeEventListener('beforeunload', onUnload);
        onUnload();
    };
}
