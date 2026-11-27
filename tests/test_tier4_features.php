<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkT4(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

// 1. hide_badge toggle
$slug = 'tier4-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Badge Test</h1></body></html>', 'Badge Test', $slug);
checkT4('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

$htmlWithBadge = file_get_contents("{$baseUrl}/s/{$slug}/");
checkT4('Default site renders pagedock-badge', strpos($htmlWithBadge, 'id="pagedock-badge"') !== false);

SiteManager::updateSiteSettings($siteId, ['hide_badge' => 1]);
$htmlNoBadge = file_get_contents("{$baseUrl}/s/{$slug}/");
checkT4('hide_badge=1 hides pagedock-badge', strpos($htmlNoBadge, 'id="pagedock-badge"') === false);

// 2. Clipboard API (requires auth)
$ch = curl_init("{$baseUrl}/api/clipboard");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
checkT4('GET /api/clipboard requires auth (401)', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 401);

$email = 'clip-t4-' . time() . '@example.com';
$cookieFile = tempnam(sys_get_temp_dir(), 'pd_clip_');
$ch = curl_init("{$baseUrl}/register");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(['name' => 'Clip Tester', 'email' => $email, 'password' => 'Pass1234!']));
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);

$ch = curl_init("{$baseUrl}/api/clipboard");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['title' => 'Nav Snippet', 'content' => '<nav>Hello</nav>']));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$cResp = json_decode(curl_exec($ch), true);
checkT4('POST /api/clipboard saves snippet', ($cResp['success'] ?? false) === true);
$clipId = (int)($cResp['id'] ?? 0);

$ch = curl_init("{$baseUrl}/api/clipboard");
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$listResp = json_decode(curl_exec($ch), true);
checkT4('GET /api/clipboard lists saved snippet', count($listResp['items'] ?? []) === 1);

$ch = curl_init("{$baseUrl}/api/clipboard/{$clipId}/delete");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$delResp = json_decode(curl_exec($ch), true);
checkT4('POST /api/clipboard/{id}/delete removes snippet', ($delResp['success'] ?? false) === true);

// 3. WordPress to HTML page
$ch = curl_init("{$baseUrl}/wordpress-to-html");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$wpHtml = curl_exec($ch);
checkT4('GET /wordpress-to-html returns 200', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && strpos($wpHtml, 'WordPress to Static HTML') !== false);

@unlink($cookieFile);
SiteManager::deleteSite($slug);
$db = Database::getConnection();
$db->prepare("DELETE FROM users WHERE email = ?")->execute([$email]);
checkT4('Cleaned up test site and user', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
