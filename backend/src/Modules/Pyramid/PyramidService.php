<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Pyramid;

use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;
use HamrahMali\Modules\Finance\FinanceService;

/**
 * PyramidService — فاز ۹: ارزیابی سطح کاربر، تاریخچه، بالاترین سطح تاریخی
 * سطح‌ها از بالا به پایین ارزیابی می‌شوند؛ داده ناکافی → insufficient (سطح نامشخص).
 */
final class PyramidService
{
    /** seed سطح‌های هفت‌گانه PRD 6.8 (قابل مدیریت از پنل + نسخه‌بندی) */
    public const SEED_LEVELS = [
        ['code' => 'no_income', 'name' => 'بی‌درآمدی', 'order' => 1, 'description' => 'درآمد پایدار وجود ندارد یا منابع مالی برای پوشش هزینه‌های پایه کافی نیست.'],
        ['code' => 'debt_burden', 'name' => 'بدهکاری', 'order' => 2, 'description' => 'تعهدات مالی و بدهی‌ها فشار قابل توجهی بر جریان نقدی وارد می‌کنند.'],
        ['code' => 'financial_capability', 'name' => 'توانایی مالی', 'order' => 3, 'description' => 'درآمد از هزینه‌ها بیشتر است و امکان پس‌انداز منظم و مدیریت بدهی وجود دارد.'],
        ['code' => 'financial_security', 'name' => 'امنیت مالی', 'order' => 4, 'description' => 'ذخیره اضطراری و سازوکارهای پایه برای مدیریت شوک‌های مالی شکل گرفته‌اند.'],
        ['code' => 'wealth_accumulation', 'name' => 'انباشت ثروت', 'order' => 5, 'description' => 'بخشی از مازاد مالی به‌صورت منظم به دارایی‌های مولد تبدیل می‌شود.'],
        ['code' => 'financial_freedom', 'name' => 'آزادی مالی', 'order' => 6, 'description' => 'درآمد و دارایی‌های پایدار، انتخاب‌های زندگی را مستقل‌تر از کار فعال می‌کنند.'],
        ['code' => 'beyond_freedom', 'name' => 'فراتر از آزادی مالی', 'order' => 7, 'description' => 'مرحله اختیاری پس از آزادی مالی.', 'optional' => true],
    ];

    /** Rule Set v1 — بر پایه domain-glossary.md (قابل بازبینی مالک محصول)
     *  سطح ۱ وقتی درآمد یا جریان نقدی مثبت نیست؛ هر سطح بالاتر پیش‌نیاز pass سطح‌های پایین‌تر دارد. */
    public const SEED_RULESET_V1 = [
        1 => ['all' => [
            ['metric' => 'has_income_data', 'op' => '==', 'value' => true],
            ['any' => [
                ['metric' => 'income_total', 'op' => '<=', 'value' => 0],
                ['metric' => 'net_cashflow', 'op' => '<=', 'value' => 0],
            ]],
        ]],
        2 => ['all' => [
            ['metric' => 'income_total', 'op' => '>', 'value' => 0],
            ['metric' => 'problem_debt', 'op' => '==', 'value' => true],
        ]],
        3 => ['all' => [
            ['metric' => 'net_cashflow', 'op' => '>', 'value' => 0],
            ['metric' => 'problem_debt', 'op' => '==', 'value' => false],
        ]],
        4 => ['all' => [
            ['metric' => 'net_cashflow', 'op' => '>', 'value' => 0],
            ['metric' => 'problem_debt', 'op' => '==', 'value' => false],
            ['metric' => 'emergency_fund_months_x100', 'op' => '>=', 'value' => 300], // ≥۳ ماه
        ]],
        5 => ['all' => [
            ['metric' => 'net_cashflow', 'op' => '>', 'value' => 0],
            ['metric' => 'problem_debt', 'op' => '==', 'value' => false],
            ['metric' => 'emergency_fund_months_x100', 'op' => '>=', 'value' => 600], // ≥۶ ماه
            ['metric' => 'savings_rate_x100', 'op' => '>=', 'value' => 1000],        // ≥۱۰٪
        ]],
        6 => ['all' => [
            ['metric' => 'emergency_fund_months_x100', 'op' => '>=', 'value' => 600],
            ['metric' => 'problem_debt', 'op' => '==', 'value' => false],
            ['metric' => 'income_months_covered_x100', 'op' => '>=', 'value' => 1200], // پوشش ۱۲ ماه
        ]],
        7 => ['all' => [
            ['metric' => 'problem_debt', 'op' => '==', 'value' => false],
            ['metric' => 'income_months_covered_x100', 'op' => '>=', 'value' => 2400], // پوشش ۲۴ ماه
        ]],
    ];

