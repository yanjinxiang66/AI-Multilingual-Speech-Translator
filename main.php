<?php
/**
 * Main PHP Backend Endpoint
 *
 * Handles POST AJAX requests for:
 * - translate (default)
 * - get_settings
 * - save_settings
 * - test_connection
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/php/php_utils_revised.php';

set_exception_handler(static function (Throwable $e): void {
    sendJsonResponse([
        'success' => false,
        'error' => 'An unexpected server error occurred.',
    ], 500);
});

set_error_handler(static function (int $severity, string $message): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    return true;
});

// 1. POST-only access
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    sendJsonResponse([
        'success' => false,
        'error' => 'Method not allowed. POST requests only.',
    ], 405);
}

// 2. AJAX request validation
$requestedWith = strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')));
if ($requestedWith !== 'xmlhttprequest') {
    sendJsonResponse([
        'success' => false,
        'error' => 'Forbidden. Valid AJAX request required.',
    ], 403);
}

$action = trim((string) ($_POST['action'] ?? 'translate'));
if ($action === '') {
    $action = 'translate';
}

$config = loadApiConfig();

switch ($action) {
    case 'translate':
        handleTranslateAction($config);
        break;

    case 'get_settings':
        requireWebSettingsAccess($config);
        handleGetSettingsAction($config);
        break;

    case 'save_settings':
        requireWebSettingsAccess($config);
        handleSaveSettingsAction();
        break;

    case 'test_connection':
        requireWebSettingsAccess($config);
        handleTestConnectionAction($config);
        break;

    default:
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid action specified.',
        ], 400);
}

/**
 * Verifies web settings access permission.
 */
function requireWebSettingsAccess(array $config): void
{
    if (!isWebSettingsAllowed($config)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Web settings are disabled on this server.',
        ], 403);
    }
}

/**
 * Handles text translation requests via Google Gemini API.
 */
function handleTranslateAction(array $config): void
{
    $rawText = (string) ($_POST['text'] ?? '');
    $text = trim($rawText);
    $sourceCode = trim((string) ($_POST['source_lang'] ?? ''));
    $targetCode = trim((string) ($_POST['target_lang'] ?? ''));

    if ($sourceCode === '' || $targetCode === '') {
        sendJsonResponse([
            'success' => false,
            'error' => 'Source and target languages are required.',
        ], 400);
    }

    if (!isSupportedLanguageCode($sourceCode) || !isSupportedLanguageCode($targetCode)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Unsupported language code provided.',
        ], 400);
    }

    if ($sourceCode === $targetCode) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Source and target languages must be different.',
        ], 400);
    }

    if ($text === '') {
        sendJsonResponse([
            'success' => false,
            'error' => 'Please enter text to translate.',
        ], 400);
    }

    if (mb_strlen($text, 'UTF-8') > MAX_TRANSLATION_LENGTH) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Input exceeds the maximum limit of 2,000 characters.',
        ], 413);
    }

    $sourceLang = getLanguageConfig($sourceCode);
    $targetLang = getLanguageConfig($targetCode);
    if ($sourceLang === null || $targetLang === null) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid language configuration.',
        ], 400);
    }

    $prompts = buildTranslationPrompts($text, $sourceLang, $targetLang);
    $result = callGeminiWithFallback($config, $prompts['system'], $prompts['user']);

    if (!$result['success']) {
        sendJsonResponse([
            'success' => false,
            'error' => $result['error'] ?? 'Translation failed.',
            'fallback_used' => $result['fallback_used'],
        ], $result['http_code']);
    }

    sendJsonResponse([
        'success' => true,
        'translated_text' => $result['text'],
        'translation_language' => $targetLang['name'],
        'speech_lang_code' => $targetLang['speech_synthesis_code'],
        'speech_rate' => DEFAULT_SPEECH_RATE,
        'model_used' => $result['model_used'],
        'fallback_used' => $result['fallback_used'],
    ], 200);
}

/**
 * Returns masked API key status and current model selections.
 */
function handleGetSettingsAction(array $config): void
{
    sendJsonResponse([
        'success' => true,
        'has_api_key' => isApiKeyConfigured($config['api_key']),
        'masked_api_key' => maskApiKey($config['api_key']),
        'model' => $config['model'],
        'fallback_model' => $config['fallback_model'],
    ], 200);
}

/**
 * Saves API key (if provided) and model settings to ebot_config.ini.
 */
function handleSaveSettingsAction(): void
{
    $apiKey = trim((string) ($_POST['api_key'] ?? ''));
    $model = trim((string) ($_POST['model'] ?? ''));
    $fallbackModel = trim((string) ($_POST['fallback_model'] ?? ''));

    if ($fallbackModel === 'none') {
        $fallbackModel = '';
    }

    $allowedPrimary = getAllowedPrimaryModels();
    $allowedFallback = getAllowedFallbackModels();

    if (!isset($allowedPrimary[$model])) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid primary model selected.',
        ], 400);
    }

    if (!array_key_exists($fallbackModel, $allowedFallback)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid fallback model selected.',
        ], 400);
    }

    $saveResult = saveApiSettings($apiKey, $model, $fallbackModel);
    if (!$saveResult['success']) {
        sendJsonResponse([
            'success' => false,
            'error' => $saveResult['error'] ?? 'Failed to save settings.',
        ], 500);
    }

    $updated = loadApiConfig();
    sendJsonResponse([
        'success' => true,
        'message' => 'Settings saved successfully.',
        'has_api_key' => isApiKeyConfigured($updated['api_key']),
        'masked_api_key' => maskApiKey($updated['api_key']),
        'model' => $updated['model'],
        'fallback_model' => $updated['fallback_model'],
    ], 200);
}

/**
 * Tests the Gemini API connection using supplied or stored configuration.
 */
function handleTestConnectionAction(array $config): void
{
    $suppliedKey = sanitizeIniValue((string) ($_POST['api_key'] ?? ''));
    $model = trim((string) ($_POST['model'] ?? $config['model']));
    $fallbackModel = trim((string) ($_POST['fallback_model'] ?? $config['fallback_model']));

    if ($fallbackModel === 'none') {
        $fallbackModel = '';
    }

    $allowedPrimary = getAllowedPrimaryModels();
    $allowedFallback = getAllowedFallbackModels();

    if (!isset($allowedPrimary[$model])) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid primary model selected.',
        ], 400);
    }

    if (!array_key_exists($fallbackModel, $allowedFallback)) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Invalid fallback model selected.',
        ], 400);
    }

    $testConfig = $config;
    if ($suppliedKey !== '') {
        $testConfig['api_key'] = $suppliedKey;
    }

    if (!isApiKeyConfigured($testConfig['api_key'])) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Please enter a valid Gemini API key or save one in configuration first.',
        ], 400);
    }

    $start = microtime(true);
    $result = callGeminiWithFallback(
        $testConfig,
        'Respond with exactly OK.',
        'Connection check.',
        $model,
        $fallbackModel
    );
    $latencyMs = (int) round((microtime(true) - $start) * 1000);

    if (!$result['success']) {
        sendJsonResponse([
            'success' => false,
            'error' => $result['error'] ?? 'API connection test failed.',
            'latency_ms' => $latencyMs,
            'fallback_used' => $result['fallback_used'],
        ], $result['http_code']);
    }

    sendJsonResponse([
        'success' => true,
        'message' => 'API connection successful.',
        'model_used' => $result['model_used'],
        'latency_ms' => $latencyMs,
        'fallback_used' => $result['fallback_used'],
    ], 200);
}
