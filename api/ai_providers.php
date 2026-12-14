<?php
/**
 * AI Provider Callers — Gemini, Groq, OpenAI, Together, Deepgram
 * Di-extract dari api/ai.php untuk modularisasi.
 * Di-include oleh ai.php setelah koneksi.php + helpers.php.
 */

if (basename($_SERVER['SCRIPT_NAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit;
}

if (!function_exists('_getSslOptions')) {
    function _getSslOptions() {
        return get_curl_ssl_options();
    }
}

if (!function_exists('groq_chat_models')) {
    function groq_chat_models(): array {
        return [
            'openai/gpt-oss-120b',
            'openai/gpt-oss-20b',
            'qwen/qwen3-32b',
            'meta-llama/llama-4-scout-17b-16e-instruct',
            'moonshotai/kimi-k2-instruct-0905',
            'deepseek-r1-distill-llama-70b',
            'llama-3.1-8b-instant',
        ];
    }
}

if (!function_exists('groq_default_model')) {
    function groq_default_model(): string {
        return groq_chat_models()[0];
    }
}

if (!function_exists('is_groq_model_error')) {
    function is_groq_model_error(string $msg): bool {
        $m = strtolower($msg);
        return strpos($m, 'does not exist') !== false
            || strpos($m, 'do not have access') !== false
            || strpos($m, 'you do not have access') !== false
            || strpos($m, 'model_not_found') !== false
            || strpos($m, 'model not found') !== false
            || strpos($m, 'not found') !== false
            || strpos($m, 'decommissioned') !== false
            || strpos($m, 'not supported') !== false
            || strpos($m, 'invalid model') !== false
            || strpos($m, 'model_decommissioned') !== false;
    }
}

if (!function_exists('callGemini')) {
    function callGemini(string $apiKey, array $payload): array {
        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $apiKey],
            CURLOPT_TIMEOUT => 300,
        ] + _getSslOptions());
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($curlError) {
            error_log('Gemini error: ' . $curlError);
            return ['success' => false, 'error' => 'Gagal hubungi Gemini: ' . $curlError];
        }
        if ($httpCode !== 200) {
            $data = json_decode($response, true);
            $msg = $data['error']['message'] ?? "HTTP $httpCode";
            error_log('Gemini HTTP ' . $httpCode . ': ' . $msg);
            return ['success' => false, 'error' => 'Gemini error: ' . $msg];
        }
        $data = json_decode($response, true);
        if (!isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            return ['success' => false, 'error' => 'Response tidak valid dari Gemini'];
        }
        return [
            'success' => true,
            'result' => $data['candidates'][0]['content']['parts'][0]['text'],
            'usage' => [
                'promptTokenCount' => $data['usageMetadata']['promptTokenCount'] ?? 0,
                'candidatesTokenCount' => $data['usageMetadata']['candidatesTokenCount'] ?? 0,
                'totalTokenCount' => $data['usageMetadata']['totalTokenCount'] ?? 0,
            ]
        ];
    }
}

