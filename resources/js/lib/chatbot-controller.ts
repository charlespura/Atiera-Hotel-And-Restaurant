import { ChatbotRetry } from './chatbot-retry';
import { screenScope } from './screen-scope';
/**
 * ATIERAbot's behaviour: chat history, the question box, autocomplete, voice and the "Hey Chatbot" wake word.
 * Moved out of the Blade widget as it was, so it binds to the elements chatbot-widget.tsx renders (same ids).
 */
type ChatLink = { url: string; title: string; number?: number };
type PendingAction = { token: string; expires_at: number };
type ChatReport = { csv: string; filename: string };
type ChatAnswer = {
    reply?: string;
    answer?: string;
    message?: string;
    error?: string | { message?: string };
    provider?: string;
    checked_at?: string;
    intent?: string;
    response_id?: string;
    success?: boolean;
    data_available?: boolean;
    limit_source?: string;
    retry_after?: number;
    retryable?: boolean;
    feedback?: {
        available: boolean;
        rating?: 'helpful' | 'incorrect' | null;
        detail_submitted: boolean;
    };
    links?: ChatLink[];
    sources?: ChatLink[];
    report?: ChatReport;
    pending_action?: PendingAction;
    action_preview?: boolean;
    card?: {
        title: string;
        date?: string;
        scope?: string;
        summary?: string;
        note?: string;
        items: {
            heading?: string;
            fields: { label: string; value: string }[];
        }[];
    };
};
type StreamFinal = { status: number; body: ChatAnswer };

function control<T extends HTMLElement = HTMLElement>(id: string) {
    const element = document.getElementById(id);
    if (!element) throw new Error('Missing chatbot control: ' + id);
    return element as T;
}

export type ChatbotConfig = {
    userId: string;
    basePath: string;
    links: Record<string, { url: string }>;
    csrfToken: string;
};

