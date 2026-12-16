import type { ChatbotContext } from './context';

/** The "Hey Chatbot" wake word: listening in the background while the chat is closed, and its setting. */
export function createWakeWord(ctx: ChatbotContext) {
    const { scope } = ctx;
    const { toggleBtn, wakeWordIndicator, wakeSettingsPanel } = ctx.el;
    const { wakeWordEnabled } = ctx.el;
    const isChatOpen = () => ctx.parts.panel.isChatOpen();
    const forceOpenChat = () => ctx.parts.panel.forceOpenChat();
    const startManualVoice = () => ctx.parts.voice.startManualVoice();

    // Voice recognition variables
    let wakeWordRecognition: SpeechRecognition | null = null;
    let isWakeWordListening = false;
    let wakeWordRestartTimeout: number | undefined;
    let pauseWakeWord = false;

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
            ctx.parts.voice.isActive() ||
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

    return {
        loadWakeWordSetting,
        saveWakeWordSetting,
        startWakeWordDetection,
        stopWakeWordDetection,
        updateWakeWordVisibility,
        showWakeWordMessage,
        isListening: () => isWakeWordListening,
        isPaused: () => pauseWakeWord,
        // Turning the setting off clears a pause left by the wake word.
        clearPause: () => {
            pauseWakeWord = false;
        },
    };
}
