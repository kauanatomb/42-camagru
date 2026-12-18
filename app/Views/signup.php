<section class="signup-page">
    <div class="login-card">
        <span class="card-tag">JOIN THE COMMUNITY</span>
        <h2>Create your account<span>.</span></h2>
        <p class="card-description">A little creativity starts with you.</p>

        <?php if ($error !== ''): ?>
            <p class="form-error" role="alert"><?= View::e($error) ?></p>
        <?php endif; ?>

        <form method="POST" action="/signup" class="login-form">
            <?= Csrf::field() ?>

            <label for="email">Email</label>
            <input id="email" name="email" type="email"
                   value="<?= View::e($email) ?>"
                   autocomplete="email" required>

            <label for="username">Username</label>
            <input id="username" name="username"
                   value="<?= View::e($username) ?>"
                   minlength="3" maxlength="30"
                   pattern="[A-Za-z0-9_]{3,30}"
                   autocomplete="username" required>

            <label for="password">Password</label>
            <input id="password" name="password" type="password"
                   minlength="12" autocomplete="new-password" required>
            <p class="form-help">At least 12 characters, with lowercase, uppercase and a number.</p>

            <button type="submit">Create account <span aria-hidden="true">&rarr;</span></button>
        </form>

        <p class="card-note">Already have an account? <a href="/login">Log in</a></p>
    </div>
</section>