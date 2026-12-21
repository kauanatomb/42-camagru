<?php
class User 
{
    public static function findByUsername(string $username): ?array 
    {
        return self::findOne(
            'SELECT * FROM users WHERE username = :value',
            $username
        );
    }

    public static function findByEmail(string $email): ?array 
    {
        return self::findOne(
            'SELECT * FROM users WHERE email = :value',
            $email
        );
    }

    public static function findById(int $id): ?array 
    {
        return self::findOne(
            'SELECT * FROM users WHERE id = :value',
            $id
        );
    }

    public static function findByVerificationToken(string $token): ?array 
    {
        return self::findOne(
            'SELECT * FROM users WHERE verify_token = :value AND is_verified = 0',
            hash('sha256', $token)
        );
    }

    public static function create(
        string $email,
        string $username,
        string $passwordHash,
        string $verificationToken
    ) : int {
        $stmt = Database::get()->prepare(
            'INSERT INTO users (email, username, password_hash, verify_token)
             VALUES (:email, :username, :password_hash, :verify_token)'
        );

        $stmt->execute([
            'email' => $email,
            'username' => $username,
            'password_hash' => $passwordHash,
            'verify_token' => hash('sha256', $verificationToken),
        ]);

        return (int) Database::get()->lastInsertId();
    }

    public static function markVerified(int $id): void 
    {
        $stmt = Database::get()->prepare(
            'UPDATE users
             SET is_verified = 1, verify_token = NULL
             WHERE id = :id AND is_verified = 0'
        );

        $stmt->execute(['id' => $id]);
    }

    public static function updateProfile(
        int $id,
        string $email,
        string $username,
        bool $notifyComments
    ): void {
        $stmt = Database::get()->prepare(
            'UPDATE users
             SET email = :email,
                 username = :username,
                 notify_comments = :notify_comments
             WHERE id = :id'
        );

        $stmt->execute([
            'email' => $email,
            'username' => $username,
            'notify_comments' => $notifyComments ? 1 : 0,
            'id' => $id,
        ]);
    }

    public static function updatePassword(int $id, string $passwordHash): void 
    {
        $stmt = Database::get()->prepare(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id'
        );

        $stmt->execute([
            'password_hash' => $passwordHash,
            'id' => $id,
        ]);
    }

    public static function setResetToken(int $id, string $token, string $expires): void 
    {
        $stmt = Database::get()->prepare(
            'UPDATE users SET reset_token = :token, reset_expires = :expires WHERE id = :id'
        );
        $stmt->execute([
            'token' => hash('sha256', $token),
            'expires' => $expires,
            'id' => $id,
        ]);
    }

    public static function findByResetToken(string $token): ?array 
    {
        return self::findOne(
            'SELECT * FROM users WHERE reset_token = :value AND reset_expires > CURRENT_TIMESTAMP',
            hash('sha256', $token)
        );
    }

    public static function resetPassword(int $id, string $passwordHash): void 
    {
        $stmt = Database::get()->prepare(
            'UPDATE users
             SET password_hash = :password_hash, reset_token = NULL, reset_expires = NULL
             WHERE id = :id'
        );
        $stmt->execute(['password_hash' => $passwordHash, 'id' => $id]);
    }

    private static function findOne(string $sql, string|int $value): ?array 
    {
        $stmt = Database::get()->prepare($sql);
        $stmt->execute(['value' => $value]);
        $user = $stmt->fetch();

        return $user ?: null;
    }
}