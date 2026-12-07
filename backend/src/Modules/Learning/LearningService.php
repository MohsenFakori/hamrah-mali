<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Learning;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/**
 * LearningService — فاز ۱۱/۱۲: مسیرها/ماژول/درس/تمرین/چک‌لیست + پیشرفت کاربر
 * PRD 6.9: آموزش آزادانه دیده می‌شود؛ ابزار/اجرایی با قواعد بازشدن کنترل می‌شود.
 */
final class LearningService
{
    public static function publishedPaths(string $userId): array
    {
        $pdo = Database::pdo();
        $paths = $pdo->query(
            "SELECT * FROM learning_paths WHERE status='published' ORDER BY is_primary DESC, sort_order"
        )->fetchAll();
        foreach ($paths as &$p) {
            $st = $pdo->prepare("SELECT * FROM learning_modules WHERE learning_path_id=? AND status='published' ORDER BY sort_order");
            $st->execute([$p['id']]);
            $p['modules'] = $st->fetchAll();
            foreach ($p['modules'] as &$mod) {
                $st2 = $pdo->prepare("SELECT id, title, lesson_type, duration_estimate, required_level_id, sort_order, status, release_at FROM lessons WHERE module_id=? AND status='published' ORDER BY sort_order");
                $st2->execute([$mod['id']]);
                $mod['lessons'] = $st2->fetchAll();

                // وضعیت مشاهده/پیشرفت درس‌ها برای نمایش دعوت آموزشی در داشبورد
                $lessonIds = array_column($mod['lessons'], 'id');
                $progressByLesson = [];
                if ($lessonIds) {
                    $placeholders = implode(',', array_fill(0, count($lessonIds), '?'));
                    $progressQuery = $pdo->prepare("SELECT lesson_id, status FROM user_lesson_progress WHERE user_id=? AND lesson_id IN ($placeholders)");
                    $progressQuery->execute(array_merge([$userId], $lessonIds));
                    foreach ($progressQuery->fetchAll() as $progressRow) {
                        $progressByLesson[$progressRow['lesson_id']] = $progressRow['status'];
                    }
                }
                foreach ($mod['lessons'] as &$lesson) {
                    $lesson['progress_status'] = $progressByLesson[$lesson['id']] ?? 'not_started';
                }
                unset($lesson);
            }
        }
        return $paths;
    }

    public static function lessonDetail(string $lessonId, string $userId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT l.*, ci.title AS content_title, ci.summary, ci.body, ci.slug, lp.title AS path_title FROM lessons l LEFT JOIN content_items ci ON ci.id = l.content_item_id LEFT JOIN learning_modules lm ON lm.id = l.module_id LEFT JOIN learning_paths lp ON lp.id = lm.learning_path_id WHERE l.id=?");
        $st->execute([$lessonId]);
        $lesson = $st->fetch();
        if (!$lesson) throw HttpException::notFound('درس یافت نشد.');
        if ($lesson['status'] !== 'published') throw HttpException::forbidden('این درس منتشر نشده است.');

        // پیش‌نیازها — PRD 6.9
        $st = $pdo->prepare('SELECT l2.id, l2.title FROM lesson_prerequisites lp JOIN lessons l2 ON l2.id = lp.prerequisite_lesson_id WHERE lp.lesson_id=?');
        $st->execute([$lessonId]);
        $prereqs = $st->fetchAll();
        $st = $pdo->prepare('SELECT id, title, instructions, exercise_type, completion_rule FROM exercises WHERE lesson_id=? AND status=\'active\'');
        $st->execute([$lessonId]);
        $exercises = $st->fetchAll();
        $st = $pdo->prepare('SELECT c.id, c.title, c.description FROM checklists c WHERE c.lesson_id=?');
        $st->execute([$lessonId]);
        foreach (($checklists = $st->fetchAll()) as &$cl) {
            $st2 = $pdo->prepare('SELECT id, label, sort_order, required FROM checklist_items WHERE checklist_id=? ORDER BY sort_order');
            $st2->execute([$cl['id']]);
            $cl['items'] = $st2->fetchAll();
        }

        // پیشرفت کاربر
        $st = $pdo->prepare('SELECT * FROM user_lesson_progress WHERE lesson_id=? AND user_id=?');
        $st->execute([$lessonId, $userId]);
        $progress = $st->fetch() ?: ['status' => 'not_started'];

        // وضعیت پیش‌نیازها
        $prereqStatus = [];
        foreach ($prereqs as $pr) {
            $st = $pdo->prepare("SELECT status FROM user_lesson_progress WHERE lesson_id=? AND user_id=?");
            $st->execute([$pr['id'], $userId]);
            $row = $st->fetch();
            $prereqStatus[] = ['lesson' => $pr, 'completed' => ($row['status'] ?? '') === 'completed'];
        }
        $locked = count($prereqStatus) > 0 && count(array_filter($prereqStatus, fn($p) => $p['completed'])) < count($prereqStatus);

        return [
            'lesson' => $lesson,
            'prerequisites' => $prereqStatus,
            'locked' => $locked,
            'exercises' => $exercises,
            'checklists' => $checklists,
            'progress' => $progress,
        ];
    }

