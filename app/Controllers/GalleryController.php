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

        View::render('home', [
            'title' => 'Gallery',
            'images' => Image::findPublicPage(
                self::PHOTOS_PER_PAGE,
                ($page - 1) * self::PHOTOS_PER_PAGE
            ),
            'currentPage' => $page,
            'pageCount' => $pageCount,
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

        View::render('image', [
            'title' => 'Photo',
            'image' => $image,
            'comments' => Image::findPublicComments($id),
        ]);
    }

    private function renderPageNotFound(): void
    {
        http_response_code(404);
        View::render('home', [
            'title' => 'Gallery',
            'images' => [],
            'pageError' => 'That gallery page does not exist.',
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
}
