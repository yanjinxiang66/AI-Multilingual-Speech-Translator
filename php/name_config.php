<?php
/**
 * Centralized Language Configuration
 *
 * Defines the exact 15 supported languages, their display labels,
 * speech recognition codes, speech synthesis codes, and defaults.
 */

declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

const DEFAULT_LANGUAGE_A = 'zh-CN';
const DEFAULT_LANGUAGE_B = 'en-US';
const DEFAULT_SPEECH_RATE = 1;

/**
 * Returns the exact 15 supported languages keyed by language code.
 *
 * @return array<string, array{
 *   code: string,
 *   name: string,
 *   label: string,
 *   speech_recognition_code: string,
 *   speech_synthesis_code: string
 * }>
 */
function getSupportedLanguages(): array
{
    return [
        'en-US' => [
            'code' => 'en-US',
            'name' => 'English (United States)',
            'label' => 'English (US)',
            'speech_recognition_code' => 'en-US',
            'speech_synthesis_code' => 'en-US',
        ],
        'en-GB' => [
            'code' => 'en-GB',
            'name' => 'English (United Kingdom)',
            'label' => 'English (UK)',
            'speech_recognition_code' => 'en-GB',
            'speech_synthesis_code' => 'en-GB',
        ],
        'zh-CN' => [
            'code' => 'zh-CN',
            'name' => 'Chinese Simplified',
            'label' => 'Chinese (Simplified)',
            'speech_recognition_code' => 'zh-CN',
            'speech_synthesis_code' => 'zh-CN',
        ],
        'zh-TW' => [
            'code' => 'zh-TW',
            'name' => 'Chinese Traditional',
            'label' => 'Chinese (Traditional)',
            'speech_recognition_code' => 'zh-TW',
            'speech_synthesis_code' => 'zh-TW',
        ],
        'ms-MY' => [
            'code' => 'ms-MY',
            'name' => 'Malay',
            'label' => 'Malay',
            'speech_recognition_code' => 'ms-MY',
            'speech_synthesis_code' => 'ms-MY',
        ],
        'ja-JP' => [
            'code' => 'ja-JP',
            'name' => 'Japanese',
            'label' => 'Japanese',
            'speech_recognition_code' => 'ja-JP',
            'speech_synthesis_code' => 'ja-JP',
        ],
        'ko-KR' => [
            'code' => 'ko-KR',
            'name' => 'Korean',
            'label' => 'Korean',
            'speech_recognition_code' => 'ko-KR',
            'speech_synthesis_code' => 'ko-KR',
        ],
        'th-TH' => [
            'code' => 'th-TH',
            'name' => 'Thai',
            'label' => 'Thai',
            'speech_recognition_code' => 'th-TH',
            'speech_synthesis_code' => 'th-TH',
        ],
        'id-ID' => [
            'code' => 'id-ID',
            'name' => 'Indonesian',
            'label' => 'Indonesian',
            'speech_recognition_code' => 'id-ID',
            'speech_synthesis_code' => 'id-ID',
        ],
        'fr-FR' => [
            'code' => 'fr-FR',
            'name' => 'French',
            'label' => 'French',
            'speech_recognition_code' => 'fr-FR',
            'speech_synthesis_code' => 'fr-FR',
        ],
        'es-ES' => [
            'code' => 'es-ES',
            'name' => 'Spanish',
            'label' => 'Spanish',
            'speech_recognition_code' => 'es-ES',
            'speech_synthesis_code' => 'es-ES',
        ],
        'de-DE' => [
            'code' => 'de-DE',
            'name' => 'German',
            'label' => 'German',
            'speech_recognition_code' => 'de-DE',
            'speech_synthesis_code' => 'de-DE',
        ],
        'ar-SA' => [
            'code' => 'ar-SA',
            'name' => 'Arabic',
            'label' => 'Arabic',
            'speech_recognition_code' => 'ar-SA',
            'speech_synthesis_code' => 'ar-SA',
        ],
        'vi-VN' => [
            'code' => 'vi-VN',
            'name' => 'Vietnamese',
            'label' => 'Vietnamese',
            'speech_recognition_code' => 'vi-VN',
            'speech_synthesis_code' => 'vi-VN',
        ],
        'pt-PT' => [
            'code' => 'pt-PT',
            'name' => 'Portuguese',
            'label' => 'Portuguese',
            'speech_recognition_code' => 'pt-PT',
            'speech_synthesis_code' => 'pt-PT',
        ],
    ];
}

/**
 * Returns default language settings.
 *
 * @return array{languageA: string, languageB: string, speechRate: int}
 */
function getDefaultLanguageSelection(): array
{
    return [
        'languageA' => DEFAULT_LANGUAGE_A,
        'languageB' => DEFAULT_LANGUAGE_B,
        'speechRate' => DEFAULT_SPEECH_RATE,
    ];
}

/**
 * Checks whether a language code is in the centralized supported list.
 */
function isSupportedLanguageCode(string $code): bool
{
    $languages = getSupportedLanguages();
    return isset($languages[$code]);
}

/**
 * Returns configuration for a single supported language, or null if unsupported.
 *
 * @return array{
 *   code: string,
 *   name: string,
 *   label: string,
 *   speech_recognition_code: string,
 *   speech_synthesis_code: string
 * }|null
 */
function getLanguageConfig(string $code): ?array
{
    $languages = getSupportedLanguages();
    return $languages[$code] ?? null;
}
