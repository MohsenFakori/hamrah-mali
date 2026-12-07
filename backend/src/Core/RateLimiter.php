<?php

declare(strict_types=1);

namespace HamrahMali\Core;

/**
 * کنترل سطح تلاش (brute-force / rate limit) — PRD 8.5
 * جدول rate_limits: key, window_start, count, locked_until
 */
final class RateLimiter
{
    public function __construct(private readonly int $limit = 5, private readonly int $windowSeconds = 60, private readonly int $lockSeconds = 900)
    {
    }

    public function check(string $key): void
    {
        $pdo = Database::pdo();
        $now = time();
        $row = $this->findRow($pdo, $key);
        if ($row && $row['locked_until'] !== null && (int)$row['locked_until'] > $now) {
            $retry = (int)$row['locked_until'] - $now;
            throw HttpException::tooManyRequests('تلاش بیش از حد مجاز. لطفاً کمی بعد دوباره تلاش کنید.', $retry);
        }
        if ($row === null) {
            $pdo->prepare('INSERT INTO rate_limits ("key", window_start, count, created_at) VALUES (?,?,?,?)')
                ->execute([$key, $now, 1, gmdate('c')]);
            return;
        }
        if ($now - (int)$row['window_start'] >= $this->windowSeconds) {
            // پنجره جدید
            $pdo->prepare('UPDATE rate_limits SET window_start=?, count=1, locked_until=NULL WHERE "key"=?')
                ->execute([$now, $key]);
            return;
        }
        $count = (int)$row['count'] + 1;
        if ($count > $this->limit) {
            $locked = $now + $this->lockSeconds;
            $pdo->prepare('UPDATE rate_limits SET count=?, locked_until=? WHERE "key"=?')->execute([$count, $locked, $key]);
            throw HttpException::tooManyRequests('تلاش بیش از حد مجاز. لطفاً کمی بعد دوباره تلاش کنید.', $this->lockSeconds);
        }
        $pdo->prepare('UPDATE rate_limits SET count=? WHERE "key"=?')->execute([$count, $key]);
    }

    public function reset(string $key): void
    {
        Database::pdo()->prepare('DELETE FROM rate_limits WHERE "key"=?')->execute([$key]);
    }

    private function findRow(\PDO $pdo, string $key): ?array
    {
        $st = $pdo->prepare('SELECT * FROM rate_limits WHERE "key"=?');
        $st->execute([$key]);
        $row = $st->fetch();
        return $row ?: null;
    }
}
