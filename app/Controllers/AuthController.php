<?php
class AuthController
{
    private function renderLogin(string $error = '', string $username = ''): void 
    {
        View::render('login', [
            'title' => 'Login',
            'error' => $error,
            'username' => $username,
        ]);
    }

    public function showLogin(): void 
    {
        $this->renderLogin();
    }

    public function login(): void 
    {
        $csrfToken = $_POST['csrf_token'] ?? null;

        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }

        $username = $_POST['username'] ?? null;
        $password = $_POST['password'] ?? null;

        if (!is_string($username) || !is_string($password)) {
            http_response_code(422);
            $this->renderLogin('Enter your username and password.');
            return;
        }

        $username = trim($username);
        $user = User::findByUsername($username);

        if ($user === null
            || !password_verify($password, $user['password_hash'])
            || (int) $user['is_verified'] !== 1
        ) {
            http_response_code(401);
            $this->renderLogin('Login failed. Check your details and confirm your account.',
                $username);
            return;
        }

        Session::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];

        header('Location: /');
        exit;
    }

    public function logout(): void 
    {
        $csrfToken = $_POST['csrf_token'] ?? null;

        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }

        Session::destroy();
        header('Location: /');
        exit;
    }

    public function showSignup(): void 
    {
        $this->renderSignup();
    }

    private function renderSignup(
        string $error = '',
        string $email = '',
        string $username = ''
    ): void {
        View::render('signup', [
            'title' => 'Create account',
            'error' => $error,
            'email' => $email,
            'username' => $username,
        ]);
    }

    public function signup(): void 
    {
        $csrfToken = $_POST['csrf_token'] ?? null;

        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }

        $email = $_POST['email'] ?? null;
        $username = $_POST['username'] ?? null;
        $password = $_POST['password'] ?? null;

        if (!is_string($email) || !is_string($username) || !is_string($password)) {
            http_response_code(422);
            $this->renderSignup('Please complete the form correctly.');
            return;
        }

        $email = trim($email);
        $username = trim($username);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            $this->renderSignup('Enter a valid email address.', $email, $username);
            return;
        }

         if (preg_match('/\A[A-Za-z0-9_]{3,30}\z/', $username) !== 1) {
            http_response_code(422);
            $this->renderSignup(
                'Username must be 3-30 characters: letters, numbers or underscores.', $email, $username
            );
            return;
         }

        if (!$this->isValidPassword($password)) {
            http_response_code(422);
            $this->renderSignup(
                'Password must be at least 12 characters and include lowercase, uppercase and a number.',
                $email,
                $username
            );
            return;
        }

        if (User::findByEmail($email) !== null || User::findByUsername($username) !== null) {
            http_response_code(422);
            $this->renderSignup('That email or username is already registered.', $email, $username);
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $token = bin2hex(random_bytes(32));

        try {
            User::create($email, $username, $passwordHash, $token);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 19) {
                http_response_code(422);
                $this->renderSignup('That email or username is already registered.', $email, $username);
                return;
            }
            throw $e;
        }

        $confirmUrl = APP_URL . '/confirm?token=' . urlencode($token);
        $body = "Welcome to Camagru!\n\nConfirm your account using this link:\n$confirmUrl";

        if (!Mailer::send($email, 'Confirm your Camagru account', $body)) {
            http_response_code(500);
            View::render('confirmation', [
                'title' => 'Email problem',
                'heading' => 'Email could not be sent',
                'message' => 'Your account was saved, but we could not send the confirmation email. Check the mail setup.',
            ]);
            return;
        }

        View::render('confirmation', [
                'title' => 'Check your email',
                'heading' => 'One last step!',
                'message' => 'Your account was created. Check your email and follow the confirmation link.',
            ]);
    }

    public function confirm(): void 
    {
        $token = $_GET['token'] ?? null;

        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            http_response_code(400);
            View::render('confirmation', [
                'title' => 'Invalid link',
                'heading' => 'This link is invalid',
                'message' => 'Request a new confirmation email if you need another link.',
            ]);
            return;
        }

        $user = User::findByVerificationToken($token);

        if ($user === null) {
            http_response_code(400);
            View::render('confirmation', [
                'title' => 'Invalid link',
                'heading' => 'This link is invalid or already used',
                'message' => 'You can try logging in, or request a new confirmation email.',
            ]);
            return;
        }

        User::markVerified((int) $user['id']);

        View::render('confirmation', [
            'title' => 'Account confirmed',
            'heading' => 'You’re all set!',
            'message' => 'Your account is confirmed. You can now log in.',
        ]);
    }

    private function isValidPassword(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[a-z]/', $password) === 1
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1;
    }

    public function showForgot(): void 
    {
        View::render('forgot', ['title' => 'Forgot password', 'error' => '']);
    }

    public function forgot(): void 
    {
        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }

        $email = $_POST['email'] ?? null;
        if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            http_response_code(422);
            View::render('forgot', ['title' => 'Forgot password', 'error' => 'Enter a valid email address.']);
            return;
        }

        $user = User::findByEmail(trim($email));

        if ($user !== null && (int) $user['is_verified'] === 1) {
            $token = bin2hex(random_bytes(32));
            $expires = gmdate('Y-m-d H:i:s', time() + 3600);
            User::setResetToken((int) $user['id'], $token, $expires);

            $url = APP_URL . '/reset?token=' . urlencode($token);
            $body = "Reset your Camagru password using this link (valid for 1 hour):\n$url";
            Mailer::send($user['email'], 'Reset your Camagru password', $body);
        }

        View::render('confirmation', [
            'title' => 'Check your email',
            'heading' => 'Check your inbox',
            'message' => 'If an account exists for that email, we sent a reset link.',
        ]);
    }

    public function showReset(): void 
    {
        $token = $_GET['token'] ?? null;
        if (!is_string($token)
            || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1
            || User::findByResetToken($token) === null
        ) {
            $this->renderInvalidReset();
            return;
        }

        View::render('reset', ['title' => 'New password', 'error' => '', 'token' => $token]);
    }

    public function reset(): void 
    {
        $csrfToken = $_POST['csrf_token'] ?? null;
        if (!is_string($csrfToken) || !Csrf::verify($csrfToken)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }

        $token = $_POST['token'] ?? null;
        $password = $_POST['password'] ?? null;

        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            $this->renderInvalidReset();
            return;
        }

        $user = User::findByResetToken($token);
        if ($user === null) {
            $this->renderInvalidReset();
            return;
        }

        if (!is_string($password) || !$this->isValidPassword($password)) {
            http_response_code(422);
            View::render('reset', [
                'title' => 'New password',
                'error' => 'Password must be at least 12 characters and include lowercase, uppercase and a number',
                'token' => $token,
            ]);
            return;
        }

        User::resetPassword((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));

        View::render('confirmation', [
            'title' => 'Password updated',
            'heading' => 'Password updated',
            'message' => 'You can now log in with your new password.',
        ]);
    }

    private function renderInvalidReset(): void 
    {
        http_response_code(400);
        View::render('confirmation', [
            'title' => 'Invalid link',
            'heading' => 'This link is invalid or expired',
            'message' => 'Request a new password reset link.',
        ]);
    }
}