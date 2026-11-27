<?php
$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkAuthGate(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$endpoints = [
    ['POST /api/paste', '/api/paste', ['html' => '<h1>Hi</h1>']],
    ['POST /api/upload', '/api/upload', []],
    ['POST /api/import-url', '/api/import-url', ['url' => 'https://example.com']],
    ['POST /api/templates/{slug}/use', '/api/templates/savora-modern-dining/use', []],
    ['POST /api/editor/{slug}', '/api/editor/nonexistent', ['html' => '<h1>Hi</h1>']],
];

foreach ($endpoints as [$label, $path, $body]) {
    $ch = curl_init($baseUrl . $path);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $resp = json_decode(curl_exec($ch), true);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    checkAuthGate("$label blocks guest with 401 auth_required", $code === 401 && ($resp['auth_required'] ?? false) === true, "HTTP $code");
}

// Verify authenticated user CAN still deploy via session cookie
$email = 'auth-gate-' . time() . '@example.com';
$cookieFile = tempnam(sys_get_temp_dir(), 'pd_ag_');
$ch = curl_init($baseUrl . '/register');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['name' => 'Gate Tester', 'email' => $email, 'password' => 'Pass1234!']));
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);

$slug = 'auth-gate-site-' . time();
$ch = curl_init($baseUrl . '/api/paste');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['html' => '<h1>Authed</h1>', 'title' => 'Authed Site', 'slug' => $slug]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$pasteResp = json_decode(curl_exec($ch), true);
$pasteCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkAuthGate('Authenticated user can deploy via POST /api/paste (200)', $pasteCode === 200 && ($pasteResp['success'] ?? false) === true, "HTTP $pasteCode");

@unlink($cookieFile);
require_once __DIR__ . '/../config/config.php';
SiteManager::deleteSite($slug);
$db = Database::getConnection();
$stmt = $db->prepare("DELETE FROM users WHERE email = ?");
$stmt->execute([$email]);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
