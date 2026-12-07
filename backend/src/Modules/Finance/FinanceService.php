<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Finance;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/**
 * FinanceService — CRUD دوره/جریان نقدی/دسته/حساب/دارایی/بدهی + محاسبات (فاز ۵/۶)
 * همه متدها user-scoped؛ validation و مالکیت سمت سرور (PRD 11.5/11.6)
 */
final class FinanceService
{
    // ————— دوره مالی —————
    public static function ensurePeriod(string $userId, string $periodKey): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM financial_periods WHERE user_id = ? AND period_key = ? AND deleted_at IS NULL');
        $st->execute([$userId, $periodKey]);
        $existing = $st->fetch();
        if ($existing) return $existing;

        $startsOn = $periodKey . '-01';
        $endsOn = gmdate('Y-m-t', strtotime($startsOn . ' +12 hours UTC'));
        $id = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO financial_periods (id, user_id, period_key, starts_on, ends_on, status, version, created_at, updated_at)
             VALUES (?,?,?,?,?,?,1,?,?)'
        )->execute([$id, $userId, $periodKey, $startsOn, $endsOn, 'open', gmdate('c'), gmdate('c')]);
        return ['id' => $id, 'user_id' => $userId, 'period_key' => $periodKey, 'starts_on' => $startsOn, 'ends_on' => $endsOn, 'status' => 'open', 'version' => 1];
    }

    public static function upsertCashFlow(string $userId, string $periodKey, int $income, int $expense, int $essential, ?string $notes): array
    {
        return Database::transactional(function (\PDO $pdo) use ($userId, $periodKey, $income, $expense, $essential, $notes): array {
            $period = self::ensurePeriod($userId, $periodKey);
            $st = $pdo->prepare('SELECT * FROM monthly_cash_flows WHERE financial_period_id = ? AND deleted_at IS NULL');
            $st->execute([$period['id']]);
            $existing = $st->fetch();
            $now = gmdate('c');
            if ($existing) {
                $newV = (int)$existing['version'] + 1;
                $pdo->prepare('UPDATE monthly_cash_flows SET income_total=?, expense_total=?, essential_expense_total=?, notes=?, version=?, updated_at=? WHERE id=?')
                    ->execute([$income, $expense, $essential, $notes, $newV, $now, $existing['id']]);
                $st = $pdo->prepare('SELECT * FROM monthly_cash_flows WHERE id=?');
                $st->execute([$existing['id']]);
                return $st->fetch();
            }
            $id = Uuid::v4();
            $pdo->prepare(
                'INSERT INTO monthly_cash_flows (id, user_id, financial_period_id, income_total, expense_total, essential_expense_total, currency_code, notes, version, created_at, updated_at)
                 VALUES (?,?,?,?,?,?,?,?,1,?,?)'
            )->execute([$id, $userId, $period['id'], $income, $expense, $essential, 'IRR', $notes, $now, $now]);
            $st = $pdo->prepare('SELECT * FROM monthly_cash_flows WHERE id=?');
            $st->execute([$id]);
            return $st->fetch();
        });
    }

    public static function listCashFlows(string $userId): array
    {
        $st = Database::pdo()->prepare(
            'SELECT m.*, p.period_key FROM monthly_cash_flows m
             JOIN financial_periods p ON p.id = m.financial_period_id
             WHERE m.user_id = ? AND m.deleted_at IS NULL ORDER BY p.period_key DESC'
        );
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    // ————— حساب‌ها —————
    public static function listAccounts(string $userId): array
    {
        $st = Database::pdo()->prepare('SELECT * FROM accounts WHERE user_id = ? AND deleted_at IS NULL ORDER BY created_at');
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    public static function emergencyEligibleResources(string $userId): array
    {
        $resources = [];
        foreach (self::listAccounts($userId) as $acc) {
            if ($acc['is_active']) {
                $resources[] = [
                    'source_type' => 'account', 'source_id' => $acc['id'], 'name' => $acc['name'],
                    'amount' => (int)$acc['current_balance'], 'liquidity' => 'high', 'is_emergency_eligible' => true,
                ];
            }
        }
        $st = Database::pdo()->prepare('SELECT * FROM assets WHERE user_id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        foreach ($st->fetchAll() as $asset) {
            if ($asset['is_emergency_eligible']) {
                $resources[] = [
                    'source_type' => 'asset', 'source_id' => $asset['id'], 'name' => $asset['name'],
                    'amount' => (int)$asset['current_total_value'],
                    'liquidity' => $asset['liquidity_class'],
                    'is_emergency_eligible' => true,
                ];
            }
        }
        return $resources;
    }

    // ————— snapshot محاسباتی —————
    public static function computeSnapshot(string $userId): array
    {
        $pdo = Database::pdo();
        $accounts = self::listAccounts($userId);
        $st = $pdo->prepare('SELECT * FROM assets WHERE user_id = ? AND deleted_at IS NULL');
        $st->execute([$userId]);
        $assets = $st->fetchAll();
        $st = $pdo->prepare("SELECT * FROM liabilities WHERE user_id = ? AND deleted_at IS NULL AND status != 'settled'");
        $st->execute([$userId]);
        $liabilities = $st->fetchAll();

        // نرخ ارز دستی مدیر — PRD 6.4
        $fx = [];
        $rates = $pdo->query('SELECT base_currency, rate FROM exchange_rates WHERE quote_currency = "IRR" ORDER BY effective_at DESC')->fetchAll();
        foreach ($rates as $rate) {
            if (!isset($fx[$rate['base_currency']])) $fx[$rate['base_currency']] = (float)$rate['rate'];
        }

        $nw = (new NetWorthCalculator())->evaluate(
            array_map(fn($a) => ['id' => $a['id'], 'current_balance' => (int)$a['current_balance'], 'currency' => $a['currency_code']], $accounts),
            array_map(fn($a) => ['id' => $a['id'], 'current_total_value' => (int)$a['current_total_value'], 'currency' => $a['currency_code']], $assets),
            array_map(fn($l) => ['id' => $l['id'], 'remaining_amount' => (int)$l['remaining_amount']], $liabilities),
            $fx
        );

        // آخرین دوره‌ها برای درآمد/هزینه/هزینه ضروری
        $flows = self::listCashFlows($userId);
        $latest = $flows[0] ?? null;
        $income = $latest ? (int)$latest['income_total'] : 0;
        $expense = $latest ? (int)$latest['expense_total'] : 0;
        $essential = $latest ? (int)$latest['essential_expense_total'] : 0;

        // ضربه‌گیر
        $ef = (new EmergencyFundCalculator())->evaluate($essential, self::emergencyEligibleResources($userId));

        // بدهی مشکل‌ساز
        $debt = (new DebtRiskEvaluator())->evaluate(
            array_map(fn($l) => ['remaining' => (int)$l['remaining_amount'], 'installment' => $l['installment_amount'] !== null ? (int)$l['installment_amount'] : null, 'rate' => $l['interest_rate'] !== null ? (float)$l['interest_rate'] : null, 'is_overdue' => (bool)$l['is_overdue']], $liabilities),
            $income
        );

        $savingsRate = $income > 0 ? ($income - $expense) / $income : null;

        return [
            'net_worth' => $nw,
            'cashflow' => ['income' => $income, 'expense' => $expense, 'essential_expense' => $essential, 'savings_rate' => $savingsRate, 'period_key' => $latest['period_key'] ?? null],
            'emergency_fund' => $ef,
            'debt_risk' => $debt,
            'counts' => ['accounts' => count($accounts), 'assets' => count($assets), 'liabilities' => count($liabilities)],
        ];
    }

    public static function persistSnapshot(string $userId, array $metrics): void
    {
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO financial_snapshots (id, user_id, snapshot_date, period_key, total_assets, total_liabilities, net_worth, income_total, expense_total, savings_rate, emergency_fund_eligible_total, calculation_version, source_data_version, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            Uuid::v4(), $userId, gmdate('Y-m-d'), $metrics['cashflow']['period_key'],
            $metrics['net_worth']['accounts_total'] + $metrics['net_worth']['assets_total'],
            $metrics['net_worth']['liabilities_total'], $metrics['net_worth']['net_worth'],
            $metrics['cashflow']['income'], $metrics['cashflow']['expense'], $metrics['cashflow']['savings_rate'],
            $metrics['emergency_fund']['eligible_amount'],
            'calc-1.0', 'data-1.0', gmdate('c'),
        ]);
    }

    // ————— دسته‌بندی‌ها —————
    public static function listExpenseCategories(): array
    {
        return Database::pdo()->query('SELECT * FROM expense_categories WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
    }
    public static function listIncomeCategories(): array
    {
        return Database::pdo()->query('SELECT * FROM income_categories WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
    }
}
