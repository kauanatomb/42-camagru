<?php
class EditingController 
{
    public function show(): void 
    {
        $userId = $_SESSION['user_id'] ?? null;
        $user = is_int($userId) ? User::findById($userId) : null;

        if ($user === null) {
            header('Location: /login');
            return;
        }

        View::render('edit', ['title' => 'Create']);
    }
}