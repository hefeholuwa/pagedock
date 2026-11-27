<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkPolish(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$db = Database::getConnection();
$db->exec("INSERT OR IGNORE INTO users (id, email, password_hash, name) VALUES (888888, 'polish-test@example.com', 'x', 'Polish Test')");

// 1. Collections (/c/{slug})
$slug = 'col-site-' . time();
SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Showcase</h1></body></html>', 'Showcase Demo', $slug);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

$colRes = CollectionManager::create(888888, 'Agency Picks', 'Top client sites');
checkPolish('Created showcase collection', ($colRes['success'] ?? false) === true);
$colId = (int)$colRes['id'];
$colSlug = $colRes['slug'];
checkPolish('Added site to collection', CollectionManager::addSite($colId, 888888, $siteId));

$pubCol = file_get_contents("{$baseUrl}/c/{$colSlug}");
checkPolish('Public /c/{slug} renders collection and site', strpos($pubCol, 'Agency Picks') !== false && strpos($pubCol, 'Showcase Demo') !== false);

checkPolish('Removes site from collection', CollectionManager::removeSite($colId, 888888, $siteId));
checkPolish('Deletes collection', CollectionManager::delete($colId, 888888));

// 2. Expiring File Transfer (/t/{code})
$tmpFile = tempnam(sys_get_temp_dir(), 'pd_tr_') . '.txt';
file_put_contents($tmpFile, 'transfer payload 123');
$trRes = TransferManager::upload(888888, ['name' => 'hello.txt', 'tmp_name' => $tmpFile, 'size' => filesize($tmpFile), 'type' => 'text/plain'], '7d');
@unlink($tmpFile);
checkPolish('TransferManager uploads file', ($trRes['success'] ?? false) === true && !empty($trRes['code']));
$code = $trRes['code'];

$dlBody = file_get_contents("{$baseUrl}/t/{$code}");
checkPolish('GET /t/{code} downloads file content', $dlBody === 'transfer payload 123');
$trRow = TransferManager::getByCode($code);
checkPolish('Download counter incremented to 1', (int)($trRow['downloads'] ?? 0) === 1);

// Cleanup transfer
@unlink($trRow['storage_path']);
$db->prepare("DELETE FROM file_transfers WHERE code = ?")->execute([$code]);

// 3. Editor Media Picker integration check
$editorView = file_get_contents(__DIR__ . '/../views/editor.php');
checkPolish('Editor includes Account Media Library picker modal', strpos($editorView, 'pd-editor-media-modal') !== false && strpos($editorView, '/api/media') !== false);

SiteManager::deleteSite($slug);
$db->exec("DELETE FROM users WHERE id = 888888");
checkPolish('Cleaned up test records', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
