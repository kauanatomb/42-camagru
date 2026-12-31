<?php

require __DIR__ . '/helpers.php';
require __DIR__ . '/smoke_server.php';

function smokeRequest(string $method, string $url, array $formData = [], array &$cookies = [], array $files = []): array
{
    $requestHeaders = [];
    if ($cookies !== []) {
        $pairs = [];
        foreach ($cookies as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        $requestHeaders[] = 'Cookie: ' . implode('; ', $pairs);
    }

    $options = [
        'method' => $method,
        'ignore_errors' => true,
        'follow_location' => 0,
        'max_redirects' => 0,
        'timeout' => 5,
    ];

    if ($method === 'POST') {
        if ($files === []) {
            $requestHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = http_build_query($formData);
        } else {
            $boundary = 'camagru-' . bin2hex(random_bytes(16));
            $requestHeaders[] = 'Content-Type: multipart/form-data; boundary=' . $boundary;
            $content = '';
            $encodedForm = http_build_query($formData);
            if ($encodedForm !== '') {
                foreach (explode('&', $encodedForm) as $field) {
                    [$name, $value] = array_map('urldecode', explode('=', $field, 2));
                    $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
                }
            }
            foreach ($files as $name => $file) {
                $content .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\""
                    . $file['name'] . "\"\r\nContent-Type: " . $file['type'] . "\r\n\r\n"
                    . $file['content'] . "\r\n";
            }
            $options['content'] = $content . "--$boundary--\r\n";
        }
    }
    $options['header'] = $requestHeaders;

    $context = stream_context_create(['http' => $options]);
    $body = file_get_contents($url, false, $context);
    if ($body === false) {
        $error = error_get_last();
        $message = $error['message'] ?? 'Unknown HTTP request failure.';
        throw new RuntimeException("Request to $url failed: $message");
    }

    $headers = $http_response_header ?? [];
    foreach ($headers as $header) {
        if (preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $header, $matches) === 1) {
            $cookies[$matches[1]] = $matches[2];
        }
    }
    $status = 0;
    foreach ($headers as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', $header, $matches) === 1) {
            $status = (int) $matches[1];
        }
    }

    if ($status === 0) {
        throw new RuntimeException("No HTTP status was returned for $url.");
    }

    return [
        'status' => $status,
        'headers' => $headers,
        'body' => $body,
    ];
}

function smokeHeaderValue(array $headers, string $name): ?string
{
    foreach ($headers as $header) {
        if (stripos($header, $name . ':') === 0) {
            return trim(substr($header, strlen($name) + 1));
        }
    }

    return null;
}

function smokeLogin(string $username, array &$cookies): string
{
    global $baseUrl;
    $password = 'SmokeTestPassword1';
    $id = User::create(
        $username . '@example.com',
        $username,
        password_hash($password, PASSWORD_DEFAULT),
        'verification-' . $username
    );
    User::markVerified($id);
    $loginPage = smokeRequest('GET', $baseUrl . '/login', [], $cookies);
    assertSame(200, $loginPage['status']);
    assertTrue($cookies !== [], 'Login page must set a session cookie.');
    assertSame(1, preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $matches));
    $token = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    $login = smokeRequest('POST', $baseUrl . '/login', [
        'username' => $username,
        'password' => $password,
        'csrf_token' => $token,
    ], $cookies);
    assertSame(302, $login['status']);
    assertSame('/', smokeHeaderValue($login['headers'], 'Location'));
    return $token;
}

test('GET / returns 200', static function () use ($baseUrl): void {
    $response = smokeRequest('GET', $baseUrl . '/');
    assertSame(200, $response['status']);
    assertTrue(str_contains($response['body'], 'home-hero'), 'Logged-out visitors should see the landing hero.');
    assertTrue(str_contains($response['body'], 'href="/images/favicon.svg"'));
    assertSame(200, smokeRequest('GET', $baseUrl . '/?page=1')['status']);
    assertSame(404, smokeRequest('GET', $baseUrl . '/?page=2')['status']);
});

