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
$req = new HamrahMali\Core\Request('POST', '/api/v1/finance/cash-flow', [], ['period_key' => '2026-10', 'income_total' => '500000000', 'expense_total' => '450000000', 'essential_expense_total' => '300000000'], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('ثبت جریان نقدی', $resp->status() === 200);

// RBAC: کاربر عادی نباید به پنل مدیریت دسترسی داشته باشد
$req = new HamrahMali\Core\Request('GET', '/api/v1/admin/dashboard', [], [], [], $authHeaders);
$resp = (new HamrahMali\Core\Kernel())->handle($req);
check('RBAC: کاربر عادی 403', $resp->status() === 403);

// یک حساب واحد می‌تواند هم‌زمان مجوز کاربری و مدیریتی داشته باشد.
$adminRoleId = HamrahMali\Core\Uuid::v4();
$adminRoleCode = 'test_workspace_admin';
$pdo->prepare('INSERT INTO roles (id, code, name, description, scope, is_system, created_at, updated_at) VALUES (?,?,?,?,?,0,?,?)')
    ->execute([$adminRoleId, $adminRoleCode, 'مدیر آزمایشی', 'نقش تست محیط مشترک', 'global', gmdate('c'), gmdate('c')]);
foreach (['admin.dashboard.view', 'admin.roles.manage'] as $permissionCode) {
    $permissionId = HamrahMali\Core\Uuid::v4();
    $pdo->prepare('INSERT INTO permissions (id, code, description, created_at) VALUES (?,?,?,?)')
        ->execute([$permissionId, $permissionCode, 'مجوز تست', gmdate('c')]);
    $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)')
        ->execute([$adminRoleId, $permissionId]);
}
$accountId = $loginData['user']['id'];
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

// مدیر محدود نباید بتواند نقشی با مجوزهای فراتر از اختیارات خود اعطا کند.
$elevatedRoleId = HamrahMali\\Core\\Uuid::v4();
$elevatedPermissionId = HamrahMali\\Core\\Uuid::v4();
$pdo->prepare('INSERT INTO roles (id, code, name, description, scope, is_system, created_at, updated_at) VALUES (?,?,?,?,?,0,?,?)')
    ->execute([$elevatedRoleId, 'test_elevated_role', 'نقش با دسترسی بیشتر', 'نقش تست منع ارتقای دسترسی', 'global', gmdate('c'), gmdate('c')]);
$pdo->prepare('INSERT INTO permissions (id, code, description, created_at) VALUES (?,?,?,?)')
    ->execute([$elevatedPermissionId, 'admin.users.manage', 'مجوز مدیریت کاربران', gmdate('c')]);
$pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)')
    ->execute([$elevatedRoleId, $elevatedPermissionId]);
$req = new HamrahMali\\Core\\Request('POST', '/api/v1/admin/users/' . $accountId . '/roles', [], ['role_code' => 'test_elevated_role'], [], $authHeaders);
$resp = (new HamrahMali\\Core\\Kernel())->handle($req);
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
