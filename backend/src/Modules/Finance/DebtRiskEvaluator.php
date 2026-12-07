<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Finance;

/**
 * DebtRiskEvaluator — PRD 6.5 / فاز ۸: بدهی مشکل‌ساز چندمعیاره
 * معیارها: نسبت بدهی به درآمد، فشار اقساط، تأخیر، نرخ سود، توان بازپرداخت.
 * قواعد قابل تنظیم؛ خروجی score + دلایل قابل توضیح (PRD ارزش ۴).
 */
final class DebtRiskEvaluator
{
    /** آستانه‌های پیش‌فرض — قابل تنظیم از system_settings (pyramid params) */
    public const THRESHOLDS = [
        'dti_warn' => 30,        // درصد بدهی/درآمد سالانه — هشدار
        'dti_high' => 50,        // درصد — ریسک بالا
        'installment_burden_warn' => 25, // درصد قسط/درآمد
        'installment_burden_high' => 40,
        'overdue_penalty' => 2,  // عدد وزن تأخیر
        'rate_warn' => 18,       // درصد سود سالانه
        'rate_high' => 30,
    ];

    /**
     * @param array<int, array{remaining:int, installment:?int, rate:?float, is_overdue:bool}> $liabilities
     * @param int $monthlyIncome (ریال)
     */
    public function evaluate(array $liabilities, int $monthlyIncome): array
    {
        $totalRemaining = 0;
        $totalInstallments = 0;
        $overdueCount = 0;
        foreach ($liabilities as $liab) {
            $totalRemaining += (int)$liab['remaining'];
            if (!empty($liab['installment'])) $totalInstallments += (int)$liab['installment'];
            if (!empty($liab['is_overdue'])) $overdueCount++;
        }

        $signals = [];
        $score = 0;

        if ($monthlyIncome > 0) {
            $dti = $this->pct100($totalRemaining, $monthlyIncome * 12); // نسبت سالانه
            if ($dti !== null) {
                if ($dti >= self::THRESHOLDS['dti_high'] * 100) { $score += 3; $signals[] = ['key' => 'dti_high', 'value_x100' => $dti, 'message' => 'مجموع بدهی نسبت به درآمد سالانه بسیار بالاست.']; }
                elseif ($dti >= self::THRESHOLDS['dti_warn'] * 100) { $score += 2; $signals[] = ['key' => 'dti_warn', 'value_x100' => $dti, 'message' => 'مجموع بدهی نسبت به درآمد در محدوده هشدار است.']; }
            }
            $burden = $this->pct100($totalInstallments, $monthlyIncome);
            if ($burden !== null) {
                if ($burden >= self::THRESHOLDS['installment_burden_high'] * 100) { $score += 3; $signals[] = ['key' => 'burden_high', 'value_x100' => $burden, 'message' => 'اقساط ماهانه سهم بزرگی از درآمد شما را می‌گیرد.']; }
                elseif ($burden >= self::THRESHOLDS['installment_burden_warn'] * 100) { $score += 2; $signals[] = ['key' => 'burden_warn', 'value_x100' => $burden, 'message' => 'فشار اقساط در محدوده هشدار است.']; }
            }
        } else {
            $signals[] = ['key' => 'no_income_data', 'value_x100' => null, 'message' => 'برای تحلیل دقیق، درآمد ماهانه را ثبت کنید.'];
        }

        if ($overdueCount > 0) {
            $score += self::THRESHOLDS['overdue_penalty'] * $overdueCount;
            $signals[] = ['key' => 'overdue', 'value_x100' => $overdueCount, 'message' => 'بدهی سررسید گذشته دارید.'];
        }

        $highRateCount = 0;
        foreach ($liabilities as $liab) {
            if (!empty($liab['rate']) && $liab['rate'] >= self::THRESHOLDS['rate_warn']) {
                $highRateCount++;
                if ($liab['rate'] >= self::THRESHOLDS['rate_high']) $score += 1;
                else $score += 1;
            }
        }
        if ($highRateCount > 0) {
            $signals[] = ['key' => 'rate_high', 'value_x100' => $highRateCount, 'message' => 'نرخ سود بعضی از بدهی‌ها بالاست.'];
        }

        $isProblem = $score >= 3 || $overdueCount > 0;

        return [
            'total_remaining' => $totalRemaining,
            'total_installments' => $totalInstallments,
            'overdue_count' => $overdueCount,
            'score' => $score,
            'is_problem' => $isProblem,
            'severity' => $score >= 6 ? 'high' : ($isProblem ? 'medium' : 'low'),
            'signals' => $signals,
        ];
    }

    /** درصد ×100 integer-safe */
    private function pct100(int $num, int $den): ?int
    {
        if ($den <= 0) return null;
        return intdiv($num * 10000, $den); // (num/den)*100*100
    }
}
