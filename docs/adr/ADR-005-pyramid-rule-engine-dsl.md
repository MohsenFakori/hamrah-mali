# ADR-005: موتور قواعد هرم — DSL محدود و نسخه‌بندی‌شده

## وضعیت
پذیرفته‌شده (فاز ۰)

## زمینه
PRD 6.8/فاز ۹: قواعد سطح‌ها باید «Rule Set و شرط‌های AND/OR قابل مدیریت» باشند، نه کد پراکنده در UI؛ expression باید از DSL محدود و اعتبارسنجی‌شده استفاده کند؛ اجرای SQL یا کد دلخواه مدیر ممنوع؛ deterministic و replay-پذیر؛ نسخه‌بندی با effective_from/to؛ ارزیابی تاریخی باید نسخه قواعد خود را حفظ کند.

## تصمیم
1. DSL JSON با شِمای معتبر:
```json
{"all": [
  {"metric": "savings_rate", "op": ">=", "value": 0.10},
  {"any": [
    {"metric": "emergency_fund_months", "op": ">=", "value": 3},
    {"metric": "months_since_start", "op": ">=", "value": 6}
  ]},
  {"metric": "problem_debt", "op": "==", "value": false},
  {"sustain": {"metric": "net_cashflow", "op": ">", "value": 0}, "days": 90}
]}
```
- metrics یک کاتالوگ بسته است (enum): `income_total, expense_total, essential_expense, net_cashflow, savings_rate, emergency_fund_months, emergency_fund_eligible_ratio, problem_debt, debt_to_income, installment_burden, net_worth, asset_to_debt, income_months_covered, has_income_data, has_essential_data, months_since_start, …`
- operators: `==, !=, >, >=, <, <=` + `between` (ranges)؛ `sustain` معیار پایداری زمانی (PRD 6.8: «بعضی سطوح فوری، بعضی نیازمند پایداری زمانی»).
2. ارزیابی: Recursive-safe evaluator خالص PHP (`Pyramid\RuleEngine`) که input snapshot metric را به نتیجه pass/fail/unknown می‌برد؛ **unknown → insufficient data → سطح نامشخص** (PRD 6.8: پایین‌ترین سطح پیش‌فرض نمی‌شود).
3. نسخه‌بندی: `pyramid_rule_sets` با `version` + `effective_from/to`؛ هر `pyramid_assessments` به `rule_set_id` ارجاع می‌دهد؛ replay تاریخی از همان نسخه انجام می‌شود؛ تغییر گذشته ممنوع (immutable published sets).
4. هر قاعده `explanation_template` دارد → علت ارتقا/عدم ارتقا/تنزل قابل توضیح (PRD ارزش ۴).

## پیامد
- تست واحد هر rule با ورودی ثابت → خروجی تکرارپذیر (فاز ۹ acceptance).
- مدیر از پنل فقط DSL معتبر را می‌سازد (schema-validated)؛ هیچ eval() / SQL اداری اجرا نمی‌شود.
