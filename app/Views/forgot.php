<section class="signup-page">
    <div class="login-card">
        <span class="card-tag">NO WORRIES</span>
        <h2>Forgot your password<span>?</span></h2>
        <p class="card-description">Enter your email and we'll send you a reset link.</p>

        <?php if ($error !== ''): ?>
            <p class="form-error" role="alert"><?= View::e($error) ?></p>
        <?php endif; ?>

        <form method="POST" action="/forgot" class="login-form">
            <?= Csrf::field() ?>
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" required>
            <button type="submit">Send reset link <span aria-hidden="true">&rarr;</span></button>
        </form>
        <p class="card-note"><a href="/login">Back to login</a></p>
    </div>
</section>