test('public gallery shows newest photos from every user when logged out', static function () use ($baseUrl): void {
    $suffix = bin2hex(random_bytes(6));
    $ownerNames = ['gallery_owner_a_' . $suffix, 'gallery_<script>_' . $suffix];
    $userIds = [];
    $imageIds = [];
    try {
        foreach ($ownerNames as $index => $username) {
            $userIds[] = User::create(
                'gallery-owner-' . $index . '-' . $suffix . '@example.com',
                $username,
                password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
                'gallery-verification-' . $suffix
            );
        }

        $olderImage = Image::create($userIds[0], 'gallery-older-' . $suffix . '.png');
        $newerImage = Image::create($userIds[1], 'gallery-newer-' . $suffix . '.png');
        $imageIds = [$olderImage, $newerImage];
        $stmt = Database::get()->prepare('UPDATE images SET created_at = :created_at WHERE id = :id');
        $stmt->execute(['created_at' => '2025-01-01 10:00:00', 'id' => $olderImage]);
        $stmt->execute(['created_at' => '2025-01-02 10:00:00', 'id' => $newerImage]);

        $response = smokeRequest('GET', $baseUrl . '/');
        assertSame(200, $response['status']);
        $olderPosition = strpos($response['body'], 'gallery-older-' . $suffix . '.png');
        $newerPosition = strpos($response['body'], 'gallery-newer-' . $suffix . '.png');
        assertTrue($olderPosition !== false && $newerPosition !== false, 'Logged-out visitors must see photos from all users.');
        assertTrue($newerPosition < $olderPosition, 'Newest photos must appear first.');
        assertTrue(str_contains($response['body'], htmlspecialchars($ownerNames[0], ENT_QUOTES, 'UTF-8')));
        assertTrue(str_contains($response['body'], htmlspecialchars($ownerNames[1], ENT_QUOTES, 'UTF-8')));
        assertTrue(str_contains($response['body'], '&lt;script&gt;'), 'Owner names must be escaped.');
        assertTrue(str_contains($response['body'], '2025-01-02 10:00:00'));
    } finally {
        foreach ($imageIds as $imageId) {
            $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
            $stmt->execute(['id' => $imageId]);
        }
        foreach ($userIds as $userId) {
            $stmt = Database::get()->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
        }
    }
});

test('public gallery paginates without missing or repeating photos', static function () use ($baseUrl): void {
    $suffix = bin2hex(random_bytes(6));
    $userId = User::create(
        'gallery-pages-' . $suffix . '@example.com',
        'gallery_pages_' . $suffix,
        password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
        'gallery-pages-verification-' . $suffix
    );
    $imageIds = [];
    try {
        $stmt = Database::get()->prepare('UPDATE images SET created_at = :created_at WHERE id = :id');
        for ($index = 0; $index < 7; $index++) {
            $imageId = Image::create($userId, 'gallery-page-' . $index . '-' . $suffix . '.png');
            $imageIds[] = $imageId;
            $stmt->execute([
                'created_at' => sprintf('2025-01-%02d 10:00:00', $index + 1),
                'id' => $imageId,
            ]);
        }

        $firstPage = smokeRequest('GET', $baseUrl . '/?page=1');
        $secondPage = smokeRequest('GET', $baseUrl . '/?page=2');
        assertSame(200, $firstPage['status']);
        assertSame(200, $secondPage['status']);
        assertTrue(str_contains($firstPage['body'], 'Page 1 of 2'));
        assertTrue(str_contains($firstPage['body'], 'href="/?page=2">Next</a>'));
        assertTrue(str_contains($secondPage['body'], 'Page 2 of 2'));
        assertTrue(str_contains($secondPage['body'], 'href="/?page=1">Previous</a>'));

        foreach (range(0, 6) as $index) {
            $filename = 'gallery-page-' . $index . '-' . $suffix . '.png';
            $totalOccurrences = substr_count($firstPage['body'], $filename)
                + substr_count($secondPage['body'], $filename);
            assertSame(1, $totalOccurrences, 'Every gallery photo must appear on exactly one page.');
            assertSame(
                $index >= 2 ? 1 : 0,
                substr_count($firstPage['body'], $filename),
                'The first page must show only the five newest photos.'
            );
        }

        foreach (['page=3', 'page=0', 'page=invalid', 'page%5B%5D=1'] as $query) {
            assertSame(404, smokeRequest('GET', $baseUrl . '/?' . $query)['status']);
        }
    } finally {
        foreach ($imageIds as $imageId) {
            $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
            $stmt->execute(['id' => $imageId]);
        }
        $stmt = Database::get()->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
    }
});

