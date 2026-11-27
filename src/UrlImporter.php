<?php

/**
 * PageDock Website / URL Importer
 *
 * Fetches a public web page (with SSRF protection), downloads linked CSS & image
 * assets locally into sites/{slug}/imported-assets/ so the site is self-contained,
 * and deploys it as an editable PageDock site.
 */
class UrlImporter {

    private const MAX_ASSETS = 25;
    private const MAX_ASSET_BYTES = 2097152; // 2 MB per asset

    /**
     * Validate that a URL is public http/https and does not resolve to private/loopback IPs.
     */
    public static function validatePublicUrl(string $rawUrl): ?array {
        $url = trim($rawUrl);
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        $parts = parse_url($url);
        if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)) {
            return null;
        }
        $ip = @gethostbyname($host);
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return null;
            }
        }
        return ['url' => $url, 'parts' => $parts];
    }

    /**
     * Resolve a potentially relative asset URL against the page origin.
     */
    private static function resolveAssetUrl(string $raw, string $origin, string $basePath): string {
        $raw = trim($raw);
        if (preg_match('#^https?://#i', $raw)) return $raw;
        if (str_starts_with($raw, '//')) return 'https:' . $raw;
        if (str_starts_with($raw, '/')) return $origin . $raw;
        return rtrim($origin . $basePath, '/') . '/' . ltrim($raw, './');
    }

    /**
     * Import a public URL into a new self-contained PageDock site.
     */
    public static function import(string $rawUrl, ?string $customTitle = null, ?string $customSlug = null): array {
        $validated = self::validatePublicUrl($rawUrl);
        if (!$validated) {
            return ['success' => false, 'error' => 'Please enter a valid public website URL (http/https).'];
        }

        $targetUrl = $validated['url'];
        $parts = $validated['parts'];
        $origin = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
        $basePath = isset($parts['path']) ? dirname($parts['path']) : '';
        if ($basePath === '.' || $basePath === '\\') $basePath = '';

        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "User-Agent: PageDock-Importer/1.0\r\nAccept: text/html,application/xhtml+xml\r\n",
                'timeout' => 12,
                'follow_location' => 1,
                'max_redirects' => 5,
            ],
        ]);

        $html = @file_get_contents($targetUrl, false, $ctx);
        if ($html === false || trim($html) === '') {
            return ['success' => false, 'error' => 'Could not fetch HTML from that URL.'];
        }

        if (!$customTitle) {
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
                $customTitle = html_entity_decode(trim($tm[1]), ENT_QUOTES, 'UTF-8');
            } else {
                $customTitle = $parts['host'];
            }
        }

        $res = SiteManager::createFromHtml($html, $customTitle, $customSlug);
        if (empty($res['success']) || empty($res['slug'])) {
            return $res;
        }

        $slug = $res['slug'];
        $siteDir = SITES_DIR . '/' . $slug;
        $assetDir = $siteDir . '/imported-assets';
        $downloaded = [];
        $assetCount = 0;

        $assetCtx = stream_context_create([
            'http' => ['method' => 'GET', 'header' => "User-Agent: PageDock-Importer/1.0\r\n", 'timeout' => 6, 'follow_location' => 1, 'max_redirects' => 3],
        ]);

        // Download CSS (<link rel="stylesheet" href="...">) and images (<img src="...">) locally
        $html = preg_replace_callback('/(<(?:link|img)\b[^>]*?\b(?:href|src)=["\'])([^"\']+)(["\'])/i', function ($m) use ($origin, $basePath, $assetDir, &$downloaded, &$assetCount, $assetCtx) {
            $prefix = $m[1];
            $rawRef = $m[2];
            $quote = $m[3];

            if (preg_match('#^(data:|mailto:|tel:|javascript:|#)#i', $rawRef)) {
                return $m[0];
            }
            $isStylesheet = stripos($prefix, '<link') !== false && stripos($prefix, 'stylesheet') !== false;
            $isImg = stripos($prefix, '<img') !== false;
            if (!$isStylesheet && !$isImg) {
                return $prefix . self::resolveAssetUrl($rawRef, $origin, $basePath) . $quote;
            }

            $absUrl = self::resolveAssetUrl($rawRef, $origin, $basePath);
            if (isset($downloaded[$absUrl])) {
                return $prefix . $downloaded[$absUrl] . $quote;
            }
            if ($assetCount >= self::MAX_ASSETS || !self::validatePublicUrl($absUrl)) {
                return $prefix . $absUrl . $quote;
            }

            $bytes = @file_get_contents($absUrl, false, $assetCtx, 0, self::MAX_ASSET_BYTES + 1);
            if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > self::MAX_ASSET_BYTES) {
                return $prefix . $absUrl . $quote;
            }

            if (!is_dir($assetDir)) {
                @mkdir($assetDir, 0755, true);
            }
            $ext = strtolower(pathinfo(parse_url($absUrl, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            if (!$ext) $ext = $isStylesheet ? 'css' : 'png';
            if (!in_array($ext, ['css', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'ico', 'avif'], true)) {
                return $prefix . $absUrl . $quote;
            }
            $localName = 'asset-' . (++$assetCount) . '.' . $ext;
            file_put_contents($assetDir . '/' . $localName, $bytes);
            $relLocal = 'imported-assets/' . $localName;
            $downloaded[$absUrl] = $relLocal;
            return $prefix . $relLocal . $quote;
        }, $html);

        file_put_contents($siteDir . '/index.html', $html);
        $res['assets_downloaded'] = $assetCount;
        return $res;
    }
}
