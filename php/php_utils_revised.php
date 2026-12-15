<?php
/**
 * Server-side Configuration, Gemini API Communication, and Utility Functions
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/name_config.php';

const DEFAULT_GEMINI_MODEL = 'gemini-3.8-flash';
const DEFAULT_GEMINI_FALLBACK_MODEL = 'gemini-3.1-flash-lite';
const DEFAULT_GEMINI_ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models';
const DEFAULT_GEMINI_TIMEOUT = 30;
const MAX_TRANSLATION_LENGTH = 2000;

/**
 * Returns the allowed Primary Model options for the Settings modal.
 *
 * @return array<string, string>
 */
function getAllowedPrimaryModels(): array
{
    return [
        'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (gemini-3.5-flash-lite)',
        'gemini-3.8-flash' => 'Gemini 3.8 Flash (gemini-3.8-flash)',
        'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite (gemini-3.1-flash-lite)',
    ];
}

/**
 * Returns the allowed Fallback Model options for the Settings modal.
 *
 * @return array<string, string>
 */
function getAllowedFallbackModels(): array
{
    return [
        'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite (gemini-3.1-flash-lite)',
        'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite (gemini-3.5-flash-lite)',
        'gemini-3.8-flash' => 'Gemini 3.8 Flash (gemini-3.8-flash)',
        '' => 'None (Disabled)',
    ];
}

/**
 * Resolves candidate paths for ebot_config.ini, preferring outside public_html/htdocs.
 *
 * @return string[]
 */
function getConfigCandidatePaths(): array
{
    $candidates = [];
    $projectRoot = dirname(__DIR__);

    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $docRoot = realpath((string) $_SERVER['DOCUMENT_ROOT']);
        if ($docRoot !== false) {
            $outsideDocRoot = dirname($docRoot) . DIRECTORY_SEPARATOR . 'ebot_config.ini';
            $candidates[] = $outsideDocRoot;
        }
    }

    $parentDir = dirname($projectRoot);
    if ($parentDir !== '' && $parentDir !== $projectRoot) {
        $parentConfig = $parentDir . DIRECTORY_SEPARATOR . 'ebot_config.ini';
        if (!in_array($parentConfig, $candidates, true)) {
            $candidates[] = $parentConfig;
        }
    }

    $localConfig = $projectRoot . DIRECTORY_SEPARATOR . 'ebot_config.ini';
    if (!in_array($localConfig, $candidates, true)) {
        $candidates[] = $localConfig;
    }

    return $candidates;
}

/**
 * Finds the active ebot_config.ini path, or returns the default local path for creation.
 */
function resolveConfigPath(): string
{
    $candidates = getConfigCandidatePaths();
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }

    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'ebot_config.ini';
}

/**
 * Sanitizes a model name string.
 */
function sanitizeModelName(string $model): string
{
    $clean = trim($model);
    if ($clean === '' || strtolower($clean) === 'none') {
        return '';
    }
    if (preg_match('/^[a-zA-Z0-9._-]+$/', $clean) !== 1) {
        return '';
    }
    return $clean;
}

/**
 * Loads API configuration from ebot_config.ini.
 *
 * @return array{
 *   api_key: string,
 *   model: string,
 *   fallback_model: string,
 *   endpoint: string,
 *   timeout: int,
 *   allow_web_settings: bool,
 *   config_path: string,
 *   config_exists: bool
 * }
 */
