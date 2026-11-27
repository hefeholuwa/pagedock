<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkT2(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$slug = 'tier2-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Tier 2 Site</h1></body></html>', 'Tier 2 Site', $slug);
checkT2('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 1. TTL & 410 Gone
$db = Database::getConnection();
$db->prepare("UPDATE sites SET expires_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s', time() - 60), $siteId]);
$ch = curl_init("{$baseUrl}/s/{$slug}/");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$expBody = curl_exec($ch);
$expCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkT2('Expired site returns HTTP 410 Link Expired', $expCode === 410 && strpos($expBody, 'Link Expired') !== false, "HTTP $expCode");

SiteManager::updateSiteSettings($siteId, ['ttl' => 'never', 'cookie_consent' => 1]);
$liveHtml = file_get_contents("{$baseUrl}/s/{$slug}/");
checkT2('Clearing TTL restores 200 & injects Cookie Consent banner', strpos($liveHtml, 'Tier 2 Site') !== false && strpos($liveHtml, 'pd-cookie-banner') !== false);

// 2. Collaborators
$colRes = SiteManager::addCollaborator($siteId, 'collab-t2@example.com', 'editor');
checkT2('Added collaborator', ($colRes['success'] ?? false) === true);
$cols = SiteManager::listCollaborators($siteId);
checkT2('Listed collaborator', count($cols) === 1 && $cols[0]['email'] === 'collab-t2@example.com');
checkT2('Removed collaborator', SiteManager::removeCollaborator((int)$colRes['id'], $siteId));

// 3. Form attachment + Global Inbox
$tmpTxt = tempnam(sys_get_temp_dir(), 'pd_att_') . '.txt';
file_put_contents($tmpTxt, 'hello attachment');
$_FILES = ['attachment' => ['name' => 'note.txt', 'tmp_name' => $tmpTxt, 'size' => filesize($tmpTxt), 'type' => 'text/plain']];
$subRes = Forms::submit($slug, ['name' => 'Attacher', 'email' => 'att@example.com']);
$_FILES = [];
@unlink($tmpTxt);
checkT2('Form submission with attachment succeeds', ($subRes['success'] ?? false) === true);
$subs = Forms::getSubmissions($siteId, false);
checkT2('Submission stores _attachments URL', !empty($subs[0]['data']['_attachments']));

// Cleanup
if (!empty($subs[0]['data']['_attachments'][0])) {
    $attPath = PUBLIC_DIR . '/uploads/forms/' . $siteId . '/' . basename($subs[0]['data']['_attachments'][0]);
    @unlink($attPath);
    @rmdir(PUBLIC_DIR . '/uploads/forms/' . $siteId);
}
SiteManager::deleteSite($slug);
checkT2('Cleaned up test site', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
