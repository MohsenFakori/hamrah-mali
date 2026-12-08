<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Learning;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/** عملیات مدیریتی آموزش؛ تمام ورودی‌ها سمت سرور اعتبارسنجی می‌شوند. */
final class LearningAdminService
{
    private const PATH_STATUSES = ['draft', 'published', 'archived'];
    private const LESSON_STATUSES = ['draft', 'published', 'scheduled', 'archived'];
    private const BLOCK_TYPES = ['heading', 'paragraph', 'rich_text', 'bullet_list', 'ordered_list', 'link', 'table', 'quote', 'image', 'audio', 'video', 'file', 'callout', 'tool', 'engagement', 'exercise', 'checklist'];
    private const REQUIREMENT_TYPES = ['lesson_completed', 'tool_completed', 'exercise_submitted', 'checklist_completed', 'engagement_passed'];

    public static function listTools(): array
    {
        return Database::pdo()->query("SELECT id,name,slug,description,tool_type,status FROM tools WHERE status='active' ORDER BY name")->fetchAll();
    }

    public static function listPaths(): array
    {
        LearningService::ensureDefaultPath();
        $paths = Database::pdo()->query('SELECT * FROM learning_paths ORDER BY is_primary DESC, sort_order, created_at')->fetchAll();
        foreach ($paths as &$path) {
            $st = Database::pdo()->prepare('SELECT * FROM learning_modules WHERE learning_path_id=? ORDER BY sort_order, created_at');
            $st->execute([$path['id']]);
            $path['modules'] = $st->fetchAll();
            foreach ($path['modules'] as &$module) {
                $ls = Database::pdo()->prepare('SELECT id,title,lesson_type,duration_estimate,sort_order,status,release_at,version FROM lessons WHERE module_id=? ORDER BY sort_order,created_at');
                $ls->execute([$module['id']]);
                $module['lessons'] = $ls->fetchAll();
            }
            unset($module);
        }
        unset($path);
        return $paths;
    }

    public static function savePath(array $input, string $actorId): array
    {
        $id = (string)($input['id'] ?? Uuid::v4());
        $title = trim((string)($input['title'] ?? ''));
        $status = (string)($input['status'] ?? 'draft');
        if ($title === '' || mb_strlen($title) > 180) throw HttpException::unprocessable('عنوان مسیر الزامی و حداکثر ۱۸۰ نویسه است.');
        if (!in_array($status, self::PATH_STATUSES, true)) throw HttpException::unprocessable('وضعیت مسیر معتبر نیست.');
        $primary = (int)!empty($input['is_primary']);
        $pdo = Database::pdo();
        return Database::transactional(function (\PDO $pdo) use ($id, $title, $status, $primary, $input, $actorId): array {
            if ($primary) $pdo->prepare('UPDATE learning_paths SET is_primary=0, updated_at=? WHERE is_primary=1 AND id<>?')->execute([self::now(), $id]);
            $st = $pdo->prepare('SELECT id FROM learning_paths WHERE id=?');
            $st->execute([$id]);
            if ($st->fetch()) {
                $pdo->prepare('UPDATE learning_paths SET title=?,description=?,status=?,is_primary=?,sort_order=?,version=version+1,updated_at=? WHERE id=?')
                    ->execute([$title, $input['description'] ?? null, $status, $primary, (int)($input['sort_order'] ?? 0), self::now(), $id]);
            } else {
                $pdo->prepare('INSERT INTO learning_paths (id,title,description,status,is_primary,sort_order,version,created_at,updated_at) VALUES (?,?,?,?,?,?,1,?,?)')
                    ->execute([$id, $title, $input['description'] ?? null, $status, $primary, (int)($input['sort_order'] ?? 0), self::now(), self::now()]);
            }
            self::audit($pdo, $actorId, 'learning.path_saved', 'learning_path', $id, ['title' => $title, 'is_primary' => $primary]);
            $st = $pdo->prepare('SELECT * FROM learning_paths WHERE id=?');
            $st->execute([$id]);
            return $st->fetch();
        });
    }