if (!function_exists('callGroq')) {
    /**
     * Call Groq API (chat or transcription fallback).
     *
     * @param string $apiKey   Groq API key.
     * @param array  $payload  Request payload.
     * @param bool   $isTranscription Whether this is a transcription request.
     * @param mixed  $fileData   File path or raw file data for transcription.
     * @param string $fileName   Uploaded file name.
     * @param string $mimeType   MIME type of the file.
     * @return array|null API response or null on failure.
     */
    function callGroq($apiKey, $payload, $isTranscription = false, $fileData = null, $fileName = 'audio.mp3', $mimeType = 'audio/mpeg') {
        if ($isTranscription && $fileData) {
            if (is_string($fileData) && is_file($fileData)) {
                $tempFile = $fileData;
                $ownsTempFile = false;
            } else {
                $tempFile = tempnam(sys_get_temp_dir(), 'audio_');
                file_put_contents($tempFile, $fileData);
                $ownsTempFile = true;
            }

            $ch = curl_init('https://api.groq.com/openai/v1/audio/transcriptions');
            $postFields = [
                'file' => new CURLFile($tempFile, $mimeType, $fileName),
                'model' => 'whisper-large-v3-turbo',
                'language' => 'id',
            ];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postFields,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
                CURLOPT_TIMEOUT => 300,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            if ($ownsTempFile) @unlink($tempFile);

            if ($curlError) {
                return ['success' => false, 'error' => 'Gagal hubungi Groq: ' . $curlError];
            }
            if ($httpCode !== 200) {
                $data = json_decode($response, true);
                $msg = $data['error']['message'] ?? "HTTP $httpCode";
                if ($httpCode === 413 || stripos($msg, 'entity too large') !== false) {
                    $size = is_file($tempFile) ? filesize($tempFile) : strlen($fileData);
                    $sizeMB = round($size / (1048576), 1);
                    return ['success' => false, 'error' => "File terlalu besar ({$sizeMB}MB). Groq mendukung maksimal 25MB. Silakan kompres atau potong audio menjadi lebih kecil."];
                }
                return ['success' => false, 'error' => 'Groq error: ' . $msg];
            }
            $data = json_decode($response, true);
            return ['success' => true, 'result' => $data['text'] ?? '', 'usage' => ['totalTokenCount' => 0]];
        }

        $requestedModel = $payload['model'] ?? '';
        $modelsToTry = [];
        if (is_string($requestedModel) && $requestedModel !== '') {
            $modelsToTry[] = $requestedModel;
        }
        foreach (groq_chat_models() as $gm) {
            if (!in_array($gm, $modelsToTry, true)) {
                $modelsToTry[] = $gm;
            }
        }

        $lastErr = '';
        foreach ($modelsToTry as $tryModel) {
            $tryPayload = $payload;
            $tryPayload['model'] = $tryModel;
            $tryPayload['max_tokens'] = min($tryPayload['max_tokens'] ?? 8192, 16384);

            $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($tryPayload),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
                CURLOPT_TIMEOUT => 180,
            ] + _getSslOptions());
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            if ($curlError) {
                return ['success' => false, 'error' => 'Gagal hubungi Groq: ' . $curlError];
            }
            if ($httpCode === 200) {
                $data = json_decode($response, true);
                if (!isset($data['choices'][0]['message']['content'])) {
                    return ['success' => false, 'error' => 'Response tidak valid dari Groq'];
                }
                $content = $data['choices'][0]['message']['content'];
                if (trim((string)$content) === '') {
                    $reason = $data['usage']['completion_tokens_details']['reasoning_tokens'] ?? 0;
                    $lastErr = "model `$tryModel`: content kosong (reasoning_tokens=$reason, max_tokens=" . ($tryPayload['max_tokens'] ?? '?') . ")";
                    error_log("Groq empty content on $tryModel — $lastErr");
                    continue;
                }
                $usage = $data['usage'] ?? [];
                return [
                    'success' => true,
                    'result' => $content,
                    'usage' => [
                        'promptTokenCount' => $usage['prompt_tokens'] ?? 0,
                        'candidatesTokenCount' => $usage['completion_tokens'] ?? 0,
                        'totalTokenCount' => $usage['total_tokens'] ?? 0,
                    ]
                ];
            }

            $data = json_decode($response, true);
            $msg = $data['error']['message'] ?? "HTTP $httpCode";
            $lastErr = "model `$tryModel`: " . $msg;
            error_log("Groq model fail ($httpCode / $tryModel): $msg");

            if ($httpCode === 429 || stripos($msg, 'rate limit') !== false || stripos($msg, '429') !== false) {
                $waitSec = 2;
                if (preg_match('/try again in ([0-9.]+)s/i', $msg, $wm)) {
                    $waitSec = min((float)$wm[1], 8.0);
                }
                error_log("Groq rate limited on $tryModel — wait {$waitSec}s and retry once");
                usleep((int)($waitSec * 1000000));

                $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($tryPayload),
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
                    CURLOPT_TIMEOUT => 180,
                ] + _getSslOptions());
                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_error($ch);
                curl_close($ch);
                if ($curlError) {
                    return ['success' => false, 'error' => 'Gagal hubungi Groq: ' . $curlError];
                }
                if ($httpCode === 200) {
                    $data = json_decode($response, true);
                    if (isset($data['choices'][0]['message']['content'])) {
                        $usage = $data['usage'] ?? [];
                        return [
                            'success' => true,
                            'result' => $data['choices'][0]['message']['content'],
                            'usage' => [
                                'promptTokenCount' => $usage['prompt_tokens'] ?? 0,
                                'candidatesTokenCount' => $usage['completion_tokens'] ?? 0,
                                'totalTokenCount' => $usage['total_tokens'] ?? 0,
                            ]
                        ];
                    }
                }
                $data = json_decode($response, true);
                $msg = $data['error']['message'] ?? "HTTP $httpCode";
                $lastErr = "model `$tryModel`: " . $msg;
                error_log("Groq rate-limit retry fail ($httpCode / $tryModel): $msg");
            }

            if (!is_groq_model_error($msg) && $httpCode !== 404 && $httpCode !== 400 && $httpCode !== 429) {
                return ['success' => false, 'error' => 'Groq error: ' . $msg];
            }
        }

        return ['success' => false, 'error' => 'Groq error: ' . $lastErr];
    }
}

