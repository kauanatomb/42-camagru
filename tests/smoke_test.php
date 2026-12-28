<?php

require __DIR__ . '/helpers.php';
require __DIR__ . '/smoke_server.php';

function smokeRequest(string $method, string $url, array $formData = [], array &$cookies = []): array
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
        $requestHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = http_build_query($formData);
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

test('GET / returns 200', static function () use ($baseUrl): void {
    $response = smokeRequest('GET', $baseUrl . '/');
    assertSame(200, $response['status']);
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
});

test('GET /edit renders the editor after login', static function () use ($baseUrl): void {
    $password = 'SmokeTestPassword1';
    $id = User::create(
        'smoke@example.com',
        'smoke_user',
        password_hash($password, PASSWORD_DEFAULT),
        'smoke-verification-token'
    );
    User::markVerified($id);

    $cookies = [];
    $loginPage = smokeRequest('GET', $baseUrl . '/login', [], $cookies);
    assertSame(200, $loginPage['status']);
    assertTrue($cookies !== [], 'Login page must set a session cookie.');
    assertSame(
        1,
        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $matches),
        'Login form must contain a CSRF token.'
    );

    $login = smokeRequest('POST', $baseUrl . '/login', [
        'username' => 'smoke_user',
        'password' => $password,
        'csrf_token' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
    ], $cookies);
    assertSame(302, $login['status']);
    assertSame('/', smokeHeaderValue($login['headers'], 'Location'));

    $editor = smokeRequest('GET', $baseUrl . '/edit', [], $cookies);
    assertSame(200, $editor['status']);
    assertTrue(str_contains($editor['body'], 'Create a photo'));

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
    $noOverlayCount = $overlayCount === 0 ? 0 : 1;
    assertSame($overlayCount + $noOverlayCount, substr_count($editor['body'], 'type="radio" name="overlay"'));
    if ($overlayId === null) {
        assertTrue(str_contains($editor['body'], 'No overlays are available'));
        return;
    }
    assertTrue(str_contains($editor['body'], 'name="overlay" value="" checked'));

    assertSame(1, preg_match('/name="csrf_token"\s+value="([^"]+)"/', $editor['body'], $matches));
    $save = smokeRequest('POST', $baseUrl . '/edit', [
        'csrf_token' => $matches[1],
        'overlay' => $overlayId,
    ], $cookies);
    assertSame(422, $save['status']);
    $error = json_decode($save['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSame('Send a photo no larger than 2MB.', $error['error'], 'A bundled overlay should pass overlay validation.');
});

$passed = $GLOBALS['test_results']['passed'];
$failed = $GLOBALS['test_results']['failed'];
echo "\nSmoke test results: $passed passed, $failed failed.\n";

exit($failed > 0 ? 1 : 0);
