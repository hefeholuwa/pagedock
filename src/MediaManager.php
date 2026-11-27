<?php

/**
 * PageDock Media Library Manager
 *
 * Stores reusable account assets under public/media/{user_id}/
 * and tracks them in the media_files table.
 */
class MediaManager {

    private const MAX_FILE_BYTES = 10485760; // 10 MB
    private const ALLOWED_EXTS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'woff', 'woff2', 'ttf', 'pdf', 'mp4', 'webm', 'mp3', 'json', 'css'];

    public static function listByUser(int $userId): array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM media_files WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    public static function upload(int $userId, array $file): array {
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) && !file_exists($file['tmp_name'])) {
            return ['success' => false, 'error' => 'No valid file uploaded.'];
        }
        $size = (int)($file['size'] ?? filesize($file['tmp_name']));
        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            return ['success' => false, 'error' => 'File must be between 1 byte and 10 MB.'];
        }

        $origName = basename((string)($file['name'] ?? 'asset'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTS, true)) {
            return ['success' => false, 'error' => "File type .{$ext} is not allowed in Media Library."];
        }

        $safeBase = preg_replace('/[^a-zA-Z0-9_-]/', '-', pathinfo($origName, PATHINFO_FILENAME));
        $safeBase = trim($safeBase, '-') ?: 'media';
        $filename = $safeBase . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;

        $relDir = 'media/' . $userId;
        $absDir = PUBLIC_DIR . '/' . $relDir;
        if (!is_dir($absDir)) {
            mkdir($absDir, 0775, true);
        }

        $destAbs = $absDir . '/' . $filename;
        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $destAbs)
            : copy($file['tmp_name'], $destAbs);

        if (!$moved) {
            return ['success' => false, 'error' => 'Failed to save media file.'];
        }

        $mime = mime_content_type($destAbs) ?: ($file['type'] ?? 'application/octet-stream');
        $urlPath = '/' . $relDir . '/' . $filename;

        if (class_exists('R2Storage') && R2Storage::isConfigured()) {
            R2Storage::putObject($relDir . '/' . $filename, (string)file_get_contents($destAbs), $mime);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO media_files (user_id, filename, original_name, mime_type, size_bytes, storage_path, url_path) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $filename, $origName, $mime, $size, $destAbs, $urlPath]);

        return [
            'success' => true,
            'id' => (int)$db->lastInsertId(),
            'filename' => $filename,
            'original_name' => $origName,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'url' => url(ltrim($urlPath, '/')),
            'url_path' => $urlPath,
        ];
    }

    public static function delete(int $id, int $userId): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM media_files WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        if (!empty($row['storage_path']) && file_exists($row['storage_path'])) {
            @unlink($row['storage_path']);
        }
        if (class_exists('R2Storage') && R2Storage::isConfigured() && !empty($row['url_path'])) {
            R2Storage::deleteObject(ltrim((string)$row['url_path'], '/'));
        }
        $del = $db->prepare("DELETE FROM media_files WHERE id = ? AND user_id = ?");
        return $del->execute([$id, $userId]);
    }
}
