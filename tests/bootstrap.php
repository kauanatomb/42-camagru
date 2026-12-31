<?php

$databasePath = tempnam(sys_get_temp_dir(), 'camagru_test_');
if ($databasePath === false) {
    throw new RuntimeException('Could not create a temporary test database.');
}

if (!putenv('DB_PATH=' . $databasePath)) {
    unlink($databasePath);
    throw new RuntimeException('Could not set DB_PATH for the test process.');
}

$_ENV['DB_PATH'] = $databasePath;
$_SERVER['DB_PATH'] = $databasePath;

register_shutdown_function(static function () use ($databasePath): void {
    if (is_file($databasePath) && !unlink($databasePath)) {
        fwrite(STDERR, "Could not remove temporary test database: $databasePath\n");
    }
});

require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Core/Validator.php';
require __DIR__ . '/../app/Models/User.php';
require __DIR__ . '/../app/Models/Image.php';
require __DIR__ . '/../app/Models/Like.php';
require __DIR__ . '/../app/Models/Comment.php';

$schemaPath = __DIR__ . '/../database/schema.sql';
$schema = file_get_contents($schemaPath);
if ($schema === false) {
    throw new RuntimeException("Could not read database schema: $schemaPath");
}

Database::get()->exec($schema);