if (!function_exists('callOpenAI')) {
    /**
     * Call OpenAI API (chat or transcription).
     *
     * @param string $apiKey   OpenAI API key.
     * @param array  $payload  Request payload.
     * @param bool   $isTranscription Whether this is a transcription request.
     * @param mixed  $fileData   File path or raw file data for transcription.
     * @param string $fileName   Uploaded file name.
     * @param string $mimeType   MIME type of the file.
     * @return array|null API response or null on failure.
     */
    function callOpenAI($apiKey, $payload, $isTranscription = false, $fileData = null, $fileName = 'audio.mp3', $mimeType = 'audio/mpeg') {
        if ($isTranscription && $fileData) {
            if (is_string($fileData) && is_file($fileData)) {
                $tempFile = $fileData;
                $ownsTempFile = false;
            } else {
                $tempFile = tempnam(sys_get_temp_dir(), 'audio_');
                file_put_contents($tempFile, $fileData);
                $ownsTempFile = true;
            }

            $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
            $postFields = [
                'file' => new CURLFile($tempFile, $mimeType, $fileName),
                'model' => 'whisper-1',
                'language' => 'id',
            ];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postFields,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
                CURLOPT_TIMEOUT => 300,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            if ($ownsTempFile) @unlink($tempFile);

            if ($curlError) {
                return ['success' => false, 'error' => 'Gagal hubungi OpenAI: ' . $curlError];
            }
            if ($httpCode !== 200) {
                $data = json_decode($response, true);
                $msg = $data['error']['message'] ?? "HTTP $httpCode";
                return ['success' => false, 'error' => 'OpenAI error: ' . $msg];
            }
            $data = json_decode($response, true);
            return ['success' => true, 'result' => $data['text'] ?? '', 'usage' => ['totalTokenCount' => 0]];
        }

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_TIMEOUT => 300,
        ] + _getSslOptions());
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($curlError) {
            return ['success' => false, 'error' => 'Gagal hubungi OpenAI: ' . $curlError];
        }
        if ($httpCode !== 200) {
            $data = json_decode($response, true);
            $msg = $data['error']['message'] ?? "HTTP $httpCode";
            return ['success' => false, 'error' => 'OpenAI error: ' . $msg];
        }
        $data = json_decode($response, true);
        if (!isset($data['choices'][0]['message']['content'])) {
            return ['success' => false, 'error' => 'Response tidak valid dari OpenAI'];
        }
        $usage = $data['usage'] ?? [];
        return [
            'success' => true,
            'result' => $data['choices'][0]['message']['content'],
            'usage' => [
                'promptTokenCount' => $usage['prompt_tokens'] ?? 0,
                'candidatesTokenCount' => $usage['completion_tokens'] ?? 0,
                'totalTokenCount' => $usage['total_tokens'] ?? 0,
            ]
        ];
    }
}

if (!function_exists('callTogether')) {
    /**
     * Call Together AI chat completions.
     *
     * @param string $apiKey  Together AI API key.
     * @param array  $payload Request payload.
     * @return array|null API response or null on failure.
     */
    function callTogether($apiKey, $payload) {
        $ch = curl_init('https://api.together.xyz/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
            CURLOPT_TIMEOUT => 300,
        ] + _getSslOptions());
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($curlError) {
            return ['success' => false, 'error' => 'Gagal hubungi Together: ' . $curlError];
        }
        if ($httpCode !== 200) {
            $data = json_decode($response, true);
            $msg = $data['error']['message'] ?? "HTTP $httpCode";
            return ['success' => false, 'error' => 'Together error: ' . $msg];
        }
        $data = json_decode($response, true);
        if (!isset($data['choices'][0]['message']['content'])) {
            return ['success' => false, 'error' => 'Response tidak valid dari Together'];
        }
        $usage = $data['usage'] ?? [];
        return [
            'success' => true,
            'result' => $data['choices'][0]['message']['content'],
            'usage' => [
                'promptTokenCount' => $usage['prompt_tokens'] ?? 0,
                'candidatesTokenCount' => $usage['completion_tokens'] ?? 0,
                'totalTokenCount' => $usage['total_tokens'] ?? 0,
            ]
        ];
    }
}

