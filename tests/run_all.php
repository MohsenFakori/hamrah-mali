<?php
declare(strict_types=1);
/** فاز ۱۸ — تست جامع: unit دامنه + integration HTTP + sync + RBAC (PRD 10.3) */
require __DIR__ . '/../backend/src/bootstrap.php';

use HamrahMali\Modules\Finance\EmergencyFundCalculator;
use HamrahMali\Modules\Finance\DebtRiskEvaluator;
use HamrahMali\Modules\Finance\NetWorthCalculator;
use HamrahMali\Modules\Pyramid\RuleEngine;
use HamrahMali\Modules\Pyramid\PyramidService;
use HamrahMali\Core\Database;
use HamrahMali\Database\Schema;

$pass = 0; $fail = 0; $failures = [];
function check(string $name, bool $cond): void {
    global $pass, $fail, $failures;
    if ($cond) { $pass++; echo "  ✔ ", $name, "\n"; }
    else { $fail++; $failures[] = $name; echo "  ✘ ", $name, "\n"; }
}

// ————— ۱. واحد: EmergencyFundCalculator (فاز ۸) —————
echo "UNIT: EmergencyFundCalculator\n";
$ef = new EmergencyFundCalculator();
$r = $ef->evaluate(1_000_000, [['amount' => 2_500_000, 'is_emergency_eligible' => true]]);
check('حداقل ۳ ماهه = ۳×هزینه', $r['minimum_target_amount'] === 3_000_000);
check('مطلوب ۶ ماهه = ۶×هزینه', $r['recommended_target_amount'] === 6_000_000);
check('پوشش ۲٫۵ ماه', $r['months_covered_x100'] === 250);
check('کسری تا حداقل', $r['gap_to_minimum'] === 500_000);
check('وضعیت در حال ساخت', $r['status'] === 'building');
$r2 = $ef->evaluate(1_000_000, [['amount' => 6_000_000, 'is_emergency_eligible' => true]]);
check('رسیدن به مطلوب', $r2['status'] === 'achieved_recommended');
$r3 = $ef->evaluate(1_000_000, [['amount' => 500_000, 'is_emergency_eligible' => false]]);
check('منبع غیرواجد شرایط شمرده نمی‌شود', $r3['eligible_amount'] === 0);
$steps = $ef->suggestSmallSteps(1_000_000, 0);
check('هدف‌های کوچک برای کم‌منبع', count($steps) >= 2);

// ————— ۲. واحد: DebtRiskEvaluator چندمعیاره (فاز ۸) —————
echo "UNIT: DebtRiskEvaluator\n";
$dr = new DebtRiskEvaluator();
$risk = $dr->evaluate([
    ['remaining' => 600_000_000, 'installment' => 50_000_000, 'rate' => 25.0, 'is_overdue' => false],
], 50_000_000);
check('بدهی با فشار قسط بالا مشکل‌ساز', $risk['is_problem'] === true);
check('چند سیگنال', count($risk['signals']) >= 2);
$risk2 = $dr->evaluate([['remaining' => 10_000_000, 'installment' => 1_000_000, 'rate' => 5.0, 'is_overdue' => false]], 100_000_000);
check('بدهی سبک مشکل‌ساز نیست', $risk2['is_problem'] === false);
$risk3 = $dr->evaluate([['remaining' => 10_000_000, 'installment' => 0, 'rate' => null, 'is_overdue' => true]], 100_000_000);
check('تأخیر به‌تنهایی مشکل‌ساز (معیار چندگانه)', $risk3['is_problem'] === true);

// ————— ۳. واحد: NetWorthCalculator (فاز ۶) —————
echo "UNIT: NetWorthCalculator\n";
$nw = new NetWorthCalculator();
$r = $nw->evaluate(
    [['id' => 'a1', 'current_balance' => 100, 'currency' => 'IRR']],
    [['id' => 'x1', 'current_total_value' => 200, 'currency' => 'IRR']],
    [['id' => 'l1', 'remaining_amount' => 50]],
);
check('ارزش خالص = ۱۰۰+۲۰۰−۵۰', $r['net_worth'] === 250);
$r = $nw->evaluate(
    [['id' => 'a1', 'current_balance' => 100, 'currency' => 'IRR']],
    [['id' => 'x1', 'current_total_value' => 200, 'currency' => 'USD']],
    [['id' => 'l1', 'remaining_amount' => 50]],
    ['USD' => 800_000],
);
check('تبدیل ارز با نرخ دستی', $r['net_worth'] === 160_000_050);
$r = $nw->evaluate([], [['id' => 'x1', 'current_total_value' => 200, 'currency' => 'EUR']], [], []);
check('ارز بدون نرخ → صفر فرض نمی‌شود', $r['net_worth'] === 0 && count($r['unrated_currencies']) === 1);

// ————— ۴. واحد: RuleEngine DSL (فاز ۹) —————
echo "UNIT: RuleEngine\n";
$re = new RuleEngine();
$expr = ['all' => [
    ['metric' => 'net_cashflow', 'op' => '>', 'value' => 0],
    ['any' => [['metric' => 'problem_debt', 'op' => '==', 'value' => false]]],
]];
check('pass صحیح', $re->evaluateExpression($expr, ['net_cashflow' => 5, 'problem_debt' => false])['status'] === 'pass');
check('fail صحیح', $re->evaluateExpression($expr, ['net_cashflow' => -5, 'problem_debt' => false])['status'] === 'fail');
check('metric غایب → unknown (داده ناکافی)', $re->evaluateExpression($expr, ['problem_debt' => false])['status'] === 'unknown');
try { $re->evaluateExpression(['metric' => 'hack; DROP', 'op' => '==', 'value' => 1], []); check('metric نامعتبر رد', false); }
catch (\Throwable) { check('metric نامعتبر رد می‌شود', true); }
try { $re->evaluateExpression(['metric' => 'eval', 'op' => 'RUN', 'value' => 1], []); check('op نامعتبر رد', false); }
catch (\Throwable) { check('عملگر نامعتبر رد می‌شود', true); }
check('validateSchema درست', $re->validateSchema($expr) === true);
check('validateSchema غلط', $re->validateSchema(['metric' => 'x']) === false);

