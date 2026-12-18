<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($title ?? 'Camagru') ?> – Camagru</title>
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
            <a href="/login" class="nav-login">Log in</a>
            <a href="/signup">Sign up</a>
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