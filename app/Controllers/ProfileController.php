<?php
class ProfileController
{
    public function show(): void 
    {
        $user = $this->currentUser();
        if ($user === null) {
            header('Location: /login');
            return;
        }
        $this->renderProfile($user, '', '');
    }

    public function update(): void 
    {
        $user = $this->currentUser();
        if ($user === null) {
            header('Location: /login');
            return;
        }

        $email = $_POST['email'] ?? null;
        $username = $_POST['username'] ?? null;
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $notify = isset($_POST['notify_comments']);

        if (!is_string($email) || !is_string($username)
            || !is_string($currentPassword) || !is_string($newPassword)) {
            http_response_code(422);
            $this->renderProfile($user, 'Invalid request.', '');
            return;
        }

        $email = trim($email);
        $username = trim($username);

        if (!Validator::isValidEmail($email)) {
            $this->fail($user, 'Enter a valid email address.');
            return;
        }
        if (!Validator::isValidUsername($username)) {
            $this->fail($user, 'Username must be 3-30 characters: letters, numbers or underscore.');
            return;
        }

        if ($newPassword !== '') {
            if (!password_verify($currentPassword, $user['password_hash'])) {
                $this->fail($user, 'Current password is incorrect.');
                return;
            }
            if (!Validator::isValidPassword($newPassword)) {
                $this->fail($user, 'Password must be at least 12 characters and includes lowercase, uppercase and a number.');
                return;
            }
        }

        try {
            User::updateProfile((int) $user['id'], $email, $username, $notify);
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) === 19) {
                $this->fail($user, 'That email or username is already taken.');
                return;
            }
            throw $e;
        }

        if ($newPassword !== '') {
            User::updatePassword((int) $user['id'], password_hash($newPassword, PASSWORD_DEFAULT));
        }
        $this->renderProfile(User::findById((int) $user['id']), '', 'Profile updated.');
    }

    private function currentUser(): ?array
    {
        $id = $_SESSION['user_id'] ?? null;
        return is_int($id) ? User::findById($id) : null;
    }

    private function fail(array $user, string $error): void
    {
        http_response_code(422);
        $this->renderProfile($user, $error, '');
    }

    private function renderProfile(array $user, string $error, string $success): void
    {
        View::render('profile', [
            'title' => 'Profile',
            'user' => $user,
            'error' => $error,
            'success' => $success,
        ]);
    }

}