<?php

/**
 * PageDock Expiring File Transfer (/transfer & /t/{code})
 */
class TransferManager {

    private const MAX_BYTES = 52428800; // 50 MB

    public static function upload(?int $userId, array $file, string $ttl = '7d'): array {
        if (empty($file['tmp_name']) || (!is_uploaded_file($file['tmp_name']) && !file_exists($file['tmp_name']))) {
            return ['success' => false, 'error' => 'No file uploaded.'];
        }
        $size = (int)($file['size'] ?? filesize($file['tmp_name']));
        if ($size <= 0 || $size > self::MAX_BYTES) {
            return ['success' => false, 'error' => 'File must be between 1 byte and 50 MB.'];
        }

        $origName = basename((string)($file['name'] ?? 'file'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (in_array($ext, ['php', 'phtml', 'exe', 'bat', 'sh', 'msi'], true)) {
            return ['success' => false, 'error' => "File type .{$ext} is not allowed."];
        }

        $code = substr(bin2hex(random_bytes(5)), 0, 10);
        $dir = (defined('STORAGE_DIR') ? STORAGE_DIR : DATA_DIR) . '/transfers';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $dest = $dir . '/' . $code . ($ext ? '.' . $ext : '');
        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $dest)
            : copy($file['tmp_name'], $dest);

        if (!$moved) {
            return ['success' => false, 'error' => 'Failed to store transfer file.'];
        }

        $days = match ($ttl) {
            '1d' => 1,
            '30d' => 30,
            default => 7,
        };
        $expiresAt = date('Y-m-d H:i:s', time() + $days * 86400);
        $mime = mime_content_type($dest) ?: ($file['type'] ?? 'application/octet-stream');

        if (class_exists('R2Storage') && R2Storage::isConfigured()) {
            R2Storage::putObject('transfers/' . basename($dest), (string)file_get_contents($dest), $mime);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO file_transfers (user_id, code, original_name, mime_type, size_bytes, storage_path, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$userId, $code, $origName, $mime, $size, $dest, $expiresAt]);

        return [
            'success' => true,
            'code' => $code,
            'original_name' => $origName,
            'size_bytes' => $size,
            'expires_at' => $expiresAt,
            'url' => url('t/' . $code),
        ];
    }

    public static function getByCode(string $code): ?array {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM file_transfers WHERE code = ?");
        $stmt->execute([trim($code)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function incrementDownloads(int $id): void {
        $db = Database::getConnection();
        $db->prepare("UPDATE file_transfers SET downloads = downloads + 1 WHERE id = ?")->execute([$id]);
    }
}
