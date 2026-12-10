<?php

declare(strict_types=1);

namespace HamrahMali\Core;

use HamrahMali\Modules\Access\RbacService;
use HamrahMali\Modules\Pledge\PledgeService;

/**
 * AuthContext — کاربر جاری + مجوزها (PRD 8.5: RBAC در backend enforce)
 */
final class AuthContext
{
    private static ?array $currentUser = null;
    private static ?array $userPermissions = null;

    public static function resolve(Request $request): ?array
    {
        $token = $request->bearerToken();
        if ($token === null) return null;
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT u.id, u.mobile, u.display_name, u.status, u.email, u.mobile_verified_at,
                    t.id AS token_id, t.expires_at, t.revoked_at, t.device_id
             FROM personal_access_tokens t
             JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.revoked_at IS NULL AND t.expires_at > ?'
        );
        $st->execute([hash('sha256', $token), gmdate('c')]);
        $row = $st->fetch();
        if ($row === false || $row['status'] !== 'active') return null;

        self::$currentUser = [
            'id' => $row['id'],
            'mobile' => $row['mobile'],
            'display_name' => $row['display_name'],
            'email' => $row['email'],
            'status' => $row['status'],
            'mobile_verified_at' => $row['mobile_verified_at'],
            'token_id' => $row['token_id'],
            'device_id' => $row['device_id'],
        ];
        self::$userPermissions = RbacService::permissionsForUser($row['id']);

        // مدیر برای مدیریت سامانه از پیمان عبور می‌کند؛ کاربر عادی تا پذیرش/تجدید پیمان به APIهای محصول دسترسی ندارد.
        $path = $request->path();
        $pledgeExempt = in_array($path, [
            '/api/v1/pledge',
            '/api/v1/pledge/accept',
            '/api/v1/me',
            '/api/v1/me/permissions',
            '/api/v1/auth/logout',
        ], true) || str_starts_with($path, '/api/v1/admin/');
        if (!$pledgeExempt && !PledgeService::statusForUser($row['id'])['needs_acceptance']) {
            return self::$currentUser;
        }
        if (!$pledgeExempt) {
            throw HttpException::forbidden('برای ادامه استفاده از همراه مالی، ابتدا پیمان رشد مالی را تأیید کنید.', ['reason' => 'pledge_required']);
        }
        return self::$currentUser;
    }

    public static function user(): array
    {
        if (self::$currentUser === null) throw HttpException::unauthorized();
        return self::$currentUser;
    }

    public static function userId(): string
    {
        return self::user()['id'];
    }

    public static function can(string $permission): bool
    {
        if (self::$userPermissions === null && self::$currentUser === null) return false;
        return in_array($permission, self::$userPermissions ?? [], true);
    }

    public static function require(string $permission): void
    {
        if (!self::can($permission)) {
            throw HttpException::forbidden('دسترسی لازم برای این عملیات را ندارید.');
        }
    }

    public static function logoutCurrentToken(): void
    {
        if (self::$currentUser === null) return;
        Database::pdo()->prepare('UPDATE personal_access_tokens SET revoked_at = ? WHERE id = ?')
            ->execute([gmdate('c'), self::$currentUser['token_id']]);
        self::$currentUser = null;
        self::$userPermissions = null;
    }

    public static function reset(): void
    {
        self::$currentUser = null;
        self::$userPermissions = null;
    }
}
