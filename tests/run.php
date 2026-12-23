<?php

require __DIR__ . '/helpers.php';
require __DIR__ . '/bootstrap.php';

$testFiles = glob(__DIR__ . '/*_test.php');
if ($testFiles === false) {
    throw new RuntimeException('Could not find test files.');
}

sort($testFiles);
foreach ($testFiles as $testFile) {
    if (basename($testFile) === 'smoke_test.php') {
        continue;
    }

    require $testFile;
}

$passed = $GLOBALS['test_results']['passed'];
$failed = $GLOBALS['test_results']['failed'];
echo "\nTest results: $passed passed, $failed failed.\n";

exit($failed > 0 ? 1 : 0);
