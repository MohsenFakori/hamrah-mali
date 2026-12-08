<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Notifications;

use HamrahMali\Core\Database;
use HamrahMali\Core\Uuid;

/**
 * NotificationService — فاز ۱۵: درون‌برنامه‌ای + پیامک با policy/template + delivery log
 * PRD 6.11: اعلان‌های قاعده‌محور؛ کنترل شخصی‌سازی کاربر ندارد؛ لحن غیراضطراب‌آفرین.
 */
final class NotificationService
{
    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    /** درون‌برنامه‌ای — صف + delivery log */
    public static function notifyInApp(string $userId, string $eventKey, array $payload = []): array
    {
        $pdo = Database::pdo();
        // policy فعال است؟
        $st = $pdo->prepare("SELECT is_enabled FROM notification_policies WHERE event_key=? AND channel='in_app'");
        $st->execute([$eventKey]);
        $pol = $st->fetch();
        if ($pol && !(int)$pol['is_enabled']) return ['skipped' => 'policy_disabled'];

        $st = $pdo->prepare("SELECT * FROM notification_templates WHERE event_key=? AND channel='in_app' AND status='active'");
        $st->execute([$eventKey]);
        $tpl = $st->fetch();
        $title = $tpl ? self::fill($tpl['title_template'], $payload) : (string)($payload['title'] ?? 'اعلان همراه مالی');
        $body = $tpl ? self::fill($tpl['body_template'], $payload) : (string)($payload['body'] ?? json_encode($payload, JSON_UNESCAPED_UNICODE));

        $id = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO notifications (id, user_id, channel, template_id, payload, status, scheduled_at, created_at)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $userId, 'in_app', $tpl['id'] ?? null,
            json_encode(['title' => $title, 'body' => $body, 'event_key' => $eventKey] + $payload, JSON_UNESCAPED_UNICODE),
            'sent', self::now(), self::now(),
        ]);
        self::deliveryLog($id, 'delivered_in_app');
        return ['notification_id' => $id, 'title' => $title, 'body' => $body];
    }

    /** پیامک — در sandbox با adapter توسعه (بدین ترتیب provider واقعی در production متصل می‌شود) */
    public static function notifySms(string $userId, string $eventKey, array $payload = []): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT is_enabled FROM notification_policies WHERE event_key=? AND channel='sms'");
        $st->execute([$eventKey]);
        $pol = $st->fetch();
        if ($pol && !(int)$pol['is_enabled']) return ['skipped' => 'policy_disabled'];

        $st = $pdo->prepare("SELECT * FROM notification_templates WHERE event_key=? AND channel='sms' AND status='active'");
        $st->execute([$eventKey]);
        $tpl = $st->fetch();
        $body = $tpl ? self::fill($tpl['body_template'], $payload) : 'اعلان همراه مالی';

        $id = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO notifications (id, user_id, channel, template_id, payload, status, scheduled_at, created_at)
             VALUES (?,?,?,?,?,?,?,?)'
        )->execute([
            $id, $userId, 'sms', $tpl['id'] ?? null,
            json_encode(['body' => $body, 'event_key' => $eventKey] + $payload, JSON_UNESCAPED_UNICODE),
            'pending', self::now(), self::now(),
        ]);
        // adapter: در development لاگ، در production provider پیامک
        if (($_ENV['APP_ENV'] ?? 'production') === 'development') {
            self::deliveryLog($id, 'dev_logged');
            $pdo->prepare('UPDATE notifications SET status=?, sent_at=?, provider_message_id=? WHERE id=?')
                ->execute(['sent', self::now(), 'dev', $id]);
        }
        return ['notification_id' => $id, 'channel' => 'sms', 'body' => $body];
    }

    private static function deliveryLog(string $notificationId, string $result): void
    {
        Database::pdo()->prepare('INSERT INTO notification_delivery_logs (id, notification_id, attempted_at, result) VALUES (?,?,?,?)')
            ->execute([Uuid::v4(), $notificationId, self::now(), $result]);
    }

    private static function fill(string $template, array $payload): string
    {
        return preg_replace_callback('/\{(\w+)\}/', fn($m) => (string)($payload[$m[1]] ?? ''), $template);
    }

    public static function listForUser(string $userId, bool $unreadOnly = false): array
    {
        $sql = 'SELECT id, channel, payload, status, read_at, sent_at, created_at FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '') . ' ORDER BY created_at DESC LIMIT 100';
        $st = Database::pdo()->prepare($sql);
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function markRead(string $userId, string $notificationId): void
    {
        Database::pdo()->prepare('UPDATE notifications SET read_at=? WHERE id=? AND user_id=?')
            ->execute([self::now(), $notificationId, $userId]);
    }

    public static function seedTemplates(): void
    {
        $pdo = Database::pdo();
        $templates = [
            ['in_app', 'goal.deadline_approaching', 'مهلت هدف نزدیک است', 'به هدف «{title}» {days} روز مانده است.'],
            ['in_app', 'installment.due', 'قسست در راه است', 'قسط «{title}» در تاریخ {due_date} سررسید می‌شود.'],
            ['in_app', 'cashflow.missing', 'داده ماهانه ناقص است', 'برای تحلیل دقیق‌تر، درآمد و هزینه ماه {period} را ثبت کنید.'],
            ['in_app', 'lesson.new', 'درس جدید منتشر شد', '«{title}» در مسیر یادگیری شما اضافه شد.'],
            ['in_app', 'welcome', 'به همراه مالی خوش آمدید', 'گام اول: درآمد و هزینه ماه جاری را ثبت کنید.'],
            ['sms', 'otp', 'کد تأیید همراه مالی', 'کد شما: {code}'],
            ['sms', 'goal.deadline_approaching', 'یادآوری هدف', 'به هدف «{title}» {days} روز مانده. همراه مالی'],
        ];
        foreach ($templates as [$channel, $event, $title, $body]) {
            $st = $pdo->prepare('SELECT id FROM notification_templates WHERE channel=? AND event_key=?');
            $st->execute([$channel, $event]);
            if (!$st->fetch()) {
                $pdo->prepare('INSERT INTO notification_templates (id, channel, event_key, title_template, body_template, status, version, created_at) VALUES (?,?,?,?,?,?,1,?)')
                    ->execute([Uuid::v4(), $channel, $event, $title, $body, 'active', self::now()]);
            }
        }
        // policies پیش‌فرض: درون‌برنامه‌ای فعال، پیامک فقط otp
        $policies = [
            ['goal.deadline_approaching', 'in_app', 1], ['installment.due', 'in_app', 1],
            ['cashflow.missing', 'in_app', 1], ['lesson.new', 'in_app', 1], ['welcome', 'in_app', 1],
            ['otp', 'sms', 1], ['goal.deadline_approaching', 'sms', 0],
        ];
        foreach ($policies as [$event, $channel, $on]) {
            $st = $pdo->prepare('SELECT id FROM notification_policies WHERE event_key=? AND channel=?');
            $st->execute([$event, $channel]);
            if (!$st->fetch()) {
                $pdo->prepare('INSERT INTO notification_policies (id, event_key, channel, is_enabled, created_at, updated_at) VALUES (?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $event, $channel, $on, self::now(), self::now()]);
            }
        }
    }
}