if (!function_exists('callDeepgram')) {
    /**
     * Call Deepgram transcription API.
     *
     * @param string $apiKey   Deepgram API key.
     * @param mixed  $fileData File path or raw audio data.
     * @param string $fileName Uploaded file name.
     * @param string $mimeType MIME type of the audio.
     * @return array|null Transcription result or null on failure.
     */
    function callDeepgram($apiKey, $fileData, $fileName = 'audio.mp3', $mimeType = 'audio/mpeg') {
        $fp = null;
        if (is_string($fileData) && is_file($fileData)) {
            $fp = fopen($fileData, 'rb');
            $fileSize = filesize($fileData);
            $rawBytes = null;
        } else {
            $fp = null;
            $fileSize = strlen($fileData);
            $rawBytes = $fileData;
        }

        $deepgramMime = $mimeType;
        $mimeMap = [
            'audio/x-m4a' => 'audio/mp4',
            'audio/m4a' => 'audio/mp4',
            'audio/x-wav' => 'audio/wav',
            'application/mp4' => 'video/mp4'
        ];
        if (isset($mimeMap[$deepgramMime])) $deepgramMime = $mimeMap[$deepgramMime];

        $url = 'https://api.deepgram.com/v1/listen?model=nova-3&language=id&smart_format=true&diarize=true&paragraphs=true';
        $ch = curl_init($url);
        if ($fp) {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_PUT => true,
                CURLOPT_INFILE => $fp,
                CURLOPT_INFILESIZE => $fileSize,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Token ' . $apiKey,
                    'Content-Type: ' . $deepgramMime,
                ],
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 30,
            ] + _getSslOptions());
        } else {
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $rawBytes,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Token ' . $apiKey,
                    'Content-Type: ' . $deepgramMime,
                ],
                CURLOPT_TIMEOUT => 300,
                CURLOPT_CONNECTTIMEOUT => 30,
            ] + _getSslOptions());
        }
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        $curlErrno = curl_errno($ch);
        curl_close($ch);
        if ($fp) fclose($fp);

        if ($curlError) {
            error_log("Deepgram curl error [$curlErrno]: $curlError");
            return ['success' => false, 'error' => 'Gagal hubungi Deepgram: ' . $curlError];
        }
        if (empty($response)) {
            error_log("Deepgram: empty response, HTTP code=$httpCode");
            return ['success' => false, 'error' => 'Deepgram mengembalikan respons kosong.'];
        }
        if ($httpCode !== 200 && $httpCode !== 201) {
            $data = json_decode($response, true);
            $msg = $data['error']['message'] ?? $data['err_msg'] ?? "HTTP $httpCode";
            return ['success' => false, 'error' => 'Deepgram error: ' . $msg];
        }
        $data = json_decode($response, true);
        if (!is_array($data)) {
            error_log("Deepgram: invalid JSON response, raw=" . substr($response, 0, 200));
            return ['success' => false, 'error' => 'Deepgram mengembalikan data tidak valid.'];
        }
        $transcript = $data['results']['channels'][0]['alternatives'][0]['transcript'] ?? '';
        if (empty($transcript)) {
            return ['success' => false, 'error' => 'Deepgram tidak menghasilkan transkripsi. Pastikan file audio jelas.'];
        }
        return [
            'success' => true,
            'result' => $transcript,
            'usage' => ['totalTokenCount' => 0]
        ];
    }
}

