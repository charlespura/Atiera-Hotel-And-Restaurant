import { t as translate } from '@/lib/i18n';
import type { ChatbotContext } from './context';

/** Speaking a question with the microphone button (or after the wake word). */
export function createManualVoice(ctx: ChatbotContext) {
    const { scope } = ctx;
    const { userInput, voiceBtn, voiceActiveDot, wakeWordEnabled } = ctx.el;
    const isChatOpen = () => ctx.parts.panel.isChatOpen();
    const isWakeWordListening = () => ctx.parts.wake.isListening();
    const isPaused = () => ctx.parts.wake.isPaused();
    const startWakeWordDetection = () =>
        ctx.parts.wake.startWakeWordDetection();
    const stopWakeWordDetection = () => ctx.parts.wake.stopWakeWordDetection();
    const updateWakeWordVisibility = () =>
        ctx.parts.wake.updateWakeWordVisibility();
    const sendMessage = () => ctx.parts.messages.sendMessage();

    let manualVoiceActive = false;
    let manualRecognition: SpeechRecognition | null = null;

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
                alert(translate("Voice input not supported"));
                return;
            }
        }

        try {
            // Stop wake word detection temporarily
            if (isWakeWordListening()) {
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
        if (wakeWordEnabled.checked && !isChatOpen() && !isPaused()) {
            scope.later(() => {
                startWakeWordDetection();
            }, 500);
        }
    }

    return {
        startManualVoice,
        stopManualVoice,
        isActive: () => manualVoiceActive,
    };
}
