<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Finance;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;
use HamrahMali\Core\Validator;

/** مسیرهای مالی — /api/v1/finance/* (فاز ۵/۶/۸) */
return function (\HamrahMali\Core\Router $router): void {
    $router->group('/api/v1/finance', function (\HamrahMali\Core\Router $r): void {
        $auth = fn(Request $req): array => AuthContext::resolve($req) ?? throw HttpException::unauthorized();

        // ————— درآمد/هزینه ماهانه (فاز ۵) —————
        $r->post('/cash-flow', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new Validator())
                ->required($req->body(), ['period_key', 'income_total', 'expense_total'])
                ->periodKey($req->input('period_key'))
                ->amountString($req->input('income_total'), 'income_total')
                ->amountString($req->input('expense_total'), 'expense_total')
                ->amountString($req->input('essential_expense_total') ?? '0', 'essential_expense_total');
            $v->throwIfInvalid();
            $flow = FinanceService::upsertCashFlow(
                AuthContext::userId(),
                (string)$req->input('period_key'),
                (int)$req->input('income_total'),
                (int)$req->input('expense_total'),
                (int)($req->input('essential_expense_total') ?? 0),
                $req->input('notes')
            );
            return Response::success($flow);
        });

        $r->get('/cash-flows', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success(FinanceService::listCashFlows(AuthContext::userId()));
        });

        $r->get('/snapshot', function (Request $req) use ($auth): Response {
            $auth($req);
            $metrics = FinanceService::computeSnapshot(AuthContext::userId());
            return Response::success($metrics);
        });

        $r->get('/categories', function (Request $req) use ($auth): Response {
            $auth($req);
            return Response::success([
                'expense' => FinanceService::listExpenseCategories(),
                'income' => FinanceService::listIncomeCategories(),
            ]);
        });

        $r->get('/emergency-fund', function (Request $req) use ($auth): Response {
            $auth($req);
            $userId = AuthContext::userId();
            $resources = FinanceService::emergencyEligibleResources($userId);
            $pdo = \HamrahMali\Core\Database::pdo();
            $st = $pdo->prepare('SELECT essential_monthly_expense FROM emergency_fund_profiles WHERE user_id = ?');
            $st->execute([$userId]);
            $row = $st->fetch();
            // اگر پروفایل نیست، از آخرین جریان نقدی استفاده کن
            $essential = $row ? (int)$row['essential_monthly_expense'] : 0;
            if ($essential === 0) {
                $flows = FinanceService::listCashFlows($userId);
                if (isset($flows[0])) $essential = (int)$flows[0]['essential_expense_total'];
            }
            $calc = (new EmergencyFundCalculator());
            $eval = $calc->evaluate($essential, $resources);
            $eval['small_steps'] = $calc->suggestSmallSteps($essential, $eval['eligible_amount']);
            $eval['resources'] = $resources;
            return Response::success($eval);
        });

        $r->put('/emergency-fund/essential-expense', function (Request $req) use ($auth): Response {
            $auth($req);
            $v = (new Validator())->required($req->body(), ['amount'])->amountString($req->input('amount'), 'amount');
            $v->throwIfInvalid();
            $userId = AuthContext::userId();
            $amount = (int)$req->input('amount');
            $pdo = \HamrahMali\Core\Database::pdo();
            $st = $pdo->prepare('SELECT id FROM emergency_fund_profiles WHERE user_id = ?');
            $st->execute([$userId]);
            $row = $st->fetch();
            $calc = (new EmergencyFundCalculator())->evaluate($amount, FinanceService::emergencyEligibleResources($userId));
            if ($row) {
                $pdo->prepare('UPDATE emergency_fund_profiles SET essential_monthly_expense=?, minimum_target_amount=?, recommended_target_amount=?, eligible_amount=?, calculation_date=?, calculation_version=?, version=version+1, updated_at=? WHERE user_id=?')
                    ->execute([$amount, $calc['minimum_target_amount'], $calc['recommended_target_amount'], $calc['eligible_amount'], gmdate('c'), 'calc-1.0', gmdate('c'), $userId]);
            } else {
                $pdo->prepare('INSERT INTO emergency_fund_profiles (id, user_id, essential_monthly_expense, minimum_target_amount, recommended_target_amount, eligible_amount, calculation_date, calculation_version, version, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?)')
                    ->execute([\HamrahMali\Core\Uuid::v4(), $userId, $amount, $calc['minimum_target_amount'], $calc['recommended_target_amount'], $calc['eligible_amount'], gmdate('c'), 'calc-1.0', gmdate('c'), gmdate('c')]);
            }
            return Response::success($calc);
        });

        $r->get('/debt-risk', function (Request $req) use ($auth): Response {
            $auth($req);
            $userId = AuthContext::userId();
            $pdo = \HamrahMali\Core\Database::pdo();
            $st = $pdo->prepare("SELECT remaining_amount, installment_amount, interest_rate, is_overdue FROM liabilities WHERE user_id=? AND deleted_at IS NULL AND status != 'settled'");
            $st->execute([$userId]);
            $liabs = array_map(fn($l) => [
                'remaining' => (int)$l['remaining_amount'],
                'installment' => $l['installment_amount'] !== null ? (int)$l['installment_amount'] : null,
                'rate' => $l['interest_rate'] !== null ? (float)$l['interest_rate'] : null,
                'is_overdue' => (bool)$l['is_overdue'],
            ], $st->fetchAll());
            $flows = FinanceService::listCashFlows($userId);
            $income = isset($flows[0]) ? (int)$flows[0]['income_total'] : 0;
            return Response::success((new DebtRiskEvaluator())->evaluate($liabs, $income));
        });
    });
};
