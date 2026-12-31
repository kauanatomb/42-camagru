<?php
class GalleryController
{
    private const PHOTOS_PER_PAGE = 5;

    public function index(): void
    {
        $pageValue = $_GET['page'] ?? '1';
        $page = is_string($pageValue)
            ? filter_var($pageValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($page === false) {
            $this->renderPageNotFound();
            return;
        }

        $imageCount = Image::countPublic();
        $pageCount = max(1, (int) ceil($imageCount / self::PHOTOS_PER_PAGE));
        if ($page > $pageCount) {
            $this->renderPageNotFound();
            return;
        }

        $isLoggedIn = $this->currentUserId() !== null;
        View::render('home', [
            'title' => 'Gallery',
            'images' => Image::findPublicPage(
                self::PHOTOS_PER_PAGE,
                ($page - 1) * self::PHOTOS_PER_PAGE
            ),
            'currentPage' => $page,
            'pageCount' => $pageCount,
            'isLoggedIn' => $isLoggedIn,
        ]);
    }

    public function show(): void
    {
        $idValue = $_GET['id'] ?? null;
        $id = is_string($idValue)
            ? filter_var($idValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($id === false) {
            $this->renderImageNotFound();
            return;
        }

        $image = Image::findPublicById($id);
        if ($image === null) {
            $this->renderImageNotFound();
            return;
        }

        $userId = $this->currentUserId();
        View::render('image', [
            'title' => 'Photo',
            'image' => $image,
            'comments' => Image::findPublicComments($id),
            'isLoggedIn' => $userId !== null,
            'liked' => $userId !== null && Like::exists($userId, $id),
        ]);
    }

    public function storeLike(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            header('Location: /login');
            return;
        }

        $token = $_POST['csrf_token'] ?? null;
        if (!is_string($token) || !Csrf::verify($token)) {
            $this->requestError(403, 'Invalid request. Reload the page and try again.');
            return;
        }

        $imageIdValue = $_POST['image_id'] ?? null;
        $imageId = is_string($imageIdValue)
            ? filter_var($imageIdValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($imageId === false) {
            $this->requestError(422, 'Choose a valid photo.');
            return;
        }

        if (Image::findPublicById($imageId) === null) {
            $this->requestError(404, 'Photo not found.');
            return;
        }

        $likedValue = $_POST['liked'] ?? null;
        if (!is_string($likedValue) || !in_array($likedValue, ['0', '1'], true)) {
            $this->requestError(422, 'Choose whether to like or unlike the photo.');
            return;
        }

        Like::setState($userId, $imageId, $likedValue === '1');
        header('Location: /image?id=' . rawurlencode((string) $imageId), true, 303);
    }

    private function renderPageNotFound(): void
    {
        http_response_code(404);
        View::render('home', [
            'title' => 'Gallery',
            'images' => [],
            'pageError' => 'That gallery page does not exist.',
            'isLoggedIn' => $this->currentUserId() !== null,
        ]);
    }

    private function renderImageNotFound(): void
    {
        http_response_code(404);
        View::render('image', [
            'title' => 'Photo not found',
            'image' => null,
            'comments' => [],
        ]);
    }

    private function currentUserId(): ?int
    {
        $userId = $_SESSION['user_id'] ?? null;
        return is_int($userId) && User::findById($userId) !== null ? $userId : null;
    }

    private function requestError(int $status, string $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
    }
}
