<?php

/**
 * PageDock Site Keys & Secure Calls Engine
 *
 * Stores per-site public/secret keys ({{key:NAME}}) and server-proxied
 * external API calls (POST /__pd/call/{name}) so static sites never leak secrets.
 */
class SecretsManager {

    public static function sanitizeName(string $raw): string {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($raw));
        return substr($clean, 0, 64);
    }

    public static function listKeys(int $siteId, bool $maskSecrets = true): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, site_id, key_name, key_value, is_secret, created_at FROM site_keys WHERE site_id = ? ORDER BY key_name ASC");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['is_secret'] = (int)$r['is_secret'] === 1;
            if ($maskSecrets && $r['is_secret']) {
                $val = (string)$r['key_value'];
                $r['key_value_masked'] = strlen($val) > 6 ? substr($val, 0, 4) . '••••' . substr($val, -2) : '••••••';
                unset($r['key_value']);
            }
        }
        return $rows;
    }

    public static function setKey(int $siteId, string $rawName, string $value, bool $isSecret = true): array {
        $name = self::sanitizeName($rawName);
        if ($name === '') {
            return ['success' => false, 'error' => 'Invalid key name. Use letters, numbers, underscores, or hyphens.'];
        }
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id FROM site_keys WHERE site_id = ? AND key_name = ?");
        $stmt->execute([$siteId, $name]);
        if ($row = $stmt->fetch()) {
            $upd = $db->prepare("UPDATE site_keys SET key_value = ?, is_secret = ? WHERE id = ?");
            $upd->execute([$value, $isSecret ? 1 : 0, $row['id']]);
        } else {
            $ins = $db->prepare("INSERT INTO site_keys (site_id, key_name, key_value, is_secret) VALUES (?, ?, ?, ?)");
            $ins->execute([$siteId, $name, $value, $isSecret ? 1 : 0]);
        }
        return ['success' => true, 'key_name' => $name];
    }

    public static function deleteKey(int $siteId, string $rawName): bool {
        $name = self::sanitizeName($rawName);
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM site_keys WHERE site_id = ? AND key_name = ?");
        return $stmt->execute([$siteId, $name]);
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