// ————— ۵. integration: DB درست + هرم —————
echo "INTEGRATION: DB + Pyramid (SQLite)\n";
$_ENV['DB_SQLITE_PATH'] = __DIR__ . '/../backend/storage/test.sqlite';
@unlink($_ENV['DB_SQLITE_PATH']);
$pdo = Database::pdo();
Schema::create($pdo, 'sqlite');
$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
check('۴۰+ جدول ساخته شد', count($tables) >= 40);
check('جداول موتور آموزش/تعامل ساخته شدند', in_array('engagement_forms', $tables, true) && in_array('learning_content_blocks', $tables, true) && in_array('notification_campaigns', $tables, true));
$migrationAgain = HamrahMali\Database\MigrationRunner::migrate($pdo, 'sqlite');
check('اجرای مجدد migration بدون تغییر و خطا', count($migrationAgain) === 0);
check('جدول sync_changes هست', in_array('sync_changes', $tables, true));
check('جدول tombstone soft-delete (deleted_at) در financial_periods', str_contains((string)$pdo->query("SELECT sql FROM sqlite_master WHERE name='financial_periods'")->fetchColumn(), 'deleted_at'));

PyramidService::seed();
$pyr = new PyramidService();
$levels = $pyr->levels();
check('هفت سطح هرم', count($levels) === 7);
check('عناوین مطابق PRD 6.8', $levels[0]['name'] === 'بی‌درآمدی' && $levels[5]['name'] === 'آزادی مالی' && $levels[6]['name'] === 'فراتر از آزادی مالی');

