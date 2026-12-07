<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Finance;

/**
 * NetWorthCalculator — PRD 6.3/6.4/فاز ۶: بدون دوباره‌شماری
 * accounts (موجودی نقدی) + assets (غیرحساب) − liabilities
 * حساب بانکی باید از فهرست دارایی‌ها جدا بماند (PRD 6.4)
 */
final class NetWorthCalculator
{
    /**
     * @param array<int, array{id:string, current_balance:int, currency:string}> $accounts
     * @param array<int, array{id:string, current_total_value:int, currency:string}> $assets
     * @param array<int, array{id:string, remaining_amount:int}> $liabilities
     * @param array<string, int> $fxRates نرخ به IRR (مثلاً ['USD' => 800000])
     */
    public function evaluate(array $accounts, array $assets, array $liabilities, array $fxRates = []): array
    {
        $totalAccounts = 0;
        $unrated = [];
        foreach ($accounts as $a) {
            $v = $this->toIrr((int)$a['current_balance'], $a['currency'], $fxRates);
            if ($v === null) { $unrated[] = $a['id']; continue; }
            $totalAccounts += $v;
        }
        $totalAssets = 0;
        foreach ($assets as $a) {
            $v = $this->toIrr((int)$a['current_total_value'], $a['currency'], $fxRates);
            if ($v === null) { $unrated[] = $a['id']; continue; }
            $totalAssets += $v;
        }
        $totalLiabilities = 0;
        foreach ($liabilities as $l) {
            $totalLiabilities += (int)$l['remaining_amount'];
        }

        return [
            'accounts_total' => $totalAccounts,
            'assets_total' => $totalAssets,
            'liabilities_total' => $totalLiabilities,
            'net_worth' => $totalAccounts + $totalAssets - $totalLiabilities,
            'unrated_currencies' => array_values(array_unique($unrated)),
        ];
    }

    private function toIrr(int $amount, string $currency, array $fx): ?int
    {
        if ($currency === 'IRR') return $amount;
        if (!isset($fx[$currency])) return null;
        return (int)round($amount * $fx[$currency]);
    }
}
