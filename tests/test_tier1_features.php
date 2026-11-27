<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkT1(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$slug = 'tier1-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Tier 1 Live</h1></body></html>', 'Tier 1 Site', $slug);
checkT1('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 1. Unpublish & Republish
SiteManager::setPublished($siteId, false);
$ch = curl_init("{$baseUrl}/s/{$slug}/");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$unpubBody = curl_exec($ch);
$unpubCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkT1('Unpublished site returns 404 Site Unpublished', $unpubCode === 404 && strpos($unpubBody, 'Site Unpublished') !== false, "HTTP $unpubCode");

SiteManager::setPublished($siteId, true);
$pubBody = file_get_contents("{$baseUrl}/s/{$slug}/");
checkT1('Republished site serves live HTML', strpos($pubBody, 'Tier 1 Live') !== false);

// 2. Site Keys & Secure Calls interpolation
$kRes = SecretsManager::setKey($siteId, 'API_TOKEN', 'secret_123456', true);
checkT1('Saved secret key', ($kRes['success'] ?? false) === true);
$masked = SecretsManager::listKeys($siteId, true);
checkT1('Secret key is masked in listKeys(true)', empty($masked[0]['key_value']) && !empty($masked[0]['key_value_masked']));

$cRes = SecretsManager::setCall($siteId, [
    'call_name' => 'ping_hook',
    'target_url' => 'https://example.com/hook',
    'method' => 'POST',
    'headers' => ['Authorization' => 'Bearer {{key:API_TOKEN}}'],
    'body_template' => '{"msg":"{{input.hello}}"}',
]);
checkT1('Saved secure call config', ($cRes['success'] ?? false) === true);
$interp = SecretsManager::interpolate('Bearer {{key:API_TOKEN}} / {{input.hello}}', ['API_TOKEN' => 'secret_123456'], ['hello' => 'world']);
checkT1('Interpolates {{key:...}} and {{input....}}', $interp === 'Bearer secret_123456 / world');
checkT1('Deletes secure call', SecretsManager::deleteCall($siteId, 'ping_hook'));
checkT1('Deletes key', SecretsManager::deleteKey($siteId, 'API_TOKEN'));

// 3. UrlImporter SSRF validation
checkT1('UrlImporter blocks localhost', UrlImporter::validatePublicUrl('http://localhost:8080') === null);
checkT1('UrlImporter blocks 127.0.0.1', UrlImporter::validatePublicUrl('http://127.0.0.1/admin') === null);
checkT1('UrlImporter blocks private IP 192.168.1.1', UrlImporter::validatePublicUrl('http://192.168.1.1') === null);
checkT1('UrlImporter accepts public HTTPS URL', UrlImporter::validatePublicUrl('https://example.com') !== null);

// 4. MediaManager upload & delete
$db = Database::getConnection();
$db->exec("INSERT OR IGNORE INTO users (id, email, password_hash, name) VALUES (999999, 'media-test@example.com', 'x', 'Media Test')");
$tmpPng = tempnam(sys_get_temp_dir(), 'pd_media_') . '.png';
file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$upRes = MediaManager::upload(999999, ['name' => 'pixel.png', 'tmp_name' => $tmpPng, 'size' => filesize($tmpPng), 'type' => 'image/png']);
@unlink($tmpPng);
checkT1('MediaManager uploads PNG cleanly', ($upRes['success'] ?? false) === true && !empty($upRes['url_path']));
$mId = (int)($upRes['id'] ?? 0);
checkT1('MediaManager lists uploaded file', count(MediaManager::listByUser(999999)) >= 1);
checkT1('MediaManager deletes uploaded file', MediaManager::delete($mId, 999999));
$db->exec("DELETE FROM users WHERE id = 999999");

SiteManager::deleteSite($slug);
checkT1('Cleaned up test site', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
