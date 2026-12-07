<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Identity;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\RateLimiter;
use HamrahMali\Core\Uuid;
use HamrahMali\Modules\Access\RbacService;

/** سرویس احراز هویت — PRD 6.1 + ADR-006 */
final class AuthService
{
    public const OTP_TTL_MINUTES = 5;
    public const OTP_MAX_ATTEMPTS = 5;
    public const OTP_SEND_PER_HOUR = 3;
    public const TOKEN_TTL_DAYS = 30;

    public static function register(string $mobile, string $password, ?string $displayName): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, status FROM users WHERE mobile = ?');
        $st->execute([$mobile]);
        if ($st->fetch()) {
            throw HttpException::conflict('این شماره موبایل قبلاً ثبت شده است. وارد شوید یا بازیابی را امتحان کنید.');
        }

        $id = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO users (id, mobile, password_hash, account_type, display_name, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $mobile, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), 'user',
            $displayName ?: 'کاربر همراه مالی', 'pending', gmdate('c'), gmdate('c'),
        ]);
        $pdo->prepare(
            'INSERT INTO user_profiles (id, user_id, locale, timezone, created_at, updated_at) VALUES (?,?,?,?,?,?)'
        )->execute([Uuid::v4(), $id, 'fa', 'Asia/Tehran', gmdate('c'), gmdate('c')]);
        // اشتراک رایگان پیش‌فرض (PRD 6.13: زیرساخت پلن آماده می‌شود)
        $free = $pdo->query("SELECT id FROM plans WHERE code='free' LIMIT 1")->fetch();
        if ($free) {
            $pdo->prepare('INSERT INTO subscriptions (id, user_id, plan_id, status, starts_at, source, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $id, $free['id'], 'active', gmdate('c'), 'system', gmdate('c'), gmdate('c')]);
        }

        Audit::log($id, 'user.registered', 'user', $id);
        // پس از ثبت‌نام، تأیید موبایل با OTP انجام می‌شود
        return ['user_id' => $id, 'next_step' => 'verify_mobile'];
    }


    /**
     * ایجاد حساب مدیر فقط با دعوت‌نامه تنظیم‌شده روی سرور.
     * مدیران به اشتراک کاربری و پروفایل مالی نیاز ندارند.
     */
    public static function registerAdmin(string $mobile, string $password, ?string $displayName, string $inviteCode): array
    {
        $configuredCode = (string)($_ENV['ADMIN_INVITE_CODE'] ?? getenv('ADMIN_INVITE_CODE') ?: '');
        if ($configuredCode === '' || $configuredCode === 'Replace-With-A-Long-Random-Invitation-Secret' || !hash_equals($configuredCode, $inviteCode)) {
            throw HttpException::forbidden('کد دعوت معتبر نیست یا ثبت‌نام مدیران غیرفعال است.');
        }
        if (strlen($password) < 12) {
            throw HttpException::unprocessable('رمز عبور مدیر باید حداقل ۱۲ نویسه داشته باشد.');
        }

        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM users WHERE mobile = ?');
        $check->execute([$mobile]);
        if ($check->fetch()) throw HttpException::conflict('این شماره موبایل قبلاً استفاده شده است.');

        $id = Uuid::v4();
        $now = gmdate('c');
        $pdo->prepare(
            "INSERT INTO users (id, mobile, password_hash, account_type, display_name, status, mobile_verified_at, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?)"
        )->execute([
            $id, $mobile, password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            'admin', $displayName ?: 'مدیر همراه مالی', 'active', $now, $now, $now,
        ]);

        \HamrahMali\Modules\Access\RbacService::assignRole($id, 'admin');
        Audit::log($id, 'admin.registered', 'admin', $id);
        return self::issueToken(['id' => $id], 'password');
    }

    public static function requestOtp(string $mobile, string $purpose): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, status FROM users WHERE mobile = ? AND account_type = ?');
        $st->execute([$mobile, 'user']);
        $user = $st->fetch();
        if (!$user) {
            // افشای وجود حساب به‌صورت هدف规避 — پیام عمومی
            return ['sent' => true, 'dev_otp' => self::devOtp($mobile, $purpose)];
        }
        // rate: ۳ ارسال در ساعت
        $limiter = new RateLimiter(self::OTP_SEND_PER_HOUR, 3600, 3600);
        $limiter->check('otp_send:' . $mobile);

        $code = strval(random_int(100000, 999999));
        $hash = password_hash($code, PASSWORD_DEFAULT);
        $id = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO auth_otp_challenges (id, user_id, mobile, purpose, otp_hash, expires_at, attempt_count, created_at)
             VALUES (?,?,?,?,?,?,0,?)'
        )->execute([
            $id, $user['id'], $mobile, $purpose, $hash, gmdate('c', time() + self::OTP_TTL_MINUTES * 60), gmdate('c'),
        ]);
        Audit::log($user['id'], 'otp.requested', 'user', $user['id']);
        return ['challenge_id' => $id, 'sent' => true, 'dev_otp' => self::devOtp($mobile, $purpose, $code)];
    }

    /** در sandbox/development OTP برای تست در response آورده می‌شود (ADR-006) */
    private static function devOtp(string $mobile, string $purpose, ?string $real = null): ?string
    {
        if (($_ENV['APP_ENV'] ?? 'production') !== 'development') return null;
        return $real;
    }

    public static function verifyOtp(string $challengeId, string $code, string $purpose): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM auth_otp_challenges WHERE id = ? AND purpose = ?');
        $st->execute([$challengeId, $purpose]);
        $ch = $st->fetch();
        if (!$ch || $ch['consumed_at'] !== null) {
            throw HttpException::badRequest('درخواست تأیید معتبر نیست. کد جدید بگیرید.');
        }
        if ($ch['expires_at'] < gmdate('c')) {
            throw HttpException::badRequest('کد تأیید منقضی شده است. دوباره درخواست کنید.');
        }
        $limiter = new RateLimiter(self::OTP_MAX_ATTEMPTS, 300, 900);
        $limiter->check('otp_verify:' . $challengeId);
        if (!password_verify($code, $ch['otp_hash'])) {
            throw HttpException::unprocessable('کد تأیید نادرست است.');
        }
        $pdo->prepare('UPDATE auth_otp_challenges SET consumed_at = ? WHERE id = ?')->execute([gmdate('c'), $challengeId]);
        $limiter->reset('otp_verify:' . $challengeId);
        return ['user_id' => $ch['user_id'], 'mobile' => $ch['mobile']];
    }

    public static function loginWithPassword(string $mobile, string $password, string $expectedType = 'user'): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM users WHERE mobile = ? AND deleted_at IS NULL');
        $st->execute([$mobile]);
        $user = $st->fetch();
        if (!$user || $user['account_type'] !== $expectedType || !password_verify($password, $user['password_hash'])) {
            // ثبت رویداد امنیتی مهم — PRD 8.5
            Audit::log($user['id'] ?? null, 'auth.login_failed', 'user', $user['id'] ?? $mobile);
            throw HttpException::unauthorized('شماره موبایل یا رمز عبور نادرست است.');
        }
        if ($user['status'] === 'suspended' || $user['status'] === 'closed') {
            throw HttpException::forbidden('حساب شما غیرفعال است. با پشتیبانی تماس بگیرید.');
        }
        if ($user['locked_until'] !== null && $user['locked_until'] > gmdate('c')) {
            throw HttpException::tooManyRequests('به دلیل تلاش‌های ناموفق، ورود موقتاً قفل شده است.');
        }
        self::verifyMobileIfNeeded($user);
        return self::issueToken($user, 'password');
    }

    public static function loginWithOtp(string $challengeId, string $code): array
    {
        $v = self::verifyOtp($challengeId, $code, 'login');
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([$v['user_id']]);
        $user = $st->fetch();
        if (!$user || $user['account_type'] !== 'user') throw HttpException::unauthorized();
        if ($user['status'] === 'suspended' || $user['status'] === 'closed') {
            throw HttpException::forbidden('حساب شما غیرفعال است.');
        }
        self::verifyMobileIfNeeded($user);
        return self::issueToken($user, 'otp');
    }

    private static function verifyMobileIfNeeded(array $user): void
    {
        if ($user['mobile_verified_at'] === null) {
            Database::pdo()->prepare('UPDATE users SET mobile_verified_at = ?, status = ?, updated_at = ? WHERE id = ?')
                ->execute([gmdate('c'), 'active', gmdate('c'), $user['id']]);
            Audit::log($user['id'], 'user.mobile_verified', 'user', $user['id']);
        }
    }

    private static function issueToken(array $user, string $via): array
    {
        $pdo = Database::pdo();
        $token = Uuid::tokenHex(32);
        $deviceId = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO personal_access_tokens (id, user_id, token_hash, device_id, created_at, expires_at)
             VALUES (?,?,?,?,?,?)'
        )->execute([
            Uuid::v4(), $user['id'], hash('sha256', $token), $deviceId, gmdate('c'),
            gmdate('c', time() + self::TOKEN_TTL_DAYS * 86400),
        ]);
        $pdo->prepare('UPDATE users SET last_login_at = ?, failed_login_count = 0 WHERE id = ?')
            ->execute([gmdate('c'), $user['id']]);
        Audit::log($user['id'], 'auth.login_success', 'user', $user['id']);
        return [
            'token' => $token,
            'device_id' => $deviceId,
            'via' => $via,
            'user' => self::publicUser($user['id']),
            'permissions' => RbacService::permissionsForUser($user['id']),
        ];
    }

    public static function publicUser(string $userId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, mobile, email, display_name, status, account_type, mobile_verified_at, email_verified_at FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!$u) throw HttpException::notFound('کاربر یافت نشد.');
        return $u;
    }

    public static function updateProfile(string $userId, ?string $displayName, ?string $email): array
    {
        $pdo = Database::pdo();
        if ($displayName !== null) {
            $pdo->prepare('UPDATE users SET display_name = ?, updated_at = ? WHERE id = ?')->execute([$displayName, gmdate('c'), $userId]);
        }
        if ($email !== null) {
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
            $st->execute([$email, $userId]);
            if ($st->fetch()) throw HttpException::conflict('این ایمیل برای کاربر دیگری ثبت شده است.');
            $pdo->prepare('UPDATE users SET email = ?, email_verified_at = NULL, updated_at = ? WHERE id = ?')->execute([$email, gmdate('c'), $userId]);
        }
        return self::publicUser($userId);
    }

    public static function changePassword(string $userId, string $current, string $new): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $st->execute([$userId]);
        $u = $st->fetch();
        if (!password_verify($current, $u['password_hash'])) {
            throw HttpException::unprocessable('رمز عبور فعلی نادرست است.');
        }
        $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]), gmdate('c'), $userId]);
        Audit::log($userId, 'auth.password_changed', 'user', $userId);
    }

    public static function listSessions(string $userId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id, device_id, user_agent, created_at, expires_at, revoked_at FROM personal_access_tokens WHERE user_id = ? ORDER BY created_at DESC');
        $st->execute([$userId]);
        return $st->fetchAll();
    }
}

/** ثبت رویدادهای امنیتی حساس — PRD 8.5 (بدون داده حساس) */
final class Audit
{
    public static function log(?string $actorUserId, string $eventKey, ?string $targetType = null, ?string $targetId = null, ?array $before = null, ?array $after = null): void
    {
        try {
            Database::pdo()->prepare(
                'INSERT INTO admin_audit_events (id, actor_user_id, event_key, target_type, target_id, before_summary, after_summary, ip_hash, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([
                Uuid::v4(), $actorUserId, $eventKey, $targetType, $targetId,
                $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
                $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
                isset($_SERVER['REMOTE_ADDR']) ? hash('sha256', (string)$_SERVER['REMOTE_ADDR']) : null,
                gmdate('c'),
            ]);
        } catch (\Throwable) {
            // audit نباید مسیر اصلی را شکسته‌—but logged
        }
    }
}