/** Binds the panel to its elements and returns a function that stops the timers and the microphone. */
export default function mountChatbot(config: ChatbotConfig): () => void {
    const scope = screenScope();
    // DOM Elements
    const box = control('chatbotBox');
    const chatContent = control('chatContent');
    const userInput = control<HTMLInputElement>('userInput');
    const sendBtn = control<HTMLButtonElement>('sendBtn');
    const voiceBtn = control<HTMLButtonElement>('voiceBtn');
    const voiceActiveDot = control('voiceActiveDot');
    const wakeWordIndicator = control('wakeWordIndicator');
    const wakeSettingsBtn = control<HTMLButtonElement>('wakeSettingsBtn');
    const wakeSettingsPanel = control('wakeSettingsPanel');
    const wakeWordEnabled = control<HTMLInputElement>('wakeWordEnabled');
    const testWakeWord = control('testWakeWord');
    const micTestResult = control('micTestResult');
    const toggleBtn = control('chatbotToggle');
    const closeBtnX = control<HTMLButtonElement>('closeBtn');
    const closeBtnMobile = control('closeBtnMobile');
    const zoomBtn = control<HTMLButtonElement>('zoomBtn');

    // User and API info

    const chatbotBasePath = config.basePath;
    const chatbotVerifiedLinks = config.links;
    const apiUrl = `${chatbotBasePath}/api/chatbot.php`;
    const chatbotCsrfToken = config.csrfToken;

    // Voice recognition variables
    let wakeWordRecognition: SpeechRecognition | null = null;
    let isWakeWordListening = false;
    let wakeWordRestartTimeout: number | undefined;
    let manualVoiceActive = false;
    let manualRecognition: SpeechRecognition | null = null;
    let pauseWakeWord = false;

    // ===== IMPROVED CHAT TOGGLE FUNCTIONS =====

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
        if (wakeWordEnabled.checked && !pauseWakeWord) {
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

    // ==================== PERSISTENCE ====================

    // Load saved wake word setting
    function loadWakeWordSetting() {
        let savedSetting = null;
        try {
            savedSetting = localStorage.getItem('wakeWordEnabled');
        } catch {
            return;
        }
        if (savedSetting !== null) {
            wakeWordEnabled.checked = savedSetting === 'true';
        } else {
            // Default to disabled
            wakeWordEnabled.checked = false;
        }
    }

    // Save wake word setting
    function saveWakeWordSetting() {
        try {
            localStorage.setItem(
                'wakeWordEnabled',
                String(wakeWordEnabled.checked),
            );
        } catch {
            /* Session only. */
        }
    }

    // ==================== WAKE WORD DETECTION ====================

    // Initialize wake word detection
    function initWakeWordDetection() {
        const SpeechRecognition =
            window.SpeechRecognition || window.webkitSpeechRecognition;

        if (!SpeechRecognition) {
            console.log('Speech recognition not supported');
            showWakeWordMessage('❌ Voice control not supported', 3000);
            return false;
        }

        try {
            wakeWordRecognition = new SpeechRecognition();
            wakeWordRecognition.lang = 'en-US';
            wakeWordRecognition.interimResults = true;
            wakeWordRecognition.continuous = true;
            wakeWordRecognition.maxAlternatives = 5;

            // Handle results
            wakeWordRecognition.addEventListener(
                'result',
                handleWakeWordResult,
            );
            wakeWordRecognition?.addEventListener('end', handleWakeWordEnd);
            wakeWordRecognition.addEventListener('error', handleWakeWordError);
            wakeWordRecognition.addEventListener('speechstart', () => {});

            return true;
        } catch (e) {
            console.log('Error initializing wake word:', e);
            return false;
        }
    }

    // Handle wake word detection results
    function handleWakeWordResult(e: SpeechRecognitionEvent) {
        if (!wakeWordEnabled.checked || pauseWakeWord) return;

        // Get the transcript from all results
        let fullTranscript = '';
        for (let i = 0; i < e.results.length; i++) {
            if (e.results[i].isFinal) {
                fullTranscript += ' ' + e.results[i][0].transcript;
            }
        }

        if (!fullTranscript) return;

        const transcript = fullTranscript.toLowerCase().trim();

        // Only show heard messages when chat is closed
        if (!isChatOpen() && Math.random() < 0.3) {
            wakeWordIndicator.textContent = `🎤 Heard: "${transcript.substring(0, 30)}..."`;
            wakeWordIndicator.classList.add('show');
        }

        // Wake word variations to detect
        const wakeWords = [
            'hey chatbot',
            'hey chat bot',
            'hey chatboat',
            'hey chat both',
            'chatbot',
            'chat bot',
            'hey atiera',
            'hey atera',
            'hey atira',
            'atie ra',
            'atiera',
        ];

        // Check if any wake word is in the transcript
        const foundWakeWord = wakeWords.some((word) =>
            transcript.includes(word),
        );

        if (foundWakeWord && !isChatOpen()) {
            // Force open chat
            forceOpenChat();

            // Show success message
            wakeWordIndicator.textContent = '✅ Chat opened! Listening...';
            wakeWordIndicator.classList.add('listening');
            wakeWordIndicator.classList.add('show');

            // Flash the chat button
            toggleBtn.style.transform = 'scale(1.2)';
            scope.later(() => (toggleBtn.style.transform = 'scale(1)'), 300);

            // Pause wake word detection temporarily
            pauseWakeWordDetection();

            // IMPORTANT: Start voice input immediately after chat opens
            scope.later(() => {
                if (isChatOpen()) {
                    startManualVoice();
                }
            }, 800);

            // Hide indicator after chat opens
            scope.later(() => {
                updateWakeWordVisibility();
            }, 1000);
        }
    }

    // Handle wake word recognition end
    function handleWakeWordEnd() {
        if (isWakeWordListening && wakeWordEnabled.checked && !pauseWakeWord) {
            scope.cancel(wakeWordRestartTimeout);
            wakeWordRestartTimeout = scope.later(() => {
                if (
                    isWakeWordListening &&
                    wakeWordEnabled.checked &&
                    !pauseWakeWord
                ) {
                    try {
                        wakeWordRecognition?.start();
                    } catch (e) {
                        console.log('Error restarting:', e);
                    }
                }
            }, 100);
        }
    }

    // Handle wake word errors
    function handleWakeWordError(e: SpeechRecognitionErrorEvent) {
        console.log('Wake word error:', e.error);

        if (e.error === 'not-allowed') {
            showWakeWordMessage('❌ Microphone access denied', 3000);
            stopWakeWordDetection();
        } else if (e.error === 'no-speech') {
            // No speech - normal, keep waiting
            if (!pauseWakeWord && !isChatOpen() && wakeWordEnabled.checked) {
                wakeWordIndicator.textContent =
                    '🎤 Waiting for "Hey Chatbot"...';
                wakeWordIndicator.classList.add('show');
            }
        } else if (e.error === 'aborted') {
            // Ignore aborted errors - this happens when manual voice starts
        } else {
            showWakeWordMessage(`❌ Error: ${e.error}`, 3000);
        }
    }

    // Pause wake word detection temporarily
    function pauseWakeWordDetection() {
        pauseWakeWord = true;

        // Stop wake word recognition
        if (wakeWordRecognition && isWakeWordListening) {
            try {
                wakeWordRecognition.stop();
            } catch {
                /* Already stopped. */
            }
        }

        // Resume after 5 seconds
        scope.later(() => {
            pauseWakeWord = false;
            updateWakeWordVisibility();
            if (wakeWordEnabled.checked && !isChatOpen()) {
                startWakeWordDetection();
            }
        }, 5000);
    }

    // Start wake word detection
    function startWakeWordDetection() {
        if (scope.signal.aborted || !wakeWordEnabled.checked) {
            return false;
        }

        if (pauseWakeWord) {
            return false;
        }

        if (!wakeWordRecognition) {
            if (!initWakeWordDetection()) {
                console.log('Failed to initialize');
                return false;
            }
        }

        if (
            !isWakeWordListening &&
            wakeWordRecognition &&
            !scope.signal.aborted
        ) {
            try {
                wakeWordRecognition.start();
                isWakeWordListening = true;

                // Only show indicator when chat is closed AND settings panel is closed
                if (
                    !isChatOpen() &&
                    !wakeSettingsPanel.classList.contains('show')
                ) {
                    wakeWordIndicator.textContent =
                        '🎤 Listening for "Hey Chatbot"...';
                    wakeWordIndicator.classList.add('show');
                    wakeWordIndicator.classList.remove('listening', 'error');
                }

                return true;
            } catch (e) {
                console.log('Error starting:', e);
                if (
                    e instanceof Error &&
                    e.message.includes('already started')
                ) {
                    isWakeWordListening = true;
                    return true;
                }
                return false;
            }
        }
        return false;
    }

    // Stop wake word detection (improved version)
    function stopWakeWordDetection() {
        if (wakeWordRecognition) {
            try {
                // Remove event listeners temporarily to prevent auto-restart
                wakeWordRecognition.removeEventListener(
                    'end',
                    handleWakeWordEnd,
                );
                wakeWordRecognition.stop();
            } catch (e) {
                console.log('Error stopping:', e);
            }
        }

        isWakeWordListening = false;
        scope.cancel(wakeWordRestartTimeout);

        // Hide indicator
        wakeWordIndicator.classList.remove('show', 'listening', 'error');

        // Re-attach event listener for future use
        if (wakeWordRecognition) {
            scope.later(() => {
                wakeWordRecognition?.addEventListener('end', handleWakeWordEnd);
            }, 100);
        }
    }

    // Update wake word visibility based on chat state and settings panel
    function updateWakeWordVisibility() {
        if (
            isChatOpen() ||
            manualVoiceActive ||
            wakeSettingsPanel.classList.contains('show')
        ) {
            // Hide indicator when chat is open, manual voice is active, or settings panel is open
            wakeWordIndicator.classList.remove('show');
        } else {
            // Show indicator when chat is closed, wake word is enabled and listening, and settings panel is closed
            if (
                wakeWordEnabled.checked &&
                isWakeWordListening &&
                !pauseWakeWord &&
                !wakeSettingsPanel.classList.contains('show')
            ) {
                wakeWordIndicator.textContent =
                    '🎤 Listening for "Hey Chatbot"...';
                wakeWordIndicator.classList.add('show');
                wakeWordIndicator.classList.remove('listening', 'error');
            } else if (
                wakeWordEnabled.checked &&
                !isWakeWordListening &&
                !pauseWakeWord
            ) {
                // If it should be listening but isn't, try to restart
                startWakeWordDetection();
            } else if (!wakeWordEnabled.checked) {
                // If disabled, make sure indicator is hidden
                wakeWordIndicator.classList.remove('show');
            }
        }
    }

    // ==================== MANUAL VOICE RECOGNITION ====================

    // Initialize manual voice recognition
    function initManualVoice() {
        const SpeechRecognition =
            window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRecognition) return false;

        manualRecognition = new SpeechRecognition();
        manualRecognition.lang = 'en-US';
        manualRecognition.interimResults = true;
        manualRecognition.continuous = false;
        manualRecognition.maxAlternatives = 3;

        manualRecognition.addEventListener('result', (e) => {
            let transcript = '';
            for (let i = 0; i < e.results.length; i++) {
                if (e.results[i].isFinal) {
                    transcript += e.results[i][0].transcript;
                }
            }

            if (transcript) {
                userInput.value = transcript;
                userInput.classList.add('input-listening');

                // Auto-send after a short delay
                if (e.results[0].isFinal) {
                    scope.later(() => {
                        stopManualVoice();
                        void sendMessage();
                    }, 800);
                }
            }
        });

        manualRecognition.addEventListener('end', () => {
            stopManualVoice();
        });

        manualRecognition.addEventListener('error', (e) => {
            console.log('Manual voice error:', e);
            stopManualVoice();
        });

        return true;
    }

    // Start manual voice input
    function startManualVoice() {
        if (!manualRecognition) {
            if (!initManualVoice()) {
                alert('Voice input not supported');
                return;
            }
        }

        try {
            // Stop wake word detection temporarily
            if (isWakeWordListening) {
                stopWakeWordDetection();
            }

            manualRecognition?.start();
            manualVoiceActive = true;
            voiceBtn.classList.add('voice-active');
            voiceActiveDot.classList.add('bg-red-500', 'animate-pulse');
            voiceActiveDot.classList.remove('bg-green-400');
            userInput.placeholder = 'Listening... Speak now';
            userInput.classList.add('input-listening');

            // Hide wake word indicator
            updateWakeWordVisibility();
        } catch (e) {
            console.log('Error starting manual voice:', e);
            stopManualVoice();
        }
    }

    // Stop manual voice input
    function stopManualVoice() {
        if (manualRecognition && manualVoiceActive) {
            try {
                manualRecognition.stop();
            } catch {
                /* Already stopped. */
            }
        }
        manualVoiceActive = false;
        voiceBtn.classList.remove('voice-active');
        voiceActiveDot.classList.remove('bg-red-500', 'animate-pulse');
        voiceActiveDot.classList.add('bg-green-400');
        userInput.placeholder = "Type a message or say 'Hey Chatbot'...";
        userInput.classList.remove('input-listening');

        // Update wake word visibility
        updateWakeWordVisibility();

        // Restart wake word detection if enabled and chat is closed
        if (wakeWordEnabled.checked && !isChatOpen() && !pauseWakeWord) {
            scope.later(() => {
                startWakeWordDetection();
            }, 500);
        }
    }

    // ==================== UI HELPER FUNCTIONS ====================

    // Show wake word message
    function showWakeWordMessage(
        message: string,
        duration: number | null = null,
    ) {
        wakeWordIndicator.textContent = message;
        wakeWordIndicator.classList.add('show');

        if (duration) {
            scope.later(() => {
                if (!wakeWordEnabled.checked) {
                    wakeWordIndicator.classList.remove('show');
                }
            }, duration);
        }
    }

    // ==================== COMMAND AUTOCOMPLETE ====================

    const input = userInput;
    const list = control('commandList');
    const haskCommands = ['/request_shift'];

    input.addEventListener('input', () => {
        const value = input.value;

        if (value.startsWith('/')) {
            const filtered = haskCommands.filter((cmd) =>
                cmd.startsWith(value),
            );

            list.innerHTML = '';

            if (filtered.length > 0) {
                filtered.forEach((cmd) => {
                    const li = document.createElement('li');
                    li.textContent = cmd;
                    li.className = 'px-3 py-2 cursor-pointer hover:bg-gray-700';

                    li.addEventListener('click', () => {
                        input.value = cmd + ' ';
                        list.style.display = 'none';
                        input.focus();
                    });

                    list.appendChild(li);
                });
                list.style.display = 'block';
            } else {
                list.style.display = 'none';
            }
        } else {
            list.style.display = 'none';
        }
    });

    document.addEventListener(
        'click',
        (e) => {
            if (!(e.target instanceof Node)) return;
            if (!input.contains(e.target) && !list.contains(e.target)) {
                list.style.display = 'none';
            }
        },
        { signal: scope.signal },
    );

    // ==================== EVENT LISTENERS ====================

    // Toggle chat button
    toggleBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        toggleChat();
    });

    // Desktop close button
    closeBtnX.addEventListener('click', (e) => {
        e.stopPropagation();
        closeChat();
    });

    // Mobile close button
    if (closeBtnMobile) {
        closeBtnMobile.addEventListener('click', (e) => {
            e.stopPropagation();
            closeChat();
        });
    }

    // ESC key
    document.addEventListener(
        'keydown',
        (e) => {
            if (e.key === 'Escape' && isChatOpen()) {
                closeChat();
            }
            if (e.key === 'Tab' && box.getAttribute('aria-modal') === 'true') {
                const controls = Array.from(
                    box.querySelectorAll<HTMLElement>(
                        'a[href], button, input, select, textarea, [tabindex]',
                    ),
                ).filter(
                    (control) =>
                        !control.matches(':disabled') &&
                        control.tabIndex >= 0 &&
                        control.getClientRects().length > 0,
                );
                const first = controls[0];
                const last = controls[controls.length - 1];
                if (
                    first &&
                    e.shiftKey &&
                    (document.activeElement === first ||
                        !box.contains(document.activeElement))
                ) {
                    e.preventDefault();
                    last.focus();
                } else if (
                    first &&
                    !e.shiftKey &&
                    (document.activeElement === last ||
                        !box.contains(document.activeElement))
                ) {
                    e.preventDefault();
                    first.focus();
                }
            }
        },
        { signal: scope.signal },
    );

    // Click outside (desktop only)
    document.addEventListener(
        'click',
        (e) => {
            if (!(e.target instanceof Node)) return;
            if (
                window.innerWidth >= 768 &&
                isChatOpen() &&
                !box.contains(e.target) &&
                !toggleBtn.contains(e.target) &&
                !wakeSettingsBtn.contains(e.target) &&
                !wakeSettingsPanel.contains(e.target)
            ) {
                closeChat();
                updateWakeWordVisibility();
            }
        },
        { signal: scope.signal },
    );

    // Zoom button
    zoomBtn.onclick = () => {
        setChatExpanded(!box.classList.contains('chatbot-expanded'));
        updateWakeWordVisibility();
    };
    window.addEventListener('resize', syncChatLayout, { signal: scope.signal });

    // Voice button
    voiceBtn.addEventListener('click', (e) => {
        e.stopPropagation();

        if (manualVoiceActive) {
            stopManualVoice();
        } else {
            if (!isChatOpen()) {
                openChat();
            }
            startManualVoice();
        }
    });

    // Settings panel
    wakeSettingsBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        wakeSettingsPanel.classList.toggle('show');
        // Hide wake word indicator when settings panel opens
        updateWakeWordVisibility();
    });

    document.addEventListener(
        'click',
        (e) => {
            if (!(e.target instanceof Node)) return;
            if (
                !wakeSettingsBtn.contains(e.target) &&
                !wakeSettingsPanel.contains(e.target)
            ) {
                wakeSettingsPanel.classList.remove('show');
                // Show wake word indicator again when settings panel closes
                updateWakeWordVisibility();
            }
        },
        { signal: scope.signal },
    );

    // Enable/disable wake word
    wakeWordEnabled.addEventListener('change', () => {
        saveWakeWordSetting(); // Save the setting

        if (wakeWordEnabled.checked) {
            // When enabling, request permission and start
            navigator.mediaDevices
                .getUserMedia({ audio: true })
                .then((stream) => {
                    stream.getTracks().forEach((track) => track.stop());
                    startWakeWordDetection();
                    showWakeWordMessage('✅ Voice control enabled', 2000);
                })
                .catch(() => {
                    wakeWordIndicator.textContent =
                        '❌ Microphone access denied';
                    wakeWordIndicator.classList.add('show');
                    wakeWordEnabled.checked = false; // Uncheck if permission denied
                    saveWakeWordSetting();

                    scope.later(() => {
                        wakeWordIndicator.classList.remove('show');
                    }, 3000);
                });
        } else {
            // When disabling, completely stop everything
            stopWakeWordDetection();
            pauseWakeWord = false; // Reset pause state
            wakeWordIndicator.classList.remove('show', 'listening', 'error');
            wakeWordIndicator.textContent = '🎤 Voice control disabled';
            wakeWordIndicator.classList.add('show');

            // Hide after 2 seconds
            scope.later(() => {
                if (!wakeWordEnabled.checked) {
                    wakeWordIndicator.classList.remove('show');
                }
            }, 2000);
        }
    });

    // Test microphone
    testWakeWord.addEventListener('click', async () => {
        micTestResult.textContent = 'Requesting microphone...';
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: true,
            });
            micTestResult.textContent = '✅ Microphone working!';
            stream.getTracks().forEach((track) => track.stop());

            // Only start if enabled
            if (wakeWordEnabled.checked && !isWakeWordListening) {
                startWakeWordDetection();
            } else if (!wakeWordEnabled.checked) {
                micTestResult.textContent =
                    '✅ Microphone works! Enable voice control above to use it.';
            }
        } catch {
            micTestResult.textContent = '❌ Microphone access denied';
        }
    });

    // Send message
    sendBtn.onclick = () => void sendMessage();
    userInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.isComposing) {
            e.preventDefault();
            void sendMessage();
        }
    });
    box.querySelectorAll<HTMLButtonElement>('[data-chat-question]').forEach(
        (button) => {
            button.addEventListener('click', () => {
                control('chatMoreQuestions').hidden = true;
                control<HTMLButtonElement>('chatMoreBtn').setAttribute(
                    'aria-expanded',
                    'false',
                );
                void sendMessage(button.dataset.chatQuestion);
            });
        },
    );
    control<HTMLButtonElement>('chatMoreBtn').addEventListener('click', () => {
        const panel = control('chatMoreQuestions');
        panel.hidden = !panel.hidden;
        control<HTMLButtonElement>('chatMoreBtn').setAttribute(
            'aria-expanded',
            String(!panel.hidden),
        );
    });
    control<HTMLButtonElement>('chatRetryBtn').addEventListener('click', () =>
        sendMessage(chatRequestState.failedMessage, true),
    );

    // ==================== MESSAGE FUNCTIONS ====================

    const chatRequestState = {
        sending: false,
        failedMessage: '',
        retryAt: 0,
        retryTimer: null as number | null,
    };

    const automaticRetry = new ChatbotRetry(
        (callback, delay) => scope.later(callback, delay),
        (timer) => scope.cancel(timer),
    );
    control<HTMLButtonElement>('chatCancelRetryBtn').addEventListener(
        'click',
        () => {
            automaticRetry.cancel();
            control('chatCancelRetryBtn').hidden = true;
            control('chatNoticeText').textContent =
                'Automatic retry cancelled. Your question is still available to retry.';
        },
    );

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

    // Reads a streamed answer (progress lines, then one final line) or a plain JSON reply.
    async function readChatResponse(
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
                await new Promise((resolve) => window.setTimeout(resolve, pause));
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

    function getReplyText(data: ChatAnswer) {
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

    function escapeChatHtml(text: string) {
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Model output and saved conversations cannot introduce new clickable routes.
    function verifiedChatUrl(value: unknown) {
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
                parsed.origin !== window.location.origin ||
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
    }

    function linkify(text: string) {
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

    function chatReplyForHistory(
        reply: string,
        sources: ChatLink[] | undefined,
        links: ChatLink[] | undefined,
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
        return (
            String(reply) + (details.length ? '\n\n' + details.join('\n') : '')
        );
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

    function chatHistoryPayload(data: ChatAnswer) {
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
            : chatReplyForHistory(stored.reply, stored.sources, stored.links);
    }

    function parseChatHistory(message: string) {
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
            !isWakeWordListening &&
            !pauseWakeWord &&
            !manualVoiceActive &&
            !isChatOpen()
        ) {
            startWakeWordDetection();
        } else if (!wakeWordEnabled.checked && isWakeWordListening) {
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