// کاربر تست + ارزیابی sufficient/insufficient
$uid = HamrahMali\Core\Uuid::v4();
$pdo->prepare('INSERT INTO users (id, mobile, password_hash, display_name, status, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
    ->execute([$uid, '09150000001', 'x', 'تست', 'active', gmdate('c'), gmdate('c')]);
$insufficient = $pyr->assess($uid, 'user_requested');
check('بدون داده → insufficient (سطح نامشخص)', $insufficient['confidence'] === 'insufficient' && $insufficient['current_level'] === null);

// ثبت جریان مثبت بدون بدهی → توانایی مالی (۳)
$periodId = HamrahMali\Core\Uuid::v4();
$pdo->prepare('INSERT INTO financial_periods (id, user_id, period_key, starts_on, ends_on, status, version, created_at, updated_at) VALUES (?,?,?,?,?,?,1,?,?)')
    ->execute([$periodId, $uid, '2026-11', '2026-11-01', '2026-11-30', 'open', gmdate('c'), gmdate('c')]);
$pdo->prepare('INSERT INTO monthly_cash_flows (id, user_id, financial_period_id, income_total, expense_total, essential_expense_total, currency_code, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
    ->execute([HamrahMali\Core\Uuid::v4(), $uid, $periodId, 500_000_000, 400_000_000, 300_000_000, 'IRR', 1, gmdate('c'), gmdate('c')]);
$res = $pyr->assess($uid, 'user_requested');
check('جریان مثبت بدون بدهی → سطح ۳ توانایی مالی', $res['current_level_order'] === 3 && $res['current_level']['name'] === 'توانایی مالی');
check('confident sufficient', $res['confidence'] === 'sufficient');
check('تاریخچه ثبت شد', count($pyr->historyForUser($uid)) === 1);

// حساب واجد شرایط → پوشش ۱ ماه → هنوز سطح ۳ (چون <۳)
$pdo->prepare('INSERT INTO accounts (id, user_id, name, account_type, currency_code, current_balance, is_active, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
    ->execute([HamrahMali\Core\Uuid::v4(), $uid, 'نقد', 'cash', 'IRR', 300_000_000, 1, 1, gmdate('c'), gmdate('c')]);
$res = $pyr->assess($uid, 'user_requested');
check('پوشش ۱ ماه → هنوز سطح ۳ (امنیت نیازمند ۳ ماه)', $res['current_level_order'] === 3);

// حساب ۹۰۰م → پوشش ۳ ماه → سطح ۴ امنیت مالی
$pdo->prepare('UPDATE accounts SET current_balance=900000000 WHERE user_id=?')->execute([$uid]);
$res = $pyr->assess($uid, 'user_requested');
check('پوشش ۳ ماه → سطح ۴ امنیت مالی', $res['current_level_order'] === 4);

// بدهی مشکل‌ساز → بازگشت به سطح پایین‌تر در ارزیابی بعدی (قواعد pass متوالی)
$pdo->prepare('INSERT INTO liabilities (id, user_id, liability_type, name, remaining_amount, installment_amount, interest_rate, status, is_overdue, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,?,?)')
    ->execute([HamrahMali\Core\Uuid::v4(), $uid, 'loan', 'وام سنگین', 600_000_000, 250_000_000, 25.0, 'open', 0, gmdate('c'), gmdate('c')]);
$res = $pyr->assess($uid, 'user_requested');
check('بدهی مشکل‌ساز → فشار بر سطح', $res['current_level_order'] < 4);

// ————— ۶. integration HTTP: سرور داخلی —————
echo "INTEGRATION: HTTP API\n";
$base = 'http://127.0.0.1:8089';
$cmd = sprintf('php -S 127.0.0.1:8089 -t %s %s > /dev/null 2>&1 & echo $!', escapeshellarg(dirname(__DIR__) . '/backend/public'), escapeshellarg(dirname(__DIR__) . '/backend/public/index.php'));
// اگر php در PATH نیست از همین فرایند استفاده می‌کنیم — تست از طریق Kernel مستقیم:
$req = new HamrahMali\Core\Request('GET', '/api/v1/health', [], [], [], []);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('health 200', $resp->status() === 200);
check('health body ok', str_contains($resp->body(), '"api":"up"'));

// auth round-trip از طریق Kernel (معادل HTTP)
$mobile = '09150000009';
$req = new HamrahMali\Core\Request('POST', '/api/v1/auth/register', [], ['mobile' => $mobile, 'password' => 'Test@12345'], [], ['content-type' => 'application/json']);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('ثبت‌نام موفق', $resp->status() === 200);
$req = new HamrahMali\Core\Request('POST', '/api/v1/auth/login', [], ['mobile' => $mobile, 'password' => 'Test@12345'], [], ['content-type' => 'application/json']);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$loginData = json_decode($resp->body(), true)['data'] ?? null;
check('ورود موفق + توکن', ($loginData['token'] ?? null) !== null);
$token = $loginData['token'];

$authHeaders = ['content-type' => 'application/json', 'authorization' => 'Bearer ' . $token];

// پیمان مستقل: دسترسی محصول تا پذیرش اولیه مسدود است و فقط آخرین زمان نگهداری می‌شود.
$req = new HamrahMali\Core\Request('GET', '/api/v1/pledge', [], [], [], $authHeaders);
$pledgeStatus = (new HamrahMali\Core\Kernel())->handle($req);
$pledgeData = json_decode($pledgeStatus->body(), true)['data'] ?? [];
check('پیمان برای کاربر جدید الزامی است', $pledgeStatus->status() === 200 && ($pledgeData['needs_acceptance'] ?? false) === true);
$req = new HamrahMali\Core\Request('GET', '/api/v1/finance/snapshot', [], [], [], $authHeaders);
$blockedFinance = (new HamrahMali\Core\Kernel())->handle($req);
check('تا پیش از پذیرش پیمان API مالی مسدود است', $blockedFinance->status() === 403 && (json_decode($blockedFinance->body(), true)['error']['details']['reason'] ?? '') === 'pledge_required');
$req = new HamrahMali\Core\Request('POST', '/api/v1/pledge/accept', [], [], [], $authHeaders);
$pledgeAccepted = (new HamrahMali\Core\Kernel())->handle($req);
$acceptedAt = json_decode($pledgeAccepted->body(), true)['data']['accepted_at'] ?? null;
$pledgeColumns = $pdo->query('PRAGMA table_info(financial_pledge_acceptances)')->fetchAll();
check('پذیرش پیمان فقط زمان پذیرش را برمی‌گرداند', $pledgeAccepted->status() === 200 && $acceptedAt !== null && count($pledgeColumns) === 2);
$req = new HamrahMali\Core\Request('GET', '/api/v1/pledge', [], [], [], $authHeaders);
$pledgeStatusAfter = (new HamrahMali\Core\Kernel())->handle($req);
check('پس از پذیرش، پیمان دیگر مانع دسترسی نیست', $pledgeStatusAfter->status() === 200 && (json_decode($pledgeStatusAfter->body(), true)['data']['needs_acceptance'] ?? true) === false);

$pdo->prepare('UPDATE system_settings SET value=? WHERE "key"=?')->execute(['1', 'financial_pledge_renewal_days']);
$pdo->prepare('UPDATE financial_pledge_acceptances SET accepted_at=? WHERE user_id=?')->execute([gmdate('c', time() - 2 * 86400), $loginData['user']['id']]);
$req = new HamrahMali\\Core\\Request('GET', '/api/v1/finance/snapshot', [], [], [], $authHeaders);
$renewalBlocked = (new HamrahMali\\Core\\Kernel())->handle($req);
check('پس از پایان دوره تجدید، دسترسی دوباره به پیمان هدایت می‌شود', $renewalBlocked->status() === 403 && (json_decode($renewalBlocked->body(), true)['error']['details']['reason'] ?? '') === 'pledge_required');
$req = new HamrahMali\\Core\\Request('POST', '/api/v1/pledge/accept', [], [], [], $authHeaders);
$renewedPledge = (new HamrahMali\\Core\\Kernel())->handle($req);
check('تأیید مجدد فقط تاریخ آخر را به‌روزرسانی می‌کند', $renewedPledge->status() === 200 && (json_decode($renewedPledge->body(), true)['data']['accepted_at'] ?? null) !== null);
$pdo->prepare('UPDATE system_settings SET value=? WHERE "key"=?')->execute(['365', 'financial_pledge_renewal_days']);
$req = new HamrahMali\Core\Request('POST', '/api/v1/finance/cash-flow', [], ['period_key' => '2026-10', 'income_total' => '500000000', 'expense_total' => '450000000', 'essential_expense_total' => '300000000'], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('ثبت جریان نقدی', $resp->status() === 200);

$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/paths', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$initialPaths = json_decode($resp->body(), true)['data'] ?? [];
$primaryPath = array_values(array_filter($initialPaths, static fn($path) => (int)$path['is_primary'] === 1))[0] ?? null;
$initialLessons = $primaryPath ? array_merge(...array_map(static fn($module) => $module['lessons'] ?? [], $primaryPath['modules'] ?? [])) : [];
check('ایجاد خودکار مسیر اصلی شش‌درسی شامل درس صفر', $resp->status() === 200 && count($initialLessons) === 6 && ($initialLessons[0]['title'] ?? '') === 'ذهنیت و مقدمات');
check('درس دوم مسیر اولیه تا تکمیل درس اول قفل است', count($initialLessons) === 6 && !empty($initialLessons[1]['locked']));


// RBAC: کاربر عادی نباید به پنل مدیریت دسترسی داشته باشد
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/dashboard', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('RBAC: کاربر عادی 403', $resp->status() === 403);
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/learning/paths', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('RBAC: کاربر عادی به مدیریت آموزش دسترسی ندارد', $resp->status() === 403);
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/engagement/forms', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('RBAC: کاربر عادی به مدیریت فرم‌ها دسترسی ندارد', $resp->status() === 403);

// یک حساب واحد می‌تواند هم‌زمان مجوز کاربری و مدیریتی داشته باشد.
$adminRoleId = HamrahMali\Core\Uuid::v4();
$adminRoleCode = 'test_workspace_admin';
$pdo->prepare('INSERT INTO roles (id, code, name, description, scope, is_system, created_at, updated_at) VALUES (?,?,?,?,?,0,?,?)')
    ->execute([$adminRoleId, $adminRoleCode, 'مدیر آزمایشی', 'نقش تست محیط مشترک', 'global', gmdate('c'), gmdate('c')]);
foreach (['admin.dashboard.view', 'admin.roles.manage', 'admin.learning.manage', 'admin.notifications.manage'] as $permissionCode) {
    $permissionId = HamrahMali\Core\Uuid::v4();
    $pdo->prepare('INSERT INTO permissions (id, code, description, created_at) VALUES (?,?,?,?)')
        ->execute([$permissionId, $permissionCode, 'مجوز تست', gmdate('c')]);
    $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)')
        ->execute([$adminRoleId, $permissionId]);
}
$accountId = $loginData['user']['id'];
$foreignUserId = HamrahMali\Core\Uuid::v4();
$pdo->prepare('INSERT INTO users (id,mobile,password_hash,display_name,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?)')
    ->execute([$foreignUserId, '09150000010', 'x', 'کاربر دوم آزمایشی', 'active', gmdate('c'), gmdate('c')]);
HamrahMali\Modules\Access\RbacService::assignRole($accountId, $adminRoleCode);
HamrahMali\Modules\Access\RbacService::assignRole($accountId, $adminRoleCode);
$roleCount = $pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND role_id = ?');
$roleCount->execute([$accountId, $adminRoleId]);
check('RBAC: تخصیص تکراری نقش idempotent است', (int)$roleCount->fetchColumn() === 1);

$req = new HamrahMali\Core\Request('GET', '/api/v1/me/permissions', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$accessData = json_decode($resp->body(), true)['data'] ?? [];
check('هویت مشترک: نقش و مجوز مدیر در حساب کاربر برگردانده می‌شود', ($accessData['is_admin'] ?? false) === true && count($accessData['roles'] ?? []) === 1);

$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/roles', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);

check('هویت مشترک: همان توکن به API مدیریت دسترسی دارد', $resp->status() === 200);

// موتور تعاملی مشترک: ساخت فرم آزمون، انتشار، حذف کلید پاسخ از API عمومی و ثبت نتیجه
$quizBody = [
    'title' => 'آزمون یکپارچگی',
    'description' => 'فرم آزمایشی',
    'form_type' => 'quiz',
    'pass_score' => 60,
    'questions' => [[
        'question_type' => 'single_choice',
        'prompt' => 'پاسخ صحیح کدام است؟',
        'is_required' => true,
        'points' => 10,
        'options' => [
            ['label' => 'گزینه درست', 'is_correct' => true],
            ['label' => 'گزینه نادرست', 'is_correct' => false],
        ],
    ]],
];
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms', [], $quizBody, [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$quiz = json_decode($resp->body(), true)['data'] ?? [];
$quizId = $quiz['id'] ?? '';
$optionId = $quiz['questions'][0]['options'][0]['id'] ?? '';
check('مدیر دارای مجوز می‌تواند فرم آزمون بسازد', $resp->status() === 200 && $quizId !== '' && $optionId !== '');

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms/' . $quizId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('انتشار فرم آزمون', $resp->status() === 200);

$req = new HamrahMali\Core\Request('GET', '/api/v1/engagement/forms/' . $quizId, [], [], [], []);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$publicQuiz = json_decode($resp->body(), true)['data'] ?? [];
$publicOption = $publicQuiz['questions'][0]['options'][0] ?? [];
check('API عمومی کلید پاسخ صحیح را افشا نمی‌کند', $resp->status() === 200 && !array_key_exists('is_correct', $publicOption));

$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $quizId . '/submissions', [], ['answers' => [['question_id' => $quiz['questions'][0]['id'], 'option_ids' => [$optionId]]]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$submission = json_decode($resp->body(), true)['data'] ?? [];
check('ثبت پاسخ آزمون و محاسبه نمره در Backend', $resp->status() === 200 && (float)($submission['score'] ?? -1) === 10.0 && ($submission['passed'] ?? null) === true);

$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/engagement/forms/' . $quizId . '/report', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$report = json_decode($resp->body(), true)['data'] ?? [];
check('گزارش پاسخ‌های فرم در پنل مدیریت', $resp->status() === 200 && (int)($report['summary']['total'] ?? 0) === 1);

// سؤال امتیازدهی باید پاسخ صریح و در بازه ۱ تا ۵ داشته باشد.
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms', [], [
    'title' => 'ارزیابی امتیازی',
    'form_type' => 'survey',
    'questions' => [['question_type' => 'rating', 'prompt' => 'کیفیت این آموزش را ارزیابی کنید.', 'is_required' => true]],
], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$ratingForm = json_decode($resp->body(), true)['data'] ?? [];
$ratingFormId = $ratingForm['id'] ?? '';
$ratingQuestionId = $ratingForm['questions'][0]['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms/' . $ratingFormId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $ratingFormId . '/submissions', [], ['answers' => [['question_id' => $ratingQuestionId]]], [], $authHeaders);
$emptyRating = (new HamrahMali\Core\Kernel())->handle($req);
check('سؤال امتیازدهی اجباری بدون انتخاب رد می‌شود', $emptyRating->status() === 422);
$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $ratingFormId . '/submissions', [], ['answers' => [['question_id' => $ratingQuestionId, 'numeric_value' => 6]]], [], $authHeaders);
$invalidRating = (new HamrahMali\Core\Kernel())->handle($req);
check('امتیاز خارج از بازه ۱ تا ۵ رد می‌شود', $invalidRating->status() === 422);
$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $ratingFormId . '/submissions', [], ['answers' => [['question_id' => $ratingQuestionId, 'numeric_value' => 4]]], [], $authHeaders);
$validRating = (new HamrahMali\Core\Kernel())->handle($req);
check('امتیاز معتبر ثبت می‌شود', $validRating->status() === 200);

// اتصال فرم منتشرشده به اعلان مدیریتی و ثبت delivery مستقل از پاسخ فرم
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/notifications/broadcast', [], [
    'target' => 'all',
    'title' => 'نظرسنجی آزمایشی',
    'body' => 'لطفاً در این نظرسنجی شرکت کنید.',
    'engagement_form_id' => $quizId,
], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$campaign = json_decode($resp->body(), true)['data'] ?? [];
if ($resp->status() !== 200) echo "  broadcast diagnostic: HTTP " . $resp->status() . " " . $resp->body() . "\n";
check('ارسال اعلان با فرم تعاملی متصل', $resp->status() === 200 && !empty($campaign['campaign_id']) && (int)($campaign['sent'] ?? 0) >= 1);
$campaignForm = $pdo->prepare('SELECT COUNT(*) FROM campaign_engagements WHERE campaign_id=? AND form_id=?');
$campaignForm->execute([$campaign['campaign_id'] ?? '', $quizId]);
check('رابطه کمپین و فرم به‌صورت مستقل ذخیره می‌شود', (int)$campaignForm->fetchColumn() === 1);
$delivery = $pdo->prepare('SELECT COUNT(*) FROM notification_campaign_deliveries WHERE campaign_id=? AND notification_id IS NOT NULL');
$delivery->execute([$campaign['campaign_id'] ?? '']);
check('تحویل اعلان کمپین ثبت می‌شود', (int)$delivery->fetchColumn() >= 1);

// نسخه جدید فرم نباید پاسخ‌های نسخه قبلی را حذف یا با سؤال‌های جدید مخلوط کند.
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms', [], [
    'id' => $quizId,
    'title' => 'آزمون یکپارچگی نسخه دوم',
    'form_type' => 'quiz',
    'pass_score' => 60,
    'questions' => [[
        'question_type' => 'single_choice',
        'prompt' => 'سؤال نسخه دوم چیست؟',
        'is_required' => true,
        'points' => 5,
        'options' => [['label' => 'پاسخ الف', 'is_correct' => true], ['label' => 'پاسخ ب', 'is_correct' => false]],
    ]],
], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms/' . $quizId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/engagement/forms/' . $quizId . '/report', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$versionedReport = json_decode($resp->body(), true)['data'] ?? [];
check('تاریخچه پاسخ‌های نسخه قبلی فرم حفظ می‌شود', $resp->status() === 200 && count($versionedReport['questions'] ?? []) === 2 && !empty($versionedReport['questions'][0]['archived']));
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/engagement/forms/' . $quizId . '/export', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$export = json_decode($resp->body(), true)['data'] ?? [];
$csv = base64_decode($export['csv_base64'] ?? '', true);
check('خروجی CSV شامل پاسخ‌های تاریخی است', $resp->status() === 200 && is_string($csv) && str_contains($csv, 'پاسخ صحیح کدام است؟'));