    public static function markLessonProgress(string $userId, string $lessonId, string $status, ?string $lastPosition): array
    {
        $pdo = Database::pdo();
        $now = gmdate('c');
        $st = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $st->execute([$lessonId]);
        if (!$st->fetch()) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare('SELECT id, status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?');
        $st->execute([$userId, $lessonId]);
        $row = $st->fetch();
        if ($row) {
            $completedAt = $status === 'completed' ? $now : null;
            $pdo->prepare('UPDATE user_lesson_progress SET status=?, started_at=COALESCE(started_at,?), completed_at=?, last_position=?, version=version+1, updated_at=? WHERE id=?')
                ->execute([$status, $now, $completedAt, $lastPosition, $now, $row['id']]);
        } else {
            $pdo->prepare('INSERT INTO user_lesson_progress (id, user_id, lesson_id, status, started_at, completed_at, last_position, version, updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $userId, $lessonId, $status, $now, $status === 'completed' ? $now : null, $lastPosition, 1, $now]);
        }
        $st = $pdo->prepare('SELECT * FROM user_lesson_progress WHERE user_id=? AND lesson_id=?');
        $st->execute([$userId, $lessonId]);
        return $st->fetch();
    }

    public static function submitExercise(string $userId, string $exerciseId, array $response): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM exercises WHERE id=?');
        $st->execute([$exerciseId]);
        $ex = $st->fetch();
        if (!$ex) throw HttpException::notFound('تمرین یافت نشد.');
        $id = Uuid::v4();
        $pdo->prepare('INSERT INTO user_exercise_submissions (id, user_id, exercise_id, response_data, result_data, status, submitted_at, version) VALUES (?,?,?,?,?,?,?,1)')
            ->execute([$id, $userId, $exerciseId, json_encode($response, JSON_UNESCAPED_UNICODE), null, 'submitted', gmdate('c')]);
        return ['submission_id' => $id, 'status' => 'submitted'];
    }

    public static function toggleChecklistItem(string $userId, string $itemId, bool $completed): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id FROM checklist_items WHERE id=?');
        $st->execute([$itemId]);
        if (!$st->fetch()) throw HttpException::notFound('آیتم چک‌لیست یافت نشد.');
        $st = $pdo->prepare('SELECT id FROM user_checklist_progress WHERE user_id=? AND checklist_item_id=?');
        $st->execute([$userId, $itemId]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare('UPDATE user_checklist_progress SET is_completed=?, completed_at=?, updated_at=? WHERE id=?')
                ->execute([(int)$completed, $completed ? gmdate('c') : null, gmdate('c'), $row['id']]);
        } else {
            $pdo->prepare('INSERT INTO user_checklist_progress (id, user_id, checklist_item_id, is_completed, completed_at, updated_at) VALUES (?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $userId, $itemId, (int)$completed, $completed ? gmdate('c') : null, gmdate('c')]);
        }
        return ['item_id' => $itemId, 'is_completed' => $completed];
    }

