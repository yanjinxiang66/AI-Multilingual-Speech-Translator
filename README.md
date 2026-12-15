# AI Multilingual Speech Translator

Real-time multilingual voice and text translation web application built with PHP 8.3+, Vanilla JavaScript, HTML5, CSS3, Font Awesome 4.7, Browser Web Speech API (`SpeechRecognition` / `SpeechSynthesis`), and Google Gemini API.

## Features

- **Real-Time Voice Recognition**: Continuous microphone speech-to-text with live interim transcript display and automatic translation via the Web Speech API (`SpeechRecognition` / `webkitSpeechRecognition`).
- **Manual Text Translation**: Type messages up to 2,000 characters and translate using Enter or Send.
- **15 Supported Languages**:
  1. English (United States) (`en-US`)
  2. English (United Kingdom) (`en-GB`)
  3. Chinese Simplified (`zh-CN`)
  4. Chinese Traditional (`zh-TW`)
  5. Malay (`ms-MY`)
  6. Japanese (`ja-JP`)
  7. Korean (`ko-KR`)
  8. Thai (`th-TH`)
  9. Indonesian (`id-ID`)
  10. French (`fr-FR`)
  11. Spanish (`es-ES`)
  12. German (`de-DE`)
  13. Arabic (`ar-SA`)
  14. Vietnamese (`vi-VN`)
  15. Portuguese (`pt-PT`)
- **Instant Direction Switching & Language Swapping**: Switch between `Language A → Language B` and `Language B → Language A` via direction pills or the `Spacebar` shortcut (outside text-entry controls), or swap languages with duplicate prevention.
- **Text-to-Speech & Auto Speak**: Automatic spoken playback of translations with exact-region voice matching, base-language fallback, browser default fallback notice, manual replay by clicking any translated card, and Mute toggle.
- **API & Model Settings Modal**: Available on `localhost` by default (disabled on public hosting unless `ALLOW_WEB_SETTINGS = true`), featuring masked API key status, show/hide key input, primary and fallback Gemini model selection, and live connection latency testing.
- **No Database Required**: Stateless server-side INI configuration with Apache `.htaccess` protection.

## Project Structure

```text
AI-Multilingual-Speech-Translator/
├── index.php
├── main.php
├── ebot_config.ini.txt
├── .htaccess
├── README.md
├── css/
│   └── e-bot.css
├── js/
│   ├── app.js
│   ├── config.js
│   └── utils.js
└── php/
    ├── .htaccess
    ├── name_config.php
    └── php_utils_revised.php
```

## XAMPP Installation Instructions

1. **Install Prerequisites**:
   - Install XAMPP with Apache and PHP 8.3+ (ensure `curl` and `json` PHP extensions are enabled in `php.ini`).
   - Use Google Chrome or Microsoft Edge for full Web Speech API support.
2. **Place Project Files**:
   - Extract or copy `AI-Multilingual-Speech-Translator/` into `C:\xampp\htdocs\AI-Multilingual-Speech-Translator\`.
3. **Configure Gemini API Key**:
   - Copy `ebot_config.ini.txt` to `ebot_config.ini` (either in `C:\xampp\ebot_config.ini` outside `htdocs` or in `C:\xampp\htdocs\AI-Multilingual-Speech-Translator\ebot_config.ini`).
   - Edit `ebot_config.ini` and replace `YOUR-API-KEY` with your Google Gemini API key:
     ```ini
     [api]
     API_KEY = 'YOUR-API-KEY'
     MODEL = 'gemini-3.8-flash'
     FALLBACK_MODEL = 'gemini-3.1-flash-lite'
     ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models'
     TIMEOUT = 30
     ALLOW_WEB_SETTINGS = false
     ```
4. **Start Apache and Open App**:
   - Start **Apache** in the XAMPP Control Panel.
   - Open `http://localhost/AI-Multilingual-Speech-Translator/` in Chrome or Edge.
   - On `localhost`, you can also click **Settings** in the header to update your API key, switch models, and run **Test API Connection**.

## cPanel Shared Hosting Deployment

1. Upload the project files to `public_html/AI-Multilingual-Speech-Translator/` (or `public_html/`).
2. Ensure PHP 8.3+ with `curl` and `json` extensions is active, and serve the site over **HTTPS** (required by browsers for microphone access on non-localhost domains).
3. Place `ebot_config.ini` **outside** `public_html` (for example `/home/<username>/ebot_config.ini`) with your real Gemini API key.
4. Keep `ALLOW_WEB_SETTINGS = false` so the public Settings modal remains disabled on production hosting.
5. Verify `.htaccess` rules are active so directory listing and direct access to `.ini`, `.log`, and `/php/` files are blocked.
# AI-Multilingual-Speech-Translator
