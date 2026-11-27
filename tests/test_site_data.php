<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkData(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$slug = 'data-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Data App</h1></body></html>', 'Data Test Site', $slug);
checkData('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 1. Sanitize collection
checkData('Sanitizes collection name', SiteData::sanitizeCollection('waitlist!@#_2026') === 'waitlist_2026');

// 2. POST /__pd/data/bookings via Referer
$ch = curl_init($baseUrl . '/__pd/data/bookings');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    "Referer: {$baseUrl}/s/{$slug}/"
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['name' => 'Ada', 'slot' => '10:00']));
$resp = json_decode(curl_exec($ch), true);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkData('POST /__pd/data/bookings returns 200 ok=true', $code === 200 && ($resp['ok'] ?? false) === true);
$recId = (int)($resp['id'] ?? 0);

// 3. GET /__pd/data/bookings via Referer
$ch = curl_init($baseUrl . '/__pd/data/bookings');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Referer: {$baseUrl}/s/{$slug}/"]);
$listResp = json_decode(curl_exec($ch), true);
$listCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkData('GET /__pd/data/bookings returns created record', $listCode === 200 && count($listResp['records'] ?? []) === 1 && ($listResp['records'][0]['data']['name'] ?? '') === 'Ada');

// 4. Collection summary & delete
$summary = SiteData::getCollectionsSummary($siteId);
checkData('Collection summary shows 1 record', count($summary) === 1 && (int)$summary[0]['record_count'] === 1);
checkData('Deletes record', SiteData::deleteRecord($recId, $siteId));
checkData('Record deleted from DB', count(SiteData::listRecords($siteId, 'bookings')) === 0);

SiteManager::deleteSite($slug);
checkData('Cleaned up test site', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
