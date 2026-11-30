<?php

class UploadQuota
{
    private PDO $db;

    public const BYTES_PER_MEGABYTE = 1024 * 1024; // Bytes in one megabyte.

    public const MAX_DAILY_UPLOAD = 100 * self::BYTES_PER_MEGABYTE; // Maximum upload volume per user in 24 hours.
    public const MAX_TOTAL_STORAGE = 500 * self::BYTES_PER_MEGABYTE; // Maximum stored post-media size per user.
    public const MAX_POST_MEDIA_FILES = 5; // Maximum images or videos attached to one post.
    public const MAX_POST_MEDIA_SIZE = 35 * self::BYTES_PER_MEGABYTE; // Maximum combined media size per post.
    public const MAX_PROFILE_IMAGE_SIZE = 10 * self::BYTES_PER_MEGABYTE; // Maximum size for a profile or cover image.
    public const MAX_COMMENT_IMAGE_SIZE = 5 * self::BYTES_PER_MEGABYTE; // Maximum size for a comment image.
    public const MAX_IMAGE_SIDE = 6000; // Maximum image width or height, in pixels.
    public const MAX_IMAGE_PIXELS = 24_000_000; // Maximum total pixels in an image.

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getDailyUploadUsage(int $userId): int
    {
        $stmt = $this->db->prepare("
        SELECT COALESCE(SUM(file_size), 0)
        FROM upload_history
        WHERE user_id = ?
        AND uploaded_at >= NOW() - INTERVAL 24 HOUR
    ");

        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    public function getStorageUsage(int $userId): int
    {
        $stmt = $this->db->prepare("
            SELECT COALESCE(SUM(pm.file_size), 0)
            FROM post_media pm
            INNER JOIN post p ON p.post_id = pm.post_id
            WHERE p.user_id = ?
        ");

        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    public function canUpload(
        int $userId,
        int $newFileSize
    ): bool {
        $dailyUsage = $this->getDailyUploadUsage($userId);
        $storageUsage = $this->getStorageUsage($userId);

        if ($dailyUsage + $newFileSize > self::MAX_DAILY_UPLOAD) {
            return false;
        }

        if ($storageUsage + $newFileSize > self::MAX_TOTAL_STORAGE) {
            return false;
        }

        return true;
    }
    public function recordUploads(int $userId, array $fileSizes): void
    {
        $stmt = $this->db->prepare("
        INSERT INTO upload_history (user_id, file_size)
        VALUES (?, ?)
    ");

        foreach ($fileSizes as $fileSize) {
            $stmt->execute([$userId, $fileSize]);
        }
    }
}
