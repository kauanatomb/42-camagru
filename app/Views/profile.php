<section class="signup-page">
    <div class="login-card">
        <span class="card-tag">YOUR ACCOUNT</span>
        <h2>Profile<span>.</span></h2>

        <?php if ($error !== ''): ?>
            <p class="form-error" role="alert"><?= View::e($error) ?></p>
        <?php endif; ?>
        <?php if ($success !== ''): ?>
            <p class="form-success" role="status"><?= View::e($success) ?></p>
        <?php endif; ?>

        <form method="POST" action="/profile" class="login-form">
            <?= Csrf::field() ?>

            <label for="username">Username</label>
            <input id="username" name="username" type="text"
                   value="<?= View::e($user['username']) ?>" required>

            <label for="email">Email</label>
            <input id="email" name="email" type="email"
                   value="<?= View::e($user['email']) ?>" required>

            <label for="current_password">Current password</label>
            <input id="current_password" name="current_password" type="password"
                   autocomplete="current-password">

            <label for="new_password">New password (leave empty to keep it)</label>
            <input id="new_password" name="new_password" type="password"
                   minlength="12" autocomplete="new-password">

            <label>
                <input type="checkbox" name="notify_comments" value="1"
                    <?= (int) $user['notify_comments'] === 1 ? 'checked' : '' ?>>
                Email me when someone comments on my pictures
            </label>

            <button type="submit">Save changes <span aria-hidden="true">&rarr;</span></button>
        </form>
    </div>
</section>