/**
 * Frontend Language and Default Configuration
 */
(function (window) {
    'use strict';

    var boot = window.APP_BOOT_CONFIG || {};

    window.TranslatorConfig = {
        languages: boot.languages || {},
        defaultLanguageA: boot.defaultLanguageA || 'zh-CN',
        defaultLanguageB: boot.defaultLanguageB || 'en-US',
        speechRate: typeof boot.speechRate === 'number' ? boot.speechRate : 1,
        maxInputLength: typeof boot.maxInputLength === 'number' ? boot.maxInputLength : 2000,
        webSettingsAllowed: Boolean(boot.webSettingsAllowed),
        endpoint: boot.endpoint || 'main.php',
        directions: {
            A_TO_B: 'A_TO_B',
            B_TO_A: 'B_TO_A'
        }
    };
})(window);