// مسیر اصلی باید تکمیل درس قبلی و ابزار ضروری متصل به آن را در Backend enforce کند.
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/paths', [], ['title' => 'مسیر آزمایشی قفل درس', 'status' => 'published', 'is_primary' => true], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$pathId = json_decode($resp->body(), true)['data']['id'] ?? '';
check('ایجاد مسیر اصلی از پنل مدیریت', $resp->status() === 200 && $pathId !== '');

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/modules', [], ['learning_path_id' => $pathId, 'title' => 'بخش اول', 'status' => 'published', 'sort_order' => 1], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$moduleId = json_decode($resp->body(), true)['data']['id'] ?? '';
check('ایجاد بخش آموزشی از پنل مدیریت', $resp->status() === 200 && $moduleId !== '');

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons', [], ['module_id' => $moduleId, 'title' => 'درس اول', 'summary' => 'درس آزمایشی', 'status' => 'draft', 'sort_order' => 1], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$lessonOne = json_decode($resp->body(), true)['data']['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons', [], ['module_id' => $moduleId, 'title' => 'درس دوم', 'summary' => 'درس بعدی', 'status' => 'draft', 'sort_order' => 2], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$lessonTwo = json_decode($resp->body(), true)['data']['id'] ?? '';
check('ایجاد درس‌های قابل مدیریت بدون تغییر کد', $lessonOne !== '' && $lessonTwo !== '');