if (!function_exists('callAI')) {
    /**
     * Dispatcher: route a request to the correct provider.
     *
     * @param string $provider   Provider key (gemini/groq/openai/together/deepgram).
     * @param mixed  $conn       DB connection (for key lookup).
     * @param array  $payload    Request payload.
     * @param bool   $isTranscription Whether this is a transcription request.
     * @param mixed  $fileData   File path or raw data for transcription.
     * @param string $fileName   Uploaded file name.
     * @param string $mimeType   MIME type of the file.
     * @return array|null API response or null on failure.
     */
    function callAI($provider, $conn, $payload, $isTranscription = false, $fileData = null, $fileName = 'audio.mp3', $mimeType = 'audio/mpeg') {
        $apiKeyMap = [
            'gemini' => 'gemini_api_key',
            'groq' => 'groq_api_key',
            'openai' => 'openai_api_key',
            'together' => 'together_api_key',
            'deepgram' => 'deepgram_api_key',
        ];
        $settingKey = $apiKeyMap[$provider] ?? 'gemini_api_key';
        $apiKey = getSetting($conn, $settingKey, '');
        if (empty($apiKey)) {
            $providerName = ucfirst($provider);
            return ['success' => false, 'error' => "API Key $providerName belum diatur. Silakan atur di Pengaturan → AI Provider."];
        }

        switch ($provider) {
            case 'gemini':
                if ($isTranscription && $fileData) {
                    $geminiMime = $mimeType;
                    $mimeMap = ['audio/x-m4a' => 'audio/mp4', 'audio/m4a' => 'audio/mp4', 'audio/x-wav' => 'audio/wav', 'application/mp4' => 'video/mp4'];
                    if (isset($mimeMap[$geminiMime])) $geminiMime = $mimeMap[$geminiMime];
                    $payload = [
                        'contents' => [['parts' => [
                            ['inlineData' => ['mimeType' => $geminiMime, 'data' => base64_encode($fileData)]],
                            ['text' => $payload['prompt'] ?? 'Transkripsikan audio ini secara lengkap dalam bahasa Indonesia.']
                        ]]],
                        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 8192, 'topP' => 0.8, 'topK' => 40]
                    ];
                }
                return callGemini($apiKey, $payload);

            case 'groq':
                if ($isTranscription && $fileData) {
                    return callGroq($apiKey, [], true, $fileData, $fileName, $mimeType);
                }
                return callGroq($apiKey, $payload);

            case 'openai':
                if ($isTranscription && $fileData) {
                    return callOpenAI($apiKey, [], true, $fileData, $fileName, $mimeType);
                }
                return callOpenAI($apiKey, $payload);

            case 'together':
                return callTogether($apiKey, $payload);

            case 'deepgram':
                if ($isTranscription && $fileData) {
                    return callDeepgram($apiKey, $fileData, $fileName, $mimeType);
                }
                return ['success' => false, 'error' => 'Deepgram hanya untuk transkripsi audio. Gunakan provider lain untuk rangkum/notulen.'];

            default:
                return ['success' => false, 'error' => 'Provider tidak dikenali: ' . $provider];
        }
    }
}

if (!function_exists('callAIWithFallback')) {
    function callAIWithFallback($primaryProvider, $conn, $payload, $isTranscription = false, $fileData = null, $fileName = 'audio.mp3', $mimeType = 'audio/mpeg') {
        $fallbackOrder = [
            'gemini'   => ['together', 'groq', 'openai'],
            'groq'     => ['together', 'gemini', 'openai'],
            'together' => ['groq', 'gemini', 'openai'],
            'deepgram' => ['groq', 'together', 'openai'],
            'openai'   => ['together', 'groq', 'gemini'],
        ];

        $providers = array_merge([$primaryProvider], $fallbackOrder[$primaryProvider] ?? ['gemini', 'groq']);
        $lastError = '';

        foreach ($providers as $provider) {
            $apiKeyMap = [
                'gemini' => 'gemini_api_key',
                'groq' => 'groq_api_key',
                'openai' => 'openai_api_key',
                'together' => 'together_api_key',
                'deepgram' => 'deepgram_api_key',
            ];
            $key = getSetting($conn, $apiKeyMap[$provider] ?? '', '');
            if (empty($key)) continue;

            error_log("Trying provider: $provider");
            $result = callAI($provider, $conn, $payload, $isTranscription, $fileData, $fileName, $mimeType);

            if ($result['success']) {
                if ($provider !== $primaryProvider) {
                    $result['fallback'] = $provider;
                    error_log("Fallback: $primaryProvider → $provider");
                }
                return $result;
            }

            $lastError = $result['error'];

            $isRetryable = (strpos($lastError, 'Rate limit') !== false ||
                            strpos($lastError, '429') !== false ||
                            strpos($lastError, 'does not exist') !== false ||
                            strpos($lastError, 'do not have access') !== false ||
                            strpos($lastError, 'model_not_found') !== false ||
                            strpos($lastError, 'decommissioned') !== false ||
                            strpos($lastError, 'invalid model') !== false ||
                            strpos($lastError, 'not supported') !== false ||
                            strpos($lastError, 'insufficient') !== false ||
                            strpos($lastError, 'hanya untuk transkripsi') !== false);
            if (!$isRetryable) {
                return $result;
            }

            error_log("Provider $provider failed: $lastError — trying next...");
        }

        return ['success' => false, 'error' => 'Semua provider gagal. Error terakhir: ' . $lastError];
    }
}