test('public photo pages show details safely and reject missing photos', static function () use ($baseUrl): void {
    $suffix = bin2hex(random_bytes(6));
    $ownerId = User::create(
        'photo-owner-' . $suffix . '@example.com',
        'photo_owner_' . $suffix,
        password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
        'photo-owner-verification-' . $suffix
    );
    $commenterId = User::create(
        'photo-commenter-' . $suffix . '@example.com',
        'photo_commenter_' . $suffix,
        password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
        'photo-commenter-verification-' . $suffix
    );
    $imageId = Image::create($ownerId, 'photo-detail-' . $suffix . '.png');
    try {
        $stmt = Database::get()->prepare('UPDATE images SET created_at = :created_at WHERE id = :id');
        $stmt->execute(['created_at' => '2025-02-03 12:34:56', 'id' => $imageId]);
        $stmt = Database::get()->prepare('INSERT INTO likes (user_id, image_id) VALUES (:user_id, :image_id)');
        $stmt->execute(['user_id' => $commenterId, 'image_id' => $imageId]);
        $stmt = Database::get()->prepare(
            'INSERT INTO comments (user_id, image_id, content, created_at)
             VALUES (:user_id, :image_id, :content, :created_at)'
        );
        $stmt->execute([
            'user_id' => $commenterId,
            'image_id' => $imageId,
            'content' => 'Nice <script>alert("x")</script>',
            'created_at' => '2025-02-03 12:35:00',
        ]);

        $gallery = smokeRequest('GET', $baseUrl . '/');
        assertTrue(str_contains($gallery['body'], 'href="/image?id=' . $imageId . '"'));
        $photo = smokeRequest('GET', $baseUrl . '/image?id=' . $imageId);
        assertSame(200, $photo['status']);
        assertTrue(str_contains($photo['body'], 'src="/uploads/photo-detail-' . $suffix . '.png"'));
        assertTrue(str_contains($photo['body'], 'Photo by photo_owner_' . $suffix));
        assertTrue(str_contains($photo['body'], '2025-02-03 12:34:56'));
        assertTrue(str_contains($photo['body'], 'Feb 3, 2025 at 12:34 PM UTC'));
        assertTrue(str_contains($photo['body'], '1 like'));
        assertTrue(str_contains($photo['body'], 'Nice &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
        assertTrue(str_contains($photo['body'], 'Feb 3, 2025 at 12:35 PM UTC'));
        assertTrue(!str_contains($photo['body'], '<script>'));
        assertTrue(str_contains($photo['body'], 'href="/login">Log in</a>'));
        assertTrue(!str_contains($photo['body'], 'action="/like"'));
        assertTrue(!str_contains($photo['body'], 'action="/comment"'));

        foreach (['', 'id=0', 'id=invalid', 'id%5B%5D=1', 'id=999999999'] as $query) {
            $url = $query === '' ? $baseUrl . '/image' : $baseUrl . '/image?' . $query;
            assertSame(404, smokeRequest('GET', $url)['status']);
        }
    } finally {
        $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
        $stmt->execute(['id' => $imageId]);
        foreach ([$ownerId, $commenterId] as $userId) {
            $stmt = Database::get()->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
        }
    }
});

test('likes require login and CSRF and are unique per user and photo', static function () use ($baseUrl): void {
    $suffix = bin2hex(random_bytes(6));
    $ownerId = User::create(
        'like-owner-' . $suffix . '@example.com',
        'like_owner_' . $suffix,
        password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
        'like-owner-verification-' . $suffix
    );
    $imageId = Image::create($ownerId, 'like-photo-' . $suffix . '.png');
    $cookies = [];
    $username = 'liker_' . $suffix;
    $token = smokeLogin($username, $cookies);
    $likerId = (int) User::findByUsername($username)['id'];

    try {
        $gallery = smokeRequest('GET', $baseUrl . '/', [], $cookies);
        assertTrue(!str_contains($gallery['body'], 'home-hero'));
        assertTrue(str_contains($gallery['body'], 'Fresh perspectives'));

        $loggedOutCookies = [];
        $loggedOut = smokeRequest('POST', $baseUrl . '/like', ['image_id' => $imageId], $loggedOutCookies);
        assertSame(302, $loggedOut['status']);
        assertSame('/login', smokeHeaderValue($loggedOut['headers'], 'Location'));

        assertSame(403, smokeRequest('POST', $baseUrl . '/like', [
            'image_id' => $imageId,
            'csrf_token' => 'invalid',
        ], $cookies)['status']);
        assertSame(404, smokeRequest('POST', $baseUrl . '/like', [
            'csrf_token' => $token,
            'image_id' => 999999999,
            'liked' => '1',
        ], $cookies)['status']);
        assertTrue(!Like::exists($likerId, $imageId));

        $request = [
            'csrf_token' => $token,
            'image_id' => $imageId,
            'liked' => '1',
            'user_id' => $ownerId,
        ];
        $liked = smokeRequest('POST', $baseUrl . '/like', $request, $cookies);
        assertSame(303, $liked['status']);
        assertSame('/image?id=' . $imageId, smokeHeaderValue($liked['headers'], 'Location'));
        assertTrue(Like::exists($likerId, $imageId), 'The session user should own the new like.');
        assertTrue(!Like::exists($ownerId, $imageId), 'Submitted user IDs must be ignored.');
        $galleryAfterLike = smokeRequest('GET', $baseUrl . '/', [], $cookies);
        assertTrue(str_contains($galleryAfterLike['body'], '1 like'));

        $repeated = smokeRequest('POST', $baseUrl . '/like', $request, $cookies);
        assertSame(303, $repeated['status']);

        $likedPhoto = smokeRequest('GET', $baseUrl . '/image?id=' . $imageId, [], $cookies);
        assertTrue(str_contains($likedPhoto['body'], '1 like'));
        assertTrue(str_contains($likedPhoto['body'], 'name="liked" value="0"'));
        assertTrue(str_contains($likedPhoto['body'], 'aria-label="Unlike photo"'));

        $unlikeRequest = $request;
        $unlikeRequest['liked'] = '0';
        $unliked = smokeRequest('POST', $baseUrl . '/like', $unlikeRequest, $cookies);
        assertSame(303, $unliked['status']);
        assertTrue(!Like::exists($likerId, $imageId), 'The session user should be able to unlike the photo.');
        $unlikedAgain = smokeRequest('POST', $baseUrl . '/like', $unlikeRequest, $cookies);
        assertSame(303, $unlikedAgain['status']);

        $photo = smokeRequest('GET', $baseUrl . '/image?id=' . $imageId, [], $cookies);
        assertTrue(str_contains($photo['body'], '0 likes'));
        assertTrue(str_contains($photo['body'], 'aria-pressed="false"'));
        assertTrue(str_contains($photo['body'], 'aria-label="Like photo"'));
    } finally {
        $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
        $stmt->execute(['id' => $imageId]);
        foreach ([$ownerId, $likerId] as $userId) {
            $stmt = Database::get()->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
        }
    }
});

test('comments validate text and are saved with the session author', static function () use ($baseUrl): void {
    $suffix = bin2hex(random_bytes(6));
    $ownerId = User::create(
        'comment-owner-' . $suffix . '@example.com',
        'comment_owner_' . $suffix,
        password_hash('GalleryTestPassword1', PASSWORD_DEFAULT),
        'comment-owner-verification-' . $suffix
    );
    $imageId = Image::create($ownerId, 'comment-photo-' . $suffix . '.png');
    $cookies = [];
    $username = 'commenter_' . $suffix;
    $token = smokeLogin($username, $cookies);
    $commenterId = (int) User::findByUsername($username)['id'];

    try {
        $loggedOutCookies = [];
        $loggedOut = smokeRequest('POST', $baseUrl . '/comment', [
            'image_id' => $imageId,
            'content' => 'A comment',
        ], $loggedOutCookies);
        assertSame(302, $loggedOut['status']);
        assertSame('/login', smokeHeaderValue($loggedOut['headers'], 'Location'));

        $invalidCsrf = smokeRequest('POST', $baseUrl . '/comment', [
            'image_id' => $imageId,
            'content' => 'A comment',
            'csrf_token' => 'invalid',
        ], $cookies);
        assertSame(403, $invalidCsrf['status']);

        $blank = smokeRequest('POST', $baseUrl . '/comment', [
            'image_id' => $imageId,
            'content' => " \t\n",
            'csrf_token' => $token,
        ], $cookies);
        assertSame(422, $blank['status']);
        assertTrue(str_contains($blank['body'], 'Enter a comment.'));
        assertSame([], Comment::findForImage($imageId));

        $tooLong = smokeRequest('POST', $baseUrl . '/comment', [
            'image_id' => $imageId,
            'content' => str_repeat('x', Comment::MAX_LENGTH + 1),
            'csrf_token' => $token,
        ], $cookies);
        assertSame(422, $tooLong['status']);
        assertTrue(str_contains($tooLong['body'], 'no longer than ' . Comment::MAX_LENGTH . ' characters.'));
        assertSame([], Comment::findForImage($imageId));

        $saved = smokeRequest('POST', $baseUrl . '/comment', [
            'image_id' => $imageId,
            'content' => 'Nice <script>alert("x")</script>',
            'csrf_token' => $token,
            'user_id' => $ownerId,
        ], $cookies);
        assertSame(303, $saved['status']);
        assertSame('/image?id=' . $imageId, smokeHeaderValue($saved['headers'], 'Location'));

        $comments = Comment::findForImage($imageId);
        assertSame(1, count($comments));
        assertSame($username, $comments[0]['username']);
        $photo = smokeRequest('GET', $baseUrl . '/image?id=' . $imageId, [], $cookies);
        assertTrue(str_contains($photo['body'], 'Nice &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;'));
        assertTrue(!str_contains($photo['body'], '<script>'));
    } finally {
        $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
        $stmt->execute(['id' => $imageId]);
        foreach ([$ownerId, $commenterId] as $userId) {
            $stmt = Database::get()->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute(['id' => $userId]);
        }
    }
});

test('GET /profile redirects logged-out visitors to login', static function () use ($baseUrl): void {
    $response = smokeRequest('GET', $baseUrl . '/profile');
    $location = smokeHeaderValue($response['headers'], 'Location');

    assertSame(302, $response['status']);
    assertSame('/login', parse_url($location ?? '', PHP_URL_PATH));
});

test('POST /login without a CSRF token returns 403', static function () use ($baseUrl): void {
    $response = smokeRequest('POST', $baseUrl . '/login');
    assertSame(403, $response['status']);
});

test('GET an unknown route returns 404', static function () use ($baseUrl): void {
    $response = smokeRequest('GET', $baseUrl . '/unknown-page');
    assertSame(404, $response['status']);
});

test('GET edit page without being logged', static function () use ($baseUrl): void {
    $response = smokeRequest('GET', $baseUrl . '/edit');
    $location = smokeHeaderValue($response['headers'], 'Location');

    assertSame(302, $response['status']);
    assertSame('/login', parse_url($location ?? '', PHP_URL_PATH));
    assertSame(401, smokeRequest('POST', $baseUrl . '/edit')['status']);
});

test('GET /edit renders the editor after login', static function () use ($baseUrl): void {
    $cookies = [];
    smokeLogin('smoke_user', $cookies);

    $editor = smokeRequest('GET', $baseUrl . '/edit', [], $cookies);
    assertSame(200, $editor['status']);
    assertTrue(str_contains($editor['body'], 'Create a photo'));
    assertTrue(str_contains($editor['body'], 'type="file" id="photo-upload"'));
    assertTrue(str_contains($editor['body'], 'No saved photos yet.'));
    assertSame(403, smokeRequest('POST', $baseUrl . '/edit', [], $cookies)['status']);

    $overlays = new DirectoryIterator(__DIR__ . '/../public/images/overlays');
    $overlayCount = 0;
    $overlayId = null;
    foreach ($overlays as $overlay) {
        if (!$overlay->isFile() || $overlay->isLink() || $overlay->getExtension() !== 'png') {
            continue;
        }

        $overlayCount++;
        $overlayId = $overlay->getBasename('.png');
        $src = '/images/overlays/' . rawurlencode($overlay->getFilename());
        assertTrue(str_contains($editor['body'], 'src="' . $src . '"'), "Missing thumbnail: $src");
    }
    assertSame($overlayCount, substr_count($editor['body'], 'type="radio" name="overlay"'));
    if ($overlayId === null) {
        assertTrue(str_contains($editor['body'], 'No overlays are available'));
        return;
    }
    assertSame(1, preg_match('/name="csrf_token"\s+value="([^"]+)"/', $editor['body'], $matches));
    $save = smokeRequest('POST', $baseUrl . '/edit', [
        'csrf_token' => $matches[1],
        'overlay' => $overlayId,
    ], $cookies);
    assertSame(422, $save['status']);
    $error = json_decode($save['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSame('Send a photo no larger than 2MB.', $error['error'], 'A bundled overlay should pass overlay validation.');
});

test('photo uploads reject invalid content and limits, and save a decoded image', static function () use ($baseUrl): void {
    $cookies = [];
    $token = smokeLogin('upload_user', $cookies);
    $overlayFiles = glob(__DIR__ . '/../public/images/overlays/*.png');
    assertTrue($overlayFiles !== false && $overlayFiles !== [], 'Upload tests need a bundled overlay.');
    $fields = [
        'csrf_token' => $token,
        'overlay' => pathinfo($overlayFiles[0], PATHINFO_FILENAME),
        'overlay_x' => '0', 'overlay_y' => '0',
    ];
    $send = static function (string $content, array $form = []) use ($baseUrl, &$cookies, $fields): array {
        return smokeRequest('POST', $baseUrl . '/edit', $form + $fields, $cookies, [
            'photo' => ['name' => 'untrusted.png', 'type' => 'image/png', 'content' => $content],
        ]);
    };

    $before = (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn();
    $missing = smokeRequest('POST', $baseUrl . '/edit', $fields, $cookies, [
        'photo' => ['name' => '', 'type' => 'image/jpeg', 'content' => ''],
    ]);
    assertSame(422, $missing['status']);
    $error = json_decode($missing['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSame('Send a photo no larger than 2MB.', $error['error']);
    assertSame(422, $send('not an image')['status']);
    assertSame(422, $send(str_repeat('x', 2 * 1024 * 1024 + 1))['status']);
    $photo = imagecreatetruecolor(641, 10);
    ob_start();
    imagejpeg($photo);
    $tooWide = ob_get_clean();
    assertSame(422, $send($tooWide)['status']);
    assertSame($before, (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn());

    $photo = imagecreatetruecolor(320, 240);
    imagefill($photo, 0, 0, imagecolorallocate($photo, 240, 240, 240));
    ob_start();
    imagejpeg($photo);
    $jpeg = ob_get_clean();
    $response = $send($jpeg);
    assertSame(201, $response['status']);
    $result = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSame(1, preg_match('~^/uploads/([a-f0-9]{32}\.png)$~', $result['url'], $matches));
    $filename = $matches[1];
    $path = __DIR__ . '/../public/uploads/' . $filename;
    try {
        $size = getimagesize($path);
        assertTrue($size !== false, 'Saved upload must be readable as an image.');
        assertSame([320, 240, IMAGETYPE_PNG], array_slice($size, 0, 3));
        $stmt = Database::get()->prepare('SELECT user_id FROM images WHERE filename = :filename');
        $stmt->execute(['filename' => $filename]);
        assertSame(User::findByUsername('upload_user')['id'], (int) $stmt->fetchColumn());
        assertTrue(is_int($result['id']) && $result['id'] > 0);
        $editor = smokeRequest('GET', $baseUrl . '/edit', [], $cookies);
        assertSame(200, $editor['status']);
        assertTrue(str_contains($editor['body'], 'src="' . $result['url'] . '"'));
        assertTrue(str_contains($editor['body'], 'name="image_id" value="' . $result['id'] . '"'));
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
        $stmt = Database::get()->prepare('DELETE FROM images WHERE filename = :filename');
        $stmt->execute(['filename' => $filename]);
    }
});

test('editor lists only owned photos and deletion requires login, CSRF and ownership', static function () use ($baseUrl): void {
    $ownerCookies = [];
    $ownerToken = smokeLogin('photo_owner', $ownerCookies);
    $otherCookies = [];
    $otherToken = smokeLogin('photo_other', $otherCookies);
    $ownerId = (int) User::findByUsername('photo_owner')['id'];
    $otherId = (int) User::findByUsername('photo_other')['id'];
    $fixtures = [];
    try {
        foreach ([$ownerId, $ownerId, $otherId] as $userId) {
            $filename = bin2hex(random_bytes(16)) . '.png';
            $path = __DIR__ . '/../public/uploads/' . $filename;
            $id = Image::create($userId, $filename);
            $fixtures[] = ['id' => $id, 'filename' => $filename, 'path' => $path];
            assertTrue(imagepng(imagecreatetruecolor(10, 10), $path));
        }
        [$older, $newer, $other] = $fixtures;
        $editor = smokeRequest('GET', $baseUrl . '/edit', [], $ownerCookies);
        assertSame(200, $editor['status']);
        $newerPosition = strpos($editor['body'], 'src="/uploads/' . $newer['filename'] . '"');
        $olderPosition = strpos($editor['body'], 'src="/uploads/' . $older['filename'] . '"');
        assertTrue($newerPosition !== false && $olderPosition !== false);
        assertTrue($newerPosition < $olderPosition, 'Newest thumbnails must appear first.');
        assertTrue(!str_contains($editor['body'], $other['filename']), 'Other users photos must not appear.');

        assertSame(401, smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => $older['id'], 'csrf_token' => $ownerToken,
        ])['status']);
        foreach (['', 'wrong-token'] as $token) {
            assertSame(403, smokeRequest('POST', $baseUrl . '/edit/delete', [
                'image_id' => $older['id'], 'csrf_token' => $token,
            ], $ownerCookies)['status']);
        }
        assertSame(422, smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => ['invalid'], 'csrf_token' => $ownerToken,
        ], $ownerCookies)['status']);
        assertSame(404, smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => $older['id'], 'csrf_token' => $otherToken,
        ], $otherCookies)['status']);
        assertTrue(is_file($older['path']));
        assertTrue(Image::findOwned($older['id'], $ownerId) !== null);

        $deleted = smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => $older['id'], 'csrf_token' => $ownerToken,
        ], $ownerCookies);
        assertSame(200, $deleted['status']);
        assertSame(['id' => $older['id']], json_decode($deleted['body'], true, 512, JSON_THROW_ON_ERROR));
        clearstatcache(true, $older['path']);
        assertTrue(!is_file($older['path']));
        assertSame(null, Image::findOwned($older['id'], $ownerId));
        assertTrue(is_file($newer['path']) && is_file($other['path']));
        assertSame(404, smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => $older['id'], 'csrf_token' => $ownerToken,
        ], $ownerCookies)['status']);

        $editor = smokeRequest('GET', $baseUrl . '/edit', [], $ownerCookies);
        assertTrue(!str_contains($editor['body'], $older['filename']));
        assertTrue(str_contains($editor['body'], $newer['filename']));
    } finally {
        foreach ($fixtures as $fixture) {
            if (is_file($fixture['path'])) {
                unlink($fixture['path']);
            }
            $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
            $stmt->execute(['id' => $fixture['id']]);
        }
    }
});

