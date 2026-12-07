<?php
declare(strict_types=1);
/** backup روزانه — PRD 8.6: نسخه‌های متعدد + ثبت زمان موفق */
require __DIR__ . '/../backend/src/bootstrap.php';
$pdo = HamrahMali\Core\Database::pdo();
$dir = dirname(__DIR__, 1) . '/backend/storage/backups';
@mkdir($dir, 0775, true);
$stamp = gmdate('Ymd-His');
$target = "$dir/hamrah-$stamp.sqlite";
copy($_ENV['DB_SQLITE_PATH'] ?? dirname(__DIR__) . '/backend/storage/hamrah_mali.sqlite', $target);
$pdo->prepare('INSERT OR REPLACE INTO system_settings ("key", value, updated_at) VALUES (?,?,?)')
    ->execute(['last_backup_at', gmdate('c')]);
$retain = glob("$dir/hamrah-*.sqlite");
if (count($retain) > 14) { sort($retain); array_map(unlink(...), array_slice($retain, 0, count($retain) - 14)); }
echo "backup → $target\n";
