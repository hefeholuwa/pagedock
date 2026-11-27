<?php

/**
 * PageDock Custom Domains Manager
 *
 * Manages per-site custom domain bindings, DNS TXT/CNAME verification,
 * and HTTP_HOST -> site resolution.
 */
class DomainManager {

    /**
     * Normalize and validate a custom domain hostname.
     */
    public static function normalizeDomain(string $raw): string {
        $domain = strtolower(trim($raw));
        $domain = preg_replace('#^https?://#', '', $domain);
        $domain = explode('/', $domain)[0];
        $domain = explode(':', $domain)[0];
        $domain = rtrim($domain, '.');

        if ($domain === '' || strlen($domain) > 253) {
            return '';
        }
        if (in_array($domain, ['localhost', '127.0.0.1', '0.0.0.0'], true)) {
            return '';
        }
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            return '';
        }
        return $domain;
    }

    /**
     * List all custom domains attached to a site.
     */
    public static function listDomains(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM site_domains WHERE site_id = ? ORDER BY created_at DESC");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll();
    }

    /**
     * Attach a custom domain to a site (starts in pending status).
     */
    public static function addDomain(int $siteId, string $rawDomain): array {
        $domain = self::normalizeDomain($rawDomain);
        if ($domain === '') {
            return ['success' => false, 'error' => 'Please enter a valid domain name (e.g. www.mybrand.com or mybrand.com).'];
        }

        $db = Database::getConnection();
        $existing = $db->prepare("SELECT id, site_id FROM site_domains WHERE domain = ?");
        $existing->execute([$domain]);
        if ($row = $existing->fetch()) {
            if ((int)$row['site_id'] === $siteId) {
                return ['success' => false, 'error' => 'This domain is already added to this site.'];
            }
            return ['success' => false, 'error' => 'This domain is already connected to another PageDock site.'];
        }

        $token = 'pd-verify-' . bin2hex(random_bytes(8));
        $stmt = $db->prepare("INSERT INTO site_domains (site_id, domain, verification_token, status) VALUES (?, ?, ?, 'pending')");
        $stmt->execute([$siteId, $domain, $token]);

        return [
            'success' => true,
            'id' => (int)$db->lastInsertId(),
            'domain' => $domain,
            'verification_token' => $token,
            'status' => 'pending',
        ];
    }

    /**
     * Verify domain ownership via DNS TXT (_pagedock-verify.{domain}) or CNAME.
     */
    public static function verifyDomain(int $id, int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM site_domains WHERE id = ? AND site_id = ?");
        $stmt->execute([$id, $siteId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['success' => false, 'error' => 'Domain record not found.'];
        }

        $domain = $row['domain'];
        $expectedToken = $row['verification_token'];
        $verified = false;
        $method = '';

        // 1. Check TXT record at _pagedock-verify.{domain}
        $txtRecords = @dns_get_record('_pagedock-verify.' . $domain, DNS_TXT);
        if (is_array($txtRecords)) {
            foreach ($txtRecords as $rec) {
                if (!empty($rec['txt']) && trim($rec['txt']) === $expectedToken) {
                    $verified = true;
                    $method = 'TXT';
                    break;
                }
            }
        }

        // 2. Fallback: Check CNAME pointing to platform host (if configured)
        if (!$verified && !empty($_SERVER['HTTP_HOST'])) {
            $platformHost = strtolower(explode(':', $_SERVER['HTTP_HOST'])[0]);
            if ($platformHost !== '' && !in_array($platformHost, ['localhost', '127.0.0.1'], true)) {
                $cnameRecords = @dns_get_record($domain, DNS_CNAME);
                if (is_array($cnameRecords)) {
                    foreach ($cnameRecords as $rec) {
                        if (!empty($rec['target']) && strtolower(rtrim($rec['target'], '.')) === $platformHost) {
                            $verified = true;
                            $method = 'CNAME';
                            break;
                        }
                    }
                }
            }
        }

        if (!$verified) {
            return [
                'success' => false,
                'status' => $row['status'],
                'error' => "DNS record not found yet. Add a TXT record for _pagedock-verify.{$domain} with value {$expectedToken}, then try again.",
            ];
        }

        self::markVerified($id, $siteId);
        return [
            'success' => true,
            'status' => 'verified',
            'method' => $method,
            'domain' => $domain,
        ];
    }

    /**
     * Mark a domain as verified in the database.
     */
    public static function markVerified(int $id, int $siteId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("UPDATE site_domains SET status = 'verified', verified_at = CURRENT_TIMESTAMP WHERE id = ? AND site_id = ?");
        return $stmt->execute([$id, $siteId]);
    }

    /**
     * Remove a custom domain from a site.
     */
    public static function deleteDomain(int $id, int $siteId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM site_domains WHERE id = ? AND site_id = ?");
        return $stmt->execute([$id, $siteId]);
    }

    /**
     * Resolve an incoming HTTP_HOST to an active PageDock site (verified domains only).
     */
    public static function resolveSiteByHost(string $rawHost): ?array {
        $host = strtolower(trim(explode(':', $rawHost)[0]));
        $host = rtrim($host, '.');
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '0.0.0.0'], true)) {
            return null;
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT s.*
            FROM site_domains d
            JOIN sites s ON s.id = d.site_id
            WHERE d.domain = ? AND d.status = 'verified'
            LIMIT 1
        ");
        $stmt->execute([$host]);
        $site = $stmt->fetch();
        if (!$site || !empty($site['is_suspended'])) {
            return null;
        }
        return $site;
    }
}
