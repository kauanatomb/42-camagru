<?php

function createUserForTest(string $suffix): array
{
    $email = "user-$suffix@example.com";
    $username = "user_$suffix";
    $password = 'TestPassword1';
    $verificationToken = "verification-token-$suffix";

    $id = User::create(
        $email,
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        $verificationToken
    );

    return [
        'id' => $id,
        'email' => $email,
        'username' => $username,
        'password' => $password,
        'verification_token' => $verificationToken,
    ];
}

function assertUniqueConstraint(callable $operation): void
{
    try {
        $operation();
    } catch (PDOException $exception) {
        assertSame(19, (int) ($exception->errorInfo[1] ?? 0));
        return;
    }

    throw new RuntimeException('Expected a unique-constraint violation.');
}

test('creates and finds a user by id, email, and username', static function (): void {
    $data = createUserForTest('create');
    $user = User::findById($data['id']);

    assertTrue($user !== null);
    assertSame($user, User::findByEmail($data['email']));
    assertSame($user, User::findByUsername($data['username']));
    assertTrue(password_verify($data['password'], $user['password_hash']));
    assertSame(hash('sha256', $data['verification_token']), $user['verify_token']);
});

test('returns null when a user does not exist', static function (): void {
    assertSame(null, User::findById(999999));
    assertSame(null, User::findByEmail('missing-user@example.com'));
    assertSame(null, User::findByUsername('missing_user'));
});

test('rejects duplicate email addresses', static function (): void {
    $data = createUserForTest('duplicate_email');

    assertUniqueConstraint(static function () use ($data): void {
        User::create(
            $data['email'],
            'different_username',
            password_hash('OtherPassword1', PASSWORD_DEFAULT),
            'another-verification-token'
        );
    });
});

test('rejects duplicate usernames', static function (): void {
    $data = createUserForTest('duplicate_username');

    assertUniqueConstraint(static function () use ($data): void {
        User::create(
            'another-user@example.com',
            $data['username'],
            password_hash('OtherPassword1', PASSWORD_DEFAULT),
            'another-verification-token'
        );
    });
});

test('verification tokens are one-time and looked up using the raw token', static function (): void {
    $data = createUserForTest('verification');
    $user = User::findById($data['id']);

    assertSame($user, User::findByVerificationToken($data['verification_token']));
    assertSame(
        null,
        User::findByVerificationToken(hash('sha256', $data['verification_token']))
    );

    User::markVerified($data['id']);

    $verifiedUser = User::findById($data['id']);
    assertTrue($verifiedUser !== null);
    assertSame(1, (int) $verifiedUser['is_verified']);
    assertSame(null, $verifiedUser['verify_token']);
    assertSame(null, User::findByVerificationToken($data['verification_token']));
});

test('updates profile details and comment notification preference', static function (): void {
    $data = createUserForTest('profile');

    User::updateProfile($data['id'], 'updated@example.com', 'updated_user', false);
    $updatedUser = User::findById($data['id']);

    assertTrue($updatedUser !== null);
    assertSame('updated@example.com', $updatedUser['email']);
    assertSame('updated_user', $updatedUser['username']);
    assertSame(0, (int) $updatedUser['notify_comments']);
});

test('updates the password hash', static function (): void {
    $data = createUserForTest('password');
    $newPassword = 'NewPassword2';

    User::updatePassword($data['id'], password_hash($newPassword, PASSWORD_DEFAULT));
    $updatedUser = User::findById($data['id']);

    assertTrue($updatedUser !== null);
    assertTrue(password_verify($newPassword, $updatedUser['password_hash']));
    assertSame(false, password_verify($data['password'], $updatedUser['password_hash']));
});

test('does not find a user with an expired reset token', static function (): void {
    $data = createUserForTest('expired_reset');
    $resetToken = 'expired-reset-token';

    User::setResetToken(
        $data['id'],
        $resetToken,
        gmdate('Y-m-d H:i:s', time() - 3600)
    );

    assertSame(null, User::findByResetToken($resetToken));
});

test('resetting a password invalidates the reset token', static function (): void {
    $data = createUserForTest('reset_password');
    $resetToken = 'single-use-reset-token';
    $newPassword = 'ResetPassword2';

    User::setResetToken(
        $data['id'],
        $resetToken,
        gmdate('Y-m-d H:i:s', time() + 3600)
    );
    assertTrue(User::findByResetToken($resetToken) !== null);

    User::resetPassword($data['id'], password_hash($newPassword, PASSWORD_DEFAULT));

    $updatedUser = User::findById($data['id']);
    assertTrue($updatedUser !== null);
    assertTrue(password_verify($newPassword, $updatedUser['password_hash']));
    assertSame(null, $updatedUser['reset_token']);
    assertSame(null, $updatedUser['reset_expires']);
    assertSame(null, User::findByResetToken($resetToken));
});