    public static function saveModule(array $input, string $actorId): array
    {
        $id = (string)($input['id'] ?? Uuid::v4());
        $pathId = (string)($input['learning_path_id'] ?? '');
        $title = trim((string)($input['title'] ?? ''));
        $status = (string)($input['status'] ?? 'draft');
        if ($title === '' || $pathId === '') throw HttpException::unprocessable('مسیر و عنوان بخش الزامی است.');
        if (!in_array($status, self::PATH_STATUSES, true)) throw HttpException::unprocessable('وضعیت بخش معتبر نیست.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM learning_paths WHERE id=?');
        $check->execute([$pathId]);
        if (!$check->fetch()) throw HttpException::notFound('مسیر آموزشی یافت نشد.');
        $st = $pdo->prepare('SELECT id FROM learning_modules WHERE id=?');
        $st->execute([$id]);
        if ($st->fetch()) {
            $pdo->prepare('UPDATE learning_modules SET learning_path_id=?,title=?,description=?,status=?,sort_order=? WHERE id=?')
                ->execute([$pathId, $title, $input['description'] ?? null, $status, (int)($input['sort_order'] ?? 0), $id]);
        } else {
            $pdo->prepare('INSERT INTO learning_modules (id,learning_path_id,title,sort_order,description,status,created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id, $pathId, $title, (int)($input['sort_order'] ?? 0), $input['description'] ?? null, $status, self::now()]);
        }
        self::audit($pdo, $actorId, 'learning.module_saved', 'learning_module', $id, ['title' => $title]);
        $st = $pdo->prepare('SELECT * FROM learning_modules WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    public static function getLesson(string $lessonId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT l.*,ci.slug,ci.summary,ci.body FROM lessons l LEFT JOIN content_items ci ON ci.id=l.content_item_id WHERE l.id=?');
        $st->execute([$lessonId]);
        $lesson = $st->fetch();
        if (!$lesson) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare('SELECT * FROM learning_content_blocks WHERE lesson_id=? AND status<>? ORDER BY sort_order');
        $st->execute([$lessonId, 'archived']);
        $lesson['blocks'] = $st->fetchAll();
        foreach ($lesson['blocks'] as &$block) $block['payload'] = json_decode((string)$block['payload'], true) ?: [];
        unset($block);
        $st = $pdo->prepare('SELECT f.id,f.title,f.form_type,le.is_required,le.minimum_score,le.sort_order FROM lesson_engagements le JOIN engagement_forms f ON f.id=le.form_id WHERE le.lesson_id=? ORDER BY le.sort_order');
        $st->execute([$lessonId]);
        $lesson['engagements'] = $st->fetchAll();
        $st = $pdo->prepare('SELECT * FROM learning_lesson_requirements WHERE lesson_id=? AND status=? ORDER BY sort_order');
        $st->execute([$lessonId, 'active']);
        $lesson['requirements'] = $st->fetchAll();
        foreach ($lesson['requirements'] as &$requirement) $requirement['config'] = json_decode((string)($requirement['config'] ?? '{}'), true) ?: [];
        unset($requirement);
        $st = $pdo->prepare("SELECT ltl.*,t.name,t.slug,r.config AS requirement_config FROM lesson_tool_links ltl
            JOIN tools t ON t.id=ltl.tool_id
            LEFT JOIN learning_lesson_requirements r ON r.lesson_id=ltl.lesson_id AND r.target_id=ltl.tool_id AND r.requirement_type='tool_completed' AND r.status='active'
            WHERE ltl.lesson_id=? ORDER BY ltl.sort_order");
        $st->execute([$lessonId]);
        $lesson['tools'] = $st->fetchAll();
        foreach ($lesson['tools'] as &$tool) {
            $config = json_decode((string)($tool['requirement_config'] ?? '{}'), true) ?: [];
            $tool['completion_check'] = $config['completion_check'] ?? 'tool_run';
            unset($tool['requirement_config']);
        }
        unset($tool);
        $st = $pdo->prepare("SELECT e.id,e.title,e.instructions,e.exercise_type,e.completion_rule,e.status,e.version,CASE WHEN r.id IS NULL THEN 0 ELSE 1 END AS is_required FROM exercises e LEFT JOIN learning_lesson_requirements r ON r.lesson_id=e.lesson_id AND r.target_id=e.id AND r.requirement_type='exercise_submitted' AND r.status='active' WHERE e.lesson_id=? AND e.status<>'archived' ORDER BY e.created_at");
        $st->execute([$lessonId]);
        $lesson['exercises'] = $st->fetchAll();
        $st = $pdo->prepare("SELECT c.id,c.title,c.description,CASE WHEN r.id IS NULL THEN 0 ELSE 1 END AS is_required FROM checklists c LEFT JOIN learning_lesson_requirements r ON r.lesson_id=c.lesson_id AND r.target_id=c.id AND r.requirement_type='checklist_completed' AND r.status='active' WHERE c.lesson_id=? AND c.status<>'archived' ORDER BY c.created_at");
        $st->execute([$lessonId]);
        $lesson['checklists'] = $st->fetchAll();
        foreach ($lesson['checklists'] as &$checklist) {
            $items = $pdo->prepare('SELECT id,label,sort_order,required FROM checklist_items WHERE checklist_id=? ORDER BY sort_order');
            $items->execute([$checklist['id']]);
            $checklist['items'] = $items->fetchAll();
        }
        unset($checklist);
        return $lesson;
    }

    /** فهرست نسخه‌های منتشرشده یک درس برای مشاهده تاریخچه تغییرات */
    public static function listRevisions(string $lessonId): array
    {
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare('SELECT id,version,title,summary,created_at FROM learning_lesson_revisions WHERE lesson_id=? ORDER BY version DESC');
        $st->execute([$lessonId]);
        return $st->fetchAll();
    }

    /** جزئیات snapshot تاریخی؛ فقط خواندنی و بدون تغییر محتوای جاری */
    public static function getRevision(string $lessonId, string $revisionId): array
    {
        $st = Database::pdo()->prepare('SELECT id,lesson_id,version,title,summary,content_snapshot,created_at FROM learning_lesson_revisions WHERE id=? AND lesson_id=?');
        $st->execute([$revisionId, $lessonId]);
        $revision = $st->fetch();
        if (!$revision) throw HttpException::notFound('نسخه تاریخی درس یافت نشد.');
        $revision['content_snapshot'] = json_decode((string)$revision['content_snapshot'], true) ?: [];
        return $revision;
    }

    public static function saveLesson(array $input, string $actorId): array
    {
        $id = (string)($input['id'] ?? Uuid::v4());
        $moduleId = (string)($input['module_id'] ?? '');
        $title = trim((string)($input['title'] ?? ''));
        $status = (string)($input['status'] ?? 'draft');
        if ($title === '' || $moduleId === '') throw HttpException::unprocessable('عنوان درس و بخش آموزشی الزامی است.');
        if (!in_array($status, self::LESSON_STATUSES, true)) throw HttpException::unprocessable('وضعیت درس معتبر نیست.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM learning_modules WHERE id=?');
        $check->execute([$moduleId]);
        if (!$check->fetch()) throw HttpException::notFound('بخش آموزشی یافت نشد.');

        return Database::transactional(function (\PDO $pdo) use ($id, $moduleId, $title, $status, $input, $actorId): array {
            $st = $pdo->prepare('SELECT * FROM lessons WHERE id=?');
            $st->execute([$id]);
            $existing = $st->fetch();
            $now = self::now();
            $summary = trim((string)($input['summary'] ?? '')) ?: null;
            $storedStatus = in_array($status, ['archived', 'scheduled'], true) ? $status : 'draft';
            if ($status === 'scheduled' && empty($input['release_at'])) throw HttpException::unprocessable('برای زمان‌بندی انتشار، تاریخ و ساعت انتشار را تعیین کنید.');
            $slug = trim((string)($input['slug'] ?? ''));
            if ($slug === '') $slug = 'lesson-' . substr(str_replace('-', '', $id), 0, 12);
            $contentId = $existing['content_item_id'] ?? Uuid::v4();
            $ci = $pdo->prepare('SELECT id FROM content_items WHERE id=?');
            $ci->execute([$contentId]);
            if ($ci->fetch()) {
                $pdo->prepare('UPDATE content_items SET title=?,slug=?,summary=?,status=?,version=version+1,updated_at=? WHERE id=?')
                    ->execute([$title, $slug, $summary, $storedStatus, $now, $contentId]);
            } else {
                $pdo->prepare('INSERT INTO content_items (id,content_type,title,slug,summary,body,status,published_at,version,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?,?)')
                    ->execute([$contentId, 'lesson', $title, $slug, $summary, null, $storedStatus, null, $actorId, $now, $now]);
            }
            $duration = isset($input['duration_estimate']) ? max(0, (int)$input['duration_estimate']) : null;
            $releaseAt = self::nullableDate($input['release_at'] ?? null);
            if ($existing) {
                $pdo->prepare('UPDATE lessons SET module_id=?,content_item_id=?,title=?,lesson_type=?,duration_estimate=?,sort_order=?,status=?,release_at=?,version=version+1,updated_at=? WHERE id=?')
                    ->execute([$moduleId, $contentId, $title, $input['lesson_type'] ?? 'mixed', $duration, (int)($input['sort_order'] ?? 0), $storedStatus, $releaseAt, $now, $id]);
            } else {
                $pdo->prepare('INSERT INTO lessons (id,module_id,content_item_id,title,lesson_type,duration_estimate,sort_order,status,release_at,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,?,?)')
                    ->execute([$id, $moduleId, $contentId, $title, $input['lesson_type'] ?? 'mixed', $duration, (int)($input['sort_order'] ?? 0), $storedStatus, $releaseAt, $now, $now]);
            }
            self::audit($pdo, $actorId, 'learning.lesson_saved', 'lesson', $id, ['title' => $title, 'status' => $status]);
            return self::getLesson($id);
        });
    }

    public static function listExerciseSubmissions(string $lessonId): array
    {
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        $st = $pdo->prepare('SELECT s.id,s.exercise_id,e.title AS exercise_title,s.user_id,u.display_name,u.mobile,s.response_data,s.result_data,s.status,s.submitted_at,s.reviewed_at
            FROM user_exercise_submissions s JOIN exercises e ON e.id=s.exercise_id JOIN users u ON u.id=s.user_id
            WHERE e.lesson_id=? ORDER BY s.submitted_at DESC LIMIT 500');
        $st->execute([$lessonId]);
        $rows = $st->fetchAll();
        foreach ($rows as &$row) {
            $row['response_data'] = json_decode((string)($row['response_data'] ?? '{}'), true) ?: [];
            $row['result_data'] = json_decode((string)($row['result_data'] ?? '{}'), true) ?: [];
        }
        unset($row);
        return $rows;
    }

    public static function reviewExerciseSubmission(string $submissionId, array $result, string $actorId): array
    {
        if (strlen(json_encode($result, JSON_UNESCAPED_UNICODE) ?: '') > 20000 || mb_strlen((string)($result['feedback'] ?? '')) > 5000) {
            throw HttpException::unprocessable('بازخورد مدیر بیش از حد طولانی است.');
        }
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT s.id,s.exercise_id,e.lesson_id FROM user_exercise_submissions s JOIN exercises e ON e.id=s.exercise_id WHERE s.id=?');
        $st->execute([$submissionId]);
        $submission = $st->fetch();
        if (!$submission) throw HttpException::notFound('پاسخ تمرین یافت نشد.');
        $now = self::now();
        $pdo->prepare("UPDATE user_exercise_submissions SET result_data=?,status='reviewed',reviewed_at=?,version=version+1 WHERE id=?")
            ->execute([json_encode($result, JSON_UNESCAPED_UNICODE), $now, $submissionId]);
        self::audit($pdo, $actorId, 'learning.exercise_submission_reviewed', 'exercise_submission', $submissionId, ['lesson_id' => $submission['lesson_id']]);
        return ['id' => $submissionId, 'status' => 'reviewed', 'reviewed_at' => $now];
    }

    public static function saveExercises(string $lessonId, array $exercises, string $actorId): array
    {
        if (count($exercises) > 30) throw HttpException::unprocessable('حداکثر ۳۰ تمرین برای هر درس مجاز است.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $exercises, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $now = self::now();
            $pdo->prepare("UPDATE exercises SET status='archived',updated_at=? WHERE lesson_id=? AND status<>'archived'")->execute([$now, $lessonId]);
            $pdo->prepare("UPDATE learning_lesson_requirements SET status='archived',updated_at=? WHERE lesson_id=? AND requirement_type='exercise_submitted' AND status='active'")->execute([$now, $lessonId]);
            foreach (array_values($exercises) as $index => $item) {
                $title = trim((string)($item['title'] ?? ''));
                if ($title === '') throw HttpException::unprocessable('عنوان تمرین شماره ' . ($index + 1) . ' الزامی است.');
                $providedId = !empty($item['id']);
                $id = $providedId ? (string)$item['id'] : Uuid::v4();
                $status = (string)($item['status'] ?? 'active');
                if (!in_array($status, ['draft', 'active', 'archived'], true)) throw HttpException::unprocessable('وضعیت تمرین معتبر نیست.');
                $st = $pdo->prepare('SELECT id FROM exercises WHERE id=? AND lesson_id=?');
                $st->execute([$id, $lessonId]);
                if ($st->fetch()) {
                    $pdo->prepare('UPDATE exercises SET title=?,instructions=?,exercise_type=?,completion_rule=?,status=?,version=version+1,updated_at=? WHERE id=?')
                        ->execute([$title, $item['instructions'] ?? null, $item['exercise_type'] ?? 'reflection', $item['completion_rule'] ?? 'manual', $status, $now, $id]);
                } else {
                    if ($providedId) throw HttpException::unprocessable('تمرین انتخاب‌شده متعلق به این درس نیست.');
                    $pdo->prepare('INSERT INTO exercises (id,lesson_id,title,instructions,exercise_type,completion_rule,status,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,1,?,?)')
                        ->execute([$id, $lessonId, $title, $item['instructions'] ?? null, $item['exercise_type'] ?? 'reflection', $item['completion_rule'] ?? 'manual', $status, $now, $now]);
                }
                if ($status === 'active' && !empty($item['is_required'])) {
                    $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                        ->execute([Uuid::v4(), $lessonId, 'exercise_submitted', $id, '{}', $index, 'active', $now, $now]);
                }
            }
            self::audit($pdo, $actorId, 'learning.exercises_saved', 'lesson', $lessonId, ['count' => count($exercises)]);
            return self::getLesson($lessonId);
        });
    }

    public static function saveChecklists(string $lessonId, array $checklists, string $actorId): array
    {
        if (count($checklists) > 20) throw HttpException::unprocessable('حداکثر ۲۰ چک‌لیست برای هر درس مجاز است.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $checklists, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $now = self::now();
            $keepIds = array_values(array_filter(array_map(static fn($item) => (string)($item['id'] ?? ''), $checklists)));
            $pdo->prepare("UPDATE learning_lesson_requirements SET status='archived',updated_at=? WHERE lesson_id=? AND requirement_type='checklist_completed' AND status='active'")->execute([$now, $lessonId]);
            $existingRows = $pdo->prepare("SELECT id FROM checklists WHERE lesson_id=? AND status<>'archived'");
            $existingRows->execute([$lessonId]);
            foreach ($existingRows->fetchAll() as $existingRow) {
                if (!in_array($existingRow['id'], $keepIds, true)) {
                    $pdo->prepare("UPDATE checklists SET status='archived' WHERE id=?")->execute([$existingRow['id']]);
                }
            }

            foreach (array_values($checklists) as $index => $item) {
                $title = trim((string)($item['title'] ?? ''));
                $items = $item['items'] ?? [];
                if ($title === '' || !is_array($items) || count($items) > 100) throw HttpException::unprocessable('عنوان یا موارد چک‌لیست شماره ' . ($index + 1) . ' معتبر نیست.');
                $providedId = !empty($item['id']);
                $id = $providedId ? (string)$item['id'] : Uuid::v4();
                $st = $pdo->prepare('SELECT id FROM checklists WHERE id=? AND lesson_id=?');
                $st->execute([$id, $lessonId]);
                $existing = $st->fetch();
                if ($existing) {
                    $progress = $pdo->prepare('SELECT COUNT(*) FROM user_checklist_progress p JOIN checklist_items i ON i.id=p.checklist_item_id WHERE i.checklist_id=?');
                    $progress->execute([$id]);
                    $hasProgress = (int)$progress->fetchColumn() > 0;
                    $currentQuery = $pdo->prepare('SELECT label,required FROM checklist_items WHERE checklist_id=? ORDER BY sort_order');
                    $currentQuery->execute([$id]);
                    $currentItems = $currentQuery->fetchAll();
                    $requestedItems = array_map(static fn($entry) => ['label' => trim((string)($entry['label'] ?? '')), 'required' => (int)!empty($entry['required'])], array_values($items));
                    $sameItems = count($currentItems) === count($requestedItems);
                    if ($sameItems) {
                        foreach ($currentItems as $itemIndex => $currentItem) {
                            if ($currentItem['label'] !== $requestedItems[$itemIndex]['label'] || (int)$currentItem['required'] !== $requestedItems[$itemIndex]['required']) {
                                $sameItems = false;
                                break;
                            }
                        }
                    }
                    if ($hasProgress && !$sameItems) throw HttpException::conflict('این چک‌لیست قبلاً توسط کاربران استفاده شده است؛ برای حفظ پیشرفت، موارد آن را تغییر ندهید و یک چک‌لیست جدید بسازید.');
                    $pdo->prepare("UPDATE checklists SET title=?,description=?,status='active' WHERE id=?")->execute([$title, $item['description'] ?? null, $id]);
                    if (!$hasProgress) $pdo->prepare('DELETE FROM checklist_items WHERE checklist_id=?')->execute([$id]);
                    else {
                        if (!empty($item['is_required'])) {
                            $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                                ->execute([Uuid::v4(), $lessonId, 'checklist_completed', $id, '{}', $index, 'active', $now, $now]);
                        }
                        continue;
                    }
                } else {
                    if ($providedId) throw HttpException::unprocessable('چک‌لیست انتخاب‌شده متعلق به این درس نیست.');
                    $pdo->prepare('INSERT INTO checklists (id,lesson_id,title,description,status,created_at) VALUES (?,?,?,?,?,?)')
                        ->execute([$id, $lessonId, $title, $item['description'] ?? null, 'active', $now]);
                }
                if (!empty($item['is_required'])) {
                    $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                        ->execute([Uuid::v4(), $lessonId, 'checklist_completed', $id, '{}', $index, 'active', $now, $now]);
                }
                foreach (array_values($items) as $itemIndex => $entry) {
                    $label = trim((string)($entry['label'] ?? ''));
                    if ($label === '') throw HttpException::unprocessable('متن مورد چک‌لیست نمی‌تواند خالی باشد.');
                    $pdo->prepare('INSERT INTO checklist_items (id,checklist_id,label,sort_order,required,created_at) VALUES (?,?,?,?,?,?)')
                        ->execute([Uuid::v4(), $id, $label, $itemIndex, (int)!empty($entry['required']), $now]);
                }
            }
            self::audit($pdo, $actorId, 'learning.checklists_saved', 'lesson', $lessonId, ['count' => count($checklists)]);
            return self::getLesson($lessonId);
        });
    }

    public static function saveBlocks(string $lessonId, array $blocks, string $actorId): array
    {
        if (count($blocks) > 100) throw HttpException::unprocessable('حداکثر ۱۰۰ بلوک در هر درس مجاز است.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $blocks, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $now = self::now();
            $keepIds = array_values(array_filter(array_map(static fn($block) => (string)($block['id'] ?? ''), $blocks)));
            if (count($keepIds) !== count(array_unique($keepIds))) throw HttpException::unprocessable('شناسه بلوک تکراری است.');
            $active = $pdo->prepare("SELECT id FROM learning_content_blocks WHERE lesson_id=? AND status<>'archived'");
            $active->execute([$lessonId]);
            foreach ($active->fetchAll() as $row) {
                if (!in_array($row['id'], $keepIds, true)) {
                    $pdo->prepare("UPDATE learning_content_blocks SET status='archived',updated_at=? WHERE id=? AND lesson_id=?")
                        ->execute([$now, $row['id'], $lessonId]);
                }
            }
            foreach (array_values($blocks) as $index => $block) {
                $type = (string)($block['block_type'] ?? '');
                $payload = $block['payload'] ?? [];
                if (!in_array($type, self::BLOCK_TYPES, true) || !is_array($payload)) throw HttpException::unprocessable('نوع یا داده بلوک شماره ' . ($index + 1) . ' معتبر نیست.');
                self::validateBlock($type, $payload);
                $id = (string)($block['id'] ?? '');
                $exists = false;
                if ($id !== '') {
                    $check = $pdo->prepare('SELECT id FROM learning_content_blocks WHERE id=? AND lesson_id=?');
                    $check->execute([$id, $lessonId]);
                    $exists = (bool)$check->fetch();
                    if (!$exists) throw HttpException::unprocessable('بلوک انتخاب‌شده متعلق به این درس نیست.');
                }
                $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($exists) {
                    $pdo->prepare("UPDATE learning_content_blocks SET block_type=?,schema_version=1,payload=?,sort_order=?,status='published',updated_at=? WHERE id=? AND lesson_id=?")
                        ->execute([$type, $json, $index, $now, $id, $lessonId]);
                } else {
                    $pdo->prepare('INSERT INTO learning_content_blocks (id,lesson_id,block_type,schema_version,payload,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
                        ->execute([Uuid::v4(), $lessonId, $type, 1, $json, $index, 'published', $now, $now]);
                }
            }
            self::audit($pdo, $actorId, 'learning.blocks_saved', 'lesson', $lessonId, ['blocks_count' => count($blocks)]);
            return self::getLesson($lessonId);
        });
    }

    public static function saveRequirements(string $lessonId, array $requirements, string $actorId): array
    {
        if (count($requirements) > 50) throw HttpException::unprocessable('حداکثر ۵۰ شرط برای هر درس مجاز است.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $requirements, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $now = self::now();
            $pdo->prepare("UPDATE learning_lesson_requirements SET status='archived',updated_at=? WHERE lesson_id=? AND status='active'")->execute([$now, $lessonId]);
            foreach (array_values($requirements) as $index => $requirement) {
                $type = (string)($requirement['requirement_type'] ?? '');
                if (!in_array($type, self::REQUIREMENT_TYPES, true)) throw HttpException::unprocessable('نوع شرط شماره ' . ($index + 1) . ' معتبر نیست.');
                $targetId = isset($requirement['target_id']) && $requirement['target_id'] !== '' ? (string)$requirement['target_id'] : null;
                if (in_array($type, ['tool_completed', 'exercise_submitted', 'engagement_passed', 'checklist_completed'], true) && $targetId === null) {
                    throw HttpException::unprocessable('برای این نوع شرط تعیین شناسه ابزار، تمرین یا فرم الزامی است.');
                }
                $config = $requirement['config'] ?? [];
                if (!is_array($config)) throw HttpException::unprocessable('تنظیمات شرط معتبر نیست.');
                if ($type === 'tool_completed') {
                    $check = $pdo->prepare('SELECT id FROM tools WHERE id=? AND status=\'active\'');
                    $check->execute([$targetId]);
                    if (!$check->fetch()) throw HttpException::unprocessable('ابزار شرط تکمیل معتبر یا فعال نیست.');
                    $allowedChecks = ['tool_run', 'assets_registered', 'income_registered', 'expenses_registered', 'cashflow_registered'];
                    if (!in_array((string)($config['completion_check'] ?? 'tool_run'), $allowedChecks, true)) throw HttpException::unprocessable('روش بررسی تکمیل ابزار معتبر نیست.');
                } elseif ($type === 'exercise_submitted') {
                    $check = $pdo->prepare('SELECT id FROM exercises WHERE id=? AND lesson_id=?');
                    $check->execute([$targetId, $lessonId]);
                    if (!$check->fetch()) throw HttpException::unprocessable('تمرین باید متعلق به همین درس باشد.');
                } elseif ($type === 'checklist_completed') {
                    $check = $pdo->prepare('SELECT id FROM checklists WHERE id=? AND lesson_id=?');
                    $check->execute([$targetId, $lessonId]);
                    if (!$check->fetch()) throw HttpException::unprocessable('چک‌لیست باید متعلق به همین درس باشد.');
                } elseif ($type === 'engagement_passed') {
                    $check = $pdo->prepare('SELECT id FROM engagement_forms WHERE id=? AND status=\'published\'');
                    $check->execute([$targetId]);
                    if (!$check->fetch()) throw HttpException::unprocessable('فرم شرط عبور باید منتشر شده باشد.');
                }
                $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $lessonId, $type, $targetId, json_encode($config, JSON_UNESCAPED_UNICODE), (int)!empty($requirement['is_required']), $index, 'active', $now, $now]);
            }
            self::audit($pdo, $actorId, 'learning.requirements_saved', 'lesson', $lessonId, ['requirements_count' => count($requirements)]);
            return self::getLesson($lessonId);
        });
    }

    public static function publishLesson(string $lessonId, string $actorId): array
    {
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $actorId): array {
            $lesson = self::getLesson($lessonId);
            $revision = $pdo->prepare('SELECT COALESCE(MAX(version),0)+1 FROM learning_lesson_revisions WHERE lesson_id=?');
            $revision->execute([$lessonId]);
            $version = (int)$revision->fetchColumn();
            $snapshot = [
                'lesson' => ['title' => $lesson['title'], 'summary' => $lesson['summary'], 'version' => $lesson['version']],
                'blocks' => $lesson['blocks'],
                'requirements' => $lesson['requirements'],
                'tools' => $lesson['tools'],
                'engagements' => $lesson['engagements'],
                'exercises' => $lesson['exercises'],
                'checklists' => $lesson['checklists'],
            ];
            $now = self::now();
            $scheduled = !empty($lesson['release_at']) && $lesson['release_at'] > $now;
            $status = $scheduled ? 'scheduled' : 'published';
            $pdo->prepare('INSERT INTO learning_lesson_revisions (id,lesson_id,version,title,summary,content_snapshot,created_by,created_at) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $lessonId, $version, $lesson['title'], $lesson['summary'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), $actorId, $now]);
            $pdo->prepare('UPDATE lessons SET status=?,version=version+1,updated_at=? WHERE id=?')
                ->execute([$status, $now, $lessonId]);
            if (!empty($lesson['content_item_id'])) {
                $pdo->prepare("UPDATE content_items SET status=?,published_at=CASE WHEN ?='published' THEN COALESCE(published_at,?) ELSE published_at END,updated_at=? WHERE id=?")
                    ->execute([$status, $status, $now, $now, $lesson['content_item_id']]);
            }
            self::audit($pdo, $actorId, $scheduled ? 'learning.lesson_scheduled' : 'learning.lesson_published', 'lesson', $lessonId, ['revision' => $version, 'release_at' => $lesson['release_at']]);
            return self::getLesson($lessonId);
        });
    }

