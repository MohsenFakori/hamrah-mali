<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Finance;

/**
 * EmergencyFundCalculator — PRD 6.7 / فاز ۸
 * حداقل ۳ ماه هزینه ضروری، مطلوب ۶ ماه؛ منابع واجد شرایط بر اساس نقدشوندگی.
 * همه محاسبات integer ریال (ADR-004)؛ بدون float در مبلغ.
 */
final class EmergencyFundCalculator
{
    public const MINIMUM_MONTHS_DEFAULT = 3;
    public const RECOMMENDED_MONTHS_DEFAULT = 6;

    /**
     * @param int $essentialMonthlyExpense هزینه ضروری ماهانه (ریال)
     * @param array<int, array{amount:int, liquidity:string, is_emergency_eligible:bool}> $resources
     *        منابع: accounts + assets (هرکدام eligible طبقه‌بندی شده‌اند)
     */
    public function evaluate(int $essentialMonthlyExpense, array $resources): array
    {
        $eligible = 0;
        foreach ($resources as $r) {
            if (($r['is_emergency_eligible'] ?? false) === true) {
                $eligible += (int)$r['amount'];
            }
        }

        $minimumTarget = $essentialMonthlyExpense * self::MINIMUM_MONTHS_DEFAULT;
        $recommendedTarget = $essentialMonthlyExpense * self::RECOMMENDED_MONTHS_DEFAULT;

        // پوشش ماهانه — با تقسیم صحیح ×100 برای دو رقم اعشار بدون float در مبلغ
        $monthsCovered = $essentialMonthlyExpense > 0 ? intdiv($eligible * 100, $essentialMonthlyExpense) : null;
        $ratioToMinimum = $minimumTarget > 0 ? intdiv($eligible * 100, $minimumTarget) : null;
        $ratioToRecommended = $recommendedTarget > 0 ? intdiv($eligible * 100, $recommendedTarget) : null;

        $status = 'insufficient_data';
        if ($essentialMonthlyExpense > 0) {
            if ($eligible >= $recommendedTarget) $status = 'achieved_recommended';
            elseif ($eligible >= $minimumTarget) $status = 'achieved_minimum';
            elseif ($eligible > 0) $status = 'building';
            else $status = 'empty';
        }

        return [
            'essential_monthly_expense' => $essentialMonthlyExpense,
            'eligible_amount' => $eligible,
            'minimum_months' => self::MINIMUM_MONTHS_DEFAULT,
            'recommended_months' => self::RECOMMENDED_MONTHS_DEFAULT,
            'minimum_target_amount' => $minimumTarget,
            'recommended_target_amount' => $recommendedTarget,
            'gap_to_minimum' => max(0, $minimumTarget - $eligible),
            'gap_to_recommended' => max(0, $recommendedTarget - $eligible),
            'months_covered_x100' => $monthsCovered,          // 250 = ۲٫۵ ماه
            'ratio_to_minimum_x100' => $ratioToMinimum,
            'ratio_to_recommended_x100' => $ratioToRecommended,
            'status' => $status,
        ];
    }

    /** هدف‌های کوچک تشویقی برای کاربر کم‌منبع — PRD 6.7 */
    public function suggestSmallSteps(int $essentialMonthlyExpense, int $eligible): array
    {
        if ($essentialMonthlyExpense <= 0) return [];
        $oneWeek = intdiv($essentialMonthlyExpense * 100, 4 * 100) * 100 / 100; // هزینه یک هفته
        $oneWeek = intdiv($essentialMonthlyExpense, 4);
        $steps = [];
        if ($eligible < $oneWeek) {
            $steps[] = ['title' => 'ذخیره هزینه یک هفته', 'target' => $oneWeek, 'cadence' => 'weekly'];
        }
        $halfMonth = intdiv($essentialMonthlyExpense, 2);
        if ($eligible < $halfMonth) {
            $steps[] = ['title' => 'ذخیره هزینه نیم‌ماه', 'target' => $halfMonth, 'cadence' => 'monthly'];
        }
        $steps[] = ['title' => 'رسیدن به پوشش یک ماه', 'target' => $essentialMonthlyExpense, 'cadence' => 'monthly'];
        return $steps;
    }
}
