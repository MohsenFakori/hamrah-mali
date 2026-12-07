<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Search;

use HamrahMali\Core\Database;

/**
 * SearchService — فاز ۱۶: جست‌وجوی یکپارچه در محدوده مالکیت کاربر (PRD 6.12)
 * index بازسازی‌پذیر از موجودیت‌های اصلی (PRD 9.10).
 */
final class SearchService
{
    public static function rebuildForUser(string $userId): int
    {
        $pdo = Database::pdo();
        $count = 0;
        // یادداشت‌ها
        $st = $pdo->prepare("SELECT id, body FROM financial_notes WHERE user_id=? AND deleted_at IS NULL");
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $n) {
            self::upsert($pdo, 'note', $n['id'], $userId, mb_substr($n['body'], 0, 60), $n['body']);
            $count++;
        }
        // حساب‌ها
        $st = $pdo->prepare('SELECT id, name FROM accounts WHERE user_id=? AND deleted_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $a) {
            self::upsert($pdo, 'account', $a['id'], $userId, $a['name'], $a['name']);
            $count++;
        }
        // دارایی‌ها
        $st = $pdo->prepare('SELECT id, name FROM assets WHERE user_id=? AND deleted_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $a) {
            self::upsert($pdo, 'asset', $a['id'], $userId, $a['name'], $a['name']);
            $count++;
        }
        // بدهی‌ها
        $st = $pdo->prepare('SELECT id, name FROM liabilities WHERE user_id=? AND deleted_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $l) {
            self::upsert($pdo, 'liability', $l['id'], $userId, $l['name'], $l['name']);
            $count++;
        }
        // اهداف
        $st = $pdo->prepare('SELECT id, title, description FROM financial_goals WHERE user_id=? AND deleted_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $g) {
            self::upsert($pdo, 'goal', $g['id'], $userId, $g['title'], $g['title'] . ' ' . ($g['description'] ?? ''));
            $count++;
        }
        // محتوای آموزشی عمومی
        $rows = $pdo->query("SELECT id, title, summary, body FROM content_items WHERE status='published'")->fetchAll();
        foreach ($rows as $c) {
            self::upsert($pdo, 'content', $c['id'], null, $c['title'], $c['title'] . ' ' . ($c['summary'] ?? '') . ' ' . ($c['body'] ?? ''));
            $count++;
        }
        return $count;
    }

    private static function upsert(\PDO $pdo, string $type, string $id, ?string $userId, string $title, string $text): void
    {
        $st = $pdo->prepare('SELECT id FROM search_documents WHERE entity_type=? AND entity_id=?');
        $st->execute([$type, $id]);
        if ($st->fetch()) {
            $pdo->prepare('UPDATE search_documents SET title=?, snippet=?, searchable_text=?, user_id=?, updated_at=? WHERE entity_type=? AND entity_id=?')
                ->execute([$title, mb_substr($text, 0, 120), $text, $userId, gmdate('c'), $type, $id]);
        } else {
            $pdo->prepare('INSERT INTO search_documents (id, entity_type, entity_id, user_id, title, snippet, searchable_text, weight, status, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([\HamrahMali\Core\Uuid::v4(), $type, $id, $userId, $title, mb_substr($text, 0, 120), $text, 0, 'active', gmdate('c')]);
        }
    }

    /** جست‌وجو: محدوده مالکیت — نتایج فقط داده مجاز کاربر + محتوای عمومی */
    public static function query(string $userId, string $q, int $limit = 30): array
    {
        $pdo = Database::pdo();
        $like = '%' . $q . '%';
        $st = $pdo->prepare(
            "SELECT entity_type, entity_id, title, snippet FROM search_documents
             WHERE status='active' AND (user_id IS NULL OR user_id = ?) AND (title LIKE ? OR searchable_text LIKE ?)
             ORDER BY CASE WHEN title LIKE ? THEN 0 ELSE 1 END, weight, updated_at DESC LIMIT " . (int)$limit
        );
        $st->execute([$userId, $like, $like, $like]);
        $rows = $st->fetchAll();
        // فیلترهای پایه — PRD 6.12
        $type = null;
        return ['results' => $rows, 'query' => $q];
    }
}
