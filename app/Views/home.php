<?php if (!$isLoggedIn): ?>
<section class="home-hero" aria-labelledby="home-title">
    <div class="home-intro">
        <p class="eyebrow"><span aria-hidden="true"></span> YOUR EVERYDAY, REMIXED</p>
        <h1 id="home-title">Little moments.<br><span>Big imagination.</span></h1>
        <p class="home-description">A new perspective on your everyday. Camagru is a space for colorful photos, playful edits, and a little more you.</p>
        <a href="#gallery" class="home-button">Explore the gallery <span aria-hidden="true">&darr;</span></a>
    </div>
    <div class="home-art" aria-hidden="true">
        <div class="photo-collage">
            <div class="photo-card photo-sunset">
                <div class="photo-art"><span class="sun"></span><span class="hill hill-back"></span><span class="hill hill-front"></span></div>
                <span class="photo-caption">find your sunshine</span>
            </div>
            <div class="photo-card photo-flower">
                <div class="photo-art"><span class="flower-stem"></span><span class="flower">✿</span></div>
                <span class="photo-caption">let ideas bloom</span>
            </div>
            <span class="collage-sticker">a little<br>more YOU!</span>
            <span class="collage-spark">✦</span>
        </div>
    </div>
</section>
<?php endif; ?>

<section id="gallery" class="home-gallery" aria-labelledby="gallery-title">
    <div class="gallery-heading">
        <div>
            <p class="eyebrow">THE COMMUNITY CANVAS</p>
            <h2 id="gallery-title">Fresh perspectives<span>.</span></h2>
        </div>
        <p>A place for everyone's moments.</p>
    </div>

    <?php if (isset($pageError)): ?>
        <div class="gallery-empty">
            <h3>Page not found</h3>
            <p><?= View::e($pageError) ?></p>
            <a href="/" class="home-button">Back to the gallery <span aria-hidden="true">&rarr;</span></a>
        </div>
    <?php elseif ($images === []): ?>
        <div class="gallery-empty">
            <span class="empty-icon" aria-hidden="true"><span class="logo-icon"></span></span>
            <h3>No moments yet</h3>
            <p>The gallery is waiting for its first splash of color.</p>
            <?php if ($isLoggedIn): ?>
                <a href="/edit" class="home-button">Create <span aria-hidden="true">&rarr;</span></a>
            <?php else: ?>
                <a href="/login" class="home-button">Log in to create <span aria-hidden="true">&rarr;</span></a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="gallery-grid">
            <?php foreach ($images as $image): ?>
                <article class="gallery-card">
                    <a class="gallery-photo-link"
                       href="/image?id=<?= rawurlencode((string) $image['id']) ?>"
                       aria-label="View photo by <?= View::e($image['username']) ?>">
                        <img class="gallery-photo"
                             src="/uploads/<?= rawurlencode($image['filename']) ?>"
                             alt="Photo by <?= View::e($image['username']) ?>"
                             loading="lazy">
                    </a>
                    <div class="gallery-card-details">
                        <p class="gallery-owner"><?= View::e($image['username']) ?></p>
                        <time datetime="<?= View::e($image['created_at']) ?>">
                            <?= View::e(View::formatDate($image['created_at'])) ?>
                        </time>
                        <p class="gallery-like-count">
                            <span aria-hidden="true">&hearts;</span>
                            <?= View::e((string) $image['like_count']) ?> <?= (int) $image['like_count'] === 1 ? 'like' : 'likes' ?>
                        </p>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($pageCount > 1): ?>
            <nav class="gallery-pagination" aria-label="Gallery pages">
                <?php if ($currentPage > 1): ?>
                    <a href="/?page=<?= $currentPage - 1 ?>">Previous</a>
                <?php endif; ?>
                <span>Page <?= View::e((string) $currentPage) ?> of <?= View::e((string) $pageCount) ?></span>
                <?php if ($currentPage < $pageCount): ?>
                    <a href="/?page=<?= $currentPage + 1 ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
