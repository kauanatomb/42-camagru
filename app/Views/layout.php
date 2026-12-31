<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($title ?? 'Camagru') ?> – Camagru</title>
    <link rel="icon" href="/images/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/css/style.css">
</head>
<body>
    <header class="site-header">
        <a href="/" class="logo">
            <span class="logo-icon" aria-hidden="true"></span>
            camagru<span class="logo-dot">.</span>
        </a>
        <nav aria-label="Main navigation">
            <a href="/">Gallery</a>
            <?php if (isset($_SESSION['user_id'])): ?>
                <a href="/profile">Profile</a>
                <a href="/edit">Create</a>
                <form method="POST" action="/logout" class="nav-logout">
                    <?= Csrf::field() ?>
                    <button type="submit" class="nav-login">Log out</button>
                </form>
            <?php else: ?>
                <a href="/login" class="nav-login">Log in</a>
                <a href="/signup">Sign up</a>
            <?php endif; ?>
        </nav>
    </header>

    <main class="container">
        <?= $content ?>
    </main>

    <footer class="site-footer">
        <p>&copy; <?= date('Y') ?> Camagru</p>
        <p>A little creativity. A lot of you.</p>
    </footer>
</body>
</html>