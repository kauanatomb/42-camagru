<div class="login-page">
    <section class="welcome" aria-labelledby="welcome-title">
        <p class="eyebrow"><span aria-hidden="true"></span> YOUR EVERYDAY, REMIXED</p>
        <h1 id="welcome-title">Life looks better<br>with a little <span>color.</span></h1>
        <p class="welcome-description">Snap a moment, make it yours, and share it with the world. A space for your creative side.</p>

        <div class="photo-collage" aria-hidden="true">
            <div class="photo-card photo-sunset">
                <div class="photo-art"><span class="sun"></span><span class="hill hill-back"></span><span class="hill hill-front"></span></div>
                <span class="photo-caption">golden hour</span>
            </div>
            <div class="photo-card photo-flower">
                <div class="photo-art"><span class="flower-stem"></span><span class="flower">✿</span></div>
                <span class="photo-caption">a little wild</span>
            </div>
            <span class="collage-sticker">make it<br>YOU!</span>
            <span class="collage-spark">✦</span>
        </div>
        <p class="welcome-note">Capture. Create. Connect.</p>
    </section>

    <section class="login-card" aria-labelledby="login-title">
        <span class="card-tag">GOOD TO SEE YOU</span>
        <h2 id="login-title">Welcome back<span>.</span></h2>
        <p class="card-description">Log in to bring your next idea to life.</p>
        <?php if (($error ?? '') !== ''): ?>
            <p class="form-error" role="alert"><?= View::e($error) ?></p>
        <?php endif; ?>
        <form method="POST" action="/login" class="login-form">
            <?= Csrf::field() ?>
            <label for="username">Username</label>
            <input id="username" name="username"
                    value="<?= View::e($username ?? '') ?>"
                    autocomplete="username" placeholder="Your username" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" placeholder="Your password" required>
            <button type="submit">Let's create <span aria-hidden="true">&rarr;</span></button>
        </form>
        <p class="card-note"><a href="/forgot">Forgot your password?</a></p>
        <p class="card-note">Your next favorite moment starts here.</p>
    </section>
</div>