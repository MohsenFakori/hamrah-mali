<?php

declare(strict_types=1);

namespace HamrahMali\Database\Migrations;

use PDO;

/** لینک آموزش اختیاری برای ابزارها و پیمان. */
final class ToolEducationV5
{
    public static function up(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $check = $pdo->query("SHOW COLUMNS FROM tools LIKE 'education_url'");
            if (!$check->fetch()) $pdo->exec('ALTER TABLE tools ADD COLUMN education_url VARCHAR(2048) NULL AFTER description');
            $keyColumn = '`key`';
        } else {
            $columns = $pdo->query('PRAGMA table_info(tools)')->fetchAll(PDO::FETCH_ASSOC);
            if (!in_array('education_url', array_column($columns, 'name'), true)) {
                $pdo->exec('ALTER TABLE tools ADD COLUMN education_url TEXT');
            }
            $keyColumn = '"key"';
        }

        $defaults = [
            'financial_pledge_intro' => 'پیمان رشد مالی یک تعهد شخصی و آموزشی برای حرکت آگاهانه‌تر در مسیر مدیریت و رشد مالی است. این پیمان قرار نیست شما را مجبور به کاری کند؛ هدف آن یادآوری مسئولیت‌پذیری و انتخاب آگاهانه در تصمیم‌های مالی است.',
            'financial_pledge_learning_url' => '',
        ];
        $select = $pdo->prepare("SELECT value FROM system_settings WHERE {$keyColumn}=?");
        $insert = $pdo->prepare("INSERT INTO system_settings ({$keyColumn}, value, schema_version, updated_at) VALUES (?,?,1,?)");
        foreach ($defaults as $key => $value) {
            $select->execute([$key]);
            if ($select->fetchColumn() === false) {
                $insert->execute([$key, $value, $driver === 'mysql' ? gmdate('Y-m-d H:i:s') : gmdate('c')]);
            }
        }
    }
}