public static function archiveLesson(string $lessonId, string $actorId): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id,content_item_id FROM lessons WHERE id=?');
        $st->execute([$lessonId]);
        $lesson = $st->fetch();
        if (!$lesson) throw HttpException::notFound('درس یافت نشد.');
        $pdo->prepare("UPDATE lessons SET status='archived',updated_at=?,version=version+1 WHERE id=?")->execute([self::now(), $lessonId]);
        if ($lesson['content_item_id']) $pdo->prepare("UPDATE content_items SET status='archived',updated_at=? WHERE id=?")->execute([self::now(), $lesson['content_item_id']]);
        self::audit($pdo, $actorId, 'learning.lesson_archived', 'lesson', $lessonId, []);
    }

    public static function saveToolLinks(string $lessonId, array $tools, string $actorId): array
    {
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $tools, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $pdo->prepare('DELETE FROM lesson_tool_links WHERE lesson_id=?')->execute([$lessonId]);
            $pdo->prepare("UPDATE learning_lesson_requirements SET status='archived',updated_at=? WHERE lesson_id=? AND requirement_type='tool_completed' AND status='active'")
                ->execute([self::now(), $lessonId]);
            foreach (array_values($tools) as $index => $item) {
                $toolId = (string)($item['tool_id'] ?? '');
                $check = $pdo->prepare("SELECT id FROM tools WHERE id=? AND status='active'");
                $check->execute([$toolId]);
                if (!$check->fetch()) throw HttpException::unprocessable('ابزار ردیف ' . ($index + 1) . ' معتبر یا فعال نیست.');
                $required = !empty($item['is_required']);
                $pdo->prepare('INSERT INTO lesson_tool_links (id,lesson_id,tool_id,sort_order,relationship_type,created_at) VALUES (?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $lessonId, $toolId, $index, $required ? 'required' : 'supporting', self::now()]);
                if ($required) {
                    $completionCheck = (string)($item['completion_check'] ?? 'tool_run');
                    if (!in_array($completionCheck, ['tool_run','assets_registered','income_registered','expenses_registered','cashflow_registered'], true)) {
                        throw HttpException::unprocessable('روش بررسی تکمیل ابزار معتبر نیست.');
                    }
                    $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                        ->execute([Uuid::v4(), $lessonId, 'tool_completed', $toolId, json_encode(['completion_check' => $completionCheck], JSON_UNESCAPED_UNICODE), $index, 'active', self::now(), self::now()]);
                }
            }
            self::audit($pdo, $actorId, 'learning.tools_saved', 'lesson', $lessonId, ['tools_count' => count($tools)]);
            return self::getLesson($lessonId);
        });
    }

    public static function saveEngagements(string $lessonId, array $forms, string $actorId): array
    {
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM lessons WHERE id=?');
        $check->execute([$lessonId]);
        if (!$check->fetch()) throw HttpException::notFound('درس یافت نشد.');
        return Database::transactional(function (\PDO $pdo) use ($lessonId, $forms, $actorId): array {
            self::markLessonDraft($pdo, $lessonId);
            $pdo->prepare('DELETE FROM lesson_engagements WHERE lesson_id=?')->execute([$lessonId]);
            $pdo->prepare("UPDATE learning_lesson_requirements SET status='archived',updated_at=? WHERE lesson_id=? AND requirement_type='engagement_passed' AND status='active'")
                ->execute([self::now(), $lessonId]);
            foreach (array_values($forms) as $index => $item) {
                $formId = (string)($item['form_id'] ?? '');
                $check = $pdo->prepare("SELECT id FROM engagement_forms WHERE id=? AND status='published'");
                $check->execute([$formId]);
                if (!$check->fetch()) throw HttpException::unprocessable('فرم ردیف ' . ($index + 1) . ' باید منتشر شده باشد.');
                $required = !empty($item['is_required']);
                $minimum = isset($item['minimum_score']) ? max(0, min(100, (float)$item['minimum_score'])) : null;
                $pdo->prepare('INSERT INTO lesson_engagements (id,lesson_id,form_id,sort_order,is_required,minimum_score,created_at) VALUES (?,?,?,?,?,?,?)')
                    ->execute([Uuid::v4(), $lessonId, $formId, $index, (int)$required, $minimum, self::now()]);
                if ($required) {
                    $pdo->prepare('INSERT INTO learning_lesson_requirements (id,lesson_id,requirement_type,target_id,config,is_required,sort_order,status,created_at,updated_at) VALUES (?,?,?,?,?,1,?,?,?,?)')
                        ->execute([Uuid::v4(), $lessonId, 'engagement_passed', $formId, json_encode(['minimum_score' => $minimum], JSON_UNESCAPED_UNICODE), $index, 'active', self::now(), self::now()]);
                }
            }
            self::audit($pdo, $actorId, 'learning.engagements_saved', 'lesson', $lessonId, ['forms_count' => count($forms)]);
            return self::getLesson($lessonId);
        });
    }

    private static function markLessonDraft(\PDO $pdo, string $lessonId): void
    {
        $now = self::now();
        $pdo->prepare("UPDATE lessons SET status=CASE WHEN status IN ('published','scheduled') THEN 'draft' ELSE status END,version=version+1,updated_at=? WHERE id=?")
            ->execute([$now, $lessonId]);
        $pdo->prepare("UPDATE content_items SET status=CASE WHEN status IN ('published','scheduled') THEN 'draft' ELSE status END,updated_at=? WHERE id=(SELECT content_item_id FROM lessons WHERE id=?)")
            ->execute([$now, $lessonId]);
    }

    private static function validateBlock(string $type, array $payload): void
    {
        $required = match ($type) {
            'heading', 'paragraph', 'quote' => ['text'],
            'rich_text', 'callout' => ['content'],
            'bullet_list', 'ordered_list' => ['items'],
            'link' => ['text', 'url'],
            'table' => ['headers', 'rows'],
            'image', 'audio', 'video', 'file' => ['asset_id'],
            'tool' => ['tool_id'],
            'engagement' => ['form_id'],
            'exercise' => ['exercise_id'],
            'checklist' => ['checklist_id'],
            default => [],
        };
        foreach ($required as $key) {
            if (!isset($payload[$key]) || $payload[$key] === '') throw HttpException::unprocessable('فیلد ' . $key . ' برای بلوک ' . $type . ' الزامی است.');
        }
        if (in_array($type, ['heading', 'paragraph', 'quote'], true) && mb_strlen((string)$payload['text']) > 20000) throw HttpException::unprocessable('متن بلوک بیش از حد طولانی است.');
        if (in_array($type, ['rich_text', 'callout'], true) && mb_strlen((string)$payload['content']) > 50000) throw HttpException::unprocessable('متن بلوک بیش از حد طولانی است.');
        if (in_array($type, ['bullet_list', 'ordered_list'], true)) {
            if (!is_array($payload['items']) || count($payload['items']) > 100) throw HttpException::unprocessable('ساختار فهرست معتبر نیست.');
            foreach ($payload['items'] as $item) {
                if (!is_scalar($item) || mb_strlen((string)$item) > 1000) throw HttpException::unprocessable('هر مورد فهرست باید متن ساده و حداکثر ۱۰۰۰ نویسه باشد.');
            }
        }
        if ($type === 'link') {
            $url = trim((string)$payload['url']);
            $internal = str_starts_with($url, '/') && !str_starts_with($url, '//');
            if (mb_strlen((string)$payload['text']) > 500 || mb_strlen($url) > 2048
                || !(str_starts_with($url, 'https://') || $internal || str_starts_with($url, '#/'))) {
                throw HttpException::unprocessable('لینک باید HTTPS یا مسیر داخلی معتبر همراه مالی باشد.');
            }
        }
        if ($type === 'table') {
            $headers = $payload['headers'];
            $rows = $payload['rows'];
            if (!is_array($headers) || !is_array($rows) || count($headers) < 1 || count($headers) > 10 || count($rows) > 50) {
                throw HttpException::unprocessable('ساختار جدول معتبر نیست.');
            }
            foreach ($headers as $header) {
                if (!is_scalar($header) || trim((string)$header) === '' || mb_strlen((string)$header) > 120) {
                    throw HttpException::unprocessable('سرستون جدول باید متن ساده و حداکثر ۱۲۰ نویسه باشد.');
                }
            }
            foreach ($rows as $row) {
                if (!is_array($row) || count($row) !== count($headers)) throw HttpException::unprocessable('تعداد سلول‌های هر ردیف باید با تعداد سرستون‌ها برابر باشد.');
                foreach ($row as $cell) {
                    if (!is_scalar($cell) || mb_strlen((string)$cell) > 500) throw HttpException::unprocessable('هر سلول جدول باید متن ساده و حداکثر ۵۰۰ نویسه باشد.');
                }
            }
        }
        if (in_array($type, ['image', 'audio', 'video', 'file'], true)) {
            $st = Database::pdo()->prepare("SELECT id FROM media_assets WHERE id=? AND status='ready' AND media_type=?");
            $st->execute([(string)$payload['asset_id'], $type]);
            if (!$st->fetch()) throw HttpException::unprocessable('رسانه انتخاب‌شده وجود ندارد، آماده نیست یا نوع آن با بلوک سازگار نیست.');
        }
        if ($type === 'tool') {
            $st = Database::pdo()->prepare("SELECT id FROM tools WHERE id=? AND status='active'");
            $st->execute([(string)$payload['tool_id']]);
            if (!$st->fetch()) throw HttpException::unprocessable('ابزار انتخاب‌شده فعال نیست.');
        }
        if ($type === 'engagement') {
            $st = Database::pdo()->prepare("SELECT id FROM engagement_forms WHERE id=? AND status='published'");
            $st->execute([(string)$payload['form_id']]);
            if (!$st->fetch()) throw HttpException::unprocessable('فرم تعاملی باید پیش از اتصال منتشر شده باشد.');
        }
        if ($type === 'exercise') {
            $st = Database::pdo()->prepare("SELECT id FROM exercises WHERE id=? AND status='active'");
            $st->execute([(string)$payload['exercise_id']]);
            if (!$st->fetch()) throw HttpException::unprocessable('تمرین انتخاب‌شده فعال نیست.');
        }
        if ($type === 'checklist') {
            $st = Database::pdo()->prepare('SELECT id FROM checklists WHERE id=?');
            $st->execute([(string)$payload['checklist_id']]);
            if (!$st->fetch()) throw HttpException::unprocessable('چک‌لیست انتخاب‌شده یافت نشد.');
        }
    }

    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    private static function nullableDate(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        $date = strtotime((string)$value);
        if ($date === false) throw HttpException::unprocessable('تاریخ انتشار معتبر نیست.');
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s', $date)
            : gmdate('c', $date);
    }

    private static function audit(\PDO $pdo, string $actorId, string $event, string $type, string $id, array $summary): void
    {
        $pdo->prepare('INSERT INTO admin_audit_events (id,actor_user_id,event_key,target_type,target_id,after_summary,created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([Uuid::v4(), $actorId, $event, $type, $id, json_encode($summary, JSON_UNESCAPED_UNICODE), self::now()]);
    }
}
