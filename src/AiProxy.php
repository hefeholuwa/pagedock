<?php

/**
 * PageDock AI Proxy (BYOK)
 *
 * Proxies AI editing requests from the PageDock Editor to OpenAI, Anthropic,
 * or Google Gemini using the user's own API key (never stored server-side).
 */
class AiProxy {

    private const DEFAULT_MODELS = [
        'openai' => 'gpt-4o-mini',
        'anthropic' => 'claude-3-5-sonnet-latest',
        'gemini' => 'gemini-2.0-flash',
    ];

    /**
     * Validate request input and generate updated HTML via the selected AI provider.
     *
     * @param array $input Expected keys: provider, api_key, model, prompt, html, selected_html
     * @param callable|null $httpClient Optional transport for testing: fn(string $url, array $headers, array $payload): array{status: int, body: string, error?: string}
     * @return array{success: bool, html?: string, summary?: string, error?: string, status?: int}
     */
    public static function generate(array $input, ?callable $httpClient = null): array {
        $provider = self::normalizeProvider((string)($input['provider'] ?? 'openai'));
        if (!isset(self::DEFAULT_MODELS[$provider])) {
            return [
                'success' => false,
                'error' => 'Unsupported AI provider. Supported providers: openai, anthropic, gemini.',
                'status' => 400,
            ];
        }

        $apiKey = trim((string)($input['api_key'] ?? ''));
        if ($apiKey === '') {
            return [
                'success' => false,
                'error' => 'API key is required.',
                'status' => 400,
            ];
        }

        $prompt = trim((string)($input['prompt'] ?? ''));
        if ($prompt === '') {
            return [
                'success' => false,
                'error' => 'Prompt is required.',
                'status' => 400,
            ];
        }

        $model = trim((string)($input['model'] ?? ''));
        if ($model === '') {
            $model = self::DEFAULT_MODELS[$provider];
        }

        $html = (string)($input['html'] ?? '');
        $selectedHtml = (string)($input['selected_html'] ?? '');

        [$systemPrompt, $userPrompt] = self::buildPrompts($prompt, $html, $selectedHtml);
        $request = self::buildProviderRequest($provider, $apiKey, $model, $systemPrompt, $userPrompt);

        $response = $httpClient
            ? $httpClient($request['url'], $request['headers'], $request['payload'])
            : self::postJson($request['url'], $request['headers'], $request['payload']);

        if (!empty($response['error'])) {
            return [
                'success' => false,
                'error' => 'AI provider request failed: ' . $response['error'],
                'status' => 502,
            ];
        }

        $httpCode = (int)($response['status'] ?? 0);
        $decoded = json_decode((string)($response['body'] ?? ''), true);

        if ($httpCode < 200 || $httpCode >= 300) {
            $errMsg = self::extractProviderError($decoded, $httpCode);
            return [
                'success' => false,
                'error' => $errMsg,
                'status' => ($httpCode >= 400 && $httpCode < 500) ? $httpCode : 502,
            ];
        }

        if (!is_array($decoded)) {
            return [
                'success' => false,
                'error' => 'AI provider returned invalid JSON.',
                'status' => 502,
            ];
        }

        $text = self::extractProviderText($provider, $decoded);
        if (trim($text) === '') {
            return [
                'success' => false,
                'error' => 'AI provider returned an empty response.',
                'status' => 502,
            ];
        }

        $parsed = self::parseModelOutput($text);
        return [
            'success' => true,
            'html' => $parsed['html'],
            'summary' => $parsed['summary'],
        ];
    }

    private static function normalizeProvider(string $provider): string {
        $p = strtolower(trim($provider));
        return match ($p) {
            'google', 'google-gemini' => 'gemini',
            default => $p,
        };
    }

    private static function buildPrompts(string $prompt, string $html, string $selectedHtml): array {
        $systemPrompt = implode("\n", [
            'You are an expert web designer and front-end developer editing an HTML page in PageDock.',
            'Apply the user\'s requested change cleanly while preserving existing styles, structure, and scripts unless asked to modify them.',
            'Return ONLY a valid JSON object with two string keys:',
            '- "html": the complete updated HTML (or updated selected HTML fragment if a selection was targeted).',
            '- "summary": a concise one-sentence summary of the changes made.',
            'Do not include markdown code fences or extra commentary outside the JSON object.',
        ]);

        $parts = ["User request:\n{$prompt}"];
        if (trim($selectedHtml) !== '') {
            $parts[] = "Selected HTML element/fragment:\n{$selectedHtml}";
        }
        if (trim($html) !== '') {
            $parts[] = "Current full HTML:\n{$html}";
        }

        return [$systemPrompt, implode("\n\n", $parts)];
    }

    private static function buildProviderRequest(
        string $provider,
        string $apiKey,
        string $model,
        string $systemPrompt,
        string $userPrompt
    ): array {
        if ($provider === 'openai') {
            return [
                'url' => 'https://api.openai.com/v1/chat/completions',
                'headers' => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ],
                'payload' => [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'temperature' => 0.3,
                ],
            ];
        }

        if ($provider === 'anthropic') {
            return [
                'url' => 'https://api.anthropic.com/v1/messages',
                'headers' => [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'anthropic-version: 2023-06-01',
                ],
                'payload' => [
                    'model' => $model,
                    'max_tokens' => 8192,
                    'system' => $systemPrompt,
                    'messages' => [
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                ],
            ];
        }

        return [
            'url' => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . urlencode($apiKey),
            'headers' => [
                'Content-Type: application/json',
            ],
            'payload' => [
                'systemInstruction' => [
                    'parts' => [['text' => $systemPrompt]],
                ],
                'contents' => [
                    [
                        'role' => 'user',
                        'parts' => [['text' => $userPrompt]],
                    ],
                ],
                'generationConfig' => [
                    'temperature' => 0.3,
                    'responseMimeType' => 'application/json',
                ],
            ],
        ];
    }

    private static function extractProviderText(string $provider, array $decoded): string {
        return match ($provider) {
            'openai' => (string)($decoded['choices'][0]['message']['content'] ?? ''),
            'anthropic' => (string)($decoded['content'][0]['text'] ?? ''),
            'gemini' => (string)($decoded['candidates'][0]['content']['parts'][0]['text'] ?? ''),
            default => '',
        };
    }

    private static function extractProviderError($decoded, int $httpCode): string {
        if (is_array($decoded)) {
            if (!empty($decoded['error']['message'])) {
                return (string)$decoded['error']['message'];
            }
            if (!empty($decoded['message'])) {
                return (string)$decoded['message'];
            }
        }
        return "AI provider returned HTTP {$httpCode}.";
    }

    private static function parseModelOutput(string $text): array {
        $cleaned = trim($text);
        if (preg_match('/^```(?:json|html)?\s*\R(.*?)\R```$/is', $cleaned, $m)) {
            $cleaned = trim($m[1]);
        }

        $json = json_decode($cleaned, true);
        if (is_array($json) && isset($json['html']) && is_string($json['html'])) {
            $summary = isset($json['summary']) && is_string($json['summary']) && trim($json['summary']) !== ''
                ? trim($json['summary'])
                : 'Applied AI edits.';
            return [
                'html' => $json['html'],
                'summary' => $summary,
            ];
        }

        return [
            'html' => $cleaned,
            'summary' => 'Applied AI edits.',
        ];
    }

    private static function postJson(string $url, array $headers, array $payload): array {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);

        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            return ['status' => 0, 'body' => '', 'error' => $err ?: 'cURL error'];
        }

        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return ['status' => $status, 'body' => (string)$body];
    }
}
