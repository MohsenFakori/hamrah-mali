<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Goals;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;
use HamrahMali\Core\Uuid;
use HamrahMali\Core\Validator;

/**
 * GoalsService — فاز ۷: هدف + تخصیص منابع بدون دوباره‌شماری + milestone
 * PRD 6.6: هدف پیشنهادی سیستم با پذیرش کاربر فعال می‌شود.
 */
final class GoalsService
{
    public static function list(string $userId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM financial_goals WHERE user_id = ? AND deleted_at IS NULL ORDER BY priority, target_date');
        $st->execute([$userId]);
        $goals = $st->fetchAll();
        foreach ($goals as &$g) {
            $g['allocations'] = self::allocationsFor($g['id']);
            $g['progress_x100'] = $g['target_amount'] > 0 ? intdiv((int)$g['current_amount'] * 10000, (int)$g['target_amount']) : null;
        }
        return $goals;
    }

    public static function create(string $userId, array $input): array
    {
        $pdo = Database::pdo();
        $id = Uuid::v4();
        $now = gmdate('c');
        $pdo->prepare(
            'INSERT INTO financial_goals (id, user_id, title, description, goal_type, target_amount, current_amount, currency_code, target_date, priority, status, origin, accepted_at, version, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)'
        )->execute([
            $id, $userId, $input['title'], $input['description'] ?? null,
            $input['goal_type'] ?? 'custom', (int)$input['target_amount'], 0, 'IRR',
            $input['target_date'] ?? null, (int)($input['priority'] ?? 2), 'active',
            $input['origin'] ?? 'user', ($input['origin'] ?? 'user') === 'user' ? $now : null, $now, $now,
        ]);
        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    public static function update(string $userId, string $goalId, array $input): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=? AND user_id=? AND deleted_at IS NULL');
        $st->execute([$goalId, $userId]);
        $goal = $st->fetch();
        if (!$goal) throw HttpException::notFound('هدف یافت نشد.');

        $sets = [];
        $vals = [];
        foreach (['title', 'description', 'target_date', 'status'] as $f) {
            if (isset($input[$f])) { $sets[] = "$f=?"; $vals[] = $input[$f]; }
        }
        if (isset($input['target_amount'])) { $sets[] = 'target_amount=?'; $vals[] = (int)$input['target_amount']; }
        if (isset($input['priority'])) { $sets[] = 'priority=?'; $vals[] = (int)$input['priority']; }
        if (isset($input['current_amount'])) { $sets[] = 'current_amount=?'; $vals[] = (int)$input['current_amount']; }
        // بازنگری هدف ثبت شود — PRD 6.6
        $sets[] = 'updated_at=?'; $vals[] = gmdate('c');
        $sets[] = 'version=version+1';
        $vals[] = $goalId;
        $pdo->prepare('UPDATE financial_goals SET ' . implode(',', $sets) . ' WHERE id=?')->execute($vals);
        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=?');
        $st->execute([$goalId]);
        return $st->fetch();
    }

    /** پذیرش/رد/تعویق هدف پیشنهادی سیستم — PRD 6.6 */
    public static function decide(string $userId, string $goalId, string $decision): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=? AND user_id=?');
        $st->execute([$goalId, $userId]);
        $goal = $st->fetch();
        if (!$goal) throw HttpException::notFound('هدف یافت نشد.');
        $map = ['accept' => 'active', 'reject' => 'rejected', 'defer' => 'deferred'];
        if (!isset($map[$decision])) throw HttpException::badRequest('تصمیم نامعتبر است.');
        $pdo->prepare('UPDATE financial_goals SET status=?, accepted_at=?, updated_at=?, version=version+1 WHERE id=?')
            ->execute([$map[$decision], $decision === 'accept' ? gmdate('c') : null, gmdate('c'), $goalId]);
        $pdo->prepare('INSERT INTO user_action_history (id, user_id, recommendation_id, decision, action_taken, outcome, created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([Uuid::v4(), $userId, null, $decision === 'accept' ? 'accepted' : ($decision === 'reject' ? 'dismissed' : 'deferred'), 'goal:' . $goalId, null, gmdate('c')]);
        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=?');
        $st->execute([$goalId]);
        return $st->fetch();
    }

    /**
     * تخصیص منبع به هدف — PRD 6.6: منبع تخصیص‌یافته دوباره به‌عنوان پول آزاد حساب نمی‌شود
     * unique(source_type, source_id, goal_id) جلوگیری از تخصیص تکراری همان منبع به همان هدف؛
     * و MAX یک منبع فقط به یک هدف فعال — «جلوگیری از تخصیص تکراری یک منبع».
     */
    public static function allocate(string $userId, string $goalId, array $input): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT * FROM financial_goals WHERE id=? AND user_id=? AND status IN ('active','deferred')");
        $st->execute([$goalId, $userId]);
        if (!$st->fetch()) throw HttpException::notFound('هدف فعال یافت نشد.');

