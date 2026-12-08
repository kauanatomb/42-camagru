<?php
require __DIR__ . '/../app/Core/Database.php';

$sql = file_get_contents(__DIR__ . '/schema.sql');
Database::get()->exec($sql);

echo "Database initialized\n";