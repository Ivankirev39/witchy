<?php

require_once __DIR__ . "/UploadQuota.php";

class PostRateLimitException extends RuntimeException {}

class Post
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function getPostMedia(int $postId): array
    {
        $sql = "
            SELECT media_id, file, media_type, sort_order, file_size
            FROM post_media
            WHERE post_id = ?
            ORDER BY sort_order ASC, media_id ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$postId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    public function createPostWithMedia(
        int $userId,
        string $title,
        string $description,
        string $topic,
        string $sources,
        array $mediaRecords
    ): int {
        $this->db->beginTransaction();

        try {
            $lockStmt = $this->db->prepare("
                SELECT user_id
                FROM users
                WHERE user_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$userId]);

            // Check the user's post creation limits over the last 24 hours.
            $postLimitStmt = $this->db->prepare("
                SELECT
                    COALESCE(
                        SUM(created_at >= NOW() - INTERVAL 1 MINUTE),
                        0
                    ) AS recent_posts,
                    COALESCE(
                        SUM(created_at >= NOW() - INTERVAL 1 HOUR),
                        0
                    ) AS hourly_posts,
                    COUNT(*) AS daily_posts
                FROM post
                WHERE user_id = ?
                AND created_at >= NOW() - INTERVAL 24 HOUR
            ");

            $postLimitStmt->execute([$userId]);
            $postCounts = $postLimitStmt->fetch(PDO::FETCH_ASSOC);

            if ((int) $postCounts["recent_posts"] >= 1) {
                throw new PostRateLimitException(
                    "Please wait a minute before publishing another post."
                );
            }

            if ((int) $postCounts["hourly_posts"] >= 5) {
                throw new PostRateLimitException(
                    "You've reached the limit of 5 posts per hour. Please try again later."
                );
            }

            if ((int) $postCounts["daily_posts"] >= 15) {
                throw new PostRateLimitException(
                    "You've reached the limit of 15 posts in 24 hours. Please try again later."
                );
            }

            // Prevent identical posts from being published repeatedly.
            $duplicateStmt = $this->db->prepare("
                SELECT post_id
                FROM post
                WHERE user_id = ?
                AND title = ?
                AND description = ?
                AND topic = ?
                AND sources = ?
                AND created_at >= NOW() - INTERVAL 24 HOUR
                LIMIT 1
            ");

            $duplicateStmt->execute([
                $userId,
                $title,
                $description,
                $topic,
                $sources
            ]);

            if ($duplicateStmt->fetchColumn() !== false) {
                throw new PostRateLimitException(
                    "You've already published an identical post within the last 24 hours. Please try again later."
                );
            }

            // Check the user's upload history from the last 24 hours.
            $dailyStmt = $this->db->prepare("
                SELECT COALESCE(SUM(file_size), 0)
                FROM upload_history
                WHERE user_id = ?
                AND uploaded_at >= NOW() - INTERVAL 24 HOUR
            ");

            $dailyStmt->execute([$userId]);
            $dailyUsage = (int) $dailyStmt->fetchColumn();

            // Check the user's total stored post media.
            $storageStmt = $this->db->prepare("
                SELECT COALESCE(SUM(pm.file_size), 0)
                FROM post_media pm
                INNER JOIN post p ON p.post_id = pm.post_id
                WHERE p.user_id = ?
            ");

            $storageStmt->execute([$userId]);
            $storageUsage = (int) $storageStmt->fetchColumn();

            // Calculate the size of the new upload.
            $newUploadSize = array_sum(
                array_column($mediaRecords, "file_size")
            );

            // Enforce the upload limits.
            if ($dailyUsage + $newUploadSize > UploadQuota::MAX_DAILY_UPLOAD) {
                throw new RuntimeException("Daily upload limit exceeded.");
            }

            // Enforce the total storage limit.
            if ($storageUsage + $newUploadSize > UploadQuota::MAX_TOTAL_STORAGE) {
                throw new RuntimeException("Total storage limit exceeded.");
            }

            // Create the post.
            $stmt = $this->db->prepare("
                INSERT INTO post (user_id, title, description, topic, sources)
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                $title,
                $description,
                $topic,
                $sources
            ]);

            $postId = (int) $this->db->lastInsertId();

            // Insert the post's media.
            if ($mediaRecords !== []) {
                $mediaStmt = $this->db->prepare("
                    INSERT INTO post_media (
                        post_id,
                        file,
                        media_type,
                        sort_order,
                        file_size
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                foreach ($mediaRecords as $index => $media) {
                    $mediaStmt->execute([
                        $postId,
                        $media["file"],
                        $media["media_type"],
                        $index + 1,
                        $media["file_size"]
                    ]);
                }
            }

            // Record uploads so deleting a post does not restore daily allowance.
            $historyStmt = $this->db->prepare("
                INSERT INTO upload_history (user_id, file_size)
                VALUES (?, ?)
            ");

            foreach ($mediaRecords as $media) {
                $historyStmt->execute([
                    $userId,
                    $media["file_size"]
                ]);
            }

            $this->db->commit();

            return $postId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }


    public function getPostById(int $postId, int $viewerId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT
                post.*,
                users.username,
                users.profile_image,

                (
                    SELECT COUNT(*)
                    FROM post_like
                    WHERE post_like.post_id = post.post_id
                ) AS like_count,

                (
                    SELECT COUNT(*)
                    FROM comment
                    WHERE comment.post_id = post.post_id
                    AND comment.deleted_at IS NULL
                ) AS comment_count,

                EXISTS (
                    SELECT 1
                    FROM post_like
                    WHERE post_like.post_id = post.post_id
                    AND post_like.user_id = ?
                ) AS user_liked,

                EXISTS (
                    SELECT 1
                    FROM save
                    WHERE save.post_id = post.post_id
                    AND save.user_id = ?
                ) AS user_saved,

                EXISTS (
                    SELECT 1
                    FROM follow
                    WHERE follow.follower_id = ?
                    AND follow.following_id = post.user_id
                ) AS user_follows

            FROM post
            INNER JOIN users ON users.user_id = post.user_id
            WHERE post.post_id = ?
        ");

        $stmt->execute([
            $viewerId,
            $viewerId,
            $viewerId,
            $postId
        ]);

        $post = $stmt->fetch(PDO::FETCH_ASSOC);

        return $post === false ? null : $post;
    }

    public function getPostOwnerId(int $postId): ?int
    {
        $stmt = $this->db->prepare("
            SELECT user_id
            FROM post
            WHERE post_id = ?
        ");

        $stmt->execute([$postId]);

        $ownerId = $stmt->fetchColumn();

        return $ownerId === false ? null : (int) $ownerId;
    }

    public function updatePost(
        int $postId,
        int $userId,
        string $title,
        string $description,
        string $topic,
        string $sources
    ): bool {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare("
                SELECT post_id
                FROM post
                WHERE post_id = ? AND user_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$postId, $userId]);

            if ($stmt->fetchColumn() === false) {
                $this->db->rollBack();
                return false;
            }

            $stmt = $this->db->prepare("
                UPDATE post
                SET title = ?,
                    description = ?,
                    topic = ?,
                    sources = ?
                WHERE post_id = ? AND user_id = ?
            ");

            $stmt->execute([
                $title,
                $description,
                $topic,
                $sources,
                $postId,
                $userId
            ]);

            $this->db->commit();

            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function updatePostWithMedia(
        int $postId,
        int $userId,
        string $title,
        string $description,
        string $topic,
        string $sources,
        array $mediaRecords,
        array $removeMediaIds
    ): ?array {
        $this->db->beginTransaction();

        try {
            $lockStmt = $this->db->prepare("
                SELECT user_id
                FROM users
                WHERE user_id = ?
                FOR UPDATE
            ");

            $lockStmt->execute([$userId]);

            $postStmt = $this->db->prepare("
                SELECT post_id
                FROM post
                WHERE post_id = ? AND user_id = ?
                FOR UPDATE
            ");

            $postStmt->execute([$postId, $userId]);

            if ($postStmt->fetchColumn() === false) {
                $this->db->rollBack();
                return null;
            }

            $mediaStmt = $this->db->prepare("
                SELECT media_id, file, file_size
                FROM post_media
                WHERE post_id = ?
                FOR UPDATE
            ");

            $mediaStmt->execute([$postId]);
            $existingMedia = $mediaStmt->fetchAll(PDO::FETCH_ASSOC);

            $existingMediaById = [];

            foreach ($existingMedia as $media) {
                $existingMediaById[(int) $media["media_id"]] = $media;
            }

            $removeMediaIds = array_values(array_unique(array_map(
                "intval",
                $removeMediaIds
            )));

            $removedFiles = [];
            $removedSize = 0;

            foreach ($removeMediaIds as $mediaId) {
                if (!isset($existingMediaById[$mediaId])) {
                    throw new RuntimeException("Invalid media selection.");
                }

                $removedFiles[] = $existingMediaById[$mediaId]["file"];
                $removedSize += (int) $existingMediaById[$mediaId]["file_size"];
            }

            $remainingMedia = [];

            foreach ($existingMedia as $media) {
                if (!in_array((int) $media["media_id"], $removeMediaIds, true)) {
                    $remainingMedia[] = $media;
                }
            }

            // Enforce the maximum number of media files per post.
            if (
                count($remainingMedia) + count($mediaRecords) >
                UploadQuota::MAX_POST_MEDIA_FILES
            ) {
                throw new RuntimeException("Post media limit exceeded.");
            }

            $newUploadSize = array_sum(
                array_column($mediaRecords, "file_size")
            );

            $remainingSize = array_sum(
                array_column($remainingMedia, "file_size")
            );

            if (
                $remainingSize + $newUploadSize >
                UploadQuota::MAX_POST_MEDIA_SIZE
            ) {
                throw new RuntimeException("Post media size limit exceeded.");
            }

            if ($mediaRecords !== []) {
                $dailyStmt = $this->db->prepare("
                    SELECT COALESCE(SUM(file_size), 0)
                    FROM upload_history
                    WHERE user_id = ?
                    AND uploaded_at >= NOW() - INTERVAL 24 HOUR
                ");

                $dailyStmt->execute([$userId]);
                $dailyUsage = (int) $dailyStmt->fetchColumn();

                $storageStmt = $this->db->prepare("
                    SELECT COALESCE(SUM(pm.file_size), 0)
                    FROM post_media pm
                    INNER JOIN post p ON p.post_id = pm.post_id
                    WHERE p.user_id = ?
                ");

                $storageStmt->execute([$userId]);
                $storageUsage = (int) $storageStmt->fetchColumn();

                // Enforce the daily upload limit.
                if ($dailyUsage + $newUploadSize > UploadQuota::MAX_DAILY_UPLOAD) {
                    throw new RuntimeException("Daily upload limit exceeded.");
                }

                // Enforce the total storage limit, accounting for removed media.
                if (
                    $storageUsage - $removedSize + $newUploadSize >
                    UploadQuota::MAX_TOTAL_STORAGE
                ) {
                    throw new RuntimeException("Total storage limit exceeded.");
                }
            }

            $updateStmt = $this->db->prepare("
                UPDATE post
                SET title = ?,
                    description = ?,
                    topic = ?,
                    sources = ?
                WHERE post_id = ? AND user_id = ?
            ");

            $updateStmt->execute([
                $title,
                $description,
                $topic,
                $sources,
                $postId,
                $userId
            ]);

            if ($removeMediaIds !== []) {
                $placeholders = implode(
                    ",",
                    array_fill(0, count($removeMediaIds), "?")
                );

                $deleteStmt = $this->db->prepare("
                    DELETE FROM post_media
                    WHERE post_id = ?
                    AND media_id IN ($placeholders)
                ");

                $deleteStmt->execute(array_merge([$postId], $removeMediaIds));
            }

            $sortOrder = 1;

            $sortStmt = $this->db->prepare("
                UPDATE post_media
                SET sort_order = ?
                WHERE media_id = ? AND post_id = ?
            ");

            foreach ($remainingMedia as $media) {
                $sortStmt->execute([
                    $sortOrder,
                    $media["media_id"],
                    $postId
                ]);

                $sortOrder++;
            }

            if ($mediaRecords !== []) {
                $insertStmt = $this->db->prepare("
                    INSERT INTO post_media (
                        post_id,
                        file,
                        media_type,
                        sort_order,
                        file_size
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $historyStmt = $this->db->prepare("
                    INSERT INTO upload_history (user_id, file_size)
                    VALUES (?, ?)
                ");

                foreach ($mediaRecords as $media) {
                    $insertStmt->execute([
                        $postId,
                        $media["file"],
                        $media["media_type"],
                        $sortOrder,
                        $media["file_size"]
                    ]);

                    $historyStmt->execute([
                        $userId,
                        $media["file_size"]
                    ]);

                    $sortOrder++;
                }
            }

            $this->db->commit();

            return $removedFiles;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function getLikedPosts(
        int $userId,
        string $topic,
        string $sort
    ): array {
        $orderByOptions = [
            "newest_post" => "p.created_at DESC",
            "oldest_post" => "p.created_at ASC",
            "title_asc" => "p.title ASC"
        ];

        $orderBy = $orderByOptions[$sort] ?? $orderByOptions["newest_post"];

        $sql = "
            SELECT
                p.post_id,
                p.title,
                p.description,
                p.topic,
                p.created_at,
                u.username,
                pm.file AS media_file,
                pm.media_type

            FROM post_like pl

            INNER JOIN post p
                ON p.post_id = pl.post_id

            INNER JOIN users u
                ON u.user_id = p.user_id

            LEFT JOIN post_media pm
                ON pm.media_id = (
                    SELECT pm2.media_id
                    FROM post_media pm2
                    WHERE pm2.post_id = p.post_id
                    ORDER BY pm2.sort_order ASC, pm2.media_id ASC
                    LIMIT 1
                )

            WHERE pl.user_id = ?
        ";

        $params = [$userId];

        if ($topic !== "") {
            $sql .= " AND p.topic = ?";
            $params[] = $topic;
        }

        $sql .= " ORDER BY " . $orderBy;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSavedPosts(
        int $userId,
        string $topic,
        string $sort
    ): array {
        $orderByOptions = [
            "newest_saved" => "s.created_at DESC",
            "oldest_saved" => "s.created_at ASC",
            "newest_post" => "p.created_at DESC",
            "oldest_post" => "p.created_at ASC",
            "title_asc" => "p.title ASC"
        ];

        $orderBy = $orderByOptions[$sort] ?? $orderByOptions["newest_saved"];

        $sql = "
            SELECT
                p.post_id,
                p.user_id,
                p.title,
                p.description,
                p.topic,
                p.created_at,
                u.username,
                pm.file AS media_file,
                pm.media_type

            FROM save s

            INNER JOIN post p
                ON p.post_id = s.post_id

            INNER JOIN users u
                ON u.user_id = p.user_id

            LEFT JOIN post_media pm
                ON pm.media_id = (
                    SELECT pm2.media_id
                    FROM post_media pm2
                    WHERE pm2.post_id = p.post_id
                    ORDER BY pm2.sort_order ASC, pm2.media_id ASC
                    LIMIT 1
                )

            WHERE s.user_id = ?
        ";

        $params = [$userId];

        if ($topic !== "") {
            $sql .= " AND p.topic = ?";
            $params[] = $topic;
        }

        $sql .= " ORDER BY " . $orderBy;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deletePost(int $postId, int $userId): ?array
    {
        $this->db->beginTransaction();

        try {
            $stmt = $this->db->prepare("
                SELECT post_id
                FROM post
                WHERE post_id = ? AND user_id = ?
                FOR UPDATE
            ");

            $stmt->execute([$postId, $userId]);

            if ($stmt->fetchColumn() === false) {
                $this->db->rollBack();
                return null;
            }

            $stmt = $this->db->prepare("
                SELECT file
                FROM post_media
                WHERE post_id = ?
            ");

            $stmt->execute([$postId]);
            $postFiles = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $stmt = $this->db->prepare("
                SELECT media_file
                FROM comment
                WHERE post_id = ? AND media_file IS NOT NULL
            ");

            $stmt->execute([$postId]);
            $commentFiles = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $stmt = $this->db->prepare("
                DELETE FROM post
                WHERE post_id = ? AND user_id = ?
            ");

            $stmt->execute([$postId, $userId]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException("Post was not deleted.");
            }

            $this->db->commit();

            return [
                "posts" => $postFiles,
                "comments" => $commentFiles
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function searchExplorePosts(
        string $search,
        string $topic,
        string $sort,
        int $limit,
        int $offset,
        string $tab,
        int $userId
    ): array {
        $tab = in_array($tab, ["all", "hot", "popular"], true)
            ? $tab
            : "all";

        $orderByOptions = [
            "newest" => "p.created_at DESC",
            "oldest" => "p.created_at ASC",
            "title_asc" => "p.title ASC",
            "title_desc" => "p.title DESC"
        ];

        $orderBy = $orderByOptions[$sort] ?? $orderByOptions["newest"];

        $limit = max(1, min($limit, 50));
        $offset = max(0, $offset);

        $sql = "
            SELECT
                p.post_id,
                p.user_id,
                p.title,
                p.description,
                p.topic,
                p.created_at,
                p.is_sticky,
                u.username,

                EXISTS (
                    SELECT 1
                    FROM post_like pl_user
                    WHERE pl_user.post_id = p.post_id
                    AND pl_user.user_id = ?
                ) AS user_liked,

                pm.file AS media_file,
                pm.media_type,

                (
                    SELECT COUNT(*)
                    FROM post_like pl
                    WHERE pl.post_id = p.post_id
                ) AS like_count,

                (
                    SELECT COUNT(*)
                    FROM comment c
                    WHERE c.post_id = p.post_id
                    AND c.deleted_at IS NULL
                ) AS comment_count,

                (
                    SELECT COUNT(*)
                    FROM post_like pl
                    WHERE pl.post_id = p.post_id
                    AND pl.liked_at >= NOW() - INTERVAL 48 HOUR
                ) AS recent_like_count,

                (
                    SELECT COUNT(*)
                    FROM comment c
                    WHERE c.post_id = p.post_id
                    AND c.deleted_at IS NULL
                    AND c.created_at >= NOW() - INTERVAL 48 HOUR
                ) AS recent_comment_count

            FROM post p

            INNER JOIN users u
                ON u.user_id = p.user_id

            LEFT JOIN post_media pm
                ON pm.media_id = (
                    SELECT pm2.media_id
                    FROM post_media pm2
                    WHERE pm2.post_id = p.post_id
                    ORDER BY pm2.sort_order ASC, pm2.media_id ASC
                    LIMIT 1
                )
        ";

        $conditions = [];
        $params = [$userId];

        if ($search !== "") {
            $conditions[] = "(
                p.title LIKE ?
                OR p.description LIKE ?
                OR p.topic LIKE ?
                OR u.username LIKE ?
            )";

            $term = "%" . $search . "%";

            array_push(
                $params,
                $term,
                $term,
                $term,
                $term
            );
        }

        if ($topic !== "") {
            $conditions[] = "p.topic = ?";
            $params[] = $topic;
        }

        if ($tab === "hot") {
            $conditions[] = "(
                EXISTS (
                    SELECT 1
                    FROM post_like pl
                    WHERE pl.post_id = p.post_id
                    AND pl.liked_at >= NOW() - INTERVAL 48 HOUR
                )
                OR EXISTS (
                    SELECT 1
                    FROM comment c
                    WHERE c.post_id = p.post_id
                    AND c.created_at >= NOW() - INTERVAL 48 HOUR
                )
            )";

            $orderBy = "
                (
                    (
                        SELECT COUNT(*)
                        FROM post_like pl
                        WHERE pl.post_id = p.post_id
                        AND pl.liked_at >= NOW() - INTERVAL 48 HOUR
                    )
                    +
                    3 * (
                        SELECT COUNT(*)
                        FROM comment c
                        WHERE c.post_id = p.post_id
                        AND c.created_at >= NOW() - INTERVAL 48 HOUR
                    )
                ) DESC,
                p.created_at DESC
            ";
        } elseif ($tab === "popular") {
            $orderBy = "
                (
                    (
                        SELECT COUNT(*)
                        FROM post_like pl
                        WHERE pl.post_id = p.post_id
                    )
                    +
                    3 * (
                        SELECT COUNT(*)
                        FROM comment c
                        WHERE c.post_id = p.post_id
                    )
                ) DESC,
                p.created_at DESC
            ";
        }

        if ($conditions !== []) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }

        $sql .= "
            ORDER BY p.is_sticky DESC, {$orderBy}
            LIMIT ? OFFSET ?
        ";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $index => $value) {
            $stmt->bindValue(
                $index + 1,
                $value,
                $index === 0 ? PDO::PARAM_INT : PDO::PARAM_STR
            );
        }

        $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countExplorePosts(
        string $search,
        string $topic,
        string $tab = "all"
    ): int {
        $tab = in_array($tab, ["all", "hot", "popular"], true)
            ? $tab
            : "all";

        $sql = "
            SELECT COUNT(*)
            FROM post p
            INNER JOIN users u
                ON u.user_id = p.user_id
        ";

        $conditions = [];
        $params = [];

        if ($search !== "") {
            $conditions[] = "(
                p.title LIKE ?
                OR p.description LIKE ?
                OR p.topic LIKE ?
                OR u.username LIKE ?
            )";

            $term = "%" . $search . "%";

            array_push(
                $params,
                $term,
                $term,
                $term,
                $term
            );
        }

        if ($topic !== "") {
            $conditions[] = "p.topic = ?";
            $params[] = $topic;
        }

        if ($tab === "hot") {
            $conditions[] = "(
                EXISTS (
                    SELECT 1
                    FROM post_like pl
                    WHERE pl.post_id = p.post_id
                    AND pl.liked_at >= NOW() - INTERVAL 48 HOUR
                )
                OR EXISTS (
                    SELECT 1
                    FROM comment c
                    WHERE c.post_id = p.post_id
                    AND c.created_at >= NOW() - INTERVAL 48 HOUR
                )
            )";
        }

        if ($conditions !== []) {
            $sql .= " WHERE " . implode(" AND ", $conditions);
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
}