        $sourceType = (string)($input['source_type'] ?? '');
        $sourceId = (string)($input['source_id'] ?? '');
        $amount = (int)($input['allocated_amount'] ?? 0);
        if (!in_array($sourceType, ['account', 'asset'], true)) {
            throw HttpException::unprocessable('نوع منبع باید account یا asset باشد.');
        }
        if ($amount <= 0) throw HttpException::unprocessable('مبلغ تخصیص باید مثبت باشد.');

        // مالکیت منبع + موجودی کافی + عدم تخصیص تکراری
        $table = $sourceType === 'account' ? 'accounts' : 'assets';
        $st = $pdo->prepare("SELECT * FROM {$table} WHERE id=? AND user_id=? AND deleted_at IS NULL");
        $st->execute([$sourceId, $userId]);
        $source = $st->fetch();
        if (!$source) throw HttpException::notFound('منبع یافت نشد.');

        $balanceField = $sourceType === 'account' ? 'current_balance' : 'current_total_value';
        $already = self::allocatedAmountForSource($sourceType, $sourceId);
        $available = (int)$source[$balanceField] - $already;
        if ($amount > $available) {
            throw HttpException::unprocessable('منبع آزاد کافی ندارد. حداکثر قابل تخصیص: ' . $available);
        }

        $pdo->prepare(
            'INSERT INTO goal_allocations (id, goal_id, source_type, source_id, allocated_amount, currency_code, status, version, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([Uuid::v4(), $goalId, $sourceType, $sourceId, $amount, 'IRR', 'active', 1, gmdate('c'), gmdate('c')]);

        // current_amount هدف از مجموع تخصیص‌های فعال محاسبه می‌شود — منبع واحد حقیقت
        $st = $pdo->prepare("SELECT COALESCE(SUM(allocated_amount),0) s FROM goal_allocations WHERE goal_id=? AND status='active'");
        $st->execute([$goalId]);
        $sum = (int)($st->fetch()['s'] ?? 0);
        $pdo->prepare('UPDATE financial_goals SET current_amount=?, updated_at=?, version=version+1 WHERE id=?')
            ->execute([$sum, gmdate('c'), $goalId]);

        $st = $pdo->prepare('SELECT * FROM financial_goals WHERE id=?');
        $st->execute([$goalId]);
        $goal = $st->fetch();
        $goal['allocations'] = self::allocationsFor($goalId);
        return $goal;
    }

    public static function allocatedAmountForSource(string $sourceType, string $sourceId): int
    {
        $st = Database::pdo()->prepare("SELECT COALESCE(SUM(allocated_amount),0) s FROM goal_allocations WHERE source_type=? AND source_id=? AND status='active'");
        $st->execute([$sourceType, $sourceId]);
        return (int)($st->fetch()['s'] ?? 0);
    }

    public static function allocationsFor(string $goalId): array
    {
        $st = Database::pdo()->prepare("SELECT * FROM goal_allocations WHERE goal_id=? AND status='active' ORDER BY created_at");
        $st->execute([$goalId]);
        return $st->fetchAll();
    }

    /** بودجه دسته‌ای — فاز ۷: مقایسه بودجه و عملکرد */
    public static function budgetCompare(string $userId, string $periodKey): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT p.id FROM financial_periods p WHERE p.user_id=? AND p.period_key=?');
        $st->execute([$userId, $periodKey]);
        $period = $st->fetch();
        if (!$period) return ['budget' => [], 'actuals' => []];

        $st = $pdo->prepare('SELECT bi.*, ec.name AS category_name, ec.code AS category_code FROM budget_items bi JOIN budgets b ON b.id = bi.budget_id JOIN expense_categories ec ON ec.id = bi.expense_category_id WHERE b.user_id=? AND b.financial_period_id=? AND b.deleted_at IS NULL');
        $st->execute([$userId, $period['id']]);
        $items = $st->fetchAll();

        // عملکرد واقعی از اجزای دسته‌ای هزینه
        $actuals = [];
        $st = $pdo->prepare(
            'SELECT cfi.category_id, ec.name, SUM(cfi.amount) total FROM cash_flow_items cfi
             JOIN monthly_cash_flows m ON m.id = cfi.monthly_cash_flow_id
             JOIN expense_categories ec ON ec.id = cfi.category_id
             WHERE m.user_id=? AND m.financial_period_id=? AND cfi.direction=? AND cfi.deleted_at IS NULL
             GROUP BY cfi.category_id'
        );
        $st->execute([$userId, $period['id'], 'expense']);
        foreach ($st->fetchAll() as $a) $actuals[$a['category_id']] = $a;

        $compare = [];
        foreach ($items as $item) {
            $actual = (int)($actuals[$item['expense_category_id']]['total'] ?? 0);
            $compare[] = [
                'category_id' => $item['expense_category_id'],
                'category_name' => $item['category_name'],
                'planned' => (int)$item['planned_amount'],
                'actual' => $actual,
                'variance' => (int)$item['planned_amount'] - $actual,
                'usage_x100' => (int)$item['planned_amount'] > 0 ? intdiv($actual * 10000, (int)$item['planned_amount']) : null,
            ];
        }
        return ['period_key' => $periodKey, 'items' => $compare];
    }
}
