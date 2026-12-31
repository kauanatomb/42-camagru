<?php
class Comment
{
    public const MAX_LENGTH = 1000;

    public static function create(int $userId, int $imageId, string $content): int
    {
        $stmt = Database::get()->prepare(
            'INSERT INTO comments (user_id, image_id, content)
             VALUES (:user_id, :image_id, :content)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'image_id' => $imageId,
            'content' => $content,
        ]);
        return (int) Database::get()->lastInsertId();
    }

    public static function findForImage(int $imageId): array
    {
        $stmt = Database::get()->prepare(
            'SELECT comments.id, comments.content, comments.created_at, users.username
             FROM comments
             INNER JOIN users ON users.id = comments.user_id
             WHERE comments.image_id = :image_id
             ORDER BY comments.created_at ASC, comments.id ASC'
        );
        $stmt->execute(['image_id' => $imageId]);
        return $stmt->fetchAll();
    }
}
