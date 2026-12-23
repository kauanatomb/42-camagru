<?php

require __DIR__ . '/helpers.php';

$baseUrl = rtrim(getenv('SMOKE_TEST_BASE_URL') ?: 'http://nginx', '/');

function smokeRequest(string $method, string $url, array $formData = []): array
{
    $options = [
        'method' => $method,
        'ignore_errors' => true,
        'follow_location' => 0,
        'max_redirects' => 0,
        'timeout' => 5,
    ];

    if ($method === 'POST') {
        $options['header'] = 'Content-Type: application/x-www-form-urlencoded';
        $options['content'] = http_build_query($formData);
    }

    $context = stream_context_create(['http' => $options]);
    $body = file_get_contents($url, false, $context);
    if ($body === false) {
        $error = error_get_last();
        $message = $error['message'] ?? 'Unknown HTTP request failure.';
        throw new RuntimeException("Request to $url failed: $message");
    }

    $headers = $http_response_header ?? [];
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

$passed = $GLOBALS['test_results']['passed'];
$failed = $GLOBALS['test_results']['failed'];
echo "\nSmoke test results: $passed passed, $failed failed.\n";

exit($failed > 0 ? 1 : 0);
