<?php

declare(strict_types=1);

require __DIR__ . '/../backend/src/bootstrap.php';

use HamrahMali\Core\Database;
use HamrahMali\Database\MigrationRunner;
use HamrahMali\Database\Schema;
use HamrahMali\Core\Uuid;
use HamrahMali\Modules\Engagement\EngagementService;
use HamrahMali\Modules\Learning\LearningAdminService;
use HamrahMali\Modules\Learning\LearningService;
use HamrahMali\Modules\Notifications\NotificationCampaignService;
use HamrahMali\Modules\Notifications\NotificationService;

$_ENV['DB_DRIVER'] = 'mysql';
$_ENV['DB_HOST'] = getenv('DB_HOST') ?: '127.0.0.1';
$_ENV['DB_PORT'] = getenv('DB_PORT') ?: '3306';
$_ENV['DB_NAME'] = getenv('DB_NAME') ?: 'hamrah_mali_test';
$_ENV['DB_USER'] = getenv('DB_USER') ?: 'root';
$_ENV['DB_PASS'] = getenv('DB_PASS') ?: 'root';

$pdo = Database::pdo();
Schema::create($pdo);

$secondRun = MigrationRunner::migrate($pdo);
if ($secondRun !== []) {
    throw new RuntimeException('Migration runner was not idempotent on MySQL.');
}

LearningService::ensureDefaultPath();
$pathId = 'f1000000-0000-4000-8000-000000000001';
$count = $pdo->prepare('SELECT COUNT(*) FROM lessons l JOIN learning_modules m ON m.id=l.module_id WHERE m.learning_path_id=?');
$count->execute([$pathId]);
if ((int)$count->fetchColumn() !== 6) {
    throw new RuntimeException('Default six-lesson path was not created correctly on MySQL.');
}

$pledgeTable = $pdo->query("SHOW TABLES LIKE 'financial_pledge_acceptances'")->fetchColumn();
if (!$pledgeTable) {
    throw new RuntimeException('Financial pledge acceptance migration did not run on MySQL.');
}
$tokenTable = $pdo->query("SHOW TABLES LIKE 'media_access_tokens'")->fetchColumn();
if (!$tokenTable) {
    throw new RuntimeException('Media access token migration did not run on MySQL.');
}

// کاربر آزمایشی برای بررسی تعامل واقعی ماژول‌ها روی MySQL.
$userId = Uuid::v4();
$now = gmdate('Y-m-d H:i:s');
$pdo->prepare('INSERT INTO users (id,mobile,password_hash,display_name,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
    ->execute([$userId, '09129990001', 'test-hash', 'MySQL Integration', 'active', $now, $now]);

$primaryLessons = $pdo->prepare("SELECT l.id FROM lessons l JOIN learning_modules m ON m.id=l.module_id
    WHERE m.learning_path_id=? AND l.status='published' ORDER BY m.sort_order,l.sort_order,l.created_at,l.id");
$primaryLessons->execute([$pathId]);
$seededLessons = $primaryLessons->fetchAll(\PDO::FETCH_COLUMN);
if (count($seededLessons) !== 6 || !LearningService::accessForLesson($userId, (string)$seededLessons[0])['allowed']) {
    throw new RuntimeException('Primary lesson access evaluation failed on MySQL.');
}
if (LearningService::accessForLesson($userId, (string)$seededLessons[1])['allowed']) {
    throw new RuntimeException('Sequential lesson lock was not enforced on MySQL.');
}

// مسیر تکمیلی باید مستقل باشد و مدیریت محتوا/نسخه‌بندی روی MySQL کار کند.
$path = LearningAdminService::savePath([
    'title' => 'مسیر تکمیلی MySQL',
    'description' => 'آزمون یکپارچگی MySQL',
    'status' => 'published',
    'is_primary' => false,
    'sort_order' => 10,
], $userId);
$module = LearningAdminService::saveModule([
    'learning_path_id' => $path['id'],
    'title' => 'بخش تکمیلی',
    'status' => 'published',
    'sort_order' => 1,
], $userId);
$lesson = LearningAdminService::saveLesson([
    'module_id' => $module['id'],
    'title' => 'درس آزمایشی MySQL',
    'summary' => 'تست ذخیره و انتشار درس',
    'status' => 'draft',
    'sort_order' => 1,
], $userId);
LearningAdminService::saveBlocks($lesson['id'], [
    ['block_type' => 'rich_text', 'payload' => ['content' => 'متن **آزمایشی**']],
    ['block_type' => 'table', 'payload' => ['headers' => ['ماه', 'مبلغ'], 'rows' => [['مهر', '۱۰۰']]]],
    ['block_type' => 'checkbox_list', 'payload' => ['items' => ['پذیرش بند اول', 'پذیرش بند دوم']]],
], $userId);
LearningAdminService::publishLesson($lesson['id'], $userId);
$lessonAccess = LearningService::accessForLesson($userId, $lesson['id']);
if (!$lessonAccess['allowed']) {
    $statusCheck = $pdo->prepare('SELECT l.status,m.status AS module_status,p.status AS path_status,p.is_primary,l.release_at FROM lessons l JOIN learning_modules m ON m.id=l.module_id JOIN learning_paths p ON p.id=m.learning_path_id WHERE l.id=?');
    $statusCheck->execute([$lesson['id']]);
    throw new RuntimeException('Supplementary lesson access failed: ' . json_encode(['access' => $lessonAccess, 'status' => $statusCheck->fetch()], JSON_UNESCAPED_UNICODE));
}
$detail = LearningService::lessonDetail($lesson['id'], $userId);
if (count($detail['content_blocks'] ?? []) !== 3 || ($detail['content_blocks'][2]['block_type'] ?? '') !== 'checkbox_list') {
    throw new RuntimeException('Lesson content blocks could not be read after MySQL publish.');
}
// موتور Engagement: انتشار فرم، ثبت پاسخ، گزارش و نسخه.
$form = EngagementService::saveForm([
    'title' => 'نظرسنجی MySQL',
    'form_type' => 'survey',
    'questions' => [[
        'question_type' => 'rating',
        'prompt' => 'کیفیت این تجربه را ارزیابی کنید.',
        'is_required' => true,
    ]],
], $userId);
EngagementService::publishForm($form['id'], $userId);
$publicForm = EngagementService::publicForm($form['id']);
$answer = EngagementService::submit($form['id'], $userId, [
    ['question_id' => $publicForm['questions'][0]['id'], 'numeric_value' => 5],
]);
$report = EngagementService::report($form['id']);
if (empty($answer['submission_id']) || (int)($report['summary']['total'] ?? 0) !== 1) {
    throw new RuntimeException('Engagement submit/report failed on MySQL.');
}

// کمپین اعلان با فرم متصل و ثبت تحویل.
$campaign = NotificationCampaignService::broadcast([
    'target' => 'all',
    'title' => 'اعلان آزمایشی MySQL',
    'body' => 'این اعلان برای تست تحویل ارسال شده است.',
    'engagement_form_id' => $form['id'],
], $userId);
$notifications = NotificationService::listForUser($userId);
if ((int)$campaign['sent'] !== 1 || count($notifications) !== 1) {
    throw new RuntimeException('Notification campaign delivery failed on MySQL.');
}

echo "MySQL schema, migrations, Learning, Engagement and Notifications integration smoke test passed.\\n";
