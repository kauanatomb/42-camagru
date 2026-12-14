<?php
class AuthController
{
    public function showLogin(): void 
    {
        View::render('login', ['title' => 'Login']);
    }

    public function login(): void 
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            echo 'Invalid request';
            return;
        }
    }
}