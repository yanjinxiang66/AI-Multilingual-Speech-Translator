/**
 * Main Application Interactions:
 * Language Switching, Speech Recognition, Translation Submission, Speech Playback, and Settings
 */
(function (window, document) {
    'use strict';

    var Config = window.TranslatorConfig;
    var Utils = window.TranslatorUtils;

    var state = {
        languageA: Config.defaultLanguageA,
        languageB: Config.defaultLanguageB,
        direction: Config.directions.A_TO_B,
        autoSpeak: true,
        isListening: false,
        shouldKeepListening: false,
        isRestartingRecognition: false,
        isSubmitting: false,
        lastSubmittedKey: '',
        lastSubmittedAt: 0,
        recognition: null,
        voices: [],
        voiceFallbackNotified: false,
        loadingCounter: 0
    };

    var els = {};

    function cacheElements() {
        els.conversationArea = document.getElementById('conversation-area');
        els.messagesContainer = document.getElementById('messages-container');
        els.voiceFallbackNotice = document.getElementById('voice-fallback-notice');
        els.voiceFallbackText = document.getElementById('voice-fallback-text');

        els.langA = document.getElementById('lang-a');
        els.langB = document.getElementById('lang-b');
        els.btnSwap = document.getElementById('btn-swap');

        els.btnDirBToA = document.getElementById('btn-dir-b-to-a');
        els.labelDirBToA = document.getElementById('label-dir-b-to-a');
        els.btnDirAToB = document.getElementById('btn-dir-a-to-b');
        els.labelDirAToB = document.getElementById('label-dir-a-to-b');
        els.btnMic = document.getElementById('btn-mic');
        els.micIcon = document.getElementById('mic-icon');
        els.micLabel = document.getElementById('mic-label');

        els.textForm = document.getElementById('text-translate-form');
        els.textInput = document.getElementById('text-input');
        els.btnSend = document.getElementById('btn-send');

        els.btnClear = document.getElementById('btn-clear');
        els.btnAutoSpeak = document.getElementById('btn-auto-speak');
        els.autoSpeakIcon = document.getElementById('auto-speak-icon');
        els.autoSpeakLabel = document.getElementById('auto-speak-label');

        // Optional Settings Modal elements (only rendered when allowed by server)
        els.btnSettings = document.getElementById('btn-settings');
        els.settingsModal = document.getElementById('settings-modal');
        els.btnCloseSettings = document.getElementById('btn-close-settings');
        els.settingsForm = document.getElementById('settings-form');
        els.settingsApiKey = document.getElementById('settings-api-key');
        els.btnToggleApiKey = document.getElementById('btn-toggle-api-key');
        els.toggleApiKeyIcon = document.getElementById('toggle-api-key-icon');
        els.maskedApiKeyStatus = document.getElementById('masked-api-key-status');
        els.settingsPrimaryModel = document.getElementById('settings-primary-model');
        els.settingsFallbackModel = document.getElementById('settings-fallback-model');
        els.settingsStatus = document.getElementById('settings-status');
        els.btnTestApi = document.getElementById('btn-test-api');
        els.btnSaveSettings = document.getElementById('btn-save-settings');
    }

    function getLanguageInfo(code) {
        return Config.languages[code] || {
            code: code,
            name: code,
            label: code,
            speech_recognition_code: code,
            speech_synthesis_code: code
        };
    }

    function getActiveSourceAndTarget() {
        if (state.direction === Config.directions.A_TO_B) {
            return {
                sourceCode: state.languageA,
                targetCode: state.languageB
            };
        }
        return {
            sourceCode: state.languageB,
            targetCode: state.languageA
        };
    }

    function syncDirectionUI() {
        var langAInfo = getLanguageInfo(state.languageA);
        var langBInfo = getLanguageInfo(state.languageB);

        els.labelDirBToA.textContent = langBInfo.label + ' \u2192 ' + langAInfo.label;
        els.labelDirAToB.textContent = langAInfo.label + ' \u2192 ' + langBInfo.label;

        var isAToB = state.direction === Config.directions.A_TO_B;
        els.btnDirAToB.classList.toggle('is-active', isAToB);
        els.btnDirAToB.setAttribute('aria-pressed', isAToB ? 'true' : 'false');

        els.btnDirBToA.classList.toggle('is-active', !isAToB);
        els.btnDirBToA.setAttribute('aria-pressed', !isAToB ? 'true' : 'false');
    }

    function updateMicButtonUI(listening) {
        els.btnMic.classList.toggle('is-listening', listening);
        els.btnMic.setAttribute('aria-pressed', listening ? 'true' : 'false');
        els.micLabel.textContent = listening ? 'Listening' : 'Start Listening';
    }

    function updateAutoSpeakUI() {
        els.btnAutoSpeak.classList.toggle('is-active', state.autoSpeak);
        els.btnAutoSpeak.classList.toggle('is-muted', !state.autoSpeak);
        els.btnAutoSpeak.setAttribute('aria-pressed', state.autoSpeak ? 'true' : 'false');
        els.autoSpeakIcon.className = state.autoSpeak ? 'fa fa-volume-up' : 'fa fa-volume-off';
        els.autoSpeakLabel.textContent = state.autoSpeak ? 'Auto Speak' : 'Muted';
    }

    function appendErrorMessage(message) {
        var errEl = Utils.createErrorElement(message);
        els.messagesContainer.appendChild(errEl);
        Utils.scrollToBottom(els.conversationArea);
    }

    function pickDifferentLanguage(excludeCode) {
        var keys = Object.keys(Config.languages);
        for (var i = 0; i < keys.length; i++) {
            if (keys[i] !== excludeCode) {
                return keys[i];
            }
        }
        return excludeCode;
    }

    function handleLanguageAChange() {
        var prevA = state.languageA;
        var nextA = els.langA.value;

        if (nextA === state.languageB) {
            state.languageB = prevA !== nextA ? prevA : pickDifferentLanguage(nextA);
            els.langB.value = state.languageB;
        }
        state.languageA = nextA;
        syncDirectionUI();

        if (state.isListening) {
            restartRecognitionForLanguageChange();
        }
    }

    function handleLanguageBChange() {
        var prevB = state.languageB;
        var nextB = els.langB.value;

        if (nextB === state.languageA) {
            state.languageA = prevB !== nextB ? prevB : pickDifferentLanguage(nextB);
            els.langA.value = state.languageA;
        }
        state.languageB = nextB;
        syncDirectionUI();

        if (state.isListening) {
            restartRecognitionForLanguageChange();
        }
    }

    function handleSwapLanguages() {
        var oldA = state.languageA;
        state.languageA = state.languageB;
        state.languageB = oldA;

        els.langA.value = state.languageA;
        els.langB.value = state.languageB;
        syncDirectionUI();

        if (state.isListening) {
            restartRecognitionForLanguageChange();
        }
    }

    function setDirection(newDirection) {
        if (state.direction === newDirection) {
            return;
        }
        state.direction = newDirection;
        syncDirectionUI();

        if (state.isListening) {
            restartRecognitionForLanguageChange();
        }
    }

    function toggleDirection() {
        var next = state.direction === Config.directions.A_TO_B
            ? Config.directions.B_TO_A
            : Config.directions.A_TO_B;
        setDirection(next);
    }

    /* ======================================================================
       Speech Synthesis
       ====================================================================== */

    function loadSpeechVoices() {
        if (!('speechSynthesis' in window)) {
            return;
        }
        state.voices = window.speechSynthesis.getVoices() || [];
    }

    function showOneTimeVoiceFallbackNotice(langCode) {
        if (state.voiceFallbackNotified || !els.voiceFallbackNotice || !els.voiceFallbackText) {
            return;
        }
        state.voiceFallbackNotified = true;
        var langInfo = getLanguageInfo(langCode);
        els.voiceFallbackText.textContent =
            'No dedicated browser voice is available for ' + langInfo.name + '. Using the browser default voice.';
        els.voiceFallbackNotice.classList.remove('is-hidden');
    }

    function speakText(text, speechLangCode, speechRate) {
        if (!('speechSynthesis' in window) || typeof window.SpeechSynthesisUtterance !== 'function') {
            return;
        }

        var content = (text || '').trim();
        if (!content) {
            return;
        }

        window.speechSynthesis.cancel();
        loadSpeechVoices();

        var utterance = new window.SpeechSynthesisUtterance(content);
        utterance.lang = speechLangCode;
        utterance.rate = typeof speechRate === 'number' && speechRate > 0 ? speechRate : Config.speechRate;

        var selection = Utils.findBestVoice(state.voices, speechLangCode);
        if (selection.voice) {
            utterance.voice = selection.voice;
        } else if (selection.usedDefaultFallback && state.voices.length > 0) {
            showOneTimeVoiceFallbackNotice(speechLangCode);
        }

        window.speechSynthesis.speak(utterance);
    }

    function stopCurrentSpeech() {
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
    }

    function handleToggleAutoSpeak() {
        state.autoSpeak = !state.autoSpeak;
        if (!state.autoSpeak) {
            stopCurrentSpeech();
        }
        updateAutoSpeakUI();
    }

    /* ======================================================================
       Translation Submission (Shared by Voice Recognition & Manual Text)
       ====================================================================== */

    function submitTranslation(rawText, sourceCode, targetCode, options) {
        var opts = options || {};
        var text = (rawText || '').trim();

        if (!text) {
            if (opts.isManual) {
                appendErrorMessage('Please enter a message to translate.');
            }
            return Promise.resolve();
        }

        if (text.length > Config.maxInputLength) {
            appendErrorMessage('Message exceeds the maximum limit of 2,000 characters.');
            return Promise.resolve();
        }

        if (sourceCode === targetCode) {
            appendErrorMessage('Source and target languages must be different.');
            return Promise.resolve();
        }

        var submissionKey = sourceCode + '|' + targetCode + '|' + text;
        var now = Date.now();
        if (state.isSubmitting && opts.isManual) {
            return Promise.resolve();
        }
        if (submissionKey === state.lastSubmittedKey && (now - state.lastSubmittedAt) < 2500) {
            return Promise.resolve();
        }

        state.lastSubmittedKey = submissionKey;
        state.lastSubmittedAt = now;

        if (opts.isManual) {
            state.isSubmitting = true;
            els.btnSend.disabled = true;
            els.textInput.value = '';
        }

        var sourceInfo = getLanguageInfo(sourceCode);
        var targetInfo = getLanguageInfo(targetCode);

        var userRow = Utils.createUserMessageElement(text, sourceInfo.label);
        els.messagesContainer.appendChild(userRow);

        state.loadingCounter += 1;
        var loadingId = 'loading-row-' + state.loadingCounter;
        var loadingRow = Utils.createLoadingElement(loadingId);
        els.messagesContainer.appendChild(loadingRow);
        Utils.scrollToBottom(els.conversationArea);

        var formData = new FormData();
        formData.append('action', 'translate');
        formData.append('text', text);
        formData.append('source_lang', sourceCode);
        formData.append('target_lang', targetCode);

        return Utils.postFormRequest(Config.endpoint, formData)
            .then(function (res) {
                var activeLoading = document.getElementById(loadingId);
                if (activeLoading && activeLoading.parentNode) {
                    activeLoading.parentNode.removeChild(activeLoading);
                }

                if (!res.ok || !res.data || !res.data.success) {
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Translation failed. Please try again.';
                    appendErrorMessage(errMsg);
                    return;
                }

                var translatedText = res.data.translated_text || '';
                var speechLangCode = res.data.speech_lang_code || targetInfo.speech_synthesis_code;
                var speechRate = typeof res.data.speech_rate === 'number' ? res.data.speech_rate : Config.speechRate;
                var translationLabel = targetInfo.label;

                var translationRow = Utils.createTranslationMessageElement(
                    translatedText,
                    translationLabel,
                    speechLangCode,
                    speechRate,
                    speakText
                );
                els.messagesContainer.appendChild(translationRow);
                Utils.scrollToBottom(els.conversationArea);

                if (state.autoSpeak) {
                    speakText(translatedText, speechLangCode, speechRate);
                }
            })
            .catch(function () {
                var activeLoading = document.getElementById(loadingId);
                if (activeLoading && activeLoading.parentNode) {
                    activeLoading.parentNode.removeChild(activeLoading);
                }
                appendErrorMessage('Network error while sending translation request.');
            })
            .finally(function () {
                if (opts.isManual) {
                    state.isSubmitting = false;
                    els.btnSend.disabled = false;
                    els.textInput.focus();
                }
            });
    }

    function handleTextFormSubmit(event) {
        event.preventDefault();
        var pair = getActiveSourceAndTarget();
        submitTranslation(els.textInput.value, pair.sourceCode, pair.targetCode, { isManual: true });
    }

    /* ======================================================================
       Voice Recognition (Web Speech API)
       ====================================================================== */

    function getSpeechRecognitionConstructor() {
        return window.SpeechRecognition || window.webkitSpeechRecognition || null;
    }

    function startListening() {
        var SpeechRecognitionCtor = getSpeechRecognitionConstructor();
        if (!SpeechRecognitionCtor) {
            appendErrorMessage('Voice recognition is not supported in this browser. Please use Google Chrome or Microsoft Edge.');
            return;
        }

        var pair = getActiveSourceAndTarget();
        var sourceInfo = getLanguageInfo(pair.sourceCode);

        var recognition = new SpeechRecognitionCtor();
        recognition.lang = sourceInfo.speech_recognition_code;
        recognition.interimResults = true;
        recognition.continuous = true;

        state.recognition = recognition;
        state.shouldKeepListening = true;
        state.isRestartingRecognition = false;

        recognition.onstart = function () {
            state.isListening = true;
            updateMicButtonUI(true);
        };

        recognition.onresult = function (event) {
            var interimTranscript = '';
            var finalSentences = [];

            for (var i = event.resultIndex; i < event.results.length; i++) {
                var result = event.results[i];
                var transcript = result[0] ? result[0].transcript : '';
                if (result.isFinal) {
                    var trimmedFinal = transcript.trim();
                    if (trimmedFinal) {
                        finalSentences.push(trimmedFinal);
                    }
                } else {
                    interimTranscript += transcript;
                }
            }

            var currentPair = getActiveSourceAndTarget();
            var currentSourceInfo = getLanguageInfo(currentPair.sourceCode);

            if (interimTranscript.trim()) {
                Utils.updateInterimElement(els.messagesContainer, interimTranscript, currentSourceInfo.label);
                Utils.scrollToBottom(els.conversationArea);
            } else {
                Utils.updateInterimElement(els.messagesContainer, '', currentSourceInfo.label);
            }

            if (finalSentences.length > 0) {
                Utils.updateInterimElement(els.messagesContainer, '', currentSourceInfo.label);
                var combinedFinal = finalSentences.join(' ').trim();
                if (combinedFinal) {
                    submitTranslation(combinedFinal, currentPair.sourceCode, currentPair.targetCode, { isManual: false });
                }
            }
        };

        recognition.onerror = function (event) {
            var code = event && event.error ? event.error : '';
            if (code === 'aborted' && (state.isRestartingRecognition || !state.shouldKeepListening)) {
                return;
            }

            var message = '';
            switch (code) {
                case 'not-allowed':
                case 'service-not-allowed':
                    message = 'Microphone permission was denied. Please allow microphone access to use voice translation.';
                    state.shouldKeepListening = false;
                    break;
                case 'audio-capture':
                    message = 'Microphone is unavailable. Please check your audio input device.';
                    state.shouldKeepListening = false;
                    break;
                case 'network':
                    message = 'Speech recognition network error. Please check your internet connection.';
                    state.shouldKeepListening = false;
                    break;
                case 'no-speech':
                    message = 'No speech detected. Tap Start Listening and speak clearly into your microphone.';
                    state.shouldKeepListening = false;
                    break;
                case 'aborted':
                    message = 'Speech recognition was stopped.';
                    state.shouldKeepListening = false;
                    break;
                default:
                    message = 'Speech recognition error (' + (code || 'unknown') + ').';
                    state.shouldKeepListening = false;
                    break;
            }

            Utils.updateInterimElement(els.messagesContainer, '', '');
            if (message) {
                appendErrorMessage(message);
            }
        };

        recognition.onend = function () {
            Utils.updateInterimElement(els.messagesContainer, '', '');

            if (state.isRestartingRecognition) {
                state.isRestartingRecognition = false;
                startListening();
                return;
            }

            if (state.shouldKeepListening) {
                // Continuous session ended by browser silence timeout; restart smoothly
                startListening();
                return;
            }

            state.isListening = false;
            state.recognition = null;
            updateMicButtonUI(false);
        };

        try {
            recognition.start();
        } catch (err) {
            state.isListening = false;
            state.shouldKeepListening = false;
            state.recognition = null;
            updateMicButtonUI(false);
            appendErrorMessage('Unable to start microphone recognition. Please check browser permissions.');
        }
    }

    function stopListening() {
        state.shouldKeepListening = false;
        state.isRestartingRecognition = false;
        state.isListening = false;
        updateMicButtonUI(false);
        Utils.updateInterimElement(els.messagesContainer, '', '');

        if (state.recognition) {
            try {
                state.recognition.stop();
            } catch (e) {
                // Ignore if already stopped
            }
            state.recognition = null;
        }
    }

    function restartRecognitionForLanguageChange() {
        if (!state.recognition) {
            startListening();
            return;
        }
        state.isRestartingRecognition = true;
        Utils.updateInterimElement(els.messagesContainer, '', '');
        try {
            state.recognition.stop();
        } catch (e) {
            state.isRestartingRecognition = false;
            startListening();
        }
    }

    function handleMicButtonClick() {
        if (state.isListening) {
            stopListening();
        } else {
            startListening();
        }
    }

    /* ======================================================================
       Clear Conversation
       ====================================================================== */

    function handleClearConversation() {
        stopCurrentSpeech();
        els.messagesContainer.innerHTML = '';
        state.lastSubmittedKey = '';
        state.lastSubmittedAt = 0;
    }

    /* ======================================================================
       Keyboard Shortcuts (Spacebar & Escape)
       ====================================================================== */

    function isInteractiveElement(target) {
        if (!target || !target.tagName) {
            return false;
        }
        var tag = target.tagName.toUpperCase();
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'BUTTON' || tag === 'A') {
            return true;
        }
        if (target.isContentEditable) {
            return true;
        }
        return Boolean(target.closest('button, input, textarea, select, [contenteditable="true"], .message-card.is-translation'));
    }

    function isSettingsModalOpen() {
        return Boolean(els.settingsModal && !els.settingsModal.classList.contains('is-hidden'));
    }

    function handleDocumentKeyDown(event) {
        if (event.key === 'Escape' && isSettingsModalOpen()) {
            event.preventDefault();
            closeSettingsModal();
            return;
        }

        if (event.code === 'Space' || event.key === ' ') {
            if (isSettingsModalOpen() || isInteractiveElement(event.target)) {
                return;
            }
            event.preventDefault();
            toggleDirection();
        }
    }

    /* ======================================================================
       API & Model Settings Modal
       ====================================================================== */

    function setSettingsStatus(type, htmlContent) {
        if (!els.settingsStatus) {
            return;
        }
        els.settingsStatus.className = 'settings-status is-' + type;
        els.settingsStatus.innerHTML = htmlContent;
    }

    function clearSettingsStatus() {
        if (!els.settingsStatus) {
            return;
        }
        els.settingsStatus.className = 'settings-status is-hidden';
        els.settingsStatus.innerHTML = '';
    }

    function openSettingsModal() {
        if (!els.settingsModal) {
            return;
        }
        clearSettingsStatus();
        els.settingsApiKey.value = '';
        els.settingsApiKey.type = 'password';
        els.toggleApiKeyIcon.className = 'fa fa-eye';
        els.maskedApiKeyStatus.textContent = 'Loading...';
        els.settingsModal.classList.remove('is-hidden');

        var formData = new FormData();
        formData.append('action', 'get_settings');

        Utils.postFormRequest(Config.endpoint, formData)
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.success) {
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Unable to load settings.';
                    els.maskedApiKeyStatus.textContent = 'Unavailable';
                    setSettingsStatus('error', Utils.escapeHtml(errMsg));
                    return;
                }
                els.maskedApiKeyStatus.textContent = res.data.masked_api_key || 'Not configured';
                if (res.data.model) {
                    els.settingsPrimaryModel.value = res.data.model;
                }
                var fb = res.data.fallback_model || 'none';
                els.settingsFallbackModel.value = fb === '' ? 'none' : fb;
            })
            .catch(function () {
                els.maskedApiKeyStatus.textContent = 'Unavailable';
                setSettingsStatus('error', 'Network error loading settings.');
            });
    }

    function closeSettingsModal() {
        if (!els.settingsModal) {
            return;
        }
        els.settingsModal.classList.add('is-hidden');
    }

    function handleToggleApiKeyVisibility() {
        if (!els.settingsApiKey) {
            return;
        }
        var isHidden = els.settingsApiKey.type === 'password';
        els.settingsApiKey.type = isHidden ? 'text' : 'password';
        els.toggleApiKeyIcon.className = isHidden ? 'fa fa-eye-slash' : 'fa fa-eye';
    }

    function setSettingsButtonsDisabled(disabled) {
        if (els.btnTestApi) {
            els.btnTestApi.disabled = disabled;
        }
        if (els.btnSaveSettings) {
            els.btnSaveSettings.disabled = disabled;
        }
    }

    function handleTestApiConnection() {
        setSettingsButtonsDisabled(true);
        setSettingsStatus('info', '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Testing Gemini API connection...');

        var formData = new FormData();
        formData.append('action', 'test_connection');
        formData.append('api_key', els.settingsApiKey.value);
        formData.append('model', els.settingsPrimaryModel.value);
        formData.append('fallback_model', els.settingsFallbackModel.value);

        Utils.postFormRequest(Config.endpoint, formData)
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.success) {
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'API connection test failed.';
                    var extra = '';
                    if (res.data && typeof res.data.latency_ms === 'number') {
                        extra = ' (Latency: ' + res.data.latency_ms + ' ms)';
                    }
                    setSettingsStatus('error', Utils.escapeHtml(errMsg + extra));
                    return;
                }

                var details = 'Connection successful. Model: <strong>' + Utils.escapeHtml(res.data.model_used) + '</strong>' +
                    ' &middot; Latency: <strong>' + Utils.escapeHtml(res.data.latency_ms) + ' ms</strong>' +
                    ' &middot; Fallback used: <strong>' + (res.data.fallback_used ? 'Yes' : 'No') + '</strong>';
                setSettingsStatus('success', details);
            })
            .catch(function () {
                setSettingsStatus('error', 'Network error while testing API connection.');
            })
            .finally(function () {
                setSettingsButtonsDisabled(false);
            });
    }

    function handleSaveSettings(event) {
        event.preventDefault();
        setSettingsButtonsDisabled(true);
        setSettingsStatus('info', '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i> Saving settings...');

        var formData = new FormData();
        formData.append('action', 'save_settings');
        formData.append('api_key', els.settingsApiKey.value);
        formData.append('model', els.settingsPrimaryModel.value);
        formData.append('fallback_model', els.settingsFallbackModel.value);

        Utils.postFormRequest(Config.endpoint, formData)
            .then(function (res) {
                if (!res.ok || !res.data || !res.data.success) {
                    var errMsg = (res.data && res.data.error) ? res.data.error : 'Failed to save settings.';
                    setSettingsStatus('error', Utils.escapeHtml(errMsg));
                    return;
                }
                els.settingsApiKey.value = '';
                els.maskedApiKeyStatus.textContent = res.data.masked_api_key || 'Not configured';
                setSettingsStatus('success', Utils.escapeHtml(res.data.message || 'Settings saved successfully.'));
            })
            .catch(function () {
                setSettingsStatus('error', 'Network error while saving settings.');
            })
            .finally(function () {
                setSettingsButtonsDisabled(false);
            });
    }

    /* ======================================================================
       Initialization
       ====================================================================== */

    function bindEvents() {
        els.langA.addEventListener('change', handleLanguageAChange);
        els.langB.addEventListener('change', handleLanguageBChange);
        els.btnSwap.addEventListener('click', handleSwapLanguages);

        els.btnDirBToA.addEventListener('click', function () {
            setDirection(Config.directions.B_TO_A);
        });
        els.btnDirAToB.addEventListener('click', function () {
            setDirection(Config.directions.A_TO_B);
        });

        els.btnMic.addEventListener('click', handleMicButtonClick);
        els.textForm.addEventListener('submit', handleTextFormSubmit);

        els.btnClear.addEventListener('click', handleClearConversation);
        els.btnAutoSpeak.addEventListener('click', handleToggleAutoSpeak);

        document.addEventListener('keydown', handleDocumentKeyDown);

        if ('speechSynthesis' in window) {
            loadSpeechVoices();
            if ('onvoiceschanged' in window.speechSynthesis) {
                window.speechSynthesis.onvoiceschanged = loadSpeechVoices;
            }
        }

        if (Config.webSettingsAllowed && els.btnSettings && els.settingsModal) {
            els.btnSettings.addEventListener('click', openSettingsModal);
            els.btnCloseSettings.addEventListener('click', closeSettingsModal);
            els.settingsModal.addEventListener('click', function (event) {
                if (event.target === els.settingsModal) {
                    closeSettingsModal();
                }
            });
            els.btnToggleApiKey.addEventListener('click', handleToggleApiKeyVisibility);
            els.btnTestApi.addEventListener('click', handleTestApiConnection);
            els.settingsForm.addEventListener('submit', handleSaveSettings);
        }
    }

    function init() {
        cacheElements();
        els.langA.value = state.languageA;
        els.langB.value = state.languageB;
        syncDirectionUI();
        updateMicButtonUI(false);
        updateAutoSpeakUI();
        bindEvents();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
