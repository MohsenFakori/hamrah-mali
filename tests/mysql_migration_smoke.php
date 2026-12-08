<?php

declare(strict_types=1);

require __DIR__ . '/../backend/src/bootstrap.php';

use HamrahMali\Core\Database;
use HamrahMali\Database\MigrationRunner;
use HamrahMali\Database\Schema;
use HamrahMali\Modules\Learning\LearningService;

$_ENV['DB_DRIVER'] = 'mysql';
$_ENV['DB_HOST'] = getenv('DB_HOST') ?: '127.0.0.1';
$_ENV['DB_PORT'] = getenv('DB_PORT') ?: '3306';
$_ENV['DB_NAME'] = getenv('DB_NAME') ?: 'hamrah_mali_test';
$_ENV['DB_USER'] = getenv('DB_USER') ?: 'root';
$_ENV['DB_PASS'] = getenv('DB_PASS') ?: 'root';

$pdo = Database::pdo();
Schema::create($pdo);

$secondRun = MigrationRunner::migrate($pdo);
if ($secondRun !== []) {
    throw new RuntimeException('Migration runner was not idempotent on MySQL.');
}

LearningService::ensureDefaultPath();
$pathId = 'f1000000-0000-4000-8000-000000000001';
$count = $pdo->prepare('SELECT COUNT(*) FROM lessons l JOIN learning_modules m ON m.id=l.module_id WHERE m.learning_path_id=?');
$count->execute([$pathId]);
if ((int)$count->fetchColumn() !== 6) {
    throw new RuntimeException('Default six-lesson path was not created correctly on MySQL.');
}

$tokenTable = $pdo->query("SHOW TABLES LIKE 'media_access_tokens'")->fetchColumn();
if (!$tokenTable) {
    throw new RuntimeException('Media access token migration did not run on MySQL.');
}

echo "MySQL schema and migration smoke test passed.\n";
