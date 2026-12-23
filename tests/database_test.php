<?php

test('test database is initialized with the application schema', static function (): void {
    $tables = Database::get()
        ->query("SELECT name FROM sqlite_master WHERE type = 'table'")
        ->fetchAll(PDO::FETCH_COLUMN);

    foreach (['users', 'images', 'likes', 'comments'] as $table) {
        assertTrue(in_array($table, $tables, true), "Missing database table: $table");
    }
});
