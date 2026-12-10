<?php

declare(strict_types=1);

namespace HamrahMali\\Database\\Migrations;

use PDO;

/** حذف کامل ذخیره snapshot نسخه‌های درس؛ محتوای جاری درس‌ها دست‌نخورده می‌ماند. */
final class LearningPlatformV3
{
    public static function up(PDO $pdo, string $driver): void
    {
        $pdo->exec('DROP TABLE IF EXISTS learning_lesson_revisions');
    }
}
