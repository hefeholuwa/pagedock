<?php

/**
 * PageDock Website / URL Importer
 *
 * Fetches a public web page (with SSRF protection), rewrites relative asset
 * URLs to absolute origin URLs so styles/images load cleanly, and deploys it
 * as an editable PageDock site.
 */
class UrlImporter {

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
     * Import a public URL into a new PageDock site.
     */
    public static function import(string $rawUrl, ?string $customTitle = null, ?string $customSlug = null): array {
        $validated = self::validatePublicUrl($rawUrl);
        if (!$validated) {
            return ['success' => false, 'error' => 'Please enter a valid public website URL (http/https).'];
        }

        $targetUrl = $validated['url'];
        $parts = $validated['parts'];
        $origin = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');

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

        // Rewrite relative src/href to absolute origin URLs so remote CSS/images keep rendering
        $html = preg_replace_callback('/\b(href|src)=(["\'])(?!https?:\/\/|data:|mailto:|tel:|#|\/\/)([^"\']+)\2/i', function ($m) use ($origin) {
            $attr = $m[1];
            $q = $m[2];
            $rel = ltrim($m[3], '/');
            return "{$attr}={$q}{$origin}/{$rel}{$q}";
        }, $html);

        if (!$customTitle) {
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $tm)) {
                $customTitle = html_entity_decode(trim($tm[1]), ENT_QUOTES, 'UTF-8');
            } else {
                $customTitle = $parts['host'];
            }
        }

        return SiteManager::createFromHtml($html, $customTitle, $customSlug);
    }
}