function loadApiConfig(): array
{
    $configPath = resolveConfigPath();
    $exists = is_file($configPath) && is_readable($configPath);
    $raw = [];

    if ($exists) {
        $parsed = @parse_ini_file($configPath, true, INI_SCANNER_TYPED);
        if (is_array($parsed)) {
            $raw = isset($parsed['api']) && is_array($parsed['api']) ? $parsed['api'] : $parsed;
        }
    }

    $apiKey = isset($raw['API_KEY']) ? trim((string) $raw['API_KEY']) : '';
    if ($apiKey === 'YOUR-API-KEY') {
        $apiKey = '';
    }

    $model = isset($raw['MODEL']) ? sanitizeModelName((string) $raw['MODEL']) : '';
    if ($model === '') {
        $model = DEFAULT_GEMINI_MODEL;
    }

    $hasFallbackKey = array_key_exists('FALLBACK_MODEL', $raw);
    if ($hasFallbackKey) {
        $rawFallback = trim((string) $raw['FALLBACK_MODEL']);
        if ($rawFallback === '' || strtolower($rawFallback) === 'none' || $rawFallback === 'false') {
            $fallbackModel = '';
        } else {
            $fallbackModel = sanitizeModelName($rawFallback);
        }
    } else {
        $fallbackModel = DEFAULT_GEMINI_FALLBACK_MODEL;
    }

    $endpoint = isset($raw['ENDPOINT']) ? trim((string) $raw['ENDPOINT']) : DEFAULT_GEMINI_ENDPOINT;
    if ($endpoint === '' || filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
        $endpoint = DEFAULT_GEMINI_ENDPOINT;
    }
    $endpoint = rtrim($endpoint, '/');

    $timeout = isset($raw['TIMEOUT']) ? (int) $raw['TIMEOUT'] : DEFAULT_GEMINI_TIMEOUT;
    if ($timeout < 5 || $timeout > 120) {
        $timeout = DEFAULT_GEMINI_TIMEOUT;
    }

    $allowWebSettings = false;
    if (isset($raw['ALLOW_WEB_SETTINGS'])) {
        $val = $raw['ALLOW_WEB_SETTINGS'];
        if (is_bool($val)) {
            $allowWebSettings = $val;
        } elseif (is_string($val)) {
            $allowWebSettings = in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
        } elseif (is_int($val)) {
            $allowWebSettings = $val === 1;
        }
    }

    return [
        'api_key' => $apiKey,
        'model' => $model,
        'fallback_model' => $fallbackModel,
        'endpoint' => $endpoint,
        'timeout' => $timeout,
        'allow_web_settings' => $allowWebSettings,
        'config_path' => $configPath,
        'config_exists' => $exists,
    ];
}

/**
 * Determines whether the current request originates from localhost.
 */
function isLocalhostRequest(): bool
{
    $remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $loopbackIps = ['127.0.0.1', '::1'];
    if (!in_array($remoteAddr, $loopbackIps, true)) {
        return false;
    }

    $host = (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '');
    $host = strtolower(trim($host));
    // Strip port if present (handling IPv6 [::1]:port)
    if (str_starts_with($host, '[')) {
        $endBracket = strpos($host, ']');
        $host = $endBracket !== false ? substr($host, 0, $endBracket + 1) : $host;
    } else {
        $colonPos = strpos($host, ':');
        if ($colonPos !== false) {
            $host = substr($host, 0, $colonPos);
        }
    }

    return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
}

/**
 * Checks whether web settings access is permitted by server configuration.
 */
function isWebSettingsAllowed(?array $config = null): bool
{
    $cfg = $config ?? loadApiConfig();
    if ($cfg['allow_web_settings'] === true) {
        return true;
    }
    return isLocalhostRequest();
}

/**
 * Masks an API key so the full credential is never sent to the browser.
 */
function maskApiKey(string $apiKey): string
{
    $trimmed = trim($apiKey);
    if ($trimmed === '' || $trimmed === 'YOUR-API-KEY') {
        return 'Not configured';
    }

    $len = strlen($trimmed);
    if ($len <= 8) {
        return str_repeat('*', max(4, $len - 2)) . substr($trimmed, -2);
    }

    return substr($trimmed, 0, 4) . str_repeat('*', 8) . substr($trimmed, -4);
}

/**
 * Checks whether an API key looks configured (non-empty and not placeholder).
 */
function isApiKeyConfigured(string $apiKey): bool
{
    $trimmed = trim($apiKey);
    return $trimmed !== '' && $trimmed !== 'YOUR-API-KEY';
}

/**
 * Sanitizes a single-line INI string value to prevent INI injection.
 */
function sanitizeIniValue(string $value): string
{
    $clean = str_replace(["\r", "\n", "\0", "'", '"'], '', trim($value));
    return $clean;
}

/**
 * Writes updated API settings to ebot_config.ini.
 *
 * @return array{success: bool, error?: string}
 */
