import type { screenScope } from '../screen-scope';
import type { createAnswerView } from './answer-view';
import type { LinkCheck } from './chat-text';
import type { createChatHistory } from './history';
import type { createMessages } from './messages';
import type { createPanel } from './panel';
import type { createManualVoice } from './voice';
import type { createWakeWord } from './wake-word';

/**
 * What every part of ATIERAbot shares: the panel's elements, the settings, the timers and the request state.
 * Each part reaches the others through `parts`, which chatbot-controller.ts fills in once all are made.
 */

export function control<T extends HTMLElement = HTMLElement>(id: string) {
    const element = document.getElementById(id);
    if (!element) throw new Error('Missing chatbot control: ' + id);
    return element as T;
}

/** The elements chatbot-widget.tsx renders, found by id. */
export function chatbotElements() {
    return {
        box: control('chatbotBox'),
        chatContent: control('chatContent'),
        userInput: control<HTMLInputElement>('userInput'),
        sendBtn: control<HTMLButtonElement>('sendBtn'),
        voiceBtn: control<HTMLButtonElement>('voiceBtn'),
        voiceActiveDot: control('voiceActiveDot'),
        wakeWordIndicator: control('wakeWordIndicator'),
        wakeSettingsBtn: control<HTMLButtonElement>('wakeSettingsBtn'),
        wakeSettingsPanel: control('wakeSettingsPanel'),
        wakeWordEnabled: control<HTMLInputElement>('wakeWordEnabled'),
        testWakeWord: control('testWakeWord'),
        micTestResult: control('micTestResult'),
        toggleBtn: control('chatbotToggle'),
        closeBtnX: control<HTMLButtonElement>('closeBtn'),
        closeBtnMobile: control('closeBtnMobile'),
        zoomBtn: control<HTMLButtonElement>('zoomBtn'),
    };
}

export type ChatbotElements = ReturnType<typeof chatbotElements>;

/** The question being sent, and the one the Retry button sends again. */
export type ChatRequestState = {
    sending: boolean;
    failedMessage: string;
    retryAt: number;
    retryTimer: number | null;
};

export type ChatbotParts = {
    panel: ReturnType<typeof createPanel>;
    wake: ReturnType<typeof createWakeWord>;
    voice: ReturnType<typeof createManualVoice>;
    messages: ReturnType<typeof createMessages>;
    answers: ReturnType<typeof createAnswerView>;
    history: ReturnType<typeof createChatHistory>;
};

export type ChatbotContext = {
    scope: ReturnType<typeof screenScope>;
    el: ChatbotElements;
    chatbotBasePath: string;
    apiUrl: string;
    chatbotCsrfToken: string;
    verifiedChatUrl: LinkCheck;
    chatRequestState: ChatRequestState;
    parts: ChatbotParts;
};
