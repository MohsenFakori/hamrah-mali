<?php

declare(strict_types=1);

/**
 * seed.php — seedهای idempotent (PRD 10.2)
 * اجرای تکراری امن است؛ همه موجودیت‌های پایه محصول را می‌سازد.
 */

require __DIR__ . '/../../src/bootstrap.php';

use HamrahMali\Core\Database;
use HamrahMali\Database\Schema;
use HamrahMali\Core\Uuid;
use HamrahMali\Modules\Access\RbacService;
use HamrahMali\Modules\Pyramid\PyramidService;
use HamrahMali\Modules\Learning\LearningService;
use HamrahMali\Modules\Notifications\NotificationService;

$driver = $_ENV['DB_DRIVER'] ?? 'sqlite';
$pdo = Database::pdo();

// ۱) شِما
Schema::create($pdo, $driver === 'mysql' ? 'mysql' : 'sqlite');
echo "schema created ({$driver})\n";

// ۲) ارزها — PRD 9.3: نسخه اول عمدتاً تومان؛ IRR واحد ذخیره
$currencies = [
    ['IRR', 'ریال ایران', 0, '﷼'],
    ['USD', 'دلار آمریکا', 2, '$'],
    ['EUR', 'یورو', 2, '€'],
    ['AED', 'درهم امارات', 2, 'د'],
    ['TRY', 'لیر ترکیه', 2, '₺'],
    ['GBP', 'پوند انگلستان', 2, '£'],
];
foreach ($currencies as [$code, $name, $minor, $symbol]) {
    $st = $pdo->prepare('SELECT code FROM currencies WHERE code=?');
    $st->execute([$code]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO currencies (code, name, minor_unit, symbol, is_active, sort_order) VALUES (?,?,?,?,1,?)')
            ->execute([$code, $name, $minor, $symbol, count($currencies) - array_search($code, array_column($currencies, 0))]);
    }
}

// ۳) دسته‌های هزینه پیش‌فرض — مبنای UI Kit؛ essential مطابق واژه‌نامه (PRD 12)
$expenseCats = [
    ['housing', 'مسکن', 1, 'house', 'brand'],
    ['food', 'خوراک', 1, 'shopping-basket', 'success'],
    ['health', 'سلامت', 1, 'heart-pulse', 'danger'],
    ['transport', 'حمل‌ونقل', 1, 'car', 'cyan'],
    ['utilities', 'قبوض', 1, 'receipt', 'warning'],
    ['insurance', 'بیمه', 0, 'shield', 'brand'],
    ['education', 'آموزش', 0, 'graduation-cap', 'violet'],
    ['leisure', 'تفریح', 0, 'coffee', 'cta'],
    ['other_expense', 'سایر', 0, 'more-horizontal', 'muted'],
];
foreach ($expenseCats as $i => [$code, $name, $essential, $icon, $color]) {
    $st = $pdo->prepare('SELECT id FROM expense_categories WHERE code=?');
    $st->execute([$code]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO expense_categories (id, name, code, is_active, sort_order, is_essential, is_system) VALUES (?,?,?,1,?,?,1)')
            ->execute([Uuid::v4(), $name, $code, $i, $essential]);
    }
}
$incomeCats = [
    ['salary', 'حقوق و دستمزد'],
    ['business', 'درآمد کسب‌وکار'],
    ['freelance', 'پروژه/فریلنس'],
    ['rent_income', 'درآمد اجاره'],
    ['investment_income', 'درآمد سرمایه‌گذاری'],
    ['other_income', 'سایر درآمد'],
];
foreach ($incomeCats as $i => [$code, $name]) {
    $st = $pdo->prepare('SELECT id FROM income_categories WHERE code=?');
    $st->execute([$code]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO income_categories (id, name, code, is_active, sort_order, is_system) VALUES (?,?,?,1,?,1)')
            ->execute([Uuid::v4(), $name, $code, $i]);
    }
}

// ۴) دسته‌های دارایی — مطابق UI Kit
$assetCats = [
    ['cash_deposit', 'نقد و سپرده', 'high', 1, 'banknote', 'success'],
    ['gold_currency', 'طلا و ارز', 'medium', 1, 'coins', 'warning'],
    ['real_estate', 'املاک', 'low', 0, 'house', 'brand'],
    ['vehicle', 'خودرو', 'low', 0, 'car-front', 'cyan'],
    ['securities', 'سهام و صندوق', 'medium', 0, 'chart-no-axes-combined', 'violet'],
    ['business_asset', 'کسب‌وکار', 'low', 0, 'briefcase-business', 'cta'],
    ['valuables', 'دارایی ارزشمند', 'low', 0, 'gem', 'violet'],
    ['other_asset', 'سایر', 'low', 0, 'ellipsis', 'muted'],
];
foreach ($assetCats as $i => [$code, $name, $liq, $emerg, $icon, $color]) {
    $st = $pdo->prepare('SELECT id FROM asset_categories WHERE code=?');
    $st->execute([$code]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO asset_categories (id, code, name, default_liquidity_class, is_emergency_eligible, is_active, sort_order) VALUES (?,?,?,?,?,1,?)')
            ->execute([Uuid::v4(), $code, $name, $liq, $emerg, $i]);
    }
}