function saveApiSettings(string $newApiKey, string $model, string $fallbackModel): array
{
    $allowedPrimary = getAllowedPrimaryModels();
    $allowedFallback = getAllowedFallbackModels();

    if (!isset($allowedPrimary[$model])) {
        return ['success' => false, 'error' => 'Invalid primary model selected.'];
    }
    if (!array_key_exists($fallbackModel, $allowedFallback)) {
        return ['success' => false, 'error' => 'Invalid fallback model selected.'];
    }

    $current = loadApiConfig();
    $cleanNewKey = sanitizeIniValue($newApiKey);
    $finalApiKey = $cleanNewKey !== '' ? $cleanNewKey : sanitizeIniValue($current['api_key']);

    if ($finalApiKey === '') {
        $finalApiKey = 'YOUR-API-KEY';
    }

    $endpoint = sanitizeIniValue($current['endpoint']);
    $timeout = (int) $current['timeout'];
    $allowWeb = $current['allow_web_settings'] ? 'true' : 'false';

    $iniContent = "[api]\n"
        . "API_KEY = '" . $finalApiKey . "'\n"
        . "MODEL = '" . sanitizeIniValue($model) . "'\n"
        . "FALLBACK_MODEL = '" . sanitizeIniValue($fallbackModel) . "'\n"
        . "ENDPOINT = '" . $endpoint . "'\n"
        . "TIMEOUT = " . $timeout . "\n"
        . "ALLOW_WEB_SETTINGS = " . $allowWeb . "\n";

    $targetPath = $current['config_path'];
    $dir = dirname($targetPath);
    if (!is_dir($dir) || !is_writable($dir)) {
        return ['success' => false, 'error' => 'Configuration directory is not writable.'];
    }
    if (is_file($targetPath) && !is_writable($targetPath)) {
        return ['success' => false, 'error' => 'Configuration file is not writable.'];
    }

    $written = @file_put_contents($targetPath, $iniContent, LOCK_EX);
    if ($written === false) {
        return ['success' => false, 'error' => 'Failed to write configuration file.'];
    }

    return ['success' => true];
}

/**
 * Resolves a valid CA certificate bundle path when PHP's curl.cainfo is not configured.
 */
function resolveCaBundlePath(): ?string
{
    $configuredCurlCa = trim((string) ini_get('curl.cainfo'));
    if ($configuredCurlCa !== '' && is_file($configuredCurlCa)) {
        return $configuredCurlCa;
    }

    $configuredOpenSslCa = trim((string) ini_get('openssl.cafile'));
    if ($configuredOpenSslCa !== '' && is_file($configuredOpenSslCa)) {
        return $configuredOpenSslCa;
    }

    $candidates = [
        'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
        'C:\\xampp\\php\\extras\\ssl\\cacert.pem',
        dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'cacert.pem',
        dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'curl-ca-bundle.crt',
        '/etc/ssl/certs/ca-certificates.crt',
        '/etc/pki/tls/certs/ca-bundle.crt',
    ];

    foreach ($candidates as $candidate) {
        if ($candidate !== '' && @is_file($candidate)) {
            return $candidate;
        }
    }

    return null;
}

/**
 * Performs a single Gemini generateContent request via PHP cURL.
 *
 * @return array{
 *   ok: bool,
 *   text?: string,
 *   http_code?: int,
 *   curl_errno?: int,
 *   error_message?: string,
 *   error_status?: string,
 *   eligible_for_fallback?: bool
 * }
 */
