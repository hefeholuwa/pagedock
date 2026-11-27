<?php
/**
 * Test Suite for Editor Pro BYOK AI Proxy & Route
 */

require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkEditorPro(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

echo "=== Testing Editor Pro AI Proxy ===\n\n";

// 1. Unit tests for AiProxy::generate validation
$resMissingKey = AiProxy::generate([
    'provider' => 'openai',
    'api_key' => '   ',
    'prompt' => 'Make the hero blue',
    'html' => '<h1>Hello</h1>',
]);
checkEditorPro(
    'AiProxy::generate rejects missing api_key with 400',
    ($resMissingKey['success'] ?? true) === false && ($resMissingKey['status'] ?? 0) === 400
);

$resMissingPrompt = AiProxy::generate([
    'provider' => 'openai',
    'api_key' => 'sk-test-123',
    'prompt' => '',
    'html' => '<h1>Hello</h1>',
]);
checkEditorPro(
    'AiProxy::generate rejects missing prompt with 400',
    ($resMissingPrompt['success'] ?? true) === false && ($resMissingPrompt['status'] ?? 0) === 400
);

$resBadProvider = AiProxy::generate([
    'provider' => 'unknown-llm',
    'api_key' => 'sk-test-123',
    'prompt' => 'Make it pop',
]);
checkEditorPro(
    'AiProxy::generate rejects unsupported provider with 400',
    ($resBadProvider['success'] ?? true) === false && ($resBadProvider['status'] ?? 0) === 400
);

// 2. Unit tests for OpenAI, Anthropic, and Gemini payload & response parsing (mocked transport)
$captured = [];
$mockOpenAi = function (string $url, array $headers, array $payload) use (&$captured): array {
    $captured['openai'] = compact('url', 'headers', 'payload');
    return [
        'status' => 200,
        'body' => json_encode([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'html' => '<h1 style="color:blue">Hello</h1>',
                        'summary' => 'Changed heading color to blue.',
                    ]),
                ],
            ]],
        ]),
    ];
};
$resOpenAi = AiProxy::generate([
    'provider' => 'openai',
    'api_key' => 'sk-test-openai',
    'model' => 'gpt-4o',
    'prompt' => 'Make heading blue',
    'html' => '<h1>Hello</h1>',
    'selected_html' => '<h1>Hello</h1>',
], $mockOpenAi);
checkEditorPro(
    'AiProxy::generate handles OpenAI response',
    ($resOpenAi['success'] ?? false) === true
    && ($resOpenAi['html'] ?? '') === '<h1 style="color:blue">Hello</h1>'
    && ($resOpenAi['summary'] ?? '') === 'Changed heading color to blue.'
    && str_contains($captured['openai']['url'] ?? '', 'api.openai.com/v1/chat/completions')
);

$mockAnthropic = function (string $url, array $headers, array $payload) use (&$captured): array {
    $captured['anthropic'] = compact('url', 'headers', 'payload');
    return [
        'status' => 200,
        'body' => json_encode([
            'content' => [[
                'text' => "```json\n" . json_encode([
                    'html' => '<section>Updated</section>',
                    'summary' => 'Updated section text.',
                ]) . "\n```",
            ]],
        ]),
    ];
};
$resAnthropic = AiProxy::generate([
    'provider' => 'anthropic',
    'api_key' => 'sk-ant-test',
    'prompt' => 'Update section',
    'html' => '<section>Old</section>',
], $mockAnthropic);
checkEditorPro(
    'AiProxy::generate handles Anthropic response',
    ($resAnthropic['success'] ?? false) === true
    && ($resAnthropic['html'] ?? '') === '<section>Updated</section>'
    && ($resAnthropic['summary'] ?? '') === 'Updated section text.'
    && str_contains($captured['anthropic']['url'] ?? '', 'api.anthropic.com/v1/messages')
);

