<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkP(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

// 1. Caddyfile & Auto-TLS endpoint
checkP('Caddyfile exists with on_demand_tls', file_exists(__DIR__ . '/../Caddyfile') && strpos(file_get_contents(__DIR__ . '/../Caddyfile'), 'on_demand_tls') !== false);

$ch = curl_init("{$baseUrl}/api/domains/tls-check?domain=unknown-host.test");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
checkP('TLS check rejects unknown domain with 404', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 404);

$slug = 'tls-test-' . time();
SiteManager::createFromHtml('<h1>TLS</h1>', 'TLS Site', $slug);
$site = SiteManager::getSite($slug);
$dom = 'tls-' . time() . '.example.test';
$add = DomainManager::addDomain((int)$site['id'], $dom);
DomainManager::markVerified((int)$add['id'], (int)$site['id']);

$ch = curl_init("{$baseUrl}/api/domains/tls-check?domain={$dom}");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_exec($ch);
checkP('TLS check approves verified domain with 200', curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200);

DomainManager::deleteDomain((int)$add['id'], (int)$site['id']);
SiteManager::deleteSite($slug);

// 2. Mailer safe fallback
checkP('Mailer::send returns true in dev fallback', Mailer::send('test@example.com', 'Hello', '<p>Hi</p>') === true);
checkP('Mailer::send rejects invalid email', Mailer::send('not-an-email', 'Hello', '<p>Hi</p>') === false);

// 3. McpServer parity tools
$mcpSrc = file_get_contents(__DIR__ . '/../src/McpServer.php');
foreach (['unpublish_site', 'publish_site', 'import_url', 'set_site_key', 'set_secure_call', 'list_collections'] as $toolName) {
    checkP("McpServer exposes {$toolName}", strpos($mcpSrc, "'{$toolName}'") !== false);
}

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
