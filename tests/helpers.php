<?php

$GLOBALS['test_results'] = [
    'passed' => 0,
    'failed' => 0,
];

function test(string $name, callable $callback): void
{
    try {
        $callback();
        $GLOBALS['test_results']['passed']++;
        echo "PASS: $name\n";
    } catch (Throwable $exception) {
        $GLOBALS['test_results']['failed']++;
        echo "FAIL: $name - {$exception->getMessage()}\n";
    }
}

function assertSame($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $details = $message !== '' ? $message : 'Values are not identical.';
        throw new RuntimeException(
            $details . ' Expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true) . '.'
        );
    }
}

function assertTrue(bool $condition, string $message = ''): void
{
    if (!$condition) {
        throw new RuntimeException($message !== '' ? $message : 'Expected condition to be true.');
    }
}