$mockGemini = function (string $url, array $headers, array $payload) use (&$captured): array {
    $captured['gemini'] = compact('url', 'headers', 'payload');
    return [
        'status' => 200,
        'body' => json_encode([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'html' => '<div>Gemini</div>',
                            'summary' => 'Updated div with Gemini.',
                        ]),
                    ]],
                ],
            ]],
        ]),
    ];
};
$resGemini = AiProxy::generate([
    'provider' => 'gemini',
    'api_key' => 'AIza-test-key',
    'prompt' => 'Change text to Gemini',
    'html' => '<div>Old</div>',
], $mockGemini);
checkEditorPro(
    'AiProxy::generate handles Google Gemini response',
    ($resGemini['success'] ?? false) === true
    && ($resGemini['html'] ?? '') === '<div>Gemini</div>'
    && ($resGemini['summary'] ?? '') === 'Updated div with Gemini.'
    && str_contains($captured['gemini']['url'] ?? '', 'generativelanguage.googleapis.com/v1beta/models/')
);

// 3. HTTP route tests for POST /api/editor/{slug}/ai
$slug = 'editor-pro-' . time() . '-' . bin2hex(random_bytes(2));

// 3a. Unauthenticated request returns 401
$ch = curl_init("{$baseUrl}/api/editor/{$slug}/ai");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['provider' => 'openai', 'api_key' => 'sk-1', 'prompt' => 'hi']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$unauthBody = json_decode((string)curl_exec($ch), true);
$unauthCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkEditorPro(
    'POST /api/editor/{slug}/ai requires auth (401)',
    $unauthCode === 401 && ($unauthBody['auth_required'] ?? false) === true,
    "got HTTP {$unauthCode}"
);

// 3b. Register user & create owned site
$email = 'editor-pro-' . time() . '@example.com';
$cookieFile = tempnam(sys_get_temp_dir(), 'pd_ep_');
$ch = curl_init("{$baseUrl}/register");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'name' => 'Editor Pro Tester',
    'email' => $email,
    'password' => 'Pass1234!',
]));
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);

$ch = curl_init("{$baseUrl}/api/paste");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'slug' => $slug,
    'title' => 'Editor Pro Test',
    'html' => '<!DOCTYPE html><html><body><h1>Test</h1></body></html>',
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$createResp = json_decode((string)curl_exec($ch), true);
checkEditorPro('Created owned test site via /api/paste', ($createResp['success'] ?? false) === true);

// 3c. Missing api_key returns 400
$ch = curl_init("{$baseUrl}/api/editor/{$slug}/ai");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'provider' => 'openai',
    'api_key' => '',
    'prompt' => 'Make it dark mode',
    'html' => '<h1>Test</h1>',
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$noKeyBody = json_decode((string)curl_exec($ch), true);
$noKeyCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkEditorPro(
    'POST /api/editor/{slug}/ai returns 400 when api_key is missing',
    $noKeyCode === 400 && ($noKeyBody['success'] ?? true) === false,
    "got HTTP {$noKeyCode}"
);

// 3d. Missing prompt returns 400
$ch = curl_init("{$baseUrl}/api/editor/{$slug}/ai");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'provider' => 'anthropic',
    'api_key' => 'sk-ant-test',
    'prompt' => '',
    'html' => '<h1>Test</h1>',
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$noPromptBody = json_decode((string)curl_exec($ch), true);
$noPromptCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkEditorPro(
    'POST /api/editor/{slug}/ai returns 400 when prompt is missing',
    $noPromptCode === 400 && ($noPromptBody['success'] ?? true) === false,
    "got HTTP {$noPromptCode}"
);

// 3e. Unknown site returns 403
$ch = curl_init("{$baseUrl}/api/editor/non-existent-site-xyz/ai");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'provider' => 'openai',
    'api_key' => 'sk-test',
    'prompt' => 'Hello',
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
$unauthSiteCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkEditorPro(
    'POST /api/editor/{slug}/ai returns 403 for unowned/nonexistent site',
    $unauthSiteCode === 403,
    "got HTTP {$unauthSiteCode}"
);

// Cleanup
@unlink($cookieFile);
$db = Database::getConnection();
$db->prepare("DELETE FROM sites WHERE slug = ?")->execute([$slug]);
$db->prepare("DELETE FROM users WHERE email = ?")->execute([$email]);
$siteDir = SITES_DIR . '/' . $slug;
if (is_dir($siteDir)) {
    exec("rm -rf " . escapeshellarg($siteDir));
}
checkEditorPro('Cleaned up test site and user', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
