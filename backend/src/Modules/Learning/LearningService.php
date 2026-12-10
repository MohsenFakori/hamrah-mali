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
    private static function timestampNow(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    private static function publishScheduledLessons(): void
    {
        $pdo = Database::pdo();
        $now = self::timestampNow();
        $pdo->prepare("UPDATE lessons SET status='published',version=version+1,updated_at=? WHERE status='scheduled' AND release_at IS NOT NULL AND release_at<=?")
            ->execute([$now, $now]);
        $pdo->prepare("UPDATE content_items SET status='published',published_at=COALESCE(published_at,?),updated_at=?
            WHERE status='scheduled' AND id IN (SELECT content_item_id FROM lessons WHERE status='published' AND release_at IS NOT NULL AND release_at<=?)")
            ->execute([$now, $now, $now]);
    }

    /**
     * داده آغازین قابل‌ویرایش از پنل؛ فقط وقتی هیچ مسیر اصلی وجود ندارد ایجاد می‌شود.
     * محتوای آن نمونه است و مدیر می‌تواند آن را بدون تغییر کد جایگزین کند.
     */
    public static function ensureDefaultPath(): void
    {
        $pdo = Database::pdo();
        $primary = $pdo->query('SELECT id FROM learning_paths WHERE is_primary=1 LIMIT 1')->fetchColumn();
        if ($primary) return;

        Database::transactional(function (\PDO $pdo): void {
            $primaryInside = $pdo->query('SELECT id FROM learning_paths WHERE is_primary=1 LIMIT 1')->fetchColumn();
            if ($primaryInside) return;
            $now = self::timestampNow();
            $pathId = 'f1000000-0000-4000-8000-000000000001';
            $pathCheck = $pdo->prepare('SELECT id FROM learning_paths WHERE id=?');
            $pathCheck->execute([$pathId]);
            if ($pathCheck->fetch()) {
                $pdo->prepare('UPDATE learning_paths SET is_primary=1,status=\'published\',updated_at=? WHERE id=?')->execute([$now, $pathId]);
            } else {
                $pdo->prepare('INSERT INTO learning_paths (id,title,description,status,is_primary,sort_order,version,created_at,updated_at) VALUES (?,?,?,?,1,0,1,?,?)')
                    ->execute([$pathId, 'مسیر اصلی همراه مالی', 'مسیر گام‌به‌گام از بیداری مالی تا سرمایه‌گذاری اصولی؛ محتوای هر درس از پنل مدیریت قابل ویرایش است.', 'published', $now, $now]);
            }

            $lessons = [
                ['ذهنیت و مقدمات', 'آشنایی با مسیر یادگیری، شیوه استفاده از همراه مالی و اصول اولیه تصمیم‌گیری مالی.', 'در این درس با نقشه راه همراه مالی، انتظارات دوره و نقش ثبت داده‌های واقعی در تصمیم‌گیری مالی آشنا می‌شوید.'],
                ['بیداری مالی', 'شناخت وضعیت واقعی دارایی‌ها، درآمد، هزینه‌ها و بدهی‌ها.', 'هدف این درس ایجاد تصویر روشن و واقع‌بینانه از نقطه شروع مالی شماست.'],
                ['روان‌شناسی ثروت', 'شناخت باورها، سوگیری‌ها و الگوهای رفتاری اثرگذار بر تصمیم‌های مالی.', 'در این درس رابطه ذهنیت، رفتار و تصمیم‌های مالی را بررسی می‌کنید و الگوهای شخصی خود را شناسایی می‌کنید.'],
                ['نشتی‌گیری مالی', 'شناسایی هزینه‌های پنهان، الگوهای مصرف و فرصت‌های بهبود جریان نقدی.', 'در این درس جریان پول را بررسی می‌کنید و نشتی‌های قابل اصلاح را از هزینه‌های ضروری تفکیک می‌کنید.'],
                ['افزایش درآمد', 'بررسی ظرفیت‌های رشد درآمد و طراحی اقدام‌های عملی و قابل سنجش.', 'در این درس فرصت‌های افزایش درآمد را بر اساس مهارت، زمان و منابع در دسترس ارزیابی می‌کنید.'],
                ['سرمایه‌گذاری اصولی', 'آشنایی با ریسک، افق زمانی، تنوع‌بخشی و اصول تصمیم‌گیری سرمایه‌گذاری.', 'در این درس چارچوبی برای ارزیابی گزینه‌های سرمایه‌گذاری و تناسب آن‌ها با وضعیت مالی خود می‌سازید.'],
            ];

            foreach ($lessons as $index => [$title, $summary, $body]) {
                $moduleId = sprintf('f1000000-0000-4000-8000-%012d', 101 + $index);
                $lessonId = sprintf('f1000000-0000-4000-8000-%012d', 301 + $index);
                $contentId = sprintf('f1000000-0000-4000-8000-%012d', 201 + $index);
                $blockId = sprintf('f1000000-0000-4000-8000-%012d', 401 + $index);

                $check = $pdo->prepare('SELECT id FROM learning_modules WHERE id=?');
                $check->execute([$moduleId]);
                if (!$check->fetch()) {
                    $pdo->prepare('INSERT INTO learning_modules (id,learning_path_id,title,sort_order,description,status,created_at) VALUES (?,?,?,?,?,?,?)')
                        ->execute([$moduleId, $pathId, $title, $index, $summary, 'published', $now]);
                }

                $check = $pdo->prepare('SELECT id FROM content_items WHERE id=? OR slug=?');
                $check->execute([$contentId, 'hamrah-main-lesson-' . $index]);
                $existingContent = $check->fetch();
                if ($existingContent) $contentId = $existingContent['id'];
                else {
                    $pdo->prepare('INSERT INTO content_items (id,content_type,title,slug,summary,body,status,published_at,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?)')
                        ->execute([$contentId, 'lesson', $title, 'hamrah-main-lesson-' . $index, $summary, $body, 'published', $now, $now, $now]);
                }

                $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
                $check->execute([$lessonId]);
                if (!$check->fetch()) {
                    $pdo->prepare('INSERT INTO lessons (id,module_id,content_item_id,title,lesson_type,duration_estimate,sort_order,status,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?)')
                        ->execute([$lessonId, $moduleId, $contentId, $title, 'mixed', 15, 1, 'published', $now, $now]);
                }

                $check = $pdo->prepare('SELECT id FROM learning_content_blocks WHERE id=?');
                $check->execute([$blockId]);
                if (!$check->fetch()) {
                    $payload = json_encode(['content' => $body], JSON_UNESCAPED_UNICODE);
                    $pdo->prepare('INSERT INTO learning_content_blocks (id,lesson_id,block_type,schema_version,payload,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([$blockId, $lessonId, 'rich_text', 1, $payload, 0, 'published', $now, $now]);
                }
            }

            $toolDefinitions = [
                ['f1000000-0000-4000-8000-000000000601', 'ثبت دارایی‌ها', 'asset-register', 'ثبت دارایی‌های فعلی کاربر', 'assets_registered'],
                ['f1000000-0000-4000-8000-000000000602', 'ثبت درآمد ماهیانه', 'income-register', 'ثبت درآمد در جریان نقدی ماهیانه', 'income_registered'],
                ['f1000000-0000-4000-8000-000000000603', 'ثبت مخارج ماهیانه', 'expense-register', 'ثبت مخارج در جریان نقدی ماهیانه', 'expenses_registered'],
            ];
            $firstLessonId = 'f1000000-0000-4000-8000-000000000301';
            foreach ($toolDefinitions as [$toolId, $toolName, $slug, $description, $completionCheck]) {
                $check = $pdo->prepare('SELECT id FROM tools WHERE slug=?');
                $check->execute([$slug]);
                $actualToolId = $check->fetchColumn();
                if (!$actualToolId) {
                    $pdo->prepare('INSERT INTO tools (id,name,slug,description,tool_type,status,version,created_at,updated_at) VALUES (?,?,?,?,?,?,1,?,?)')
                        ->execute([$toolId, $toolName, $slug, $description, 'form', 'active', $now, $now]);
                    $actualToolId = $toolId;
                }
                $link = $pdo->prepare('SELECT id FROM lesson_tool_links WHERE lesson_id=? AND tool_id=?');
                $link->execute([$firstLessonId, $actualToolId]);
                if (!$link->fetch()) {
                    $pdo->prepare('INSERT INTO lesson_tool_links (id,lesson_id,tool_id,sort_order,relationship_type,created_at) VALUES (?,?,?,?,?,?)')
                        ->execute([Uuid::v4(), $firstLessonId, $actualToolId, count($toolDefinitions), 'required', $now]);
                }
                $requirement = $pdo->prepare("SELECT id FROM learning_lesson_requirements WHERE lesson_id=? AND requirement_type='tool_completed' AND target_id=? AND status='active'");
                $requirement->execute([$firstLessonId, $actualToolId]);
                if (!$requirement->fetch()) {
                    $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                        ->execute([Uuid::v4(), $firstLessonId, 'tool_completed', $actualToolId, json_encode(['completion_check' => $completionCheck], JSON_UNESCAPED_UNICODE), count($toolDefinitions), 'active', $now, $now]);
                }
            }
        });
    }

    public static function publishedPaths(string $userId): array
    {
        self::ensureDefaultPath();
        self::publishScheduledLessons();
        $pdo = Database::pdo();
        $paths = $pdo->query("SELECT * FROM learning_paths WHERE status='published' ORDER BY is_primary DESC, sort_order")->fetchAll();
        foreach ($paths as &$path) {
            $st = $pdo->prepare("SELECT * FROM learning_modules WHERE learning_path_id=? AND status='published' ORDER BY sort_order");
            $st->execute([$path['id']]);
            $path['modules'] = $st->fetchAll();
            foreach ($path['modules'] as &$module) {
                $st = $pdo->prepare("SELECT id,title,lesson_type,duration_estimate,required_level_id,sort_order,status,release_at FROM lessons WHERE module_id=? AND status='published' ORDER BY sort_order");
                $st->execute([$module['id']]);
                $module['lessons'] = $st->fetchAll();
                foreach ($module['lessons'] as &$lesson) {
                    $progress = $pdo->prepare('SELECT status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?');
                    $progress->execute([$userId, $lesson['id']]);
                    $lesson['progress_status'] = $progress->fetchColumn() ?: 'not_started';
                    $access = self::accessForLesson($userId, $lesson['id']);
                    $lesson['can_access'] = $access['allowed'];
                    $lesson['locked'] = !$access['allowed'];
                    $lesson['lock_reasons'] = $access['reasons'];
                }
                unset($lesson);
            }
            unset($module);
        }
        unset($path);
        return $paths;
    }

    /**
     * دسترسی به درس اصلی بر اساس درس قبلی و تمام شرط‌های ضروری آن بررسی می‌شود.
     * آموزش‌های تکمیلی به‌صورت پیش‌فرض مستقل هستند؛ پیش‌نیاز صریح همچنان قابل تعریف است.
     */
    public static function accessForLesson(string $userId, string $lessonId): array
    {
        self::publishScheduledLessons();
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT l.*,m.sort_order AS module_order,m.learning_path_id,m.status AS module_status,p.is_primary,p.status AS path_status
            FROM lessons l LEFT JOIN learning_modules m ON m.id=l.module_id
            LEFT JOIN learning_paths p ON p.id=m.learning_path_id WHERE l.id=?");
        $st->execute([$lessonId]);
        $lesson = $st->fetch();
        if (!$lesson || $lesson['status'] !== 'published'
            || ($lesson['module_status'] !== null && $lesson['module_status'] !== 'published')
            || ($lesson['path_status'] !== null && $lesson['path_status'] !== 'published')) {
            return ['allowed' => false, 'reasons' => [['type' => 'unpublished', 'message' => 'این درس منتشر نشده است.']], 'previous_lesson' => null];
        }
        if (!empty($lesson['release_at']) && $lesson['release_at'] > self::timestampNow()) {
            return ['allowed' => false, 'reasons' => [['type' => 'scheduled', 'message' => 'این درس هنوز منتشر نشده است.']], 'previous_lesson' => null];
        }

        $reasons = [];
        $previous = null;
        if ((int)($lesson['is_primary'] ?? 0) === 1) {
            $prev = $pdo->prepare("SELECT l.id,l.title,l.status,m.status AS module_status FROM lessons l
                JOIN learning_modules m ON m.id=l.module_id
                WHERE m.learning_path_id=? AND l.status<>'archived' AND m.status<>'archived'
                  AND (m.sort_order < ? OR (m.sort_order = ? AND (
                    l.sort_order < ? OR (l.sort_order = ? AND (
                      l.created_at < ? OR (l.created_at = ? AND l.id < ?)
                    ))
                  )))
                ORDER BY m.sort_order DESC,l.sort_order DESC,l.created_at DESC,l.id DESC LIMIT 1");
            $prev->execute([
                $lesson['learning_path_id'],
                (int)$lesson['module_order'], (int)$lesson['module_order'],
                (int)$lesson['sort_order'], (int)$lesson['sort_order'],
                $lesson['created_at'], $lesson['created_at'], $lesson['id'],
            ]);
            $previous = $prev->fetch() ?: null;
            if ($previous) {
                $progress = $pdo->prepare("SELECT status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?");
                $progress->execute([$userId, $previous['id']]);
                if ($previous['status'] !== 'published' || $previous['module_status'] !== 'published') {
                    $reasons[] = ['type' => 'lesson_unpublished', 'target_id' => $previous['id'], 'message' => 'درس قبلی هنوز منتشر نشده است.'];
                } elseif ($progress->fetchColumn() !== 'completed') {
                    $reasons[] = ['type' => 'lesson', 'target_id' => $previous['id'], 'message' => 'ابتدا درس «' . $previous['title'] . '» را تکمیل کنید.'];
                }
                foreach (self::evaluateRequirements($userId, $previous['id']) as $requirement) {
                    if (!$requirement['passed']) $reasons[] = $requirement;
                }
            }
        }

        $prereq = $pdo->prepare("SELECT l.id,l.title FROM lesson_prerequisites lp JOIN lessons l ON l.id=lp.prerequisite_lesson_id WHERE lp.lesson_id=? AND l.status<>'archived'");
        $prereq->execute([$lessonId]);
        foreach ($prereq->fetchAll() as $item) {
            $progress = $pdo->prepare("SELECT status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?");
            $progress->execute([$userId, $item['id']]);
            if ($progress->fetchColumn() !== 'completed') {
                $reasons[] = ['type' => 'prerequisite', 'target_id' => $item['id'], 'message' => 'پیش‌نیاز «' . $item['title'] . '» هنوز تکمیل نشده است.'];
            }
        }

        return ['allowed' => $reasons === [], 'reasons' => $reasons, 'previous_lesson' => $previous];
    }

    private static function evaluateRequirements(string $userId, string $sourceLessonId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT * FROM learning_lesson_requirements WHERE lesson_id=? AND status='active' AND is_required=1 ORDER BY sort_order");
        $st->execute([$sourceLessonId]);
        $results = [];
        foreach ($st->fetchAll() as $requirement) {
            $config = json_decode((string)($requirement['config'] ?? '{}'), true) ?: [];
            $passed = false;
            $message = 'فعالیت ضروری این درس هنوز تکمیل نشده است.';
            switch ($requirement['requirement_type']) {
                case 'lesson_completed':
                    $target = $requirement['target_id'] ?: $sourceLessonId;
                    $q = $pdo->prepare("SELECT status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?");
                    $q->execute([$userId, $target]);
                    $passed = $q->fetchColumn() === 'completed';
                    $message = 'درس پیش‌نیاز را تکمیل کنید.';
                    break;
                case 'tool_completed':
                    $toolId = (string)$requirement['target_id'];
                    $check = (string)($config['completion_check'] ?? 'tool_run');
                    if ($check === 'assets_registered') {
                        $q = $pdo->prepare('SELECT COUNT(*) FROM assets WHERE user_id=? AND deleted_at IS NULL');
                        $q->execute([$userId]);
                        $passed = (int)$q->fetchColumn() > 0;
                        $message = 'حداقل یک دارایی ثبت کنید.';
                    } elseif ($check === 'income_registered' || $check === 'expenses_registered' || $check === 'cashflow_registered') {
                        $column = $check === 'income_registered' ? 'income_total' : ($check === 'expenses_registered' ? 'expense_total' : null);
                        if ($column === null) {
                            $q = $pdo->prepare('SELECT COUNT(*) FROM monthly_cash_flows WHERE user_id=? AND deleted_at IS NULL');
                            $q->execute([$userId]);
                        } else {
                            $q = $pdo->prepare("SELECT COUNT(*) FROM monthly_cash_flows WHERE user_id=? AND deleted_at IS NULL AND {$column}>0");
                            $q->execute([$userId]);
                        }
                        $passed = (int)$q->fetchColumn() > 0;
                        $message = $check === 'income_registered' ? 'درآمد ماهیانه را ثبت کنید.' : ($check === 'expenses_registered' ? 'مخارج ماهیانه را ثبت کنید.' : 'حداقل یک دوره جریان نقدی ثبت کنید.');
                    } else {
                        $q = $pdo->prepare("SELECT COUNT(*) FROM user_tool_runs WHERE user_id=? AND tool_id=? AND status='completed'");
                        $q->execute([$userId, $toolId]);
                        $passed = (int)$q->fetchColumn() > 0;
                        $message = 'ابزار مالی متصل را اجرا و تکمیل کنید.';
                    }
                    break;
                case 'exercise_submitted':
                    $q = $pdo->prepare("SELECT COUNT(*) FROM user_exercise_submissions WHERE user_id=? AND exercise_id=? AND status IN ('submitted','reviewed')");
                    $q->execute([$userId, $requirement['target_id']]);
                    $passed = (int)$q->fetchColumn() > 0;
                    $message = 'تمرین این درس را ارسال کنید.';
                    break;
                case 'checklist_completed':
                    $checklistId = (string)$requirement['target_id'];
                    $q = $pdo->prepare("SELECT COUNT(*) FROM checklist_items WHERE checklist_id=? AND required=1");
                    $q->execute([$checklistId]);
                    $requiredCount = (int)$q->fetchColumn();
                    $mustCompleteAll = $requiredCount === 0;
                    $q = $pdo->prepare("SELECT COUNT(*) FROM checklist_items WHERE checklist_id=?");
                    $q->execute([$checklistId]);
                    $targetCount = $mustCompleteAll ? (int)$q->fetchColumn() : $requiredCount;
                    $q = $pdo->prepare("SELECT COUNT(*) FROM checklist_items i JOIN user_checklist_progress p ON p.checklist_item_id=i.id WHERE i.checklist_id=? " . ($mustCompleteAll ? '' : 'AND i.required=1 ') . "AND p.user_id=? AND p.is_completed=1");
                    $q->execute([$checklistId, $userId]);
                    $passed = $targetCount > 0 && (int)$q->fetchColumn() >= $targetCount;
                    $message = 'تمام موارد ضروری چک‌لیست را تکمیل کنید.';
                    break;
                case 'engagement_passed':
                    $q = $pdo->prepare("SELECT f.form_type,f.pass_score,s.id,s.form_version,s.passed,s.score,s.max_score
                        FROM engagement_forms f
                        LEFT JOIN engagement_submissions s ON s.form_id=f.id AND s.user_id=? AND s.form_version=f.version
                        WHERE f.id=? AND f.status='published' AND f.deleted_at IS NULL
                        ORDER BY s.submitted_at DESC LIMIT 1");
                    $q->execute([$userId, $requirement['target_id']]);
                    $submission = $q->fetch();
                    $passed = $submission && $submission['id'] !== null;
                    if ($passed && $submission['form_type'] === 'quiz') {
                        $minimumScore = array_key_exists('minimum_score', $config) && $config['minimum_score'] !== null
                            ? (float)$config['minimum_score']
                            : null;
                        $percentage = (float)($submission['max_score'] ?? 0) > 0
                            ? ((float)$submission['score'] / (float)$submission['max_score']) * 100
                            : 0;
                        if ($minimumScore !== null) {
                            $passed = $percentage >= $minimumScore;
                        } elseif ($submission['pass_score'] !== null) {
                            $passed = (int)($submission['passed'] ?? 0) === 1;
                        } else {
                            // اگر مدیر حدنصاب تعیین نکرده، ثبت پاسخ کامل برای عبور کافی است.
                            $passed = true;
                        }
                    }
                    $message = 'در آزمون یا فرم الزامی شرکت کنید و حدنصاب را کسب کنید.';
                    break;
            }
            $results[] = [
                'type' => $requirement['requirement_type'],
                'target_id' => $requirement['target_id'],
                'passed' => $passed,
                'message' => $message,
                'is_required' => true,
            ];
        }
        return $results;
    }

    public static function lessonDetail(string $lessonId, string $userId): array
    {
        $access = self::accessForLesson($userId, $lessonId);
        if (!$access['allowed']) {
            throw HttpException::forbidden('این درس هنوز قابل دسترسی نیست.', ['requirements' => $access['reasons']]);
        }

        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT l.*, ci.title AS content_title, ci.summary, ci.body, ci.slug, lp.title AS path_title, lp.is_primary AS path_is_primary
            FROM lessons l LEFT JOIN content_items ci ON ci.id=l.content_item_id
            LEFT JOIN learning_modules lm ON lm.id=l.module_id LEFT JOIN learning_paths lp ON lp.id=lm.learning_path_id
            WHERE l.id=?");
        $st->execute([$lessonId]);
        $lesson = $st->fetch();
        if (!$lesson) throw HttpException::notFound('درس یافت نشد.');

        $st = $pdo->prepare("SELECT id,block_type,schema_version,payload,sort_order FROM learning_content_blocks WHERE lesson_id=? AND status='published' ORDER BY sort_order");
        $st->execute([$lessonId]);
        $blocks = $st->fetchAll();
        foreach ($blocks as &$block) {
            $block['payload'] = json_decode((string)$block['payload'], true) ?: [];
            $assetId = $block['payload']['asset_id'] ?? null;
            if ($assetId) {
                $assetQuery = $pdo->prepare("SELECT id,storage_key,media_type,mime_type,file_size,duration_seconds FROM media_assets WHERE id=? AND status='ready'");
                $assetQuery->execute([(string)$assetId]);
                $asset = $assetQuery->fetch();
                if ($asset) {
                    $key = (string)$asset['storage_key'];
                    $asset['url'] = preg_match('#^https://#i', $key) ? $key : MediaService::signedUrl((string)$asset['id'], $userId);
                    $block['asset'] = $asset;
                }
            }
            if ($block['block_type'] === 'tool' && !empty($block['payload']['tool_id'])) {
                $toolQuery = $pdo->prepare("SELECT id,name,slug,description,education_url FROM tools WHERE id=? AND status='active'");
                $toolQuery->execute([(string)$block['payload']['tool_id']]);
                $block['tool'] = $toolQuery->fetch() ?: null;
            }
        }
        unset($block);

        $st = $pdo->prepare("SELECT f.id,f.title,f.description,f.form_type,le.is_required,le.minimum_score
            FROM lesson_engagements le JOIN engagement_forms f ON f.id=le.form_id
            WHERE le.lesson_id=? AND f.status='published' ORDER BY le.sort_order");
        $st->execute([$lessonId]);
        $engagements = $st->fetchAll();

        $st = $pdo->prepare("SELECT t.id,t.name,t.slug,t.description,t.education_url,ltl.relationship_type,ltl.sort_order
            FROM lesson_tool_links ltl JOIN tools t ON t.id=ltl.tool_id WHERE ltl.lesson_id=? ORDER BY ltl.sort_order");
        $st->execute([$lessonId]);
        $tools = $st->fetchAll();

        $st = $pdo->prepare("SELECT e.id,e.title,e.instructions,e.exercise_type,e.completion_rule,
            CASE WHEN EXISTS (SELECT 1 FROM learning_lesson_requirements r WHERE r.lesson_id=e.lesson_id AND r.target_id=e.id AND r.requirement_type='exercise_submitted' AND r.status='active') THEN 1 ELSE 0 END AS is_required,
            CASE WHEN EXISTS (SELECT 1 FROM user_exercise_submissions s WHERE s.exercise_id=e.id AND s.user_id=? AND s.status IN ('submitted','reviewed')) THEN 1 ELSE 0 END AS is_submitted,
            (SELECT s.status FROM user_exercise_submissions s WHERE s.exercise_id=e.id AND s.user_id=? ORDER BY s.submitted_at DESC LIMIT 1) AS last_submission_status,
            (SELECT s.result_data FROM user_exercise_submissions s WHERE s.exercise_id=e.id AND s.user_id=? ORDER BY s.submitted_at DESC LIMIT 1) AS last_result_data
            FROM exercises e WHERE e.lesson_id=? AND e.status='active'");
        $st->execute([$userId, $userId, $userId, $lessonId]);
        $exercises = $st->fetchAll();
        foreach ($exercises as &$exercise) {
            $result = json_decode((string)($exercise['last_result_data'] ?? '{}'), true) ?: [];
            $exercise['last_feedback'] = $result['feedback'] ?? null;
            unset($exercise['last_result_data']);
        }
        unset($exercise);
        $st = $pdo->prepare("SELECT c.id,c.title,c.description,CASE WHEN EXISTS (SELECT 1 FROM learning_lesson_requirements r WHERE r.lesson_id=c.lesson_id AND r.target_id=c.id AND r.requirement_type='checklist_completed' AND r.status='active') THEN 1 ELSE 0 END AS is_required FROM checklists c WHERE c.lesson_id=? AND c.status<>'archived'");
        $st->execute([$lessonId]);
        $checklists = $st->fetchAll();
        foreach ($checklists as &$checklist) {
            $items = $pdo->prepare('SELECT i.id,i.label,i.sort_order,i.required,COALESCE(p.is_completed,0) AS is_completed
                FROM checklist_items i LEFT JOIN user_checklist_progress p ON p.checklist_item_id=i.id AND p.user_id=?
                WHERE i.checklist_id=? ORDER BY i.sort_order');
            $items->execute([$userId, $checklist['id']]);
            $checklist['items'] = $items->fetchAll();
        }
        unset($checklist);

        $st = $pdo->prepare('SELECT * FROM user_lesson_progress WHERE lesson_id=? AND user_id=?');
        $st->execute([$lessonId, $userId]);
        $progress = $st->fetch() ?: ['status' => 'not_started'];

        return [
            'lesson' => $lesson,
            'locked' => false,
            'access' => $access,
            'content_blocks' => $blocks,
            'engagements' => $engagements,
            'tools' => $tools,
            'exercises' => $exercises,
            'checklists' => $checklists,
            'progress' => $progress,
        ];
    }

    public static function markLessonProgress(string $userId, string $lessonId, string $status, ?string $lastPosition): array
    {
        $pdo = Database::pdo();
        $access = self::accessForLesson($userId, $lessonId);
        if (!$access['allowed']) throw HttpException::forbidden('این درس هنوز قابل دسترسی نیست.', ['requirements' => $access['reasons']]);
        $now = self::timestampNow();
        $st = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $st->execute([$lessonId]);
        if (!$st->fetch()) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare('SELECT id, status FROM user_lesson_progress WHERE user_id=? AND lesson_id=?');
        $st->execute([$userId, $lessonId]);
        $row = $st->fetch();
        if ($row && $row['status'] === 'completed' && $status !== 'completed') {
            // وضعیت تکمیل‌شده نباید با درخواست کاربر به وضعیت پایین‌تر برگردد.
            $st = $pdo->prepare('SELECT * FROM user_lesson_progress WHERE user_id=? AND lesson_id=?');
            $st->execute([$userId, $lessonId]);
            return $st->fetch();
        }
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
        if (strlen(json_encode($response, JSON_UNESCAPED_UNICODE) ?: '') > 50000 || mb_strlen((string)($response['text'] ?? '')) > 20000) {
            throw HttpException::unprocessable('پاسخ تمرین بیش از حد طولانی است.');
        }
        $st = $pdo->prepare('SELECT e.*,l.id AS lesson_id FROM exercises e JOIN lessons l ON l.id=e.lesson_id WHERE e.id=? AND e.status=\'active\'');
        $st->execute([$exerciseId]);
        $ex = $st->fetch();
        if (!$ex) throw HttpException::notFound('تمرین یافت نشد.');
        $access = self::accessForLesson($userId, $ex['lesson_id']);
        if (!$access['allowed']) throw HttpException::forbidden('این درس هنوز قابل دسترسی نیست.', ['requirements' => $access['reasons']]);
        $id = Uuid::v4();
        $pdo->prepare('INSERT INTO user_exercise_submissions (id, user_id, exercise_id, response_data, result_data, status, submitted_at, version) VALUES (?,?,?,?,?,?,?,1)')
            ->execute([$id, $userId, $exerciseId, json_encode($response, JSON_UNESCAPED_UNICODE), null, 'submitted', self::timestampNow()]);
        return ['submission_id' => $id, 'status' => 'submitted'];
    }

    public static function toggleChecklistItem(string $userId, string $itemId, bool $completed): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT i.id,c.lesson_id FROM checklist_items i JOIN checklists c ON c.id=i.checklist_id WHERE i.id=? AND c.status<>'archived'");
        $st->execute([$itemId]);
        $item = $st->fetch();
        if (!$item) throw HttpException::notFound('آیتم چک‌لیست یافت نشد.');
        $access = self::accessForLesson($userId, $item['lesson_id']);
        if (!$access['allowed']) throw HttpException::forbidden('این درس هنوز قابل دسترسی نیست.', ['requirements' => $access['reasons']]);
        $st = $pdo->prepare('SELECT id FROM user_checklist_progress WHERE user_id=? AND checklist_item_id=?');
        $st->execute([$userId, $itemId]);
        $row = $st->fetch();
        if ($row) {
            $pdo->prepare('UPDATE user_checklist_progress SET is_completed=?, completed_at=?, updated_at=? WHERE id=?')
                ->execute([(int)$completed, $completed ? self::timestampNow() : null, self::timestampNow(), $row['id']]);
        } else {
            $pdo->prepare('INSERT INTO user_checklist_progress (id, user_id, checklist_item_id, is_completed, completed_at, updated_at) VALUES (?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $userId, $itemId, (int)$completed, $completed ? self::timestampNow() : null, self::timestampNow()]);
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
        $createdAt = self::timestampNow();
        $pdo->prepare('INSERT INTO lesson_discussions (id, lesson_id, parent_id, user_id, body, created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $lessonId, $parentId, $userId, $body, $createdAt]);
        $st = $pdo->prepare("SELECT d.id, d.lesson_id, d.parent_id, d.body, d.created_at,
            COALESCE(NULLIF(u.display_name,''), 'کاربر همراه مالی') AS author_name
            FROM lesson_discussions d JOIN users u ON u.id=d.user_id WHERE d.id=?");
        $st->execute([$id]);
        return $st->fetch() ?: [];
    }

    /** سازگاری با نصب‌های قدیمی؛ داده آغازین جدید شش درس دارد. */
    public static function seedFiveSessions(): void
    {
        self::ensureDefaultPath();
    }

}
