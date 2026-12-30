<?php

require_once __DIR__ . '/../app/Core/View.php';
require_once __DIR__ . '/../app/Core/Csrf.php';

test('editor empty states and overlay filenames render safely', static function (): void {
    $session = $_SESSION ?? [];
    $_SESSION['csrf_token'] = 'view-test-token';
    $render = static function (array $overlays, array $images): string {
        $overlayFraction = 0.45;
        ob_start();
        try {
            require __DIR__ . '/../app/Views/edit.php';
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };

    try {
        $empty = $render([], []);
        assertTrue(str_contains($empty, 'No overlays are available right now.'));
        assertTrue(str_contains($empty, 'An overlay is required to capture or save a photo.'));
        assertTrue(str_contains($empty, 'No saved photos yet.'));
        assertTrue(!str_contains($empty, 'type="radio" name="overlay"'));

        $id = '"><script>alert(1)</script>';
        $filename = 'photo" onerror="alert(1).png';
        $html = $render([$id => $filename], [['id' => '1', 'filename' => $filename]]);
        assertTrue(!str_contains($html, '<script>'));
        assertTrue(!str_contains($html, ' onerror="'));
        assertTrue(str_contains($html, 'value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"'));
        assertTrue(str_contains($html, '/images/overlays/' . rawurlencode($filename)));
        assertTrue(str_contains($html, '/uploads/' . rawurlencode($filename)));
    } finally {
        $_SESSION = $session;
    }
});
