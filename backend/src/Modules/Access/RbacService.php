<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Access;

use HamrahMali\Core\Database;
use HamrahMali\Core\Uuid;

/** RBAC پویا — PRD 4.2/6.13: نقش/مجوز از پنل قابل مدیریت */
final class RbacService
{
    public const PERMISSIONS = [
        'admin.dashboard.view' => 'مشاهده داشبورد مدیریتی',
        'admin.users.manage' => 'مدیریت کاربران',
        'admin.roles.manage' => 'مدیریت نقش‌ها و مجوزها',
        'admin.plans.manage' => 'مدیریت پلن‌ها و اشتراک‌ها',
        'admin.content.manage' => 'مدیریت محتوا و آموزش',
        'admin.learning.manage' => 'مدیریت مسیرها، درس‌ها، تمرین‌ها و ابزارها',
        'admin.pyramid.manage' => 'مدیریت قواعد هرم و پارامترهای مالی',
        'admin.notifications.manage' => 'مدیریت اعلان‌ها و قوالب',
        'admin.support.manage' => 'مدیریت پشتیبانی و بازخورد',
        'admin.reports.view' => 'مشاهده گزارش‌های مدیریتی',
        'admin.settings.manage' => 'مدیریت تنظیمات و Feature Flags',
        'admin.audit.view' => 'مشاهده رویدادهای امنیتی/مدیریتی',
    ];

    public static function permissionsForUser(string $userId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT DISTINCT p.code FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN user_roles ur ON ur.role_id = rp.role_id
             WHERE ur.user_id = ?'
        );
        $st->execute([$userId]);
        return array_column($st->fetchAll(), 'code');
    }

    /** مجوزهای مستقیم یک نقش برای جلوگیری از اعطای دسترسی فراتر از اختیار واگذارکننده */
    public static function permissionsForRole(string $roleCode): array
    {
        $st = Database::pdo()->prepare(
            'SELECT p.code FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN roles r ON r.id = rp.role_id
             WHERE r.code = ? ORDER BY p.code'
        );
        $st->execute([$roleCode]);
        return array_column($st->fetchAll(), 'code');
    }

    /** نقش‌های تخصیص‌یافته به یک حساب */
    public static function rolesForUser(string $userId): array
    {
        $st = Database::pdo()->prepare(
            'SELECT DISTINCT r.code, r.name, r.scope FROM roles r
             JOIN user_roles ur ON ur.role_id = r.id
             WHERE ur.user_id = ? ORDER BY r.code'
        );
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function seedRoles(): void
    {
        $pdo = Database::pdo();
        // مجوزها
        foreach (self::PERMISSIONS as $code => $desc) {
            $st = $pdo->prepare('SELECT id FROM permissions WHERE code = ?');
            $st->execute([$code]);
            if (!$st->fetch()) {
                $pdo->prepare('INSERT INTO permissions (id, code, description, created_at) VALUES (?,?,?,?)')
                    ->execute([Uuid::v4(), $code, $desc, gmdate('c')]);
            }
        }
        // نقش‌های آغازین پیشنهادی PRD 4.2
        $roles = [
            'super_admin' => ['نام: مدیر کل', 'همه مجوزها'],
            'content_admin' => ['مدیر محتوا', ['admin.content.manage', 'admin.learning.manage', 'admin.dashboard.view']],
            'product_admin' => ['مدیر محصول/مالی', ['admin.pyramid.manage', 'admin.plans.manage', 'admin.reports.view', 'admin.dashboard.view']],
            'support_agent' => ['پشتیبان', ['admin.support.manage', 'admin.dashboard.view']],
            'user' => ['کاربر', []],
        ];
        foreach ($roles as $code => $def) {
            $st = $pdo->prepare('SELECT id FROM roles WHERE code = ?');
            $st->execute([$code]);
            $row = $st->fetch();
            if (!$row) {
                $rid = Uuid::v4();
                $pdo->prepare('INSERT INTO roles (id, code, name, description, scope, is_system, created_at, updated_at) VALUES (?,?,?,?,?,1,?,?)')
                    ->execute([$rid, $code, $def[0], 'نقش سیستمی اولیه', 'global', gmdate('c'), gmdate('c')]);
            } else {
                $rid = $row['id'];
            }
            // مجوزهای نقش
            $permCodes = $code === 'super_admin' ? array_keys(self::PERMISSIONS) : $def[1];
            foreach ($permCodes as $pc) {
                $st2 = $pdo->prepare('SELECT id FROM permissions WHERE code = ?');
                $st2->execute([$pc]);
                $perm = $st2->fetch();
                if ($perm) {
                    $st3 = $pdo->prepare('SELECT 1 FROM role_permissions WHERE role_id = ? AND permission_id = ?');
                    $st3->execute([$rid, $perm['id']]);
                    if (!$st3->fetch()) {
                        $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)')
                            ->execute([$rid, $perm['id']]);
                    }
                }
            }
        }
    }

    public static function assignRole(string $userId, string $roleCode): void
    {
        $pdo = Database::pdo();
        $userCheck = $pdo->prepare('SELECT id FROM users WHERE id = ? AND deleted_at IS NULL');
        $userCheck->execute([$userId]);
        if (!$userCheck->fetch()) throw new \InvalidArgumentException('user not found');

        $st = $pdo->prepare('SELECT id FROM roles WHERE code = ?');
        $st->execute([$roleCode]);
        $role = $st->fetch();
        if (!$role) throw new \InvalidArgumentException("role $roleCode not found");

        // تخصیص تکراری نقش باید بدون خطا و idempotent باشد.
        $exists = $pdo->prepare('SELECT 1 FROM user_roles WHERE user_id = ? AND role_id = ?');
        $exists->execute([$userId, $role['id']]);
        if (!$exists->fetch()) {
            $pdo->prepare('INSERT INTO user_roles (user_id, role_id, created_at) VALUES (?,?,?)')
                ->execute([$userId, $role['id'], gmdate('c')]);
        }
    }

    public static function listRoles(): array
    {
        return Database::pdo()->query(
            'SELECT r.id, r.code, r.name, r.description, GROUP_CONCAT(p.code) AS permissions
             FROM roles r LEFT JOIN role_permissions rp ON rp.role_id = r.id
             LEFT JOIN permissions p ON p.id = rp.permission_id
             GROUP BY r.id ORDER BY r.code'
        )->fetchAll();
    }
}
