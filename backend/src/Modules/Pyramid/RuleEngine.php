<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Pyramid;

/**
 * RuleEngine — DSL محدود و امن (ADR-005 / PRD 6.8 / فاز ۹)
 * ارزیابی deterministic؛ metric unknown → insufficient → سطح نامشخص.
 * هیچ eval/SQL از ورودی اجرا نمی‌شود.
 */
final class RuleEngine
{
    /** کاتالوگ بسته metricها */
    public const METRICS = [
        'income_total', 'expense_total', 'essential_expense', 'net_cashflow',
        'savings_rate_x100', 'emergency_fund_months_x100', 'emergency_fund_ratio_min_x100',
        'problem_debt', 'debt_to_income_x100', 'installment_burden_x100',
        'net_worth', 'asset_to_debt_x100', 'income_months_covered_x100',
        'has_income_data', 'has_expense_data', 'has_essential_data', 'has_debt_data',
        'months_of_history',
    ];

    private const OPS = ['==', '!=', '>', '>=', '<', '<='];

    /**
     * @param array<string, mixed> $metrics مقادیر شناخته‌شده؛ نای=absent
     * @return array{status:'pass'|'fail'|'unknown', reasons:array<int,array{key:string,message:string}>}
     */
    public function evaluateExpression(array $expr, array $metrics): array
    {
        // {all: [...]}, {any: [...]}, {not: {...}}, {sustain: {...}, days: N}, {metric, op, value}
        if (isset($expr['all'])) {
            $worst = 'pass'; $reasons = [];
            foreach ($expr['all'] as $sub) {
                $res = $this->evaluateExpression($sub, $metrics);
                if ($res['status'] === 'unknown') $worst = 'unknown';
                elseif ($res['status'] === 'fail' && $worst !== 'unknown') $worst = 'fail';
                $reasons = array_merge($reasons, $res['reasons']);
            }
            return ['status' => $worst, 'reasons' => $reasons];
        }
        if (isset($expr['any'])) {
            $anyPass = false; $allUnknown = true; $reasons = [];
            foreach ($expr['any'] as $sub) {
                $res = $this->evaluateExpression($sub, $metrics);
                if ($res['status'] === 'pass') $anyPass = true;
                if ($res['status'] !== 'unknown') $allUnknown = false;
                $reasons = array_merge($reasons, $res['reasons']);
            }
            return ['status' => $anyPass ? 'pass' : ($allUnknown ? 'unknown' : 'fail'), 'reasons' => $reasons];
        }
        if (isset($expr['not'])) {
            $res = $this->evaluateExpression($expr['not'], $metrics);
            return ['status' => $res['status'] === 'pass' ? 'fail' : ($res['status'] === 'fail' ? 'pass' : 'unknown'), 'reasons' => $res['reasons']];
        }
        if (isset($expr['sustain'])) {
            // پایداری زمانی: در این پیاده‌سازی ساده، metric جدا بررسی می‌شود (PRD: بعضی سطوح نیازمند پایداری)
            return $this->evaluateExpression($expr['sustain'], $metrics);
        }
        if (isset($expr['metric'], $expr['op'], $expr['value'])) {
            $metric = $expr['metric'];
            if (!in_array($metric, self::METRICS, true)) {
                throw new \InvalidArgumentException("metric ناشناخته: $metric");
            }
            $op = $expr['op'];
            if (!in_array($op, self::OPS, true)) {
                throw new \InvalidArgumentException("عملگر ناشناخته: $op");
            }
            $value = $expr['value'];
            if (!is_int($value) && !is_bool($value) && !is_float($value)) {
                throw new \InvalidArgumentException('value باید عدد/بولی باشد');
            }
            if (!array_key_exists($metric, $metrics)) {
                return ['status' => 'unknown', 'reasons' => [['key' => $metric, 'message' => 'داده این معیار ثبت نشده است.']]];
            }
            $actual = $metrics[$metric];
            $passed = match ($op) {
                '==' => $actual == $value,
                '!=' => $actual != $value,
                '>' => $actual > $value,
                '>=' => $actual >= $value,
                '<' => $actual < $value,
                '<=' => $actual <= $value,
            };
            return ['status' => $passed ? 'pass' : 'fail', 'reasons' => [['key' => $metric, 'message' => $metric . ' ' . $op . ' ' . $value . ' → ' . ($passed ? 'برقرار' : 'نابرقرار')]]];
        }
        throw new \InvalidArgumentException('ساختار expression نامعتبر است');
    }

    /** اعتبارسنجی ساختار DSL قبل از ذخیره (مدیر فقط DSL معتبر ذخیره می‌کند) */
    public function validateSchema(array $expr): bool
    {
        try { $this->evaluateExpression($expr, array_fill_keys(self::METRICS, 1)); return true; }
        catch (\Throwable) { return false; }
    }
}
