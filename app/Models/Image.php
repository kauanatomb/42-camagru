<?php
class Image
{
    public static function create(int $userId, string $filename): int
    {
        $stmt = Database::get()->prepare(
            'INSERT INTO images (user_id, filename) VALUES (:user_id, :filename)'
        );
        $stmt->execute(['user_id' => $userId, 'filename' => $filename]);
        return (int) Database::get()->lastInsertId();
    }

    public static function findByUser(int $userId): array
    {
        $stmt = Database::get()->prepare(
            'SELECT id, filename, created_at FROM images
             WHERE user_id = :user_id ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public static function countPublic(): int
    {
        return (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn();
    }

    public static function findPublicPage(int $limit, int $offset): array
    {
        $stmt = Database::get()->prepare(
            'SELECT images.id, images.filename, images.created_at, users.username,
                    (SELECT COUNT(*) FROM likes WHERE likes.image_id = images.id) AS like_count
             FROM images
             INNER JOIN users ON users.id = images.user_id
             ORDER BY images.created_at DESC, images.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function findPublicById(int $id): ?array
    {
        $stmt = Database::get()->prepare(
            'SELECT images.id, images.filename, images.created_at, users.username,
                    (SELECT COUNT(*) FROM likes WHERE likes.image_id = images.id) AS like_count
             FROM images
             INNER JOIN users ON users.id = images.user_id
             WHERE images.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $image = $stmt->fetch();
        return $image ?: null;
    }

    public static function findPublicComments(int $imageId): array
    {
        $stmt = Database::get()->prepare(
            'SELECT comments.content, comments.created_at, users.username
             FROM comments
             INNER JOIN users ON users.id = comments.user_id
             WHERE comments.image_id = :image_id
             ORDER BY comments.created_at ASC, comments.id ASC'
        );
        $stmt->execute(['image_id' => $imageId]);
        return $stmt->fetchAll();
    }

    public static function findOwned(int $id, int $userId): ?array
    {
        $stmt = Database::get()->prepare(
            'SELECT id, filename FROM images WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        $image = $stmt->fetch();
        return $image ?: null;
    }

    public static function deleteOwned(int $id, int $userId): bool
    {
        $stmt = Database::get()->prepare(
            'DELETE FROM images WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
        return $stmt->rowCount() === 1;
    }
}