function executeGeminiRequest(
    string $endpoint,
    string $apiKey,
    string $model,
    string $systemPrompt,
    string $userPrompt,
    int $timeout
): array {
    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'http_code' => 500,
            'error_message' => 'PHP cURL extension is not enabled on this server.',
            'eligible_for_fallback' => false,
        ];
    }

    $url = rtrim($endpoint, '/') . '/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

    $payload = [
        'systemInstruction' => [
            'parts' => [
                ['text' => $systemPrompt],
            ],
        ],
        'contents' => [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $userPrompt],
                ],
            ],
        ],
        'generationConfig' => [
            'temperature' => 0.2,
        ],
    ];

    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($jsonPayload === false) {
        return [
            'ok' => false,
            'http_code' => 400,
            'error_message' => 'Failed to encode translation request.',
            'eligible_for_fallback' => false,
        ];
    }

    $ch = curl_init($url);
    if ($ch === false) {
        return [
            'ok' => false,
            'http_code' => 500,
            'error_message' => 'Failed to initialize API client.',
            'eligible_for_fallback' => false,
        ];
    }

    $curlOptions = [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json; charset=utf-8',
        ],
        CURLOPT_POSTFIELDS => $jsonPayload,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    $caBundle = resolveCaBundlePath();
    if ($caBundle !== null) {
        $curlOptions[CURLOPT_CAINFO] = $caBundle;
    }

    curl_setopt_array($ch, $curlOptions);

    $responseBody = curl_exec($ch);
    $curlErrno = curl_errno($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErrno !== 0 || $responseBody === false) {
        if ($curlErrno === CURLE_OPERATION_TIMEDOUT) {
            return [
                'ok' => false,
                'http_code' => 504,
                'curl_errno' => $curlErrno,
                'error_message' => 'Translation API request timed out.',
                'eligible_for_fallback' => true,
            ];
        }
        return [
            'ok' => false,
            'http_code' => 502,
            'curl_errno' => $curlErrno,
            'error_message' => 'Network error communicating with Gemini API' . ($curlError !== '' ? ': ' . $curlError : '.'),
            'eligible_for_fallback' => true,
        ];
    }

    $decoded = json_decode((string) $responseBody, true);
    if (!is_array($decoded)) {
        return [
            'ok' => false,
            'http_code' => $httpCode >= 400 ? $httpCode : 502,
            'error_message' => 'Invalid JSON response received from Gemini API.',
            'eligible_for_fallback' => true,
        ];
    }

    if ($httpCode >= 400 || isset($decoded['error'])) {
        $apiError = $decoded['error'] ?? [];
        $apiMessage = is_array($apiError) && isset($apiError['message'])
            ? (string) $apiError['message']
            : 'Gemini API returned an error.';
        $apiStatus = is_array($apiError) && isset($apiError['status'])
            ? (string) $apiError['status']
            : '';

        // Detect invalid/expired API key so we do not waste a fallback call
        $lowerMsg = strtolower($apiMessage);
        $isAuthError = $httpCode === 401
            || $httpCode === 403
            || $apiStatus === 'UNAUTHENTICATED'
            || $apiStatus === 'PERMISSION_DENIED'
            || str_contains($lowerMsg, 'api key not valid')
            || str_contains($lowerMsg, 'api_key_invalid')
            || str_contains($lowerMsg, 'invalid api key');

        if ($isAuthError) {
            return [
                'ok' => false,
                'http_code' => 500,
                'error_message' => 'Gemini API authentication failed. Please verify your API key in configuration.',
                'error_status' => $apiStatus,
                'eligible_for_fallback' => false,
            ];
        }

        if ($httpCode === 429 || $apiStatus === 'RESOURCE_EXHAUSTED') {
            return [
                'ok' => false,
                'http_code' => 429,
                'error_message' => 'Gemini API quota or rate limit exceeded. Please try again later.',
                'error_status' => $apiStatus,
                'eligible_for_fallback' => true,
            ];
        }

        if ($httpCode === 504 || $apiStatus === 'DEADLINE_EXCEEDED') {
            return [
                'ok' => false,
                'http_code' => 504,
                'error_message' => 'Gemini API request timed out.',
                'error_status' => $apiStatus,
                'eligible_for_fallback' => true,
            ];
        }

        // Model not found / overloaded / 5xx are eligible for fallback
        $eligible = in_array($httpCode, [404, 429, 500, 502, 503, 504], true)
            || str_contains($lowerMsg, 'model')
            || str_contains($lowerMsg, 'overloaded');

        return [
            'ok' => false,
            'http_code' => $httpCode >= 500 ? 502 : ($httpCode === 400 ? 400 : 502),
            'error_message' => 'Gemini API error: ' . $apiMessage,
            'error_status' => $apiStatus,
            'eligible_for_fallback' => $eligible,
        ];
    }

    $parts = $decoded['candidates'][0]['content']['parts'] ?? null;
    if (!is_array($parts)) {
        return [
            'ok' => false,
            'http_code' => 502,
            'error_message' => 'Gemini API returned no translation candidates.',
            'eligible_for_fallback' => true,
        ];
    }

    $textSegments = [];
    foreach ($parts as $part) {
        if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
            $textSegments[] = $part['text'];
        }
    }
    $resultText = trim(implode('', $textSegments));

    if ($resultText === '') {
        return [
            'ok' => false,
            'http_code' => 502,
            'error_message' => 'Gemini API returned an empty translation.',
            'eligible_for_fallback' => true,
        ];
    }

    return [
        'ok' => true,
        'text' => $resultText,
    ];
}

