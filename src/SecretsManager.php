<?php

/**
 * PageDock Encrypted Site Keys & Secure Calls Engine
 *
 * Stores per-site public/secret keys ({{key:NAME}}) with AES-256-GCM encryption
 * at rest for secrets, and server-proxied external API calls (POST /__pd/call/{name})
 * so static sites never leak secret credentials.
 */
class SecretsManager {

    private const MAX_KEYS_PER_SITE = 50;
    private const ENC_PREFIX = 'enc:v1:';

    public static function sanitizeName(string $raw): string {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($raw));
        return substr($clean, 0, 64);
    }

    /**
     * Derive a 32-byte encryption key for AES-256-GCM.
     */
    private static function encryptionKey(): string {
        $material = defined('APP_KEY') && APP_KEY !== ''
            ? APP_KEY
            : (getenv('PAGEDOCK_SECRET') ?: (defined('DB_PATH') ? DB_PATH : __DIR__));
        return hash('sha256', 'pagedock-keys:' . $material, true);
    }

    public static function encryptSecret(string $plaintext): string {
        if ($plaintext === '' || !function_exists('openssl_encrypt')) {
            return $plaintext;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            return $plaintext;
        }
        return self::ENC_PREFIX . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($cipher);
    }

    public static function decryptSecret(string $stored): string {
        if (strpos($stored, self::ENC_PREFIX) !== 0 || !function_exists('openssl_decrypt')) {
            return $stored;
        }
        $parts = explode(':', substr($stored, strlen(self::ENC_PREFIX)), 3);
        if (count($parts) !== 3) {
            return '';
        }
        $iv = base64_decode($parts[0], true);
        $tag = base64_decode($parts[1], true);
        $cipher = base64_decode($parts[2], true);
        if ($iv === false || $tag === false || $cipher === false) {
            return '';
        }
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    /**
     * Auto-detect whether a key is secret from its name or value prefix.
     */
    public static function detectIsSecret(string $name, string $value): bool {
        if (preg_match('/^(pk_live_|pk_test_|G-[A-Z0-9]+|GTM-[A-Z0-9]+)$/i', trim($value))) {
            return false;
        }
        if (preg_match('/^(sk_|rk_|re_|whsec_|ghp_|gho_|xoxb-|AIza|SG\.)/', trim($value))) {
            return true;
        }
        if (preg_match('/(SECRET|TOKEN|PASSWORD|PRIVATE|API_KEY|ACCESS_KEY)/i', $name)) {
            return true;
        }
        return true;
    }

    public static function listKeys(int $siteId, bool $maskSecrets = true): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, site_id, key_name, key_value, is_secret, created_at FROM site_keys WHERE site_id = ? ORDER BY key_name ASC");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['is_secret'] = (int)$r['is_secret'] === 1;
            $r['encrypted'] = strpos((string)$r['key_value'], self::ENC_PREFIX) === 0;
            $plain = $r['is_secret'] ? self::decryptSecret((string)$r['key_value']) : (string)$r['key_value'];
            if ($maskSecrets && $r['is_secret']) {
                $r['key_value_masked'] = strlen($plain) > 6 ? substr($plain, 0, 4) . '••••' . substr($plain, -2) : '••••••';
                unset($r['key_value']);
            } else {
                $r['key_value'] = $plain;
            }
        }
        return $rows;
    }

    public static function setKey(int $siteId, string $rawName, string $value, ?bool $isSecret = null): array {
        $name = self::sanitizeName($rawName);
        if ($name === '') {
            return ['success' => false, 'error' => 'Invalid key name. Use letters, numbers, underscores, or hyphens.'];
        }
        if ($isSecret === null) {
            $isSecret = self::detectIsSecret($name, $value);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id FROM site_keys WHERE site_id = ? AND key_name = ?");
        $stmt->execute([$siteId, $name]);
        $existing = $stmt->fetch();

        if (!$existing) {
            $countStmt = $db->prepare("SELECT COUNT(*) FROM site_keys WHERE site_id = ?");
            $countStmt->execute([$siteId]);
            if ((int)$countStmt->fetchColumn() >= self::MAX_KEYS_PER_SITE) {
                return ['success' => false, 'error' => 'Maximum of 50 keys per site reached.'];
            }
        }

        $storedValue = $isSecret ? self::encryptSecret($value) : $value;

        if ($existing) {
            $upd = $db->prepare("UPDATE site_keys SET key_value = ?, is_secret = ? WHERE id = ?");
            $upd->execute([$storedValue, $isSecret ? 1 : 0, $existing['id']]);
        } else {
            $ins = $db->prepare("INSERT INTO site_keys (site_id, key_name, key_value, is_secret) VALUES (?, ?, ?, ?)");
            $ins->execute([$siteId, $name, $storedValue, $isSecret ? 1 : 0]);
        }
        return [
            'success' => true,
            'key_name' => $name,
            'is_secret' => $isSecret,
            'encrypted' => $isSecret && strpos($storedValue, self::ENC_PREFIX) === 0,
        ];
    }

    public static function deleteKey(int $siteId, string $rawName): array {
        $name = self::sanitizeName($rawName);
        if ($name === '') {
            return ['success' => false, 'error' => 'Invalid key name.'];
        }

        $db = Database::getConnection();
        // Refuse removal if any secure call references {{key:NAME}}
        $calls = self::listCalls($siteId);
        $token = '{{key:' . $name . '}}';
        foreach ($calls as $c) {
            $blob = ($c['target_url'] ?? '') . ($c['headers_json'] ?? '') . ($c['body_template'] ?? '');
            if (strpos($blob, $token) !== false) {
                return [
                    'success' => false,
                    'error' => "Key '{$name}' is used by secure call '{$c['call_name']}'. Delete or update that call first.",
                ];
            }
        }

        $stmt = $db->prepare("DELETE FROM site_keys WHERE site_id = ? AND key_name = ?");
        $ok = $stmt->execute([$siteId, $name]);
        return ['success' => $ok, 'key_name' => $name];
    }

    /**
     * Substitute {{key:NAME}} in served HTML for PUBLIC keys only.
     * Secret keys are never injected into public HTML.
     */
    public static function injectPublicKeys(int $siteId, string $html): string {
        if (strpos($html, '{{key:') === false) {
            return $html;
        }
        $keys = self::listKeys($siteId, true);
        $publicMap = [];
        foreach ($keys as $k) {
            if (empty($k['is_secret']) && isset($k['key_value'])) {
                $publicMap[$k['key_name']] = (string)$k['key_value'];
            }
        }
        if (empty($publicMap)) {
            return $html;
        }
        return preg_replace_callback('/\{\{key:([a-zA-Z0-9_-]+)\}\}/', function ($m) use ($publicMap) {
            return $publicMap[$m[1]] ?? $m[0];
        }, $html) ?? $html;
    }

    public static function listCalls(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM site_secure_calls WHERE site_id = ? ORDER BY call_name ASC");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['headers'] = json_decode($r['headers_json'] ?: '{}', true) ?: [];
        }
        return $rows;
    }

    public static function setCall(int $siteId, array $data): array {
        $name = self::sanitizeName((string)($data['call_name'] ?? ''));
        $targetUrl = trim((string)($data['target_url'] ?? ''));
        $method = strtoupper(trim((string)($data['method'] ?? 'POST')));
        if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $method = 'POST';
        }
        if ($name === '' || !preg_match('#^https?://#i', $targetUrl)) {
            return ['success' => false, 'error' => 'Valid call name and https:// target URL are required.'];
        }
        $headers = $data['headers'] ?? '{}';
        if (is_array($headers)) {
            $headers = json_encode($headers, JSON_UNESCAPED_UNICODE);
        }
        $bodyTemplate = (string)($data['body_template'] ?? '');

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id FROM site_secure_calls WHERE site_id = ? AND call_name = ?");
        $stmt->execute([$siteId, $name]);
        if ($row = $stmt->fetch()) {
            $upd = $db->prepare("UPDATE site_secure_calls SET target_url = ?, method = ?, headers_json = ?, body_template = ? WHERE id = ?");
            $upd->execute([$targetUrl, $method, $headers, $bodyTemplate, $row['id']]);
        } else {
            $ins = $db->prepare("INSERT INTO site_secure_calls (site_id, call_name, target_url, method, headers_json, body_template) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->execute([$siteId, $name, $targetUrl, $method, $headers, $bodyTemplate]);
        }
        return ['success' => true, 'call_name' => $name];
    }

    public static function deleteCall(int $siteId, string $rawName): bool {
        $name = self::sanitizeName($rawName);
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM site_secure_calls WHERE site_id = ? AND call_name = ?");
        return $stmt->execute([$siteId, $name]);
    }

    /**
     * Interpolate {{key:NAME}} and {{input.FIELD}} tokens in a template string.
     */
    public static function interpolate(string $template, array $keysMap, array $input): string {
        $out = preg_replace_callback('/\{\{key:([a-zA-Z0-9_-]+)\}\}/', function ($m) use ($keysMap) {
            return $keysMap[$m[1]] ?? '';
        }, $template);

        $out = preg_replace_callback('/\{\{input\.([a-zA-Z0-9_-]+)\}\}/', function ($m) use ($input) {
            $val = $input[$m[1]] ?? '';
            return is_scalar($val) ? (string)$val : json_encode($val);
        }, $out);

        return $out;
    }

    /**
     * Execute a configured server-proxied Secure Call.
     */
    public static function executeCall(int $siteId, string $rawName, array $input): array {
        $name = self::sanitizeName($rawName);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM site_secure_calls WHERE site_id = ? AND call_name = ?");
        $stmt->execute([$siteId, $name]);
        $call = $stmt->fetch();
        if (!$call) {
            return ['ok' => false, 'error' => 'Secure call endpoint not found.', 'status_code' => 404];
        }

        $keyRows = self::listKeys($siteId, false);
        $keysMap = [];
        foreach ($keyRows as $kr) {
            $keysMap[$kr['key_name']] = $kr['key_value'];
        }

        $url = self::interpolate($call['target_url'], $keysMap, $input);
        if (!preg_match('#^https?://#i', $url)) {
            return ['ok' => false, 'error' => 'Invalid resolved target URL.', 'status_code' => 400];
        }

        $headersArr = json_decode($call['headers_json'] ?: '{}', true) ?: [];
        $headerLines = [];
        foreach ($headersArr as $hk => $hv) {
            $headerLines[] = $hk . ': ' . self::interpolate((string)$hv, $keysMap, $input);
        }

        $body = $call['body_template'] !== ''
            ? self::interpolate($call['body_template'], $keysMap, $input)
            : json_encode($input, JSON_UNESCAPED_UNICODE);

        if (!preg_grep('/^Content-Type:/i', $headerLines)) {
            $headerLines[] = 'Content-Type: application/json';
        }

        $ctx = stream_context_create([
            'http' => [
                'method' => $call['method'],
                'header' => implode("\r\n", $headerLines) . "\r\n",
                'content' => in_array($call['method'], ['GET', 'DELETE'], true) ? null : $body,
                'timeout' => 10,
                'ignore_errors' => true,
            ],
        ]);

        $respBody = @file_get_contents($url, false, $ctx);
        $statusLine = $http_response_header[0] ?? 'HTTP/1.1 502 Bad Gateway';
        preg_match('/\s(\d{3})\s/', $statusLine, $m);
        $upstreamStatus = isset($m[1]) ? (int)$m[1] : 502;

        if ($respBody === false) {
            return ['ok' => false, 'error' => 'Upstream request failed.', 'status_code' => 502];
        }

        $decoded = json_decode($respBody, true);
        return [
            'ok' => $upstreamStatus >= 200 && $upstreamStatus < 300,
            'status_code' => $upstreamStatus,
            'upstream_status' => $upstreamStatus,
            'data' => $decoded !== null ? $decoded : $respBody,
        ];
    }
}