test('a photo file failure does not delete its database record', static function () use ($baseUrl): void {
    $cookies = [];
    $token = smokeLogin('photo_failure', $cookies);
    $userId = (int) User::findByUsername('photo_failure')['id'];
    $filename = bin2hex(random_bytes(16)) . '.png';
    $path = __DIR__ . '/../public/uploads/' . $filename;
    $id = Image::create($userId, $filename);
    try {
        assertTrue(mkdir($path), 'Create a directory to simulate an invalid stored photo file.');
        $response = smokeRequest('POST', $baseUrl . '/edit/delete', [
            'image_id' => $id, 'csrf_token' => $token,
        ], $cookies);
        assertSame(500, $response['status']);
        assertTrue(Image::findOwned($id, $userId) !== null, 'Database deletion must be rolled back.');
    } finally {
        if (is_dir($path)) {
            rmdir($path);
        }
        Image::deleteOwned($id, $userId);
    }
});

test('composition matches preview proportions at the edges and rejects invalid requests', static function () use ($baseUrl): void {
    $cookies = [];
    $token = smokeLogin('composition_user', $cookies);
    $overlayId = 'test-' . bin2hex(random_bytes(8));
    $overlayPath = __DIR__ . '/../public/images/overlays/' . $overlayId . '.png';
    $savedPhotos = [];
    try {
        $overlay = imagecreatetruecolor(40, 20);
        imagefill($overlay, 0, 0, imagecolorallocate($overlay, 255, 0, 0));
        assertTrue(imagepng($overlay, $overlayPath));
        $photo = imagecreatetruecolor(200, 100);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        ob_start();
        imagejpeg($photo);
        $jpeg = ob_get_clean();
        $send = static function (array $form = []) use ($baseUrl, &$cookies, $token, $overlayId, $jpeg, &$savedPhotos): array {
            $response = smokeRequest('POST', $baseUrl . '/edit', $form + [
                'csrf_token' => $token, 'overlay' => $overlayId,
                'overlay_x' => '0.55', 'overlay_y' => '0.55',
            ], $cookies, [
                'photo' => ['name' => 'original.jpg', 'type' => 'image/jpeg', 'content' => $jpeg],
            ]);
            if ($response['status'] === 201) {
                $savedPhotos[] = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
            }
            return $response;
        };
        $before = (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn();
        assertSame(403, $send(['csrf_token' => ['invalid']])['status']);
        foreach ([
            ['overlay' => null],
            ['overlay' => ''],
            ['overlay' => '../star'],
            ['overlay' => ['invalid']],
            ['overlay_x' => null],
            ['overlay_x' => 'invalid'],
            ['overlay_x' => ['0.55']],
            ['overlay_x' => '0.56'],
            ['overlay_y' => '1.1'],
        ] as $form) {
            $response = $send($form);
            assertSame(422, $response['status']);
            $result = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
            assertTrue(is_string($result['error']));
        }
        assertSame($before, (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn());

        $response = $send();
        assertSame(201, $response['status']);
        $result = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        assertSame(1, preg_match('~^/uploads/([a-f0-9]{32}\.png)$~', $result['url'], $matches));
        $savedPath = __DIR__ . '/../public/uploads/' . $matches[1];
        $saved = imagecreatefrompng($savedPath);
        assertTrue($saved !== false);
        assertSame(0xffffff, imagecolorat($saved, 109, 55));
        assertSame(0xffffff, imagecolorat($saved, 110, 54));
        assertSame(0xff0000, imagecolorat($saved, 110, 55));
        assertSame(0xff0000, imagecolorat($saved, 199, 99));

        assertTrue(file_put_contents($overlayPath, 'invalid PNG') !== false);
        $response = $send();
        assertSame(500, $response['status']);
        $result = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        assertSame('The selected overlay could not be loaded.', $result['error']);
        assertSame($before + 1, (int) Database::get()->query('SELECT COUNT(*) FROM images')->fetchColumn());
    } finally {
        if (is_file($overlayPath)) {
            unlink($overlayPath);
        }
        foreach ($savedPhotos as $savedPhoto) {
            if (preg_match('~^/uploads/([a-f0-9]{32}\.png)$~', $savedPhoto['url'], $matches) === 1) {
                $path = __DIR__ . '/../public/uploads/' . $matches[1];
                if (is_file($path)) {
                    unlink($path);
                }
            }
            $stmt = Database::get()->prepare('DELETE FROM images WHERE id = :id');
            $stmt->execute(['id' => $savedPhoto['id']]);
        }
    }
});

$passed = $GLOBALS['test_results']['passed'];
$failed = $GLOBALS['test_results']['failed'];
echo "\nSmoke test results: $passed passed, $failed failed.\n";

exit($failed > 0 ? 1 : 0);
