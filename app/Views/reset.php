<section class="signup-page">
    <div class="login-card">
        <span class="card-tag">ALMOST THERE</span>
        <h2>Choose a new password<span>.</span></h2>

        <?php if ($error !== ''): ?>
            <p class="form-error" role="alert"><?= View::e($error) ?></p>
        <?php endif; ?>

        <form method="POST" action="/reset" class="login-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="token" value="<?= View::e($token) ?>">
            <label for="password">New password</label>
            <input id="password" name="password" type="password"
                   minlength="12" autocomplete="new-password" required>
            <p class="form-help">At least 12 characters, with lowercase, uppercase and a number.</p>
            <button type="submit">Update password <span aria-hidden="true">&rarr;</span></button>
        </form>
    </div>
</section>