<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function check(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

// 1. Domain normalization
check('Normalizes https://MyBrand.com/path:8080 -> mybrand.com', DomainManager::normalizeDomain('https://MyBrand.com/path:8080') === 'mybrand.com');
check('Rejects localhost', DomainManager::normalizeDomain('localhost') === '');
check('Rejects 127.0.0.1', DomainManager::normalizeDomain('127.0.0.1') === '');
check('Rejects invalid domain', DomainManager::normalizeDomain('not a domain') === '');

// 2. Create test site
$slug = 'domain-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><body><h1>Custom Domain Live</h1></body></html>', 'Domain Test Site', $slug);
check('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 3. Add custom domain
$domain = 'shop-' . time() . '.example.test';
$add = DomainManager::addDomain($siteId, $domain);
check('Added pending custom domain', ($add['success'] ?? false) === true && $add['status'] === 'pending');
$domainId = (int)($add['id'] ?? 0);

// 4. Duplicate rejected
$dup = DomainManager::addDomain($siteId, $domain);
check('Rejects duplicate domain', ($dup['success'] ?? true) === false);

// 5. Pending domain does not resolve
check('Pending domain does not resolve via HTTP_HOST', DomainManager::resolveSiteByHost($domain) === null);

// 6. Verified domain resolves & serves over HTTP Host header
DomainManager::markVerified($domainId, $siteId);
$resolved = DomainManager::resolveSiteByHost($domain . ':8080');
check('Verified domain resolves via HTTP_HOST', $resolved !== null && $resolved['slug'] === $slug);

// 7. Live HTTP request with Host header
$ch = curl_init($baseUrl . '/');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ["Host: {$domain}"]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
check('HTTP GET / with Host header serves custom domain site (200)', $code === 200 && strpos($body, 'Custom Domain Live') !== false, "HTTP $code");

// 8. Forms::resolveSiteFromRequest falls back to HTTP_HOST
$prevHost = $_SERVER['HTTP_HOST'] ?? null;
$prevRef = $_SERVER['HTTP_REFERER'] ?? null;
$_SERVER['HTTP_HOST'] = $domain;
unset($_SERVER['HTTP_REFERER']);
$formSite = Forms::resolveSiteFromRequest([]);
check('Forms::resolveSiteFromRequest resolves via custom domain HTTP_HOST', $formSite !== null && $formSite['slug'] === $slug);
if ($prevHost !== null) $_SERVER['HTTP_HOST'] = $prevHost; else unset($_SERVER['HTTP_HOST']);
if ($prevRef !== null) $_SERVER['HTTP_REFERER'] = $prevRef;

// 9. Delete domain & cleanup site
check('Deletes custom domain', DomainManager::deleteDomain($domainId, $siteId));
SiteManager::deleteSite($slug);
check('Cleaned up test site', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