// ۵) RBAC نقش‌ها/مجوزها
RbacService::seedRoles();
echo "roles seeded\n";

// ۶) پلن‌ها — PRD 6.13: زیرساخت؛ بدون پرداخت
$plans = [
    ['free', 'رایگان', 'دسترسی پایه', 0],
    ['plus', 'همراه پلاس', 'امکانات کامل نسخه اول', 1],
];
foreach ($plans as $i => [$code, $name, $desc, $order]) {
    $st = $pdo->prepare('SELECT id FROM plans WHERE code=?');
    $st->execute([$code]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO plans (id, code, name, description, is_active, sort_order, created_at, updated_at) VALUES (?,?,?,?,1,?,?,?)')
            ->execute([Uuid::v4(), $code, $name, $desc, $order, gmdate('c'), gmdate('c')]);
    }
}

// ۷) سطح‌ها و قواعد هرم نسخه ۱
PyramidService::seed();
echo "pyramid seeded\n";

// ۸) مسیر آموزش پنج جلسه
LearningService::seedFiveSessions();
echo "learning seeded\n";

// ۹) قوالب اعلان + policy
NotificationService::seedTemplates();
echo "notification templates seeded\n";

// ۱۰) مدیر اولیه — فرایند امن (PRD فاز ۱۹-۵)
$adminMobile = $_ENV['ADMIN_MOBILE'] ?? '09120000000';
$adminPassword = $_ENV['ADMIN_PASSWORD'] ?? 'Admin@12345';
$st = $pdo->prepare('SELECT id FROM users WHERE mobile=?');
$st->execute([$adminMobile]);
$adminId = null;
if (!$st->fetch()) {
    $adminId = Uuid::v4();
    $pdo->prepare('INSERT INTO users (id, mobile, password_hash, display_name, status, mobile_verified_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$adminId, $adminMobile, password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 12]), 'مدیر همراه مالی', 'active', gmdate('c'), gmdate('c'), gmdate('c')]);
    RbacService::assignRole($adminId, 'super_admin');
    $free = $pdo->query("SELECT id FROM plans WHERE code='free'")->fetch();
    $pdo->prepare('INSERT INTO subscriptions (id, user_id, plan_id, status, starts_at, source, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([Uuid::v4(), $adminId, $free['id'], 'active', gmdate('c'), 'system', gmdate('c'), gmdate('c')]);
    echo "admin created: {$adminMobile} (رمز از ADMIN_PASSWORD env)\n";
}

// ۱۱) کاربر نمونه برای دمو داخلی
$demoMobile = '09121111111';
$st = $pdo->prepare('SELECT id FROM users WHERE mobile=?');
$st->execute([$demoMobile]);
if (!$st->fetch()) {
    $demoId = Uuid::v4();
    $pdo->prepare('INSERT INTO users (id, mobile, password_hash, display_name, status, mobile_verified_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$demoId, $demoMobile, password_hash('Demo@12345', PASSWORD_BCRYPT, ['cost' => 12]), 'کاربر نمونه', 'active', gmdate('c'), gmdate('c'), gmdate('c')]);
    $free = $pdo->query("SELECT id FROM plans WHERE code='free'")->fetch();
    $pdo->prepare('INSERT INTO subscriptions (id, user_id, plan_id, status, starts_at, source, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([Uuid::v4(), $demoId, $free['id'], 'active', gmdate('c'), 'system', gmdate('c'), gmdate('c')]);
    echo "demo user created: {$demoMobile} / Demo@12345\n";
}

// ۱۲) feature flags اولیه
$flags = [
    ['pyramid_level_7', 'سطح اختیاری هفتم هرم', 0],
    ['reports.forecast', 'پیش‌بینی سناریویی', 1],
];
foreach ($flags as [$key, $desc, $on]) {
    $st = $pdo->prepare('SELECT id FROM feature_flags WHERE key=?');
    $st->execute([$key]);
    if (!$st->fetch()) {
        $pdo->prepare('INSERT INTO feature_flags (id, key, description, is_enabled, environment, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([Uuid::v4(), $key, $desc, $on, 'all', gmdate('c'), gmdate('c')]);
    }
}

// ۱۳) نرخ ارز دستی اولیه — قابل تغییر از پنل (PRD فاز ۱۴)
$rates = [['USD', 800000.0], ['EUR', 920000.0], ['AED', 217000.0], ['TRY', 23000.0], ['GBP', 1060000.0]];
foreach ($rates as [$base, $rate]) {
    $st = $pdo->prepare('SELECT COUNT(*) c FROM exchange_rates WHERE base_currency=?');
    $st->execute([$base]);
    if ((int)$st->fetch()['c'] === 0) {
        $pdo->prepare('INSERT INTO exchange_rates (id, base_currency, quote_currency, rate, effective_at, source_type, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([Uuid::v4(), $base, 'IRR', $rate, gmdate('c'), 'manual', gmdate('c')]);
    }
}

echo "seed complete\n";