    /**
     * گفت‌وگوی عمومی هر درس؛ همه کاربران واردشده می‌توانند بخوانند و مشارکت کنند.
     * جدول به‌صورت idempotent ایجاد می‌شود تا نصب‌های موجود نیز بدون مهاجرت دستی کار کنند.
     */
    private static function ensureDiscussionTable(): void
    {
        Database::pdo()->exec("CREATE TABLE IF NOT EXISTS lesson_discussions (
            id CHAR(36) PRIMARY KEY,
            lesson_id CHAR(36) NOT NULL,
            parent_id CHAR(36) NULL,
            user_id CHAR(36) NOT NULL,
            body TEXT NOT NULL,
            created_at VARCHAR(40) NOT NULL,
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (parent_id) REFERENCES lesson_discussions(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");
    }

    public static function lessonDiscussion(string $lessonId): array
    {
        self::ensureDiscussionTable();
        $pdo = Database::pdo();
        $check = $pdo->prepare("SELECT id FROM lessons WHERE id=? AND status='published'");
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare("SELECT d.id, d.lesson_id, d.parent_id, d.body, d.created_at,
            COALESCE(NULLIF(u.display_name,''), 'کاربر همراه مالی') AS author_name
            FROM lesson_discussions d JOIN users u ON u.id=d.user_id
            WHERE d.lesson_id=? ORDER BY d.created_at ASC LIMIT 300");
        $st->execute([$lessonId]);
        return $st->fetchAll();
    }

    public static function addDiscussionPost(string $userId, string $lessonId, ?string $parentId, string $body): array
    {
        self::ensureDiscussionTable();
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 3000) {
            throw HttpException::unprocessable('متن پیام باید بین ۱ تا ۳۰۰۰ نویسه باشد.');
        }
        $pdo = Database::pdo();
        $check = $pdo->prepare("SELECT id FROM lessons WHERE id=? AND status='published'");
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        if ($parentId !== null) {
            $parent = $pdo->prepare("SELECT id FROM lesson_discussions WHERE id=? AND lesson_id=? AND parent_id IS NULL");
            $parent->execute([$parentId, $lessonId]);
            if (!$parent->fetch()) throw HttpException::unprocessable('پاسخ باید به یک پرسش اصلی همین درس متصل باشد.');
        }
        $id = Uuid::v4();
        $createdAt = gmdate('c');
        $pdo->prepare('INSERT INTO lesson_discussions (id, lesson_id, parent_id, user_id, body, created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $lessonId, $parentId, $userId, $body, $createdAt]);
        $st = $pdo->prepare("SELECT d.id, d.lesson_id, d.parent_id, d.body, d.created_at,
            COALESCE(NULLIF(u.display_name,''), 'کاربر همراه مالی') AS author_name
            FROM lesson_discussions d JOIN users u ON u.id=d.user_id WHERE d.id=?");
        $st->execute([$id]);
        return $st->fetch() ?: [];
    }

    /** seed مسیر پنج جلسه — PRD فاز ۰-۱۲: ساختار از PDFها قابل بارگذاری از CMS */
    public static function seedFiveSessions(): void
    {
        $pdo = Database::pdo();
        // ساختار پنج جلسه — عناوین مبنای PRD 6.9 (محتوای کامل از CMS بارگذاری می‌شود)
        $sessions = [
            1 => ['شناخت وضعیت مالی', 'درآمد، هزینه، بدهی و دارایی را شفاف کنید.'],
            2 => ['مدیریت جریان نقدی', 'بودجه‌بندی و کنترل هزینه‌های ضروری.'],
            3 => ['خروج از بدهی مشکل‌ساز', 'شناخت هزینه بدهی و طراحی برنامه بازپرداخت.'],
            4 => ['ساخت امنیت مالی', 'ایجاد ذخیره اضطراری و پوشش ریسک‌های پایه.'],
            5 => ['انباشت و رشد ثروت', 'توسعه دارایی‌ها و برنامه‌ریزی بلندمدت.'],
        ];
        $st = $pdo->prepare('SELECT id FROM learning_paths WHERE title=?');
        $st->execute(['مسیر اصلی همراه مالی']);
        $path = $st->fetch();
        if (!$path) {
            $pathId = Uuid::v4();
            $pdo->prepare("INSERT INTO learning_paths (id, title, description, status, is_primary, sort_order, version, created_at, updated_at) VALUES (?,?,?,?,?,1,1,?,?)")
                ->execute([$pathId, 'مسیر اصلی همراه مالی', 'مسیر پنج‌جلسه مبنای همراه مالی', 'published', 1, gmdate('c'), gmdate('c')]);
            foreach ($sessions as $order => [$title, $desc]) {
                $modId = Uuid::v4();
                $pdo->prepare("INSERT INTO learning_modules (id, learning_path_id, title, sort_order, description, status, created_at) VALUES (?,?,?,?,?,'published',?)")
                    ->execute([$modId, $pathId, "جلسه $order: $title", $order, $desc, gmdate('c')]);
                // درس متن اولیه — محتوای کامل از CMS قابل ویرایش است
                $cId = Uuid::v4();
                $slug = 'session-' . $order;
                $pdo->prepare("INSERT INTO content_items (id, content_type, title, slug, summary, body, status, published_at, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?)")
                    ->execute([$cId, 'lesson', $title, $slug, $desc, "خلاصه جلسه $order — محتوای کامل پس از بارگذاری از CMS تکمیل می‌شود.", 'published', gmdate('c'), gmdate('c'), gmdate('c')]);
                $pdo->prepare("INSERT INTO lessons (id, module_id, content_item_id, title, lesson_type, duration_estimate, sort_order, status, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,'published',1,?,?)")
                    ->execute([Uuid::v4(), $modId, $cId, $title, 'text', 15, $order, gmdate('c'), gmdate('c')]);
            }
        }
    }
}
