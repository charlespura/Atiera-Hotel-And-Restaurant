import { t as translate } from '@/lib/i18n';
import { CircleHelp, Maximize2, Mic, Settings2, X } from 'lucide-react';
import { memo, useEffect } from 'react';
import mountChatbot, { type ChatbotConfig } from '@/lib/chatbot-controller';

export type ChatbotData = ChatbotConfig & {
    shortcuts: { label: string; question: string }[];
    scope: 'all' | 'department' | 'own';
    roleLabel: string;
    helpPath: string;
    logoUrl: string;
};

const statusText = {
    all: 'Ask about any module: hotel, restaurant, inventory, finance, fleet, admin and employee services.',
    department:
        'Ask about your department or your own records in any module: hotel, restaurant, inventory, finance, admin and employee services, based on your permissions.',
    own: 'Ask about your work, employee services or any system module your account can access.',
} as const;

/**
 * ATIERAbot, the floating assistant on every staff page. React draws the panel; lib/chatbot-controller.ts binds the
 * chat, voice and wake-word behaviour to these elements by id, so the ids below must stay.
 */
function ChatbotWidget({ data }: { data: ChatbotData }) {
    useEffect(() => mountChatbot(data), [data]);
    return (
        <>
            <div id="wakeWordIndicator" className="wake-word-indicator">
                🎤 Listening for "Hey Chatbot"...
            </div>

            <div className="chat-toggle-container">
                <span className="hover-text hidden md:inline-block">
                    Chat with us
                </span>
                <div className="relative">
                    <button
                        id="chatbotToggle"
                        type="button"
                        aria-label="Open ATIERAbot assistant"
                        aria-controls="chatbotBox"
                        aria-expanded="false"
                        className="chatbot-launcher relative rounded-full p-2.5 shadow-lg transition-colors"
                    >
                        <img
                            src={data.logoUrl}
                            alt=""
                            className="h-10 w-10 object-contain"
                        />
                    </button>
                    <button
                        id="wakeSettingsBtn"
                        type="button"
                        className="chatbot-launcher-gear absolute -top-1 -right-1 flex h-5 w-5 items-center justify-center rounded-full text-xs"
                        title={translate("Voice settings")}
                        aria-label={translate("Voice settings")}
                    >
                        <Settings2 className="h-3 w-3" aria-hidden="true" />
                    </button>
                </div>

                <div
                    id="wakeSettingsPanel"
                    className="wake-settings"
                    role="dialog"
                    aria-labelledby="wakeSettingsTitle"
                >
                    <h2 id="wakeSettingsTitle" className="wake-settings-title">
                        {translate("Voice settings")}</h2>
                    <label className="wake-settings-option">
                        <input type="checkbox" id="wakeWordEnabled" />
                        <span>Enable "Hey Chatbot"</span>
                    </label>
                    <p className="wake-settings-note">
                        Say "Hey Chatbot" to open the assistant.
                    </p>
                    <button
                        id="testWakeWord"
                        type="button"
                        className="ui-button ui-button-primary"
                    >
                        Test microphone
                    </button>
                    <div
                        id="micTestResult"
                        className="wake-settings-result"
                        role="status"
                        aria-live="polite"
                    ></div>
                </div>
            </div>

            <div
                id="chatbotBox"
                role="dialog"
                aria-label="ATIERAbot assistant"
                aria-hidden="true"
                inert
                className="overflow-hidden"
            >
                <div className="chatbot-header flex flex-shrink-0 items-center justify-between border-b p-4">
                    <div className="chatbot-title flex items-center gap-3">
                        <img
                            src={data.logoUrl}
                            alt=""
                            className="h-8 w-8 object-contain"
                        />
                        <span className="text-sm font-medium">ATIERAbot</span>
                    </div>
                    <div className="chatbot-controls flex gap-2">
                        <a
                            href={data.helpPath}
                            className="chatbot-tool ui-icon-button"
                            title={translate("Help")}
                            aria-label="Assistant help"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <CircleHelp aria-hidden="true" />
                        </a>
                        <button
                            id="zoomBtn"
                            type="button"
                            aria-label={translate("Expand assistant")}
                            title={translate("Expand assistant")}
                            aria-controls="chatbotBox"
                            aria-pressed="false"
                            className="chatbot-tool ui-icon-button"
                        >
                            <Maximize2 aria-hidden="true" />
                        </button>
                        <button
                            id="closeBtnMobile"
                            type="button"
                            aria-label={translate("Close assistant")}
                            className="chatbot-tool ui-icon-button mobile-close-btn"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                className="h-5 w-5"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    strokeWidth={2}
                                    d="M6 18L18 6M6 6l12 12"
                                />
                            </svg>
                        </button>
                        <button
                            id="closeBtn"
                            type="button"
                            aria-label={translate("Close assistant")}
                            className="chatbot-tool ui-icon-button desktop-close-btn"
                        >
                            <X aria-hidden="true" />
                        </button>
                    </div>
                </div>

                <div
                    className="px-4 py-2 text-xs"
                    style={{
                        color: 'var(--muted)',
                        borderBottom: '1px solid var(--border)',
                    }}
                    aria-label="Chatbot access scope"
                >
                    {data.roleLabel}
                </div>
                <details className="chatbot-privacy px-4 py-2 text-xs">
                    <summary>AI assistant · how your data is used</summary>
                    <p>
                        Answers come from live hotel, restaurant, inventory,
                        finance, fleet, admin and employee records and guides,
                        limited to what your role can see. Some answers are
                        written by an AI service (Groq), which receives your
                        question and only the records needed to answer it, never
                        passwords, salary, claim amounts or contact details.
                    </p>
                    <p>
                        AI can make mistakes: check important answers on the
                        linked page. The assistant never decides or saves
                        anything by itself; changes are applied only when you
                        select Confirm. Do not type sensitive personal or
                        medical details. Ask "how is my data used?" to learn
                        more.
                    </p>
                </details>
                <div className="chatbot-shortcuts">
                    <div
                        className="chatbot-quick-actions"
                        aria-label="Common questions"
                    >
                        {data.shortcuts.slice(0, 3).map((shortcut) => (
                            <button
                                key={shortcut.question}
                                type="button"
                                className="ui-action ui-button-secondary"
                                data-chat-question={shortcut.question}
                            >
                                {shortcut.label}
                            </button>
                        ))}
                        <button
                            id="chatMoreBtn"
                            type="button"
                            className="ui-action ui-button-secondary"
                            aria-controls="chatMoreQuestions"
                            aria-expanded="false"
                        >
                            More
                        </button>
                    </div>
                    <div
                        id="chatMoreQuestions"
                        className="chatbot-more-actions"
                        aria-label="More questions"
                        hidden
                    >
                        {data.shortcuts.slice(3).map((shortcut) => (
                            <button
                                key={shortcut.question}
                                type="button"
                                className="ui-action ui-button-secondary"
                                data-chat-question={shortcut.question}
                            >
                                {shortcut.label}
                            </button>
                        ))}
                    </div>
                </div>
                <div id="chatStatus" className="chatbot-status" role="status">
                    {statusText[data.scope] ?? statusText.own}
                </div>
                <div
                    id="chatContent"
                    role="log"
                    aria-label="Conversation"
                    aria-live="polite"
                    aria-relevant="additions"
                    className="flex flex-1 flex-col gap-2 overflow-y-auto p-4"
                ></div>
                <div id="chatNotice" className="chatbot-notice" hidden>
                    <div id="chatNoticeText" role="status"></div>
                    <button
                        id="chatRetryBtn"
                        type="button"
                        className="ui-action ui-button-secondary"
                    >
                        Retry question
                    </button>
                    <button
                        id="chatCancelRetryBtn"
                        type="button"
                        className="ui-action ui-button-secondary"
                        hidden
                    >
                        Cancel automatic retry
                    </button>
                </div>

                <div className="chatbot-composer relative flex items-center gap-2 border-t p-3">
                    <input
                        id="userInput"
                        type="text"
                        aria-label="Your question"
                        placeholder="Ask ATIERAbot…"
                        className="ui-input flex-1"
                    />
                    <button
                        id="voiceBtn"
                        type="button"
                        aria-label="Speak your question"
                        className="ui-icon-button relative"
                        title="Click to talk"
                    >
                        <Mic aria-hidden="true" />
                        <span
                            className="absolute -top-1 -right-1 h-2 w-2 rounded-full bg-green-400"
                            id="voiceActiveDot"
                        ></span>
                    </button>
                    <button
                        id="sendBtn"
                        type="button"
                        className="ui-button ui-button-primary"
                    >
                        {translate("Send")}</button>
                    <ul
                        id="commandList"
                        className="absolute bottom-full left-0 z-10 mb-1 hidden w-full overflow-hidden rounded-lg border"
                    ></ul>
                </div>
            </div>
        </>
    );
}

export default memo(ChatbotWidget);
