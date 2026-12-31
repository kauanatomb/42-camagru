<?php
class GalleryController
{
    public function index(): void
    {
        View::render('home', [
            'title' => 'Gallery',
            'images' => Image::findPublic(),
        ]);
    }
}