/**
 * Calls Gemini with primary model and optional fallback model.
 *
 * @return array{
 *   success: bool,
 *   text?: string,
 *   model_used?: string,
 *   fallback_used: bool,
 *   http_code: int,
 *   error?: string
 * }
 */
function callGeminiWithFallback(
    array $config,
    string $systemPrompt,
    string $userPrompt,
    ?string $overrideModel = null,
    ?string $overrideFallback = null
): array {
    $apiKey = $config['api_key'];
    if (!isApiKeyConfigured($apiKey)) {
        return [
            'success' => false,
            'fallback_used' => false,
            'http_code' => 500,
            'error' => 'Gemini API key is not configured. Set API_KEY in ebot_config.ini or Settings.',
        ];
    }

    $primaryModel = $overrideModel !== null && $overrideModel !== ''
        ? $overrideModel
        : $config['model'];
    $fallbackModel = $overrideFallback !== null
        ? $overrideFallback
        : $config['fallback_model'];

    $primaryResult = executeGeminiRequest(
        $config['endpoint'],
        $apiKey,
        $primaryModel,
        $systemPrompt,
        $userPrompt,
        $config['timeout']
    );

    if ($primaryResult['ok']) {
        return [
            'success' => true,
            'text' => $primaryResult['text'],
            'model_used' => $primaryModel,
            'fallback_used' => false,
            'http_code' => 200,
        ];
    }

    $canFallback = !empty($primaryResult['eligible_for_fallback'])
        && $fallbackModel !== ''
        && $fallbackModel !== $primaryModel;

    if ($canFallback) {
        $fallbackResult = executeGeminiRequest(
            $config['endpoint'],
            $apiKey,
            $fallbackModel,
            $systemPrompt,
            $userPrompt,
            $config['timeout']
        );

        if ($fallbackResult['ok']) {
            return [
                'success' => true,
                'text' => $fallbackResult['text'],
                'model_used' => $fallbackModel,
                'fallback_used' => true,
                'http_code' => 200,
            ];
        }

        $finalCode = (int) ($fallbackResult['http_code'] ?? 502);
        return [
            'success' => false,
            'fallback_used' => true,
            'http_code' => mapHttpStatusCode($finalCode),
            'error' => $fallbackResult['error_message'] ?? 'Translation failed on both primary and fallback models.',
        ];
    }

    $finalCode = (int) ($primaryResult['http_code'] ?? 502);
    return [
        'success' => false,
        'fallback_used' => false,
        'http_code' => mapHttpStatusCode($finalCode),
        'error' => $primaryResult['error_message'] ?? 'Translation request failed.',
    ];
}

/**
 * Ensures returned HTTP codes stay within the specified status code set.
 */
function mapHttpStatusCode(int $code): int
{
    $allowed = [200, 400, 403, 405, 413, 429, 500, 502, 504];
    return in_array($code, $allowed, true) ? $code : 502;
}

/**
 * Builds the Gemini translation system instruction and user prompt.
 *
 * @return array{system: string, user: string}
 */
function buildTranslationPrompts(string $text, array $sourceLang, array $targetLang): array
{
    $system = "You are a professional multilingual translator.\n"
        . "Translate the user's text from {$sourceLang['name']} ({$sourceLang['code']}) "
        . "into {$targetLang['name']} ({$targetLang['code']}).\n"
        . "Rules:\n"
        . "- Preserve the original meaning, context, sentence meaning, and tone.\n"
        . "- Preserve proper names, numbers, and punctuation accurately.\n"
        . "- Return ONLY the translated text.\n"
        . "- Do not include explanations, notes, quotes, or extra commentary.";

    return [
        'system' => $system,
        'user' => $text,
    ];
}

/**
 * Sends a JSON response with JSON_UNESCAPED_UNICODE and exits.
 */
function sendJsonResponse(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        http_response_code(500);
        echo '{"success":false,"error":"Failed to encode JSON response."}';
    } else {
        echo $json;
    }
    exit;
}
