<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Notifications;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/**
 * مدیریت کمپین‌های اعلان درون‌برنامه‌ای؛ فرم‌های Engagement به‌صورت مستقل متصل می‌شوند.
 */
final class NotificationCampaignService
{
    public static function broadcast(array $input, string $actorId): array
    {
        $pdo = Database::pdo();
        $target = (string)($input['target'] ?? 'all');
        if (!in_array($target, ['all', 'inactive_30d'], true)) {
            throw HttpException::unprocessable('گروه مخاطبان اعلان معتبر نیست.');
        }

        $title = trim((string)($input['title'] ?? ''));
        $body = trim((string)($input['body'] ?? ''));
        if ($title === '' || $body === '') throw HttpException::unprocessable('عنوان و متن اعلان الزامی است.');

        $formId = isset($input['engagement_form_id']) && $input['engagement_form_id'] !== ''
            ? (string)$input['engagement_form_id']
            : null;
        if ($formId !== null) {
            $form = $pdo->prepare("SELECT id FROM engagement_forms WHERE id=? AND status='published' AND deleted_at IS NULL");
            $form->execute([$formId]);
            if (!$form->fetch()) throw HttpException::unprocessable('برای اتصال به اعلان، فرم باید منتشر شده باشد.');
        }

        $campaignId = Uuid::v4();
        $now = self::now();
        $pdo->prepare('INSERT INTO notification_campaigns (id,title,body,target_type,status,published_at,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$campaignId, $title, $body, $target, 'published', $now, $actorId, $now, $now]);

        if ($formId !== null) {
            $pdo->prepare('INSERT INTO campaign_engagements (id,campaign_id,form_id,created_at) VALUES (?,?,?,?)')
                ->execute([Uuid::v4(), $campaignId, $formId, $now]);
        }

        $params = ['active'];
        $sql = 'SELECT id FROM users WHERE deleted_at IS NULL AND status=?';
        if ($target === 'inactive_30d') {
            $sql .= ' AND (last_login_at IS NULL OR last_login_at < ?)';
            $cutoff = time() - 30 * 86400;
            $params[] = Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? gmdate('Y-m-d H:i:s', $cutoff)
                : gmdate('c', $cutoff);
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($st->fetchAll() as $user) {
            $payload = ['title' => $title, 'body' => $body, 'campaign_id' => $campaignId];
            if ($formId !== null) $payload['engagement_form_id'] = $formId;

            try {
                $notice = NotificationService::notifyInApp($user['id'], 'custom', $payload);
                $notificationId = $notice['notification_id'] ?? null;
                $status = $notificationId ? 'delivered' : 'skipped';
                $pdo->prepare('INSERT INTO notification_campaign_deliveries (id,campaign_id,user_id,notification_id,delivered_at,status,created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $campaignId, $user['id'], $notificationId, $notificationId ? $now : null, $status, $now]);
                if ($notificationId) $sent++;
                else $skipped++;
            } catch (\Throwable $error) {
                $pdo->prepare('INSERT INTO notification_campaign_deliveries (id,campaign_id,user_id,notification_id,delivered_at,status,created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $campaignId, $user['id'], null, null, 'failed', $now]);
                $failed++;
            }
        }

        return [
            'campaign_id' => $campaignId,
            'targeted' => $sent + $skipped + $failed,
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'engagement_form_id' => $formId,
        ];
    }

    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }
}
