<?php
/**
 * Verification Suite: Collections Schemas/Rules & Encrypted API Keys
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SiteData.php';
require_once __DIR__ . '/../src/SecretsManager.php';
require_once __DIR__ . '/../src/McpServer.php';

$passed = 0;
$failed = 0;

function ckCheck(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: {$name}\n";
    } else {
        $failed++;
        echo "FAIL: {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
    }
}

$db = Database::getConnection();
$baseUrl = 'http://127.0.0.1:8080';

// Create temp user + site
$testEmail = 'collections-test-' . rand(1000, 9999) . '@example.com';
$db->prepare("INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)")->execute(['Collections Test', $testEmail, password_hash('Pass123!', PASSWORD_DEFAULT)]);
$userId = (int)$db->lastInsertId();
$slug = 'collections-test-' . rand(1000, 9999);
$db->prepare("INSERT INTO sites (user_id, slug, title, claim_token, is_published) VALUES (?, ?, ?, ?, 1)")->execute([$userId, $slug, 'Collections Test Site', 'pd_claim_test_' . bin2hex(random_bytes(8))]);
$siteId = (int)$db->lastInsertId();

try {
    // 1. Encrypted Secret Key at rest
    $resKey = SecretsManager::setKey($siteId, 'STRIPE_SECRET', 'sk_test_9988776655');
    ckCheck('Auto-detects sk_test_ as secret and encrypts', !empty($resKey['success']) && !empty($resKey['is_secret']) && !empty($resKey['encrypted']));

    $rawRow = $db->query("SELECT key_value FROM site_keys WHERE site_id = {$siteId} AND key_name = 'STRIPE_SECRET'")->fetchColumn();
    ckCheck('Raw DB value is AES-256-GCM encrypted (enc:v1:...)', strpos((string)$rawRow, 'enc:v1:') === 0 && strpos((string)$rawRow, 'sk_test_') === false);

    $maskedList = SecretsManager::listKeys($siteId, true);
    ckCheck('listKeys(true) masks secret and omits plaintext', count($maskedList) === 1 && !isset($maskedList[0]['key_value']) && strpos($maskedList[0]['key_value_masked'], 'sk_t') === 0);

    $unmaskedList = SecretsManager::listKeys($siteId, false);
    ckCheck('listKeys(false) decrypts back to original secret', ($unmaskedList[0]['key_value'] ?? '') === 'sk_test_9988776655');

    // 2. Public Key & HTML substitution
    $resPub = SecretsManager::setKey($siteId, 'GA_ID', 'G-TEST1234', false);
    ckCheck('Stores public key without encryption', !empty($resPub['success']) && empty($resPub['is_secret']));
    $renderedHtml = SecretsManager::injectPublicKeys($siteId, '<script>ga("{{key:GA_ID}}");secret="{{key:STRIPE_SECRET}}";</script>');
    ckCheck('injectPublicKeys substitutes public key only, never secret', strpos($renderedHtml, 'G-TEST1234') !== false && strpos($renderedHtml, 'sk_test_') === false && strpos($renderedHtml, '{{key:STRIPE_SECRET}}') !== false);

    // 3. Secure Call delete protection
    SecretsManager::setCall($siteId, ['call_name' => 'charge', 'target_url' => 'https://api.stripe.com/v1/charges', 'headers' => ['Authorization' => 'Bearer {{key:STRIPE_SECRET}}']]);
    $delBlocked = SecretsManager::deleteKey($siteId, 'STRIPE_SECRET');
    ckCheck('deleteKey refuses deletion while referenced by Secure Call', empty($delBlocked['success']));
    SecretsManager::deleteCall($siteId, 'charge');
    $delOk = SecretsManager::deleteKey($siteId, 'STRIPE_SECRET');
    ckCheck('deleteKey succeeds after Secure Call is removed', !empty($delOk['success']));

    // 4. Collections Schema & Email Warning
    $warnRes = SiteData::setCollectionSchema($siteId, 'bad_list', [['name' => 'email', 'type' => 'email', 'required' => true]], 'public', 'public');
    ckCheck('Warns when email field has public read_rule', !empty($warnRes['success']) && !empty($warnRes['warning']));

    // 5. Private Read + Public Add (Waitlist) via live HTTP
    SiteData::setCollectionSchema($siteId, 'waitlist', [
        ['name' => 'name', 'type' => 'text', 'required' => true],
        ['name' => 'email', 'type' => 'email', 'required' => true],
    ], 'private', 'public');

    // Invalid email -> 400
    $ctxBad = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['name' => 'Ada', 'email' => 'not-an-email']), 'ignore_errors' => true]]);
    @file_get_contents("{$baseUrl}/__pd/data/waitlist?_site={$slug}", false, $ctxBad);
    $badCode = preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m1) ? (int)$m1[1] : 0;
    ckCheck('Public POST rejects invalid email with 400', $badCode === 400, "got {$badCode}");

    // Valid email -> 200 without record echo
    $ctxGood = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['name' => 'Ada', 'email' => 'ada@example.com']), 'ignore_errors' => true]]);
    $goodBody = json_decode((string)@file_get_contents("{$baseUrl}/__pd/data/waitlist?_site={$slug}", false, $ctxGood), true);
    $goodCode = preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m2) ? (int)$m2[1] : 0;
    ckCheck('Public POST saves private-read record without echoing data', $goodCode === 200 && !empty($goodBody['ok']) && !isset($goodBody['record']));

    // Public GET on private-read -> 404
    @file_get_contents("{$baseUrl}/__pd/data/waitlist?_site={$slug}", false, stream_context_create(['http' => ['ignore_errors' => true]]));
    $privGetCode = preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m3) ? (int)$m3[1] : 0;
    ckCheck('Public GET on private collection returns 404', $privGetCode === 404, "got {$privGetCode}");

    // 6. Public Read + Private Add (Products) + Cursor & CSV
    SiteData::setCollectionSchema($siteId, 'products', [['name' => 'title', 'type' => 'text', 'required' => true]], 'public', 'private');
    $ctxPrivAdd = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => json_encode(['title' => 'Hacked']), 'ignore_errors' => true]]);
    @file_get_contents("{$baseUrl}/__pd/data/products?_site={$slug}", false, $ctxPrivAdd);
    $privAddCode = preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $m4) ? (int)$m4[1] : 0;
    ckCheck('Public POST on private-add collection returns 403', $privAddCode === 403, "got {$privAddCode}");

    SiteData::createRecord($siteId, 'products', ['title' => 'Item A'], true);
    SiteData::createRecord($siteId, 'products', ['title' => 'Item B'], true);
    $pubGet = json_decode((string)@file_get_contents("{$baseUrl}/__pd/data/products?_site={$slug}&limit=1&order=oldest"), true);
    ckCheck('Public GET supports limit=1, order=oldest, and returns next cursor', !empty($pubGet['ok']) && count($pubGet['records'] ?? []) === 1 && ($pubGet['records'][0]['data']['title'] ?? '') === 'Item A' && !empty($pubGet['next']));

    $csv = SiteData::exportCsv($siteId, 'products');
    ckCheck('exportCsv outputs valid CSV headers and rows', strpos($csv, 'id,created_at,title') !== false && strpos($csv, 'Item B') !== false);

    // 7. MCP Tool Definitions check
    $toolNames = array_column(McpServer::getToolDefinitions(), 'name');
    ckCheck('McpServer registers all new Collections & Keys tools',
        in_array('list_site_keys', $toolNames, true) &&
        in_array('remove_site_key', $toolNames, true) &&
        in_array('list_secure_calls', $toolNames, true) &&
        in_array('list_site_data_collections', $toolNames, true) &&
        in_array('set_site_collection', $toolNames, true)
    );
} finally {
    $db->prepare("DELETE FROM sites WHERE id = ?")->execute([$siteId]);
    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$userId]);
}

echo "\nRESULTS: {$passed} / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
