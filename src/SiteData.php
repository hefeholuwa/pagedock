<?php

/**
 * PageDock Collections & Scoped Site Data Engine (/__pd/data/{collection})
 *
 * Provides schema-typed per-site collections in SQLite/MySQL with two-rule
 * permissions (read_rule, add_rule), cursor pagination, field filtering, and CSV export.
 */
class SiteData {

    private const MAX_PAYLOAD_BYTES = 16384;
    private const MAX_RECORDS_PER_SITE = 10000;
    private const MAX_FIELDS_PER_COLLECTION = 30;
    public const VALID_FIELD_TYPES = ['text', 'long_text', 'number', 'boolean', 'email', 'url', 'date'];

    public static function sanitizeCollection(string $raw): string {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($raw));
        return substr($clean, 0, 64);
    }

    /**
     * Create or update a collection schema & permission rules.
     */
    public static function setCollectionSchema(
        int $siteId,
        string $rawCollection,
        array $fields = [],
        string $readRule = 'private',
        string $addRule = 'public'
    ): array {
        $col = self::sanitizeCollection($rawCollection);
        if ($col === '') {
            return ['success' => false, 'error' => 'Invalid collection name.'];
        }
        if (!in_array($readRule, ['public', 'private'], true)) {
            $readRule = 'private';
        }
        if (!in_array($addRule, ['public', 'private'], true)) {
            $addRule = 'public';
        }

        $normalizedFields = [];
        $hasEmailField = false;
        foreach ($fields as $f) {
            if (!is_array($f)) continue;
            $fName = self::sanitizeCollection((string)($f['name'] ?? ''));
            if ($fName === '') continue;
            $fType = strtolower(trim((string)($f['type'] ?? 'text')));
            if (!in_array($fType, self::VALID_FIELD_TYPES, true)) {
                $fType = 'text';
            }
            if ($fType === 'email') {
                $hasEmailField = true;
            }
            $normalizedFields[] = [
                'name' => $fName,
                'type' => $fType,
                'required' => !empty($f['required']),
            ];
            if (count($normalizedFields) >= self::MAX_FIELDS_PER_COLLECTION) {
                break;
            }
        }

        $fieldsJson = json_encode($normalizedFields, JSON_UNESCAPED_UNICODE);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id FROM site_data_collections WHERE site_id = ? AND collection_name = ?");
        $stmt->execute([$siteId, $col]);
        if ($row = $stmt->fetch()) {
            $upd = $db->prepare("UPDATE site_data_collections SET fields_json = ?, read_rule = ?, add_rule = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
            $upd->execute([$fieldsJson, $readRule, $addRule, $row['id']]);
        } else {
            $ins = $db->prepare("INSERT INTO site_data_collections (site_id, collection_name, fields_json, read_rule, add_rule) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$siteId, $col, $fieldsJson, $readRule, $addRule]);
        }

        $res = [
            'success' => true,
            'collection' => $col,
            'fields' => $normalizedFields,
            'read_rule' => $readRule,
            'add_rule' => $addRule,
        ];
        if ($hasEmailField && $readRule === 'public') {
            $res['warning'] = 'This collection contains an email field and is set to public read. Consider setting read_rule to private.';
        }
        return $res;
    }

    public static function getCollectionSchema(int $siteId, string $rawCollection): ?array {
        $col = self::sanitizeCollection($rawCollection);
        if ($col === '') return null;
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT collection_name, fields_json, read_rule, add_rule, created_at, updated_at FROM site_data_collections WHERE site_id = ? AND collection_name = ?");
        $stmt->execute([$siteId, $col]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['fields'] = json_decode($row['fields_json'] ?: '[]', true) ?: [];
        unset($row['fields_json']);
        return $row;
    }

    public static function listCollectionSchemas(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT collection_name, fields_json, read_rule, add_rule, created_at, updated_at FROM site_data_collections WHERE site_id = ? ORDER BY collection_name ASC");
        $stmt->execute([$siteId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['fields'] = json_decode($r['fields_json'] ?: '[]', true) ?: [];
            unset($r['fields_json']);
        }
        return $rows;
    }

    /**
     * Validate and filter incoming payload against declared collection fields (if any).
     */
    private static function validateAgainstSchema(array $payload, array $schema): array {
        $fields = $schema['fields'] ?? [];
        if (empty($fields)) {
            return ['ok' => true, 'data' => $payload];
        }

        $clean = [];
        foreach ($fields as $f) {
            $name = $f['name'];
            $type = $f['type'] ?? 'text';
            $required = !empty($f['required']);

            if (!array_key_exists($name, $payload) || $payload[$name] === '' || $payload[$name] === null) {
                if ($required) {
                    return ['ok' => false, 'error' => "Missing required field: {$name}"];
                }
                continue;
            }

            $val = $payload[$name];
            switch ($type) {
                case 'email':
                    $val = trim((string)$val);
                    if (!filter_var($val, FILTER_VALIDATE_EMAIL)) {
                        return ['ok' => false, 'error' => "Invalid email for field: {$name}"];
                    }
                    break;
                case 'url':
                    $val = trim((string)$val);
                    if (!filter_var($val, FILTER_VALIDATE_URL)) {
                        return ['ok' => false, 'error' => "Invalid URL for field: {$name}"];
                    }
                    break;
                case 'number':
                    if (!is_numeric($val)) {
                        return ['ok' => false, 'error' => "Field {$name} must be a number."];
                    }
                    $val = strpos((string)$val, '.') !== false ? (float)$val : (int)$val;
                    break;
                case 'boolean':
                    $val = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($val === null) {
                        return ['ok' => false, 'error' => "Field {$name} must be boolean."];
                    }
                    break;
                case 'long_text':
                    $val = mb_substr((string)$val, 0, 10000);
                    break;
                case 'date':
                case 'text':
                default:
                    $val = mb_substr((string)$val, 0, 500);
                    break;
            }
            $clean[$name] = $val;
        }

        if (empty($clean)) {
            return ['ok' => false, 'error' => 'No valid declared fields provided.'];
        }
        return ['ok' => true, 'data' => $clean];
    }

    /**
     * List records in a collection for a site, supporting cursor pagination, ordering, and exact field filters.
     */
    public static function listRecords(
        int $siteId,
        string $collection,
        int $limit = 50,
        int $offset = 0,
        ?int $cursor = null,
        string $order = 'desc',
        array $filters = []
    ): array {
        $col = self::sanitizeCollection($collection);
        if ($col === '') {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $offset = max(0, $offset);
        $dir = strtolower($order) === 'oldest' || strtolower($order) === 'asc' ? 'ASC' : 'DESC';

        $db = Database::getConnection();
        $sql = "SELECT id, collection, data_json, created_at, updated_at FROM site_data_records WHERE site_id = ? AND collection = ?";
        $params = [$siteId, $col];

        if ($cursor !== null && $cursor > 0) {
            $op = $dir === 'ASC' ? '>' : '<';
            $sql .= " AND id {$op} ?";
            $params[] = $cursor;
        }

        $sql .= " ORDER BY id {$dir}";
        if (empty($filters)) {
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        } else {
            $sql .= " LIMIT 1000";
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $out = [];
        foreach ($rows as $row) {
            $row['id'] = (int)$row['id'];
            $row['data'] = json_decode($row['data_json'], true) ?: [];
            unset($row['data_json']);

            if (!empty($filters)) {
                $match = true;
                foreach ($filters as $fk => $fv) {
                    if (!isset($row['data'][$fk]) || (string)$row['data'][$fk] !== (string)$fv) {
                        $match = false;
                        break;
                    }
                }
                if (!$match) continue;
            }

            $out[] = $row;
            if (count($out) >= $limit) break;
        }
        return $out;
    }

    /**
     * Create a new record in a collection.
     */
    public static function createRecord(int $siteId, string $collection, array $payload, bool $isTeamMember = false): array {
        $col = self::sanitizeCollection($collection);
        if ($col === '') {
            return ['ok' => false, 'success' => false, 'error' => 'Invalid collection name.', 'status_code' => 400];
        }

        // Strip internal routing keys
        unset($payload['_site'], $payload['slug']);
        if (empty($payload)) {
            return ['ok' => false, 'success' => false, 'error' => 'Record payload cannot be empty.', 'status_code' => 400];
        }

        $schema = self::getCollectionSchema($siteId, $col);
        if ($schema) {
            if (!$isTeamMember && ($schema['add_rule'] ?? 'public') === 'private') {
                return ['ok' => false, 'success' => false, 'error' => 'Public additions are disabled for this collection.', 'status_code' => 403];
            }
            $validated = self::validateAgainstSchema($payload, $schema);
            if (!$validated['ok']) {
                return ['ok' => false, 'success' => false, 'error' => $validated['error'], 'status_code' => 400];
            }
            $payload = $validated['data'];
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > self::MAX_PAYLOAD_BYTES) {
            return ['ok' => false, 'success' => false, 'error' => 'Record payload exceeds 16KB limit.', 'status_code' => 413];
        }

        $db = Database::getConnection();
        $countStmt = $db->prepare("SELECT COUNT(*) FROM site_data_records WHERE site_id = ?");
        $countStmt->execute([$siteId]);
        if ((int)$countStmt->fetchColumn() >= self::MAX_RECORDS_PER_SITE) {
            return ['ok' => false, 'success' => false, 'error' => 'Site data storage limit reached.', 'status_code' => 429];
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $stmt = $db->prepare("INSERT INTO site_data_records (site_id, collection, data_json, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$siteId, $col, $json, $ip]);
        $id = (int)$db->lastInsertId();

        $res = [
            'ok' => true,
            'success' => true,
            'id' => $id,
            'collection' => $col,
        ];
        // Only echo saved record if reading is public or caller is a team member
        if ($isTeamMember || !$schema || ($schema['read_rule'] ?? 'private') === 'public') {
            $res['record'] = [
                'id' => $id,
                'collection' => $col,
                'data' => $payload,
            ];
        }
        return $res;
    }

    /**
     * Delete a record owned by a site.
     */
    public static function deleteRecord(int $id, int $siteId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM site_data_records WHERE id = ? AND site_id = ?");
        return $stmt->execute([$id, $siteId]);
    }

    /**
     * Summarize collections (combining configured schemas + stored records) for a site.
     */
    public static function getCollectionsSummary(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT collection, COUNT(*) as record_count, MAX(created_at) as last_updated FROM site_data_records WHERE site_id = ? GROUP BY collection ORDER BY last_updated DESC");
        $stmt->execute([$siteId]);
        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['collection']] = $row;
        }

        $schemas = self::listCollectionSchemas($siteId);
        $merged = [];
        foreach ($schemas as $s) {
            $name = $s['collection_name'];
            $c = $counts[$name] ?? null;
            $merged[$name] = [
                'collection' => $name,
                'record_count' => $c ? (int)$c['record_count'] : 0,
                'last_updated' => $c['last_updated'] ?? $s['updated_at'],
                'read_rule' => $s['read_rule'],
                'add_rule' => $s['add_rule'],
                'fields' => $s['fields'],
            ];
        }
        foreach ($counts as $name => $c) {
            if (!isset($merged[$name])) {
                $merged[$name] = [
                    'collection' => $name,
                    'record_count' => (int)$c['record_count'],
                    'last_updated' => $c['last_updated'],
                    'read_rule' => 'public',
                    'add_rule' => 'public',
                    'fields' => [],
                ];
            }
        }
        return array_values($merged);
    }

    /**
     * Export collection records as CSV.
     */
    public static function exportCsv(int $siteId, string $collection): string {
        $records = self::listRecords($siteId, $collection, 100);
        $keys = ['id', 'created_at'];
        foreach ($records as $r) {
            foreach (array_keys($r['data']) as $k) {
                if (!in_array($k, $keys, true)) {
                    $keys[] = $k;
                }
            }
        }

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, $keys, ',', '"', '');
        foreach ($records as $r) {
            $line = [];
            foreach ($keys as $k) {
                if ($k === 'id') {
                    $line[] = $r['id'];
                } elseif ($k === 'created_at') {
                    $line[] = $r['created_at'];
                } else {
                    $val = $r['data'][$k] ?? '';
                    $line[] = is_scalar($val) ? (string)$val : json_encode($val);
                }
            }
            fputcsv($fh, $line, ',', '"', '');
        }
        rewind($fh);
        return stream_get_contents($fh) ?: '';
    }
}
