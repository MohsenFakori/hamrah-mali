<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Pledge;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;

final class PledgeService
{
    private const DEFAULT_TITLE = 'پیمان رشد مالی';
    private const DEFAULT_TEXT = 'من به یادگیری، تلاش و حرکت آگاهانه در مسیر رشد مالی خودم متعهد هستم.';

    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    private static function keyColumn(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : '"key"';
    }

    private static function setting(string $key, string $fallback): string
    {
        $st = Database::pdo()->prepare('SELECT value FROM system_settings WHERE ' . self::keyColumn() . '=?');
        $st->execute([$key]);
        $value = $st->fetchColumn();
        return $value === false ? $fallback : (string)$value;
    }

    public static function settings(): array
    {
        return [
            'title' => self::setting('financial_pledge_title', self::DEFAULT_TITLE),
            'text' => self::setting('financial_pledge_text', self::DEFAULT_TEXT),
            'intro' => self::setting('financial_pledge_intro', 'پیمان رشد مالی یک تعهد شخصی و آموزشی برای حرکت آگاهانه‌تر در مسیر مدیریت و رشد مالی است.'),
            'learning_url' => self::setting('financial_pledge_learning_url', ''),
            'renewal_days' => max(0, (int)self::setting('financial_pledge_renewal_days', '365')),
        ];
    }

    public static function statusForUser(string $userId): array
    {
        $settings = self::settings();
        $st = Database::pdo()->prepare('SELECT accepted_at FROM financial_pledge_acceptances WHERE user_id=?');
        $st->execute([$userId]);
        $acceptedAt = $st->fetchColumn() ?: null;
        $needsAcceptance = $acceptedAt === null;
        $nextDueAt = null;
        if ($acceptedAt !== null && $settings['renewal_days'] > 0) {
            $acceptedTimestamp = strtotime((string)$acceptedAt);
            if ($acceptedTimestamp !== false) {
                $nextDueAt = gmdate('c', $acceptedTimestamp + $settings['renewal_days'] * 86400);
                $needsAcceptance = ($acceptedTimestamp + $settings['renewal_days'] * 86400) <= time();
            }
        }
        return [
            'title' => $settings['title'],
            'text' => $settings['text'],
            'intro' => $settings['intro'],
            'learning_url' => $settings['learning_url'],
            'renewal_days' => $settings['renewal_days'],
            'last_accepted_at' => $acceptedAt,
            'next_due_at' => $nextDueAt,
            'needs_acceptance' => $needsAcceptance,
        ];
    }

    public static function accept(string $userId): array
    {
        $pdo = Database::pdo();
        $now = self::now();
        $st = $pdo->prepare('SELECT user_id FROM financial_pledge_acceptances WHERE user_id=?');
        $st->execute([$userId]);
        if ($st->fetchColumn()) {
            $pdo->prepare('UPDATE financial_pledge_acceptances SET accepted_at=? WHERE user_id=?')->execute([$now, $userId]);
        } else {
            $pdo->prepare('INSERT INTO financial_pledge_acceptances (user_id, accepted_at) VALUES (?,?)')->execute([$userId, $now]);
        }
        return ['accepted_at' => $now];
    }

    public static function updateSettings(array $input, string $adminId): array
    {
        $title = trim((string)($input['title'] ?? ''));
        $text = trim((string)($input['text'] ?? ''));
        $days = filter_var($input['renewal_days'] ?? null, FILTER_VALIDATE_INT);
        $intro = trim((string)($input['intro'] ?? ''));
        $learningUrl = trim((string)($input['learning_url'] ?? ''));
        if ($intro !== '' && mb_strlen($intro) > 2000) throw HttpException::unprocessable('توضیح پیمان بیش از حد طولانی است.');
        if ($learningUrl !== '' && (!filter_var($learningUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($learningUrl, PHP_URL_SCHEME)), ['http', 'https'], true))) throw HttpException::unprocessable('لینک آموزش باید یک نشانی معتبر HTTP یا HTTPS باشد.');
        if ($title === '' || mb_strlen($title) > 160) throw HttpException::unprocessable('عنوان پیمان الزامی و حداکثر ۱۶۰ نویسه است.');
        if ($text === '' || mb_strlen($text) > 20000) throw HttpException::unprocessable('متن پیمان الزامی و حداکثر ۲۰ هزار نویسه است.');
        if ($days === false || $days < 0 || $days > 3650) throw HttpException::unprocessable('فاصله تجدید باید عددی بین صفر تا ۳۶۵۰ روز باشد.');
        $pdo = Database::pdo();
        $now = self::now();
        $values = [
            'financial_pledge_title' => $title,
            'financial_pledge_text' => $text,
            'financial_pledge_intro' => $intro,
            'financial_pledge_learning_url' => $learningUrl,
            'financial_pledge_renewal_days' => (string)$days,
        ];
        foreach ($values as $key => $value) {
            $keyColumn = self::keyColumn();
            $st = $pdo->prepare('SELECT ' . $keyColumn . ' FROM system_settings WHERE ' . $keyColumn . '=?');
            $st->execute([$key]);
            if ($st->fetchColumn()) {
                $pdo->prepare('UPDATE system_settings SET value=?,updated_by=?,updated_at=? WHERE ' . $keyColumn . '=?')
                    ->execute([$value, $adminId, $now, $key]);
            } else {
                $pdo->prepare('INSERT INTO system_settings (' . $keyColumn . ',value,schema_version,updated_by,updated_at) VALUES (?,?,1,?,?)')
                    ->execute([$key, $value, $adminId, $now]);
            }
        }
        return self::settings();
    }
}