$assetReq = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/assets/external', [], ['url' => 'https://cdn.example.com/lesson-intro.mp4', 'media_type' => 'video', 'mime_type' => 'video/mp4'], [], $authHeaders);
$assetResp = (new HamrahMali\Core\Kernel())->handle($assetReq);
$asset = json_decode($assetResp->body(), true)['data'] ?? [];
$externalAssetId = $asset['id'] ?? '';
check('ثبت رسانه خارجی HTTPS در کتابخانه', $assetResp->status() === 200 && $externalAssetId !== '');
$localAssetId = HamrahMali\Core\Uuid::v4();
$mediaDir = dirname(__DIR__) . '/backend/storage/media/test';
if (!is_dir($mediaDir)) mkdir($mediaDir, 0775, true);
file_put_contents($mediaDir . '/learning-test.bin', '0123456789');
$pdo->prepare('INSERT INTO media_assets (id,storage_key,media_type,mime_type,file_size,status,created_at) VALUES (?,?,?,?,?,?,?)')
    ->execute([$localAssetId, 'media/test/learning-test.bin', 'file', 'application/pdf', 10, 'ready', gmdate('c')]);
$lockedAssetId = HamrahMali\Core\Uuid::v4();
file_put_contents($mediaDir . '/learning-test-locked.bin', 'abcdefghij');
$pdo->prepare('INSERT INTO media_assets (id,storage_key,media_type,mime_type,file_size,status,created_at) VALUES (?,?,?,?,?,?,?)')
    ->execute([$lockedAssetId, 'media/test/learning-test-locked.bin', 'file', 'application/pdf', 10, 'ready', gmdate('c')]);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonTwo . '/blocks', [], ['blocks' => [
    ['block_type' => 'file', 'payload' => ['asset_id' => $lockedAssetId, 'title' => 'فایل درس قفل‌شده']],
]], [], $authHeaders);
$lockedBlockResp = (new HamrahMali\Core\Kernel())->handle($req);
check('رسانه درس بعدی به همان درس متصل می‌شود', $lockedBlockResp->status() === 200);

$badAssetReq = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/assets/external', [], ['url' => 'http://example.com/file.mp4', 'media_type' => 'video'], [], $authHeaders);
$badAssetResp = (new HamrahMali\Core\Kernel())->handle($badAssetReq);
check('ردکردن رسانه خارجی ناامن HTTP', $badAssetResp->status() === 422);

$toolId = HamrahMali\Core\Uuid::v4();
$assetToolId = HamrahMali\Core\Uuid::v4();
$incomeToolId = HamrahMali\Core\Uuid::v4();
$expenseToolId = HamrahMali\Core\Uuid::v4();
$toolInsert = $pdo->prepare('INSERT INTO tools (id,name,slug,description,tool_type,status,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
$toolInsert->execute([$toolId, 'ابزار آزمایشی ثبت دارایی', 'test-tool-run', 'ابزار تست قفل', 'form', 'active', 1, gmdate('c'), gmdate('c')]);
$toolInsert->execute([$assetToolId, 'ثبت دارایی', 'test-assets', 'ثبت دارایی کاربر', 'form', 'active', 1, gmdate('c'), gmdate('c')]);
$toolInsert->execute([$incomeToolId, 'ثبت درآمد', 'test-income', 'ثبت درآمد کاربر', 'form', 'active', 1, gmdate('c'), gmdate('c')]);
$toolInsert->execute([$expenseToolId, 'ثبت مخارج', 'test-expenses', 'ثبت مخارج کاربر', 'form', 'active', 1, gmdate('c'), gmdate('c')]);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/tools', [], ['tools' => [
    ['tool_id' => $toolId, 'is_required' => true, 'completion_check' => 'tool_run'],
    ['tool_id' => $assetToolId, 'is_required' => true, 'completion_check' => 'assets_registered'],
    ['tool_id' => $incomeToolId, 'is_required' => true, 'completion_check' => 'income_registered'],
    ['tool_id' => $expenseToolId, 'is_required' => true, 'completion_check' => 'expenses_registered'],
]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('اتصال ابزار ضروری به درس', $resp->status() === 200);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/blocks', [], ['blocks' => [
    ['block_type' => 'table', 'payload' => ['headers' => ['ستون اول', 'ستون دوم'], 'rows' => [['فقط یک سلول']]]],
]], [], $authHeaders);
$invalidTableResp = (new HamrahMali\Core\Kernel())->handle($req);
check('ردکردن جدول با تعداد سلول ناسازگار در Backend', $invalidTableResp->status() === 422);

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/blocks', [], ['blocks' => [
    ['block_type' => 'rich_text', 'payload' => ['content' => 'متن نمونه درس']],
    ['block_type' => 'video', 'payload' => ['asset_id' => $externalAssetId, 'title' => 'ویدئوی آغازین']],
    ['block_type' => 'file', 'payload' => ['asset_id' => $localAssetId, 'title' => 'فایل نمونه']],
    ['block_type' => 'tool', 'payload' => ['tool_id' => $toolId]],
    ['block_type' => 'checkbox_list', 'payload' => ['items' => ['بند اول پیمان', 'بند دوم پیمان']]],
]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('ذخیره بلوک‌های متن، ویدئو و چک‌باکس بدون پاسخ کاربر', $resp->status() === 200 && count(json_decode($resp->body(), true)['data']['blocks'] ?? []) === 5);

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/exercises', [], ['exercises' => [['title' => 'تمرین آزمایشی', 'instructions' => 'یک اقدام کوچک بنویسید.', 'exercise_type' => 'reflection', 'status' => 'active', 'is_required' => true]]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$lessonAdmin = json_decode($resp->body(), true)['data'] ?? [];
$exerciseId = $lessonAdmin['exercises'][0]['id'] ?? '';
check('ساخت تمرین از پنل مدیریت', $resp->status() === 200 && $exerciseId !== '');
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/checklists', [], ['checklists' => [['title' => 'چک‌لیست آزمایشی', 'is_required' => true, 'items' => [['label' => 'ثبت اطلاعات', 'required' => true], ['label' => 'مرور نتیجه', 'required' => false]]]]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$lessonAdmin = json_decode($resp->body(), true)['data'] ?? [];
$checklistItemId = $lessonAdmin['checklists'][0]['items'][0]['id'] ?? '';
check('ساخت چک‌لیست و موارد ضروری از پنل', $resp->status() === 200 && $checklistItemId !== '');

