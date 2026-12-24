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

            <div class="overlay-list">
                <label class="overlay-choice">
                    <input type="radio" name="overlay" value="star">
                    <span class="overlay-card">
                        <img src="/images/overlays/star.png" alt="">
                        Star
                    </span>
                </label>

                <label class="overlay-choice">
                    <input type="radio" name="overlay" value="butterfly">
                    <span class="overlay-card">
                        <img src="/images/overlays/butterfly.png" alt="">
                        Butterfly
                    </span>
                </label>
            </div>
        </fieldset>

        <button type="button" id="capture-button" class="home-button" disabled>
            Capture photo
        </button>
        <p class="card-note">Camera capture will be added next.</p>
    </section>

    <aside class="editing-sidebar" aria-labelledby="your-photos-title">
        <h2 id="your-photos-title">Your photos</h2>
        <p class="card-description">Your saved photos will appear here.</p>
    </aside>
</div>

<script src="/js/editing.js" defer></script>