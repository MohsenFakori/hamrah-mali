<?php

declare(strict_types=1);

namespace HamrahMali\Database\Migrations;

use PDO;

final class LearningPlatformV2
{
    public static function up(PDO $pdo, string $driver): void
    {
        $id = $driver === 'sqlite' ? 'TEXT' : 'CHAR(36)';
        $ts = $driver === 'sqlite' ? 'TEXT' : 'DATETIME(6)';
        $now = $driver === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'CURRENT_TIMESTAMP(6)';
        $pdo->exec("CREATE TABLE IF NOT EXISTS media_access_tokens (
            id {$id} PRIMARY KEY,
            token_hash CHAR(64) NOT NULL UNIQUE,
            user_id {$id} NOT NULL,
            media_asset_id {$id} NOT NULL,
            expires_at BIGINT NOT NULL,
            created_at {$ts} NOT NULL DEFAULT {$now},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (media_asset_id) REFERENCES media_assets(id) ON DELETE CASCADE
        )");
        if ($driver === 'sqlite') {
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_media_access_expiry ON media_access_tokens (expires_at)');
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_media_access_asset ON media_access_tokens (media_asset_id, expires_at)');
        } else {
            foreach ([
                'idx_media_access_expiry' => 'expires_at',
                'idx_media_access_asset' => 'media_asset_id, expires_at',
            ] as $name => $columns) {
                $check = $pdo->prepare("SHOW INDEX FROM media_access_tokens WHERE Key_name = ?");
                $check->execute([$name]);
                if (!$check->fetch()) $pdo->exec("CREATE INDEX {$name} ON media_access_tokens ({$columns})");
            }
        }
    }
}