foreach ([$lessonOne, $lessonTwo] as $lessonId) {
    $req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonId . '/publish', [], [], [], $authHeaders);
    $resp = (new HamrahMali\Core\Kernel())->handle($req);
}
$adminLesson = json_decode((new HamrahMali\Core\Kernel())->handle(new HamrahMali\Core\Request('GET', '/api/v1/admin/learning/lessons/' . $lessonOne, [], [], [], $authHeaders))->body(), true)['data'] ?? [];
$stableBlockId = $adminLesson['blocks'][0]['id'] ?? '';
$editedBlocks = array_map(static fn($block) => ['id' => $block['id'], 'block_type' => $block['block_type'], 'payload' => $block['payload']], $adminLesson['blocks'] ?? []);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/blocks', [], ['blocks' => $editedBlocks], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$adminLessonAfterEdit = json_decode($resp->body(), true)['data'] ?? [];
check('شناسه بلوک با ویرایش محتوا پایدار می‌ماند', $resp->status() === 200 && ($adminLessonAfterEdit['blocks'][0]['id'] ?? '') === $stableBlockId && ($adminLessonAfterEdit['status'] ?? '') === 'draft');
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonOne . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('انتشار مجدد درس بدون ساخت تاریخچه نسخه', $resp->status() === 200 && (json_decode($resp->body(), true)['data']['status'] ?? '') === 'published');
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/learning/lessons/' . $lessonOne . '/revisions', [], [], [], $authHeaders);
$revisionRouteResp = (new HamrahMali\Core\Kernel())->handle($req);
check('مسیر تاریخچه نسخه‌های درس حذف شده است', $revisionRouteResp->status() === 404);

$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonOne, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$learnerLesson = json_decode($resp->body(), true)['data'] ?? [];
check('تمرین و چک‌لیست در محتوای درس کاربر نمایش داده می‌شوند', $resp->status() === 200 && count($learnerLesson['exercises'] ?? []) === 1 && count($learnerLesson['checklists'] ?? []) === 1);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('درس دوم تا تکمیل درس اول قفل است', $resp->status() === 403);

