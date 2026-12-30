<div class="editing-page">
    <section class="editing-main" aria-labelledby="editor-title">
        <p class="eyebrow">YOUR CREATIVE SPACE</p>
        <h1 id="editor-title">Create a photo</h1>
        <p class="card-description">Choose an overlay for your next moment.</p>

        <div class="camera-preview">
            <video id="camera" autoplay muted playsinline></video>
            <div id="photo-preview" data-overlay-fraction="<?= View::e((string) $overlayFraction) ?>" hidden>
                <canvas id="captured-photo" aria-label="Captured photo"></canvas>
                <img id="overlay-preview" alt="Overlay preview" aria-describedby="overlay-help"
                     tabindex="0" draggable="false" hidden>
            </div>
        </div>
        <p id="camera-status" role="status">Starting your camera…</p>
        <div class="photo-upload">
            <label for="photo-upload">Or upload a photo</label>
            <input type="file" id="photo-upload" accept="image/jpeg,image/png"
                   aria-describedby="upload-help">
            <p id="upload-help" class="card-description">
                JPEG or PNG, up to 2 MB. Photos are resized to fit 640 by 640 pixels.
                Choose an overlay, or save your uploaded photo as-is.
            </p>
        </div>
        <p id="overlay-help" class="card-description" hidden>
            Drag the overlay or focus it and use the arrow keys to move it.
        </p>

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

        <div id="capture-actions">
            <button type="button" id="capture-button" class="home-button" disabled>
                Capture photo
            </button>
        </div>
        <div id="photo-actions" hidden>
            <button type="button" id="retake-button" class="home-button">Retake</button>
            <button type="button" id="save-button" class="home-button" disabled>Save photo</button>
        </div>
        <?= Csrf::field() ?>
    </section>

    <aside class="editing-sidebar" aria-labelledby="your-photos-title">
        <h2 id="your-photos-title">Your photos</h2>
        <p class="card-description">Your saved photos will appear here.</p>
    </aside>
</div>

<script src="/js/editing.js" defer></script>