<?php

/**
 * PageDock Scoped Site Data API (/ __pd/data/{collection})
 *
 * Provides a lightweight, per-site JSON collection store in SQLite/MySQL
 * for AI-generated bookings, waitlists, directories, polls, and micro-apps.
 */
class SiteData {

    private const MAX_PAYLOAD_BYTES = 16384;
    private const MAX_RECORDS_PER_SITE = 5000;

    public static function sanitizeCollection(string $raw): string {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($raw));
        return substr($clean, 0, 64);
    }

    /**
     * List records in a collection for a site.
     */
    public static function listRecords(int $siteId, string $collection, int $limit = 50, int $offset = 0): array {
        $col = self::sanitizeCollection($collection);
        if ($col === '') {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $offset = max(0, $offset);

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, collection, data_json, created_at, updated_at FROM site_data_records WHERE site_id = ? AND collection = ? ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute([$siteId, $col]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['data'] = json_decode($row['data_json'], true) ?: [];
            unset($row['data_json']);
        }
        return $rows;
    }

    /**
     * Create a new record in a collection.
     */
    public static function createRecord(int $siteId, string $collection, array $payload): array {
        $col = self::sanitizeCollection($collection);
        if ($col === '') {
            return ['ok' => false, 'success' => false, 'error' => 'Invalid collection name.', 'status_code' => 400];
        }

        // Strip internal routing keys
        unset($payload['_site'], $payload['slug']);
        if (empty($payload)) {
            return ['ok' => false, 'success' => false, 'error' => 'Record payload cannot be empty.', 'status_code' => 400];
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

        return [
            'ok' => true,
            'success' => true,
            'id' => $id,
            'collection' => $col,
            'record' => [
                'id' => $id,
                'collection' => $col,
                'data' => $payload,
            ],
        ];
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
     * Summarize collections and record counts for a site.
     */
    public static function getCollectionsSummary(int $siteId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT collection, COUNT(*) as record_count, MAX(created_at) as last_updated FROM site_data_records WHERE site_id = ? GROUP BY collection ORDER BY last_updated DESC");
        $stmt->execute([$siteId]);
        return $stmt->fetchAll();
    }
}
