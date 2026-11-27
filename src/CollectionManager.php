<?php

/**
 * PageDock Multi-Site Showcase Collections (/c/{slug})
 *
 * Groups multiple PageDock sites under one shareable portfolio or client handoff link.
 */
class CollectionManager {

    public static function listByUser(int $userId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            SELECT c.*, (SELECT COUNT(*) FROM collection_sites cs WHERE cs.collection_id = c.id) as site_count
            FROM site_collections c
            WHERE c.user_id = ?
            ORDER BY c.created_at DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function create(int $userId, string $title, string $description = '', ?string $preferredSlug = null): array {
        $title = trim($title);
        if ($title === '') {
            return ['success' => false, 'error' => 'Collection title is required.'];
        }
        $base = preg_replace('/[^a-z0-9-]+/', '-', strtolower($preferredSlug ?: $title));
        $base = trim($base, '-') ?: 'collection';
        $slug = $base . '-' . substr(bin2hex(random_bytes(3)), 0, 5);

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO site_collections (user_id, slug, title, description) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $slug, $title, trim($description)]);
        return ['success' => true, 'id' => (int)$db->lastInsertId(), 'slug' => $slug, 'url' => url('c/' . $slug)];
    }

    public static function getBySlug(string $slug): ?array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM site_collections WHERE slug = ?");
        $stmt->execute([$slug]);
        $col = $stmt->fetch();
        if (!$col) return null;

        $sStmt = $db->prepare("
            SELECT s.*
            FROM collection_sites cs
            JOIN sites s ON s.id = cs.site_id
            WHERE cs.collection_id = ? AND s.is_suspended = 0
            ORDER BY cs.sort_order ASC, s.created_at DESC
        ");
        $sStmt->execute([(int)$col['id']]);
        $col['sites'] = $sStmt->fetchAll();
        return $col;
    }

    public static function addSite(int $collectionId, int $userId, int $siteId): bool {
        $db = Database::getConnection();
        $own = $db->prepare("SELECT id FROM site_collections WHERE id = ? AND user_id = ?");
        $own->execute([$collectionId, $userId]);
        if (!$own->fetch()) return false;

        $stmt = $db->prepare("INSERT OR IGNORE INTO collection_sites (collection_id, site_id) VALUES (?, ?)");
        return $stmt->execute([$collectionId, $siteId]);
    }

    public static function removeSite(int $collectionId, int $userId, int $siteId): bool {
        $db = Database::getConnection();
        $own = $db->prepare("SELECT id FROM site_collections WHERE id = ? AND user_id = ?");
        $own->execute([$collectionId, $userId]);
        if (!$own->fetch()) return false;

        $stmt = $db->prepare("DELETE FROM collection_sites WHERE collection_id = ? AND site_id = ?");
        return $stmt->execute([$collectionId, $siteId]);
    }

    public static function delete(int $collectionId, int $userId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM site_collections WHERE id = ? AND user_id = ?");
        return $stmt->execute([$collectionId, $userId]);
    }
}
