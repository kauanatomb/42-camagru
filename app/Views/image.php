<?php if ($image === null): ?>
    <section class="message-card photo-not-found">
        <span class="card-tag">PUBLIC PHOTO</span>
        <h1>Photo not found</h1>
        <p>This photo may have been deleted or the link may be incorrect.</p>
        <a href="/" class="home-button">Back to the gallery <span aria-hidden="true">&rarr;</span></a>
    </section>
<?php else: ?>
    <section class="photo-detail-page" aria-labelledby="photo-title">
        <a class="photo-detail-back" href="/">&larr; Back to the gallery</a>
        <article class="photo-detail-card">
            <img class="photo-detail-image"
                 src="/uploads/<?= rawurlencode($image['filename']) ?>"
                 alt="Photo by <?= View::e($image['username']) ?>">
            <div class="photo-detail-content">
                <header class="photo-detail-heading">
                    <div>
                        <p class="eyebrow">A COMMUNITY MOMENT</p>
                        <h1 id="photo-title">Photo by <?= View::e($image['username']) ?></h1>
                        <time datetime="<?= View::e($image['created_at']) ?>">
                            <?= View::e(View::formatDate($image['created_at'])) ?>
                        </time>
                    </div>
                    <div class="photo-like-summary">
                        <?php if (!$isLoggedIn): ?>
                            <span class="heart-icon" aria-hidden="true">&hearts;</span>
                        <?php else: ?>
                            <form class="photo-like-form" method="post" action="/like">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="image_id" value="<?= View::e((string) $image['id']) ?>">
                                <input type="hidden" name="liked" value="<?= $liked ? '0' : '1' ?>">
                                <button class="photo-like-button" type="submit"
                                        aria-label="<?= $liked ? 'Unlike photo' : 'Like photo' ?>"
                                        title="<?= $liked ? 'Unlike photo' : 'Like photo' ?>"
                                        aria-pressed="<?= $liked ? 'true' : 'false' ?>">
                                    <span class="heart-icon" aria-hidden="true"><?= $liked ? '&hearts;' : '&#9825;' ?></span>
                                </button>
                            </form>
                        <?php endif; ?>
                        <p class="photo-like-count"><?= View::e((string) $image['like_count']) ?> <?= (int) $image['like_count'] === 1 ? 'like' : 'likes' ?></p>
                    </div>
                </header>

                <?php if (!$isLoggedIn): ?>
                    <p class="photo-login-prompt">
                        <a href="/login">Log in</a> to like or comment on this photo.
                    </p>
                <?php endif; ?>

                <section class="photo-comments" aria-labelledby="comments-title">
                    <h2 id="comments-title">Comments</h2>
                    <?php if ($isLoggedIn): ?>
                        <form class="photo-comment-form" method="post" action="/comment">
                            <?= Csrf::field() ?>
                            <input type="hidden" name="image_id" value="<?= View::e((string) $image['id']) ?>">
                            <?php if (!empty($commentError)): ?>
                                <p class="form-error" role="alert"><?= View::e($commentError) ?></p>
                            <?php endif; ?>
                            <label for="comment-content">Add a comment</label>
                            <textarea id="comment-content" name="content" maxlength="<?= View::e((string) $commentMaxLength) ?>"
                                      rows="3" required><?= View::e($commentDraft ?? '') ?></textarea>
                            <button class="home-button" type="submit">Post comment</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($comments === []): ?>
                        <p class="photo-comments-empty">No comments yet.</p>
                    <?php else: ?>
                        <ul class="photo-comments-list">
                            <?php foreach ($comments as $comment): ?>
                                <li class="photo-comment">
                                    <div class="photo-comment-heading">
                                        <strong><?= View::e($comment['username']) ?></strong>
                                        <time datetime="<?= View::e($comment['created_at']) ?>">
                                            <?= View::e(View::formatDate($comment['created_at'])) ?>
                                        </time>
                                    </div>
                                    <p><?= nl2br(View::e($comment['content'])) ?></p>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </article>
    </section>
<?php endif; ?>
