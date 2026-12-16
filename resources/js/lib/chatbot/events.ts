import { control, type ChatbotContext } from './context';

/** The panel's buttons, keys and settings, bound in the order the original controller bound them. */
export function bindChatbotEvents(ctx: ChatbotContext) {
    const { scope, chatRequestState } = ctx;
    const { box, userInput, sendBtn, voiceBtn, toggleBtn, zoomBtn } = ctx.el;
    const { closeBtnX, closeBtnMobile, wakeSettingsBtn } = ctx.el;
    const { wakeSettingsPanel, wakeWordEnabled, wakeWordIndicator } = ctx.el;
    const { testWakeWord, micTestResult } = ctx.el;
    const { panel, wake, voice, messages } = ctx.parts;
    const { syncChatLayout, setChatExpanded, openChat, closeChat } = panel;
    const { toggleChat, isChatOpen } = panel;
    const { saveWakeWordSetting, startWakeWordDetection } = wake;
    const { stopWakeWordDetection, updateWakeWordVisibility } = wake;
    const { showWakeWordMessage, clearPause } = wake;
    const isWakeWordListening = wake.isListening;
    const { startManualVoice, stopManualVoice } = voice;
    const manualVoiceActive = voice.isActive;
    const { sendMessage, automaticRetry } = messages;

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

        if (manualVoiceActive()) {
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
            clearPause(); // Reset pause state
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
            if (wakeWordEnabled.checked && !isWakeWordListening()) {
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
    control<HTMLButtonElement>('chatCancelRetryBtn').addEventListener(
        'click',
        () => {
            automaticRetry.cancel();
            control('chatCancelRetryBtn').hidden = true;
            control('chatNoticeText').textContent =
                'Automatic retry cancelled. Your question is still available to retry.';
        },
    );
}