    public function levels(): array
    {
        return Database::pdo()->query('SELECT * FROM pyramid_levels WHERE is_active = 1 ORDER BY level_order')->fetchAll();
    }

    public function activeRuleSet(): ?array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT * FROM pyramid_rule_sets WHERE status='active' AND (effective_from IS NULL OR effective_from <= ?) ORDER BY version DESC LIMIT 1");
        $st->execute([gmdate('c')]);
        $rs = $st->fetch();
        return $rs ?: null;
    }

    /** ساخت metrics از داده واقعی کاربر (source of truth: جریان نقدی + snapshot) */
    public function metricsForUser(string $userId): array
    {
        $metrics = FinanceService::computeSnapshot($userId);
        $m = [];
        $cf = $metrics['cashflow'];
        // سطح ۱ معمولاً شرط منفی دارد (داده هست ولی درآمد نیست)؛ سطوح ۲+ نیازمند درآمد مثبت‌اند
        $m['income_total'] = $cf['income'];
        $m['expense_total'] = $cf['expense'];
        $m['essential_expense'] = $cf['essential_expense'];
        $m['net_cashflow'] = $cf['income'] - $cf['expense'];
        $m['savings_rate_x100'] = $cf['savings_rate'] !== null ? (int)round($cf['savings_rate'] * 100) : null;
        if ($metrics['counts']['liabilities'] > 0) $m['has_debt_data'] = true;
        if ($cf['income'] > 0 || $cf['expense'] > 0) {
            $m['has_income_data'] = true;
            $m['has_expense_data'] = true;
        }
        if ($cf['essential_expense'] > 0 || $metrics['emergency_fund']['essential_monthly_expense'] > 0) {
            $m['has_essential_data'] = true;
        }
        $ef = $metrics['emergency_fund'];
        $m['emergency_fund_months_x100'] = $ef['months_covered_x100'];
        $m['emergency_fund_ratio_min_x100'] = $ef['ratio_to_minimum_x100'];
        $m['problem_debt'] = $metrics['debt_risk']['is_problem'];
        $m['debt_to_income_x100'] = $metrics['debt_risk']['signals'][0]['value_x100'] ?? null;
        $m['net_worth'] = $metrics['net_worth']['net_worth'];
        $assets = $metrics['net_worth']['accounts_total'] + $metrics['net_worth']['assets_total'];
        $m['asset_to_debt_x100'] = $metrics['net_worth']['liabilities_total'] > 0 ? intdiv($assets * 10000, $metrics['net_worth']['liabilities_total']) : null;
        // income_months_covered: دارایی مولد فرضی — نسخه اول بر پایه net_worth/essential سالانه
        $annualEssential = $cf['essential_expense'] * 12;
        $m['income_months_covered_x100'] = $annualEssential > 0 ? intdiv($assets * 100, $annualEssential) : null;
        // metric با مقدار null باید غایب باشد (unknown)
        return array_filter($m, fn($v) => $v !== null);
    }

    /**
     * ارزیابی رسمی سطح — PRD 6.8: ماهانه یا با درخواست کاربر
     * خروجی: سطح فعلی یا «نامشخص» + معیارهای احرازشده/باقی‌مانده + explanation
     */
    public function assess(string $userId, string $trigger = 'user_requested'): array
    {
        $ruleSet = $this->activeRuleSet();
        if ($ruleSet === null) {
            throw HttpException::badRequest('قواعد هرم هنوز فعال نیست. با مدیر تماس بگیرید.');
        }
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM pyramid_rules WHERE rule_set_id = ? AND is_active = 1');
        $st->execute([$ruleSet['id']]);
        $rules = $st->fetchAll();

        $metrics = $this->metricsForUser($userId);
        $engine = new RuleEngine();

        $levels = $this->levels();
        $levelById = [];
        foreach ($levels as $l) $levelById[$l['id']] = $l;

        // ارزیابی از بالاترین سطح به پایین — سطح فعلی = بالاترین سطح pass که پیش‌نیازهای پایین‌ترش هم pass
        $results = [];
        $achieved = null;
        $hasUnknown = false;
        foreach (array_reverse($levels) as $level) {
            $rule = null;
            foreach ($rules as $rl) if ($rl['level_id'] === $level['id']) { $rule = $rl; break; }
            if ($rule === null) continue;
            $expr = json_decode($rule['expression_schema'], true) ?: [];
            $res = $engine->evaluateExpression($expr, $metrics);
            $results[$level['id']] = [
                'level' => $level, 'result' => $res,
                'expr' => $expr,
            ];
            if ($res['status'] === 'unknown') $hasUnknown = true;
        }

        // ترتیب منطقی: وضعیت هر سطح از قاعده خودش
        $statusByOrder = [];
        foreach ($levels as $level) {
            if (!isset($results[$level['id']])) { $statusByOrder[$level['level_order']] = 'unknown'; continue; }
            $statusByOrder[$level['level_order']] = $results[$level['id']]['result']['status'];
        }
        // سطح فعلی = بالاترین سطح pass (قواعد v1 از سطح ۳ به بالا cumulative هستند؛
        // سطح ۱/۲ شرط وضعیت منفی دارند و fail بودنشان به‌معنی بالاتر بودن کاربر است)
        $achievedOrder = 0;
        foreach ($levels as $level) {
            if (($statusByOrder[$level['level_order']] ?? '') === 'pass') {
                $achievedOrder = max($achievedOrder, (int)$level['level_order']);
            }
        }

        $confidence = 'sufficient';
        $currentLevelId = null;
        if ($achievedOrder === 0) {
            if ($hasUnknown || empty($metrics)) {
                $confidence = 'insufficient';
            } else {
                // داده هست ولی هیچ سطحی pass نیست — ارزیابی را با «نامشخص» گزارش نکنیم؛
                // پایین‌ترین سطحی که fail است به‌عنوان نزدیک‌ترین سطح هدف گزارش می‌شود
                foreach ($levels as $l) {
                    if (($statusByOrder[$l['level_order']] ?? '') === 'fail') { $currentLevelId = $l['id']; $achievedOrder = (int)$l['level_order']; break; }
                }
            }
        } else {
            foreach ($levels as $l) if ((int)$l['level_order'] === $achievedOrder) { $currentLevelId = $l['id']; break; }
        }

        // missing data
        $missing = [];
        foreach ($results as $lvlId => $r) {
            if ($r['result']['status'] === 'unknown') {
                foreach ($r['result']['reasons'] as $reason) $missing[] = $reason['message'];
                break; // فقط اولین سطح ناقص
            }
        }

        $assessmentId = Uuid::v4();
        $pdo->prepare(
            'INSERT INTO pyramid_assessments (id, user_id, rule_set_id, assessed_at, current_level_id, confidence_status, missing_data, explanation, trigger, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $assessmentId, $userId, $ruleSet['id'], gmdate('c'), $currentLevelId,
            $confidence, json_encode($missing, JSON_UNESCAPED_UNICODE) ?: '[]',
            $this->buildExplanation($achievedOrder, $results, $levelById),
            $trigger, gmdate('c'),
        ]);

        // تاریخچه تغییر سطح (PRD 6.8: زمان و علت ارتقا/تنزل)
        $this->recordHistory($userId, $currentLevelId, $assessmentId, $pdo);

        // سطح فعلی + بالاترین سطح تاریخی
        $highest = $this->highestEverLevel($userId);

        $checklist = [];
        foreach ($levels as $level) {
            $st = $statusByOrder[$level['level_order']] ?? 'unknown';
            $checklist[] = [
                'order' => (int)$level['level_order'],
                'code' => $level['code'],
                'name' => $level['name'],
                'status' => $st,
                'is_current' => (int)$level['level_order'] === $achievedOrder,
                'criteria' => $results[$level['id']]['result']['reasons'] ?? [],
            ];
        }

        return [
            'assessment_id' => $assessmentId,
            'rule_set' => ['id' => $ruleSet['id'], 'version' => (int)$ruleSet['version'], 'name' => $ruleSet['name']],
            'current_level' => $currentLevelId ? $levelById[$currentLevelId] : null,
            'current_level_order' => $currentLevelId ? (int)$levelById[$currentLevelId]['level_order'] : 0,
            'confidence' => $confidence,
            'missing_data' => $missing,
            'highest_level_ever' => $highest,
            'checklist' => $checklist,
            'explanation' => $this->buildExplanation($achievedOrder, $results, $levelById),
            'metrics_used' => array_keys($metrics),
        ];
    }

    private function recordHistory(string $userId, ?string $currentLevelId, string $assessmentId, \PDO $pdo): void
    {
        $st = $pdo->prepare('SELECT to_level_id FROM pyramid_level_history WHERE user_id = ? ORDER BY effective_at DESC LIMIT 1');
        $st->execute([$userId]);
        $prev = $st->fetch();
        $prevLevelId = $prev ? $prev['to_level_id'] : null;
        if ($prevLevelId !== $currentLevelId && $currentLevelId !== null) {
            $direction = $prevLevelId === null ? 'initial' : 'change';
            $pdo->prepare(
                'INSERT INTO pyramid_level_history (id, user_id, from_level_id, to_level_id, reason_code, reason_text, effective_at, assessment_id, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            )->execute([
                Uuid::v4(), $userId, $prevLevelId, $currentLevelId, $direction,
                'تغییر سطح نتیجه ارزیابی ' . gmdate('Y-m-d'), gmdate('c'), $assessmentId, gmdate('c'),
            ]);
        }
    }

    public function highestEverLevel(string $userId): ?array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT l.* FROM pyramid_level_history h JOIN pyramid_levels l ON l.id = h.to_level_id
             WHERE h.user_id = ? ORDER BY l.level_order DESC LIMIT 1'
        );
        $st->execute([$userId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function historyForUser(string $userId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT h.*, fl.name AS from_name, tl.name AS to_name, tl.level_order AS to_order
             FROM pyramid_level_history h
             LEFT JOIN pyramid_levels fl ON fl.id = h.from_level_id
             LEFT JOIN pyramid_levels tl ON tl.id = h.to_level_id
             WHERE h.user_id = ? ORDER BY h.effective_at DESC LIMIT 50'
        );
        $st->execute([$userId]);
        return $st->fetchAll();
    }

    private function buildExplanation(int $achievedOrder, array $results, array $levelById): string
    {
        if ($achievedOrder === 0) {
            return 'برای تعیین سطح، اطلاعات بیشتری لازم است. داده‌های ناقص را کامل کنید.';
        }
        $nextOrder = $achievedOrder + 1;
        $levelName = '';
        foreach ($levelById as $l) if ((int)$l['level_order'] === $achievedOrder) { $levelName = $l['name']; break; }
        $nextName = null;
        foreach ($levelById as $l) if ((int)$l['level_order'] === $nextOrder) { $nextName = $l['name']; break; }
        $nextBlockers = [];
        foreach ($results as $lvlId => $r) {
            if ($nextName !== null && isset($levelById[$lvlId]) && (int)$levelById[$lvlId]['level_order'] === $nextOrder && $r['result']['status'] !== 'pass') {
                foreach ($r['result']['reasons'] as $reason) $nextBlockers[] = $reason['message'];
            }
        }
        $ex = "سطح فعلی شما «{$levelName}» است.";
        if ($nextName && $nextBlockers) {
            $ex .= ' برای رسیدن به «' . $nextName . '»: ' . implode('؛ ', array_slice($nextBlockers, 0, 3));
        }
        return $ex;
    }

    /** seed قواعد نسخه ۱ (idempotent) */
    public static function seed(): void
    {
        $pdo = Database::pdo();
        foreach (self::SEED_LEVELS as $lv) {
            $st = $pdo->prepare('SELECT id FROM pyramid_levels WHERE code = ?');
            $st->execute([$lv['code']]);
            if (!$st->fetch()) {
                $pdo->prepare('INSERT INTO pyramid_levels (id, code, name, description, level_order, is_optional, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,1,?,?)')
                    ->execute([Uuid::v4(), $lv['code'], $lv['name'], $lv['description'], $lv['order'], (int)($lv['optional'] ?? 0), gmdate('c'), gmdate('c')]);
            }
        }
        $st = $pdo->prepare("SELECT id FROM pyramid_rule_sets WHERE version = 1");
        $st->execute();
        if (!$st->fetch()) {
            $rsId = Uuid::v4();
            $pdo->prepare('INSERT INTO pyramid_rule_sets (id, name, version, status, effective_from, created_at) VALUES (?,?,?,?,?,?)')
                ->execute([$rsId, 'قواعد نسخه ۱ — واژه‌نامه دامنه', 1, 'active', gmdate('c'), gmdate('c')]);
            $levels = $pdo->query('SELECT id, level_order FROM pyramid_levels')->fetchAll();
            $levelIdsByOrder = [];
            foreach ($levels as $l) $levelIdsByOrder[(int)$l['level_order']] = $l['id'];
            foreach (self::SEED_RULESET_V1 as $order => $expr) {
                if (!isset($levelIdsByOrder[$order])) continue;
                $pdo->prepare('INSERT INTO pyramid_rules (id, rule_set_id, level_id, rule_key, expression_schema, priority, explanation_template, is_active, created_at) VALUES (?,?,?,?,?,100,?,1,?)')
                    ->execute([
                        Uuid::v4(), $rsId, $levelIdsByOrder[$order], "level_{$order}_v1",
                        json_encode($expr, JSON_UNESCAPED_UNICODE), 'معیارهای سطح ' . $order, gmdate('c'),
                    ]);
            }
        }
    }
}
