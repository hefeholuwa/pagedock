<?php
require_once __DIR__ . '/../config/config.php';

$baseUrl = 'http://127.0.0.1:8080';
$passed = 0;
$failed = 0;

function checkSeo(string $name, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $name\n";
    } else {
        $failed++;
        echo "FAIL: $name" . ($detail ? " ($detail)" : '') . "\n";
    }
}

$slug = 'seo-pass-test-' . time();
$siteRes = SiteManager::createFromHtml('<!DOCTYPE html><html><head><title>Original</title></head><body><h1>Secret Page</h1></body></html>', 'SEO Pass Site', $slug);
checkSeo('Created test site', ($siteRes['success'] ?? false) === true);
$site = SiteManager::getSite($slug);
$siteId = (int)$site['id'];

// 1. Update SEO settings
$ok = SiteManager::updateSiteSettings($siteId, [
    'seo_title' => 'Custom SEO Title',
    'seo_description' => 'Custom meta description here',
    'seo_og_image' => 'https://example.com/og.png',
    'seo_favicon' => 'https://example.com/fav.png',
    'seo_noindex' => 1,
]);
checkSeo('Saved SEO settings', $ok);

// 2. Verify SEO tags injected + robots.txt + sitemap.xml
$html = file_get_contents("{$baseUrl}/s/{$slug}/");
checkSeo('Injects custom <title>', strpos($html, '<title>Custom SEO Title</title>') !== false);
checkSeo('Injects og:description', strpos($html, 'Custom meta description here') !== false);
checkSeo('Injects og:image', strpos($html, 'https://example.com/og.png') !== false);
checkSeo('Injects favicon link', strpos($html, 'https://example.com/fav.png') !== false);
checkSeo('Injects noindex meta', strpos($html, 'noindex, nofollow') !== false);

$robots = file_get_contents("{$baseUrl}/s/{$slug}/robots.txt");
checkSeo('robots.txt respects noindex (Disallow: /)', strpos($robots, 'Disallow: /') !== false);

$sitemap = file_get_contents("{$baseUrl}/s/{$slug}/sitemap.xml");
checkSeo('sitemap.xml includes site URL', strpos($sitemap, '<urlset') !== false && strpos($sitemap, "/s/{$slug}/") !== false);

// 3. Enable passcode protection
SiteManager::updateSiteSettings($siteId, ['passcode' => 'secret123']);
$ch = curl_init("{$baseUrl}/s/{$slug}/");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$lockedBody = curl_exec($ch);
$lockedCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
checkSeo('Protected site returns 401 unlock form', $lockedCode === 401 && strpos($lockedBody, 'Unlock Site') !== false, "HTTP $lockedCode");

// 4. Unlock via POST _pd_passcode with cookie jar
$cookieFile = tempnam(sys_get_temp_dir(), 'pd_cookie_');
$ch = curl_init("{$baseUrl}/s/{$slug}/");
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, ['_pd_passcode' => 'secret123']);
curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$unlockedBody = curl_exec($ch);
$unlockedCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
@unlink($cookieFile);
checkSeo('Valid passcode unlocks site (200)', $unlockedCode === 200 && strpos($unlockedBody, 'Secret Page') !== false, "HTTP $unlockedCode");

// 5. Clear passcode
SiteManager::updateSiteSettings($siteId, ['clear_passcode' => 1]);
$publicHtml = file_get_contents("{$baseUrl}/s/{$slug}/");
checkSeo('Cleared passcode restores public access', strpos($publicHtml, 'Secret Page') !== false);

SiteManager::deleteSite($slug);
checkSeo('Cleaned up test site', SiteManager::getSite($slug) === null);

echo "\nRESULTS: $passed / " . ($passed + $failed) . " TESTS PASSED\n";
exit($failed > 0 ? 1 : 0);