$req = new HamrahMali\Core\Request('POST', '/api/v1/learning/lessons/' . $lessonOne . '/progress', [], ['status' => 'completed'], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('تکمیل درس اول', $resp->status() === 200);

$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('درس دوم تا اجرای ابزار ضروری همچنان قفل است', $resp->status() === 403);

$pdo->prepare('INSERT INTO user_tool_runs (id,user_id,tool_id,input_data,result_data,status,started_at,completed_at,version) VALUES (?,?,?,?,?,?,?,?,1)')
    ->execute([HamrahMali\Core\Uuid::v4(), $accountId, $toolId, '{}', '{}', 'completed', gmdate('c'), gmdate('c')]);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('با تکمیل ابزار عمومی، تا ثبت دارایی درس دوم قفل می‌ماند', $resp->status() === 403);
$categoryId = HamrahMali\Core\Uuid::v4();
$pdo->prepare('INSERT INTO asset_categories (id,code,name,default_liquidity_class,is_emergency_eligible,is_active,sort_order) VALUES (?,?,?,?,?,?,?)')
    ->execute([$categoryId, 'test_asset_category', 'دارایی آزمایشی', 'medium', 0, 1, 999]);
$pdo->prepare('INSERT INTO assets (id,user_id,asset_category_id,name,quantity,unit,current_unit_value,current_total_value,currency_code,liquidity_class,is_emergency_eligible,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([HamrahMali\Core\Uuid::v4(), $accountId, $categoryId, 'دارایی تست', 1, 'item', 1000000, 1000000, 'IRR', 'medium', 0, 1, gmdate('c'), gmdate('c')]);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('پس از ثبت دارایی، تمرین و چک‌لیست ضروری همچنان شرط عبور هستند', $resp->status() === 403);
$req = new HamrahMali\Core\Request('POST', '/api/v1/learning/exercises/' . $exerciseId . '/submit', [], ['response' => ['text' => 'اقدام نمونه']], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('ثبت پاسخ تمرین ضروری', $resp->status() === 200);
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/learning/lessons/' . $lessonOne . '/submissions', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$submissions = json_decode($resp->body(), true)['data'] ?? [];
check('مدیر می‌تواند پاسخ تمرین کاربر را مشاهده کند', $resp->status() === 200 && count($submissions) === 1);
$submissionId = $submissions[0]['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/exercise-submissions/' . $submissionId . '/review', [], ['result' => ['feedback' => 'پاسخ دریافت شد.']], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('مدیر می‌تواند پاسخ تمرین را بررسی و بازخورد ثبت کند', $resp->status() === 200 && (json_decode($resp->body(), true)['data']['status'] ?? '') === 'reviewed');
$req = new HamrahMali\Core\Request('POST', '/api/v1/learning/checklist-items/' . $checklistItemId . '/toggle', [], ['completed' => true], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('تکمیل مورد ضروری چک‌لیست', $resp->status() === 200);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonOne, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$activityState = json_decode($resp->body(), true)['data'] ?? [];
check('وضعیت ارسال تمرین، بازخورد مدیر و تکمیل چک‌لیست حفظ می‌شود', !empty($activityState['exercises'][0]['is_submitted']) && ($activityState['exercises'][0]['last_feedback'] ?? '') === 'پاسخ دریافت شد.' && !empty($activityState['checklists'][0]['items'][0]['is_completed']));
$flowLookup = $pdo->prepare('SELECT id FROM monthly_cash_flows WHERE user_id=? AND deleted_at IS NULL LIMIT 1');
$flowLookup->execute([$accountId]);
$flowId = $flowLookup->fetchColumn();
$pdo->prepare('UPDATE monthly_cash_flows SET deleted_at=? WHERE id=?')->execute([gmdate('c'), $flowId]);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$deletedFlowResp = (new HamrahMali\Core\Kernel())->handle($req);
check('جریان نقدی حذف‌شده شرط تکمیل ابزار را برآورده نمی‌کند', $deletedFlowResp->status() === 403);
$pdo->prepare('UPDATE monthly_cash_flows SET deleted_at=NULL WHERE id=?')->execute([$flowId]);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonTwo, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('پس از تکمیل ابزارها، تمرین و چک‌لیست ضروری، درس دوم باز می‌شود', $resp->status() === 200);

$req = new HamrahMali\Core\Request('POST', '/api/v1/learning/lessons/' . $lessonTwo . '/progress', [], ['status' => 'completed'], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('تکمیل درس دوم برای بازشدن درس بعدی', $resp->status() === 200);
$req = new HamrahMali\Core\Request('POST', '/api/v1/learning/lessons/' . $lessonTwo . '/progress', [], ['status' => 'in_progress'], [], $authHeaders);
$regression = json_decode($resp = (new HamrahMali\Core\Kernel())->handle($req)->body(), true)['data'] ?? [];
check('وضعیت تکمیل‌شده با درخواست کاربر به عقب برنمی‌گردد', ($regression['status'] ?? '') === 'completed');

// آزمون ضروری بدون حدنصاب: ثبت پاسخ کافی است؛ پس از ویرایش فرم، پاسخ نسخه قبلی دیگر معتبر نیست.
$unlockBody = [
    'title' => 'آزمون عبور از درس',
    'form_type' => 'quiz',
    'questions' => [[
        'question_type' => 'single_choice',
        'prompt' => 'کدام گزینه درست است؟',
        'is_required' => true,
        'points' => 10,
        'options' => [['label' => 'درست', 'is_correct' => true], ['label' => 'نادرست', 'is_correct' => false]],
    ]],
];
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms', [], $unlockBody, [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$unlockForm = json_decode($resp->body(), true)['data'] ?? [];
$unlockFormId = $unlockForm['id'] ?? '';
$unlockQuestionId = $unlockForm['questions'][0]['id'] ?? '';
$unlockOptionId = $unlockForm['questions'][0]['options'][0]['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms/' . $unlockFormId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonTwo . '/engagements', [], ['forms' => [['form_id' => $unlockFormId, 'is_required' => true]]], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $lessonTwo . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('اتصال آزمون بدون حدنصاب به شرط عبور درس', $resp->status() === 200);

$futureRelease = gmdate('c', time() + 3600);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons', [], ['module_id' => $moduleId, 'title' => 'درس زمان‌بندی‌شده', 'status' => 'scheduled', 'sort_order' => 3, 'release_at' => $futureRelease], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$scheduledLesson = json_decode($resp->body(), true)['data'] ?? [];
$scheduledLessonId = $scheduledLesson['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/learning/lessons/' . $scheduledLessonId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$scheduledData = json_decode($resp->body(), true)['data'] ?? [];
check('انتشار زمان‌بندی‌شده درس با وضعیت scheduled', $resp->status() === 200 && ($scheduledData['status'] ?? '') === 'scheduled');
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $scheduledLessonId, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('درس زمان‌بندی‌شده پیش از موعد در دسترس نیست', $resp->status() === 403);
$pdo->prepare('UPDATE lessons SET release_at=? WHERE id=?')->execute([gmdate('c', time() - 60), $scheduledLessonId]);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/paths', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $scheduledLessonId, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('درس پس از موعد منتشر می‌شود اما تا پاسخ آزمون ضروری قفل می‌ماند', $resp->status() === 403);
$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $unlockFormId . '/submissions', [], ['answers' => [['question_id' => $unlockQuestionId, 'option_ids' => [$unlockOptionId]]]], [], $authHeaders);
$firstVersionSubmission = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $scheduledLessonId, [], [], [], $authHeaders);
$afterFirstVersion = (new HamrahMali\Core\Kernel())->handle($req);
check('ثبت آزمون بدون حدنصاب برای عبور کافی است', $firstVersionSubmission->status() === 200 && $afterFirstVersion->status() === 200);

$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms', [], [
    'id' => $unlockFormId,
    'title' => 'آزمون عبور از درس · نسخه دوم',
    'form_type' => 'quiz',
    'questions' => [[
        'question_type' => 'single_choice',
        'prompt' => 'سؤال نسخه دوم چیست؟',
        'is_required' => true,
        'points' => 10,
        'options' => [['label' => 'گزینه الف', 'is_correct' => true], ['label' => 'گزینه ب', 'is_correct' => false]],
    ]],
], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$unlockV2 = json_decode($resp->body(), true)['data'] ?? [];
$unlockQuestionV2 = $unlockV2['questions'][0]['id'] ?? '';
$unlockOptionV2 = $unlockV2['questions'][0]['options'][0]['id'] ?? '';
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/engagement/forms/' . $unlockFormId . '/publish', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $scheduledLessonId, [], [], [], $authHeaders);
$oldVersionAccess = (new HamrahMali\Core\Kernel())->handle($req);
check('پاسخ نسخه قدیمی آزمون برای نسخه جدید کافی نیست', $oldVersionAccess->status() === 403);
$req = new HamrahMali\Core\Request('POST', '/api/v1/engagement/forms/' . $unlockFormId . '/submissions', [], ['answers' => [['question_id' => $unlockQuestionV2, 'option_ids' => [$unlockOptionV2]]]], [], $authHeaders);
$secondVersionSubmission = (new HamrahMali\Core\Kernel())->handle($req);
$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $scheduledLessonId, [], [], [], $authHeaders);
$afterSecondVersion = (new HamrahMali\Core\Kernel())->handle($req);
check('پاسخ نسخه جاری آزمون شرط عبور را تکمیل می‌کند', $secondVersionSubmission->status() === 200 && $afterSecondVersion->status() === 200);

$req = new HamrahMali\Core\Request('GET', '/api/v1/learning/lessons/' . $lessonOne, [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
$lessonContent = json_decode($resp->body(), true)['data']['content_blocks'] ?? [];
$videoBlock = array_values(array_filter($lessonContent, static fn($block) => ($block['block_type'] ?? '') === 'video'))[0] ?? [];
$toolBlock = array_values(array_filter($lessonContent, static fn($block) => ($block['block_type'] ?? '') === 'tool'))[0] ?? [];
check('API درس، URL امن رسانه خارجی را resolve می‌کند', $resp->status() === 200 && ($videoBlock['asset']['url'] ?? '') === 'https://cdn.example.com/lesson-intro.mp4');
check('بلوک ابزار، مشخصات ابزار متصل را برای رابط کاربر برمی‌گرداند', ($toolBlock['tool']['slug'] ?? '') === 'test-tool-run');
$localBlock = array_values(array_filter($lessonContent, static fn($block) => ($block['block_type'] ?? '') === 'file'))[0] ?? [];
$localUrl = (string)($localBlock['asset']['url'] ?? '');
$localPath = parse_url($localUrl, PHP_URL_PATH);
$localQuery = [];
parse_str((string)parse_url($localUrl, PHP_URL_QUERY), $localQuery);
$mediaReq = new HamrahMali\Core\Request('GET', (string)$localPath, ['token' => $localQuery['token'] ?? ''], [], [], ['range' => 'bytes=2-5']);
$mediaResp = (new HamrahMali\Core\Kernel())->handle($mediaReq);
check('رسانه محلی با URL امضاشده و درخواست Range ارائه می‌شود', $mediaResp->status() === 206 && $mediaResp->body() === '2345' && ($mediaResp->headers()['Content-Range'] ?? '') === 'bytes 2-5/10');
$badMediaReq = new HamrahMali\Core\Request('GET', (string)$localPath, ['token' => 'invalid'], [], [], []);
$badMediaResp = (new HamrahMali\Core\Kernel())->handle($badMediaReq);
check('رسانه محلی بدون امضای معتبر قابل دریافت نیست', $badMediaResp->status() === 404);
$foreignMediaUrl = HamrahMali\Modules\Learning\MediaService::signedUrl($lockedAssetId, $foreignUserId);
$foreignMediaQuery = [];
parse_str((string)parse_url($foreignMediaUrl, PHP_URL_QUERY), $foreignMediaQuery);
$crossUserMediaReq = new HamrahMali\Core\Request('GET', (string)parse_url($foreignMediaUrl, PHP_URL_PATH), ['token' => $foreignMediaQuery['token'] ?? ''], [], [], []);
$crossUserMediaResp = (new HamrahMali\Core\Kernel())->handle($crossUserMediaReq);
check('URL رسانه درس قفل‌شده برای کاربری که پیش‌نیاز را ندارد رد می‌شود', $crossUserMediaResp->status() === 404);
$nativeMediaReq = new HamrahMali\Core\Request('GET', (string)$localPath, ['token' => $localQuery['token'] ?? ''], [], [], ['range' => 'bytes=0-1']);
$nativeMediaResp = (new HamrahMali\Core\Kernel())->handle($nativeMediaReq);
check('پخش‌کننده native مرورگر با URL امضاشده بدون هدر Authorization کار می‌کند', $nativeMediaResp->status() === 206 && $nativeMediaResp->body() === '01');
@unlink($mediaDir . '/learning-test.bin');
@unlink($mediaDir . '/learning-test-locked.bin');



// اعلان سفارشی باید عنوان و متن واقعی کمپین را ذخیره کند.
$notice = HamrahMali\Modules\Notifications\NotificationService::notifyInApp($accountId, 'custom', ['title' => 'عنوان اعلان تست', 'body' => 'متن اعلان تست']);
check('اعلان سفارشی با عنوان و متن صحیح ثبت می‌شود', ($notice['title'] ?? '') === 'عنوان اعلان تست' && ($notice['body'] ?? '') === 'متن اعلان تست');


// مدیر محدود نباید بتواند نقشی با مجوزهای فراتر از اختیارات خود اعطا کند.
$elevatedRoleId = HamrahMali\Core\Uuid::v4();
$elevatedPermissionId = HamrahMali\Core\Uuid::v4();
$pdo->prepare('INSERT INTO roles (id, code, name, description, scope, is_system, created_at, updated_at) VALUES (?,?,?,?,?,0,?,?)')
    ->execute([$elevatedRoleId, 'test_elevated_role', 'نقش با دسترسی بیشتر', 'نقش تست منع ارتقای دسترسی', 'global', gmdate('c'), gmdate('c')]);
$pdo->prepare('INSERT INTO permissions (id, code, description, created_at) VALUES (?,?,?,?)')
    ->execute([$elevatedPermissionId, 'admin.users.manage', 'مجوز مدیریت کاربران', gmdate('c')]);
$pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)')
    ->execute([$elevatedRoleId, $elevatedPermissionId]);
$req = new HamrahMali\Core\Request('POST', '/api/v1/admin/users/' . $accountId . '/roles', [], ['role_code' => 'test_elevated_role'], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('RBAC: مدیر محدود نمی‌تواند مجوز فراتر از اختیارات خود اعطا کند', $resp->status() === 403);
$req = new HamrahMali\Core\Request('GET', '/api/v1/me', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('هویت مشترک: همان توکن به API کاربری نیز دسترسی دارد', $resp->status() === 200);

// sync: idempotency + conflict از طریق Kernel
$accId = HamrahMali\Core\Uuid::v4();
$push = fn(array $changes) => (new HamrahMali\Core\Kernel())->handle(new HamrahMali\Core\Request('POST', '/api/v1/sync/push', [], ['device_id' => 'dev-t1', 'changes' => $changes], [], $authHeaders));
$chg = ['change_id' => 't1', 'entity' => 'accounts', 'id' => $accId, 'op' => 'create', 'payload' => ['name' => 'تست', 'account_type' => 'cash', 'current_balance' => '10000000'], 'base_version' => 0];
$r1 = json_decode($push([$chg])->body(), true)['data'];
check('sync create موفق', ($r1['results'][0]['status'] ?? '') === 'synced');
$r2 = json_decode($push([$chg])->body(), true)['data'];
check('idempotency: تکرار → duplicate نه داده مضاعف', ($r2['results'][0]['duplicate'] ?? false) === true);
// conflict: base_version کهنه
$chg9 = ['change_id' => 't9', 'entity' => 'accounts', 'id' => $accId, 'op' => 'update', 'base_version' => 5, 'payload' => ['name' => 'نام جدید']];
$r3 = json_decode($push([$chg9])->body(), true)['data'];
check('conflict شناسایی و بدون LWW خاموش', count($r3['conflicts'] ?? []) === 1 && isset($r3['conflicts'][0]['theirs']['payload']));

echo "\n========== نتیجه: {$pass} پاس، {$fail} fail ==========\n";
if ($failures) { echo "FAILURES:\n- ", implode("\n- ", $failures), "\n"; exit(1); }
exit(0);
