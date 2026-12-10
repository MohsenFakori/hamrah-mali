<?php

declare(strict_types=1);

namespace HamrahMali\Database\Migrations;

use PDO;

/** پیمان رشد مالی: تنظیمات جاری + تنها آخرین زمان پذیرش هر کاربر. */
final class FinancialPledgeV4
{
    public static function up(PDO $pdo, string $driver): void
    {
        $id = $driver === 'sqlite' ? 'TEXT' : 'CHAR(36)';
        $ts = $driver === 'sqlite' ? 'TEXT' : 'DATETIME(6)';
        $pdo->exec("CREATE TABLE IF NOT EXISTS financial_pledge_acceptances (
            user_id {$id} PRIMARY KEY,
            accepted_at {$ts} NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $keyColumn = $driver === 'mysql' ? '`key`' : '"key"';
        $defaults = [
            'financial_pledge_title' => 'پیمان رشد مالی',
            'financial_pledge_text' => "من متعهد می‌شوم:\n۱. مسئولیت تصمیم‌های مالی خود را در حد اختیار و توانم بپذیرم.\n۲. واقعیت مالی خود را بدون انکار و سرزنش بررسی کنم.\n۳. برای آینده مالی خود برنامه‌ریزی کنم و از تصمیم‌های صرفاً هیجانی بپرهیزم.\n۴. حریم خصوصی اطلاعات مالی خود و دیگران را حفظ کنم.\n۵. آموخته‌ها را تا حد امکان به اقدام عملی تبدیل کنم.\n۶. مسیر رشد مالی متناسب با شرایط و اولویت‌های خودم را انتخاب کنم.\n۷. پیش از تصمیم‌گیری، ریسک‌ها و پیامدهای احتمالی را بررسی کنم.\n۸. مسیرم را به‌طور منظم ارزیابی و در صورت نیاز بازنگری کنم.\n\nاین پیمان، تعهدی آموزشی و شخصی است و نتیجه مالی مشخصی را تضمین نمی‌کند.",
            'financial_pledge_renewal_days' => '365',
        ];
        $select = $pdo->prepare("SELECT value FROM system_settings WHERE {$keyColumn}=?");
        $insert = $pdo->prepare("INSERT INTO system_settings ({$keyColumn}, value, schema_version, updated_at) VALUES (?,?,1,?)");
        foreach ($defaults as $key => $value) {
            $select->execute([$key]);
            if ($select->fetchColumn() === false) {
                $insert->execute([$key, $value, $driver === 'mysql' ? gmdate('Y-m-d H:i:s') : gmdate('c')]);
            }
        }
    }
}
