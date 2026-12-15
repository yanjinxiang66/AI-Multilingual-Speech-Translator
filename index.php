<?php
/**
 * AI Multilingual Speech Translator - Main Application Page
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/php/name_config.php';
require_once __DIR__ . '/php/php_utils_revised.php';

$languages = getSupportedLanguages();
$defaults = getDefaultLanguageSelection();
$config = loadApiConfig();
$webSettingsAllowed = isWebSettingsAllowed($config);

$primaryModels = getAllowedPrimaryModels();
$fallbackModels = getAllowedFallbackModels();

$bootConfig = [
    'languages' => $languages,
    'defaultLanguageA' => $defaults['languageA'],
    'defaultLanguageB' => $defaults['languageB'],
    'speechRate' => $defaults['speechRate'],
    'maxInputLength' => MAX_TRANSLATION_LENGTH,
    'webSettingsAllowed' => $webSettingsAllowed,
    'endpoint' => 'main.php',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Multilingual Speech Translator</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="css/e-bot.css">
</head>
<body>
    <div class="app-shell">
        <!-- 1. Header -->
        <header class="app-header">
            <div class="header-inner">
                <div class="brand">
                    <div class="brand-icon" aria-hidden="true">
                        <i class="fa fa-language"></i>
                    </div>
                    <div class="brand-text">
                        <h1 class="app-title">AI Multilingual Speech Translator</h1>
                        <p class="app-subtitle">Real-time Voice &amp; Text Translation</p>
                    </div>
                </div>
                <div class="header-actions">
                    <button type="button" id="btn-clear" class="header-btn" title="Clear conversation">
                        <i class="fa fa-trash-o" aria-hidden="true"></i>
                        <span>Clear</span>
                    </button>
                    <button type="button" id="btn-auto-speak" class="header-btn is-active" title="Toggle Auto Speak" aria-pressed="true">
                        <i id="auto-speak-icon" class="fa fa-volume-up" aria-hidden="true"></i>
                        <span id="auto-speak-label">Auto Speak</span>
                    </button>
                    <?php if ($webSettingsAllowed): ?>
                    <button type="button" id="btn-settings" class="header-btn" title="API &amp; Model Settings">
                        <i class="fa fa-cog" aria-hidden="true"></i>
                        <span>Settings</span>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </header>

        <!-- 2. Conversation Area -->
        <main class="conversation-area" id="conversation-area">
            <div class="conversation-container">
                <section class="welcome-card" id="welcome-card" aria-label="Getting started instructions">
                    <div class="welcome-header">
                        <i class="fa fa-comments-o" aria-hidden="true"></i>
                        <h2>Quick Guide</h2>
                    </div>
                    <ul class="welcome-list">
                        <li>Select Language A and Language B below, then tap Start Listening or type a message.</li>
                        <li>Tap a direction pill (or press Spacebar on desktop) to switch who is speaking.</li>
                        <li>Tap any translated card to hear it spoken aloud again.</li>
                    </ul>
                </section>

                <div id="voice-fallback-notice" class="notice-banner is-hidden" role="status" aria-live="polite">
                    <i class="fa fa-info-circle" aria-hidden="true"></i>
                    <span id="voice-fallback-text"></span>
                </div>

                <div id="messages-container" class="messages-container" aria-live="polite"></div>
            </div>
        </main>

        <!-- 3. Fixed Bottom Translation Control Panel -->
        <footer class="control-panel">
            <div class="control-panel-inner">
                <!-- Row 1: Language Selection -->
                <div class="control-row row-languages">
                    <div class="select-wrap">
                        <label for="lang-a" class="sr-only">Language A</label>
                        <select id="lang-a" class="lang-select" aria-label="Language A">
                            <?php foreach ($languages as $code => $lang): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"<?= $code === $defaults['languageA'] ? ' selected' : '' ?>>
                                <?= htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="button" id="btn-swap" class="swap-btn" title="Swap Languages" aria-label="Swap Languages">
                        <i class="fa fa-exchange" aria-hidden="true"></i>
                    </button>

                    <div class="select-wrap">
                        <label for="lang-b" class="sr-only">Language B</label>
                        <select id="lang-b" class="lang-select" aria-label="Language B">
                            <?php foreach ($languages as $code => $lang): ?>
                            <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>"<?= $code === $defaults['languageB'] ? ' selected' : '' ?>>
                                <?= htmlspecialchars($lang['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Row 2: Translation Direction and Microphone -->
                <div class="control-row row-direction-mic">
                    <button type="button" id="btn-dir-b-to-a" class="direction-btn" data-direction="B_TO_A" aria-pressed="false">
                        <span id="label-dir-b-to-a">English (US) &rarr; Chinese (Simplified)</span>
                    </button>

                    <button type="button" id="btn-mic" class="mic-btn" aria-pressed="false">
                        <i id="mic-icon" class="fa fa-microphone" aria-hidden="true"></i>
                        <span id="mic-label">Start Listening</span>
                    </button>

                    <button type="button" id="btn-dir-a-to-b" class="direction-btn is-active" data-direction="A_TO_B" aria-pressed="true">
                        <span id="label-dir-a-to-b">Chinese (Simplified) &rarr; English (US)</span>
                    </button>
                </div>

                <!-- Row 3: Text Input -->
                <form id="text-translate-form" class="control-row row-text-input" novalidate>
                    <label for="text-input" class="sr-only">Message to translate</label>
                    <input
                        type="text"
                        id="text-input"
                        class="text-input"
                        placeholder="Type a message to translate..."
                        autocomplete="off"
                    >
                    <button type="submit" id="btn-send" class="send-btn" title="Send" aria-label="Send">
                        <i class="fa fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </form>
            </div>
        </footer>
    </div>

    <?php if ($webSettingsAllowed): ?>
    <!-- API & Model Settings Modal -->
    <div id="settings-modal" class="modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="settings-modal-title">
        <div class="modal-card">
            <div class="modal-header">
                <h2 id="settings-modal-title" class="modal-title">API &amp; Model Settings</h2>
                <button type="button" id="btn-close-settings" class="modal-close-btn" aria-label="Close settings">
                    <i class="fa fa-times" aria-hidden="true"></i>
                </button>
            </div>

            <form id="settings-form" class="modal-body" novalidate>
                <div class="form-group">
                    <label for="settings-api-key" class="form-label">Google Gemini API Key</label>
                    <div class="key-status-row">
                        <span class="key-status-label">Current status:</span>
                        <code id="masked-api-key-status" class="key-status-value">Loading...</code>
                    </div>
                    <div class="password-input-wrap">
                        <input
                            type="password"
                            id="settings-api-key"
                            class="form-control"
                            placeholder="Enter new API key"
                            autocomplete="off"
                        >
                        <button type="button" id="btn-toggle-api-key" class="toggle-visibility-btn" aria-label="Show API key" title="Show/Hide API Key">
                            <i id="toggle-api-key-icon" class="fa fa-eye" aria-hidden="true"></i>
                        </button>
                    </div>
                    <p class="form-help">Leave blank to keep the existing API key.</p>
                </div>

                <div class="form-group">
                    <label for="settings-primary-model" class="form-label">Primary Model</label>
                    <select id="settings-primary-model" class="form-control">
                        <?php foreach ($primaryModels as $modelId => $modelLabel): ?>
                        <option value="<?= htmlspecialchars($modelId, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($modelLabel, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="settings-fallback-model" class="form-label">Fallback Model</label>
                    <select id="settings-fallback-model" class="form-control">
                        <?php foreach ($fallbackModels as $modelId => $modelLabel): ?>
                        <option value="<?= htmlspecialchars($modelId === '' ? 'none' : $modelId, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($modelLabel, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="settings-status" class="settings-status is-hidden" role="status" aria-live="polite"></div>

                <div class="modal-footer">
                    <button type="button" id="btn-test-api" class="btn-secondary">
                        <i class="fa fa-plug" aria-hidden="true"></i>
                        <span>Test API Connection</span>
                    </button>
                    <button type="submit" id="btn-save-settings" class="btn-primary">
                        <i class="fa fa-check" aria-hidden="true"></i>
                        <span>Save</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        window.APP_BOOT_CONFIG = <?= json_encode($bootConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
    <script src="js/config.js"></script>
    <script src="js/utils.js"></script>
    <script src="js/app.js"></script>
</body>
</html>
