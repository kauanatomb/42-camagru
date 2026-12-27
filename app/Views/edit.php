<div class="editing-page">
    <section class="editing-main" aria-labelledby="editor-title">
        <p class="eyebrow">YOUR CREATIVE SPACE</p>
        <h1 id="editor-title">Create a photo</h1>
        <p class="card-description">Choose an overlay for your next moment.</p>

        <video id="camera" autoplay muted playsinline></video>
        <p id="camera-status" role="status">Starting your camera…</p>
        <canvas id="captured-photo" aria-label="Captured photo" hidden></canvas>

        <fieldset id="overlay-options">
            <legend>Choose an overlay</legend>

            <?php if ($overlays === []): ?>
                <p>No overlays are available right now.</p>
            <?php else: ?>
                <div class="overlay-list">
                    <?php foreach ($overlays as $id => $filename): ?>
                        <label class="overlay-choice">
                            <input type="radio" name="overlay" value="<?= View::e((string) $id) ?>">
                            <span class="overlay-card">
                                <img src="/images/overlays/<?= rawurlencode($filename) ?>" alt="">
                                <?= View::e(ucwords(str_replace(['-', '_'], ' ', (string) $id))) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </fieldset>

        <button type="button" id="capture-button" class="home-button" disabled>
            Capture photo
        </button>
        <?= Csrf::field() ?>
    </section>

    <aside class="editing-sidebar" aria-labelledby="your-photos-title">
        <h2 id="your-photos-title">Your photos</h2>
        <p class="card-description">Your saved photos will appear here.</p>
    </aside>
</div>

<script src="/js/editing.js" defer></script>