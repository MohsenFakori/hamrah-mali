<?php
declare(strict_types=1);
/** زمان‌بندی ثابت اعلان‌ها — PRD 6.11/فاز ۱۵ (بدون گزارش دوره‌ای هفتگی/ماهانه) */
require __DIR__ . '/../backend/src/bootstrap.php';
use HamrahMali\Core\Database; use HamrahMali\Modules\Notifications\NotificationService;
$pdo = Database::pdo();
// یادآوری هدف‌های با مهلت نزدیک (۷ روز)
$rows = $pdo->query("SELECT user_id, title, target_date FROM financial_goals WHERE deleted_at IS NULL AND status='active' AND target_date IS NOT NULL AND target_date <= date('now','+7 days')")->fetchAll();
foreach ($rows as $g) {
    NotificationService::notifyInApp($g['user_id'], 'goal.deadline_approaching', ['title' => $g['title'], 'days' => 7]);
}
echo date('c'), ' notify_cron: ', count($rows), " reminders\n";
