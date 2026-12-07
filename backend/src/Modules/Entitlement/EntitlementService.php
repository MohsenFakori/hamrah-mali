<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Entitlement;

use HamrahMali\Core\Database;

/** پلن + entitlement + feature flags — PRD 6.13/فاز ۱۳ (بدون پرداخت) */
final class EntitlementService
{
    public const DEFAULT_FEATURES = [
        'accounts.max' => 10,
        'assets.max' => 50,
        'liabilities.max' => 50,
        'goals.max' => 20,
        'reports.pdf' => 'allow',
        'reports.excel' => 'allow',
        'learning.advanced' => 'allow',
    ];

    public static function currentPlan(string $userId): ?array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT p.*, s.status AS sub_status, s.ends_at AS sub_ends_at
             FROM subscriptions s JOIN plans p ON p.id = s.plan_id
             WHERE s.user_id = ? AND s.status = ? AND (s.ends_at IS NULL OR s.ends_at > ?)
             ORDER BY s.created_at DESC LIMIT 1'
        );
        $st->execute([$userId, 'active', gmdate('c')]);
        $row = $st->fetch();
        if ($row) return $row;
        // plan پیش‌فرض free
        return $pdo->query("SELECT * FROM plans WHERE code='free' LIMIT 1")->fetch() ?: null;
    }

    public static function effectiveForUser(string $userId): array
    {
        $plan = self::currentPlan($userId);
        $ent = [];
        if ($plan) {
            $st = Database::pdo()->prepare('SELECT feature_key, limit_value, access_mode FROM plan_entitlements WHERE plan_id = ?');
            $st->execute([$plan['id']]);
            foreach ($st->fetchAll() as $e) {
                $ent[$e['feature_key']] = $e['access_mode'] === 'limited' && $e['limit_value'] !== null
                    ? (int)$e['limit_value'] : $e['access_mode'];
            }
        }
        return array_merge(self::DEFAULT_FEATURES, $ent);
    }

    public static function featureFlag(string $key, bool $default = false): bool
    {
        $st = Database::pdo()->prepare('SELECT is_enabled FROM feature_flags WHERE "key" = ? AND environment IN (?, ?)');
        $st->execute([$key, 'all', $_ENV['APP_ENV'] ?? 'production']);
        $row = $st->fetch();
        return $row ? (bool)$row['is_enabled'] : $default;
    }

    /** شمارش موجود برای enforce محدودیت (PRD فاز ۱۳: محدودیت‌ها در backend enforce شوند) */
    public static function countUserEntities(string $userId, string $table): int
    {
        $st = Database::pdo()->prepare("SELECT COUNT(*) c FROM {$table} WHERE user_id = ? AND deleted_at IS NULL");
        $st->execute([$userId]);
        return (int)($st->fetch()['c'] ?? 0);
    }
}
