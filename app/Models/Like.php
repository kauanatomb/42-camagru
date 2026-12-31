<?php
class Like
{
    public static function create(int $userId, int $imageId): bool
    {
        $stmt = Database::get()->prepare(
            'INSERT OR IGNORE INTO likes (user_id, image_id)
             VALUES (:user_id, :image_id)'
        );
        $stmt->execute(['user_id' => $userId, 'image_id' => $imageId]);
        return $stmt->rowCount() === 1;
    }

    public static function exists(int $userId, int $imageId): bool
    {
        $stmt = Database::get()->prepare(
            'SELECT 1 FROM likes WHERE user_id = :user_id AND image_id = :image_id'
        );
        $stmt->execute(['user_id' => $userId, 'image_id' => $imageId]);
        return $stmt->fetchColumn() !== false;
    }
}
