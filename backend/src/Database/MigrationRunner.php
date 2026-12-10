<?php

declare(strict_types=1);

namespace HamrahMali\Database;

use PDO;
use HamrahMali\Database\Migrations\LearningPlatformV1;
use HamrahMali\Database\Migrations\LearningPlatformV2;
use HamrahMali\Database\Migrations\LearningPlatformV3;
use HamrahMali\Database\Migrations\FinancialPledgeV4;
use HamrahMali\Database\Migrations\ToolEducationV5;

/**
 * مهاجر افزایشی و نسخه‌بندی‌شده.
 * migration فقط پس از اجرای کامل ثبت می‌شود و هر migration باید idempotent باشد.
 */
final class MigrationRunner
{
    public static function migrate(PDO $pdo, ?string $driver = null): array
    {
        $driver = $driver ?? (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(120) PRIMARY KEY,
            applied_at " . ($driver === 'sqlite' ? 'TEXT' : 'DATETIME(6)') . " NOT NULL
        )");

        $applied = [];
        $migrations = [
            '20261208_learning_platform_v1' => static function () use ($pdo, $driver): void {
                LearningPlatformV1::up($pdo, $driver);
            },
            '20261208_learning_platform_v2' => static function () use ($pdo, $driver): void {
                LearningPlatformV2::up($pdo, $driver);
            },
            '20261210_learning_platform_v3' => static function () use ($pdo, $driver): void {
                LearningPlatformV3::up($pdo, $driver);
            },
            '20261210_financial_pledge_v4' => static function () use ($pdo, $driver): void {
                FinancialPledgeV4::up($pdo, $driver);
            },
            '20261210_tool_education_v5' => static function () use ($pdo, $driver): void {
                ToolEducationV5::up($pdo, $driver);
            },
        ];

        foreach ($migrations as $version => $migration) {
            $check = $pdo->prepare('SELECT version FROM schema_migrations WHERE version=?');
            $check->execute([$version]);
            if ($check->fetchColumn()) continue;

            $transactional = $driver === 'sqlite';
            if ($transactional) $pdo->beginTransaction();
            try {
                $migration();
                $insert = $pdo->prepare('INSERT INTO schema_migrations (version, applied_at) VALUES (?,?)');
                $appliedAt = $driver === 'sqlite' ? gmdate('c') : gmdate('Y-m-d H:i:s');
                $insert->execute([$version, $appliedAt]);
                if ($transactional && $pdo->inTransaction()) $pdo->commit();
                $applied[] = $version;
            } catch (\Throwable $e) {
                if ($transactional && $pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        }

        return $applied;
    }
}
