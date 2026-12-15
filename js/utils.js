/**
 * Shared Frontend Utilities, Message Rendering, HTML Escaping, and Helpers
 */
(function (window) {
    'use strict';

    /**
     * Escapes HTML special characters in user-generated or API-returned strings.
     */
    function escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /**
     * Scrolls the conversation container to reveal the latest message.
     */
    function scrollToBottom(scrollContainer) {
        if (!scrollContainer) {
            return;
        }
        window.requestAnimationFrame(function () {
            scrollContainer.scrollTop = scrollContainer.scrollHeight;
            var messages = scrollContainer.querySelectorAll('.message-row');
            if (messages.length > 0) {
                var last = messages[messages.length - 1];
                if (typeof last.scrollIntoView === 'function') {
                    last.scrollIntoView({ block: 'end', behavior: 'smooth' });
                }
            }
        });
    }

    /**
     * Builds a right-aligned user message card.
     */
    function createUserMessageElement(text, langLabel) {
        var row = document.createElement('div');
        row.className = 'message-row is-user';

        var card = document.createElement('div');
        card.className = 'message-card is-user';
        card.innerHTML =
            '<div class="message-meta"><span>' + escapeHtml(langLabel) + '</span></div>' +
            '<p class="message-text">' + escapeHtml(text) + '</p>';

        row.appendChild(card);
        return row;
    }

    /**
     * Builds a left-aligned translated message card with replay support.
     */
    function createTranslationMessageElement(text, langLabel, speechLangCode, speechRate, onReplay) {
        var row = document.createElement('div');
        row.className = 'message-row is-translation';

        var card = document.createElement('div');
        card.className = 'message-card is-translation';
        card.setAttribute('role', 'button');
        card.setAttribute('tabindex', '0');
        card.setAttribute('title', 'Tap to hear spoken aloud');

        card.innerHTML =
            '<div class="message-meta"><span>' + escapeHtml(langLabel) + '</span></div>' +
            '<p class="message-text">' + escapeHtml(text) + '</p>' +
            '<div class="message-footer">' +
                '<span>Tap card to replay</span>' +
                '<button type="button" class="listen-btn" aria-label="Listen to translation">' +
                    '<i class="fa fa-volume-up" aria-hidden="true"></i>' +
                    '<span>Listen</span>' +
                '</button>' +
            '</div>';

        function triggerReplay(event) {
            if (event) {
                event.stopPropagation();
            }
            if (typeof onReplay === 'function') {
                onReplay(text, speechLangCode, speechRate);
            }
        }

        card.addEventListener('click', triggerReplay);
        card.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                triggerReplay(event);
            }
        });

        var listenBtn = card.querySelector('.listen-btn');
        if (listenBtn) {
            listenBtn.addEventListener('click', triggerReplay);
        }

        row.appendChild(card);
        return row;
    }

    /**
     * Builds a temporary loading indicator card.
     */
    function createLoadingElement(loadingId) {
        var row = document.createElement('div');
        row.className = 'message-row is-loading';
        row.id = loadingId;

        var card = document.createElement('div');
        card.className = 'message-card is-loading';
        card.innerHTML =
            '<i class="fa fa-spinner fa-spin" aria-hidden="true"></i>' +
            '<span>Translating...</span>';

        row.appendChild(card);
        return row;
    }

    /**
     * Builds an error message card.
     */
    function createErrorElement(message) {
        var row = document.createElement('div');
        row.className = 'message-row is-error';

        var card = document.createElement('div');
        card.className = 'message-card is-error';
        card.innerHTML =
            '<i class="fa fa-exclamation-circle" aria-hidden="true"></i>' +
            '<span>' + escapeHtml(message) + '</span>';

        row.appendChild(card);
        return row;
    }

    /**
     * Creates or updates the temporary interim speech recognition card.
     */
    function updateInterimElement(container, text, langLabel) {
        var existing = document.getElementById('interim-speech-row');
        var trimmed = (text || '').trim();

        if (!trimmed) {
            if (existing && existing.parentNode) {
                existing.parentNode.removeChild(existing);
            }
            return;
        }

        if (!existing) {
            existing = document.createElement('div');
            existing.id = 'interim-speech-row';
            existing.className = 'message-row is-interim';

            var card = document.createElement('div');
            card.className = 'message-card is-interim';
            card.innerHTML =
                '<div class="message-meta"><span id="interim-lang-label"></span><span>Listening...</span></div>' +
                '<p class="message-text" id="interim-speech-text"></p>';
            existing.appendChild(card);
            container.appendChild(existing);
        }

        var labelEl = existing.querySelector('#interim-lang-label');
        var textEl = existing.querySelector('#interim-speech-text');
        if (labelEl) {
            labelEl.textContent = langLabel;
        }
        if (textEl) {
            textEl.textContent = trimmed;
        }
    }

    /**
     * Selects the best SpeechSynthesis voice:
     * 1. Exact regional match (e.g. zh-CN)
     * 2. Base language fallback (e.g. zh)
     * 3. Browser default (voice = null, usedDefaultFallback = true)
     */
    function findBestVoice(voices, targetLangCode) {
        if (!Array.isArray(voices) || voices.length === 0) {
            return { voice: null, usedDefaultFallback: true };
        }

        var normalizedTarget = String(targetLangCode || '').replace('_', '-').toLowerCase();
        var baseTarget = normalizedTarget.split('-')[0];

        var exactMatch = null;
        var baseMatch = null;

        for (var i = 0; i < voices.length; i++) {
            var v = voices[i];
            var vLang = String(v.lang || '').replace('_', '-').toLowerCase();
            if (vLang === normalizedTarget) {
                exactMatch = v;
                break;
            }
            if (!baseMatch && baseTarget && vLang.split('-')[0] === baseTarget) {
                baseMatch = v;
            }
        }

        if (exactMatch) {
            return { voice: exactMatch, usedDefaultFallback: false };
        }
        if (baseMatch) {
            return { voice: baseMatch, usedDefaultFallback: false };
        }
        return { voice: null, usedDefaultFallback: true };
    }

    /**
     * Sends an AJAX POST request using Fetch API and FormData API.
     */
    function postFormRequest(endpoint, formData) {
        return fetch(endpoint, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        }).then(function (response) {
            return response.text().then(function (rawText) {
                var parsed = null;
                try {
                    parsed = JSON.parse(rawText);
                } catch (e) {
                    parsed = {
                        success: false,
                        error: 'Invalid response received from server.'
                    };
                }
                return {
                    ok: response.ok,
                    status: response.status,
                    data: parsed
                };
            });
        });
    }

    window.TranslatorUtils = {
        escapeHtml: escapeHtml,
        scrollToBottom: scrollToBottom,
        createUserMessageElement: createUserMessageElement,
        createTranslationMessageElement: createTranslationMessageElement,
        createLoadingElement: createLoadingElement,
        createErrorElement: createErrorElement,
        updateInterimElement: updateInterimElement,
        findBestVoice: findBestVoice,
        postFormRequest: postFormRequest
    };
})(window);
