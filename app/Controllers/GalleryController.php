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

    private function renderPageNotFound(): void
    {
        http_response_code(404);
        View::render('home', [
            'title' => 'Gallery',
            'images' => [],
            'pageError' => 'That gallery page does not exist.',
        ]);
    }
}
