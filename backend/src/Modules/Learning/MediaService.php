<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Learning;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Response;
use HamrahMali\Core\Uuid;

final class MediaService
{
    private const MAX_BYTES = 104857600; // 100 MiB
    private const MIME_MAP = [
        'image/jpeg' => ['image', 'jpg'],
        'image/png' => ['image', 'png'],
        'image/webp' => ['image', 'webp'],
        'audio/mpeg' => ['audio', 'mp3'],
        'audio/mp4' => ['audio', 'm4a'],
        'audio/wav' => ['audio', 'wav'],
        'audio/x-wav' => ['audio', 'wav'],
        'audio/ogg' => ['audio', 'ogg'],
        'video/mp4' => ['video', 'mp4'],
        'video/webm' => ['video', 'webm'],
        'application/pdf' => ['file', 'pdf'],
    ];

    public static function listAssets(): array
    {
        return Database::pdo()->query('SELECT id,storage_key,media_type,mime_type,file_size,duration_seconds,checksum,status,created_at FROM media_assets ORDER BY created_at DESC LIMIT 300')->fetchAll();
    }

    public static function registerExternal(array $input, string $actorId): array
    {
        $url = trim((string)($input['url'] ?? ''));
        $parsed = strlen($url) <= 2048 && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        if (!$parsed || strtolower((string)($parsed['scheme'] ?? '')) !== 'https' || empty($parsed['host']) || isset($parsed['user']) || isset($parsed['pass'])) {
            throw HttpException::unprocessable('آدرس رسانه خارجی باید یک URL معتبر HTTPS باشد.');
        }
        $type = (string)($input['media_type'] ?? '');
        if (!in_array($type, ['image', 'audio', 'video', 'file'], true)) throw HttpException::unprocessable('نوع رسانه معتبر نیست.');
        $mime = trim((string)($input['mime_type'] ?? '')) ?: null;
        if ($mime !== null && !self::mimeMatchesType($mime, $type)) throw HttpException::unprocessable('نوع MIME با دسته رسانه هم‌خوانی ندارد.');
        $id = Uuid::v4();
        $now = self::now();
        Database::pdo()->prepare('INSERT INTO media_assets (id,storage_key,media_type,mime_type,file_size,duration_seconds,checksum,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([$id, $url, $type, $mime, null, isset($input['duration_seconds']) ? max(0, (int)$input['duration_seconds']) : null, null, 'ready', $actorId, $now]);
        return self::find($id);
    }

    public static function upload(?array $file, string $actorId): array
    {
        if (!$file || !isset($file['error'], $file['tmp_name'])) throw HttpException::unprocessable('فایلی برای بارگذاری انتخاب نشده است.');
        if ((int)$file['error'] !== UPLOAD_ERR_OK) throw HttpException::unprocessable('بارگذاری فایل با خطا مواجه شد.', ['upload_error' => (int)$file['error']]);
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_BYTES) throw HttpException::unprocessable('حجم فایل باید بین ۱ بایت تا ۱۰۰ مگابایت باشد.');
        if (!is_uploaded_file((string)$file['tmp_name'])) throw HttpException::unprocessable('منبع فایل بارگذاری‌شده معتبر نیست.');

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, (string)$file['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        if (!isset(self::MIME_MAP[$mime])) throw HttpException::unprocessable('فرمت فایل پشتیبانی نمی‌شود.');
        [$type, $extension] = self::MIME_MAP[$mime];

        $relativeDir = 'media/' . gmdate('Y/m');
        $absoluteDir = dirname(__DIR__, 3) . '/storage/' . $relativeDir;
        if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0775, true) && !is_dir($absoluteDir)) {
            throw HttpException::unprocessable('ساخت پوشه ذخیره‌سازی رسانه ممکن نشد.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeKey = $relativeDir . '/' . $filename;
        $absolutePath = $absoluteDir . '/' . $filename;
        if (!move_uploaded_file((string)$file['tmp_name'], $absolutePath)) throw HttpException::unprocessable('ذخیره فایل روی سرور ناموفق بود.');

        $id = Uuid::v4();
        $checksum = hash_file('sha256', $absolutePath) ?: null;
        $now = self::now();
        try {
            Database::pdo()->prepare('INSERT INTO media_assets (id,storage_key,media_type,mime_type,file_size,duration_seconds,checksum,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$id, $relativeKey, $type, $mime, $size, isset($file['duration_seconds']) ? max(0, (int)$file['duration_seconds']) : null, $checksum, 'ready', $actorId, $now]);
        } catch (\Throwable $e) {
            @unlink($absolutePath);
            throw $e;
        }
        return self::find($id);
    }

    public static function signedUrl(string $assetId, string $userId, int $ttlSeconds = 14400): string
    {
        $asset = self::find($assetId);
        if ($asset['status'] !== 'ready') throw HttpException::notFound('رسانه در دسترس نیست.');
        $key = (string)$asset['storage_key'];
        if (preg_match('#^https://#i', $key)) return $key;

        $pdo = Database::pdo();
        $now = time();
        $pdo->prepare('DELETE FROM media_access_tokens WHERE expires_at < ?')->execute([$now]);
        $token = bin2hex(random_bytes(32));
        $expiresAt = $now + max(60, min($ttlSeconds, 21600));
        $pdo->prepare('INSERT INTO media_access_tokens (id,token_hash,user_id,media_asset_id,expires_at) VALUES (?,?,?,?,?)')
            ->execute([Uuid::v4(), hash('sha256', $token), $userId, $assetId, $expiresAt]);
        return '/api/v1/learning/media/' . rawurlencode($assetId) . '?token=' . rawurlencode($token);
    }

    public static function deliver(string $assetId, ?string $token, ?string $range = null): Response
    {
        if (!$token || strlen($token) !== 64) throw HttpException::notFound('نشانی رسانه معتبر یا منقضی شده نیست.');
        $pdo = Database::pdo();
        $access = $pdo->prepare("SELECT t.id,t.user_id FROM media_access_tokens t JOIN users u ON u.id=t.user_id
            WHERE t.token_hash=? AND t.media_asset_id=? AND t.expires_at>=? AND u.status='active' AND u.deleted_at IS NULL LIMIT 1");
        $access->execute([hash('sha256', $token), $assetId, time()]);
        $accessRow = $access->fetch();
        if (!$accessRow) throw HttpException::notFound('نشانی رسانه معتبر یا منقضی شده نیست.');
        // URL امضاشده برای پخش native مرورگر یک bearer token کوتاه‌عمر است؛
        // مالک آن از DB خوانده می‌شود تا شرط دسترسی درس در زمان دریافت دوباره بررسی شود.
        $ownerUserId = (string)$accessRow['user_id'];

        $asset = self::find($assetId);
        if ($asset['status'] !== 'ready') throw HttpException::notFound('رسانه در دسترس نیست.');
        $used = $pdo->prepare("SELECT DISTINCT l.id FROM learning_content_blocks b
            JOIN lessons l ON l.id=b.lesson_id
            JOIN learning_modules m ON m.id=l.module_id
            JOIN learning_paths p ON p.id=m.learning_path_id
            WHERE l.status='published' AND m.status='published' AND p.status='published'
              AND b.status='published' AND b.payload LIKE ?");
        $used->execute(['%' . $assetId . '%']);
        $accessible = false;
        foreach ($used->fetchAll(\PDO::FETCH_COLUMN) as $lessonId) {
            if (LearningService::accessForLesson($ownerUserId, (string)$lessonId)['allowed']) {
                $accessible = true;
                break;
            }
        }
        if (!$accessible) throw HttpException::notFound('رسانه منتشرشده یا مجاز برای این حساب یافت نشد.');

        $key = (string)$asset['storage_key'];
        if (preg_match('#^https://#i', $key)) {
            return (new Response(302))->withHeader('Location', $key)->withHeader('Cache-Control', 'no-store');
        }
        if (!preg_match('#^media/[A-Za-z0-9/_\.-]+$#', $key) || str_contains($key, '..')) throw HttpException::notFound('مسیر رسانه معتبر نیست.');
        $path = dirname(__DIR__, 3) . '/storage/' . $key;
        if (!is_file($path)) throw HttpException::notFound('فایل رسانه روی سرور یافت نشد.');
        $size = filesize($path);
        if ($size === false || $size < 1) throw HttpException::notFound('فایل رسانه خالی یا نامعتبر است.');

        $start = 0;
        $end = $size - 1;
        $status = 200;
        if ($range !== null && $range !== '') {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $matches) || ($matches[1] === '' && $matches[2] === '')) {
                return new Response(416, ['Content-Range' => 'bytes */' . $size, 'Accept-Ranges' => 'bytes'], '');
            }
            if ($matches[1] === '') {
                $suffix = (int)$matches[2];
                $start = max(0, $size - max(1, $suffix));
            } else {
                $start = (int)$matches[1];
                $end = $matches[2] === '' ? $size - 1 : min($size - 1, (int)$matches[2]);
            }
            if ($start >= $size || $start > $end) {
                return new Response(416, ['Content-Range' => 'bytes */' . $size, 'Accept-Ranges' => 'bytes'], '');
            }
            $status = 206;
        }

        $length = $end - $start + 1;
        $handle = fopen($path, 'rb');
        if (!$handle) throw HttpException::notFound('خواندن فایل رسانه ممکن نشد.');
        if ($start > 0) fseek($handle, $start);
        $body = $length > 0 ? fread($handle, $length) : '';
        fclose($handle);
        if ($body === false) throw HttpException::notFound('خواندن فایل رسانه ممکن نشد.');

        $headers = [
            'Content-Type' => (string)($asset['mime_type'] ?? 'application/octet-stream'),
            'Content-Length' => (string)strlen($body),
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, max-age=1800',
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
        ];
        if ($status === 206) $headers['Content-Range'] = 'bytes ' . $start . '-' . $end . '/' . $size;
        return new Response($status, $headers, $body);
    }

    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    private static function find(string $id): array
    {
        $st = Database::pdo()->prepare('SELECT id,storage_key,media_type,mime_type,file_size,duration_seconds,checksum,status,created_at FROM media_assets WHERE id=?');
        $st->execute([$id]);
        $asset = $st->fetch();
        if (!$asset) throw HttpException::notFound('رسانه یافت نشد.');
        return $asset;
    }

    private static function mimeMatchesType(string $mime, string $type): bool
    {
        if ($type === 'file') return $mime === 'application/pdf';
        return str_starts_with(strtolower($mime), $type . '/');
    }
}
