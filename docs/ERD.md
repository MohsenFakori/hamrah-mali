# ERD همراه مالی — نسخه ۱.۰ (فاز ۲)

> کلیدها: UUID (string 36) برای موجودیت‌های قابل ایجاد آفلاین؛ مبالغ integer ریال (ADR-004)؛ timestamps UTC ISO-8601؛ soft delete با `deleted_at` (tombstone)؛ `version` برای optimistic concurrency.

## دیاگرام روابط کلیدی (متنی)

```text
users ─┬─ user_profiles (1:1)
       ├─ user_roles (n:m) ─ roles ─ role_permissions ─ permissions
       ├─ personal_access_tokens (1:n, خروج همان دستگاه)
       ├─ auth_otp_challenges (1:n)
       ├─ client_devices (1:n — شناسه فنی sync)
       ├─ subscriptions (1:n) ─ plans ─ plan_entitlements
       ├─ financial_periods (1:n) [unique(user, period_key)]
       │     └─ monthly_cash_flows (1:1) ─ cash_flow_items (1:n → expense/income_categories)
       │     └─ budgets (1:1 per period) ─ budget_items (n → expense_categories)
       ├─ accounts (1:n) ─┐
       ├─ assets (1:n → asset_categories) ─┤→ goal_allocations (source_type/source_id)
       ├─ liabilities (1:n) ─┘
       ├─ financial_goals (1:n) ─ goal_allocations (1:n) ─ goal_milestones (1:n)
       ├─ emergency_fund_profiles (1:1) + emergency_fund_contributions (1:n)
       ├─ financial_snapshots (1:n, تاریخچه مقایسه)
       ├─ pyramid_assessments (1:n) ─ pyramid_rule_sets (نسخه‌بندی) ─ pyramid_rules ─ pyramid_levels
       │     └─ pyramid_level_history (1:n, ارتقا/تنزل + علت)
       ├─ financial_alerts / action_recommendations / user_action_history
       ├─ user_lesson_progress / user_exercise_submissions / user_checklist_progress
       ├─ notifications ─ notification_templates / notification_policies / notification_delivery_logs
       └─ support_requests / feedback_entries / financial_notes / search_documents

سرور: sync_changes (event log سراسری + idempotency_key unique) + sync_cursors (user, device)
مدیریت: admin_audit_events (actor + target + before/after خلاصه) + system_settings + feature_flags
```

## Data Dictionary (گزیده مهم‌ترین ستون‌ها)

| جدول | ستون | نوع | توضیح فارسی |
|---|---|---|---|
| users | mobile | TEXT unique | شماره موبایل با فرمت ۰۹… |
| users | password_hash | TEXT | bcrypt cost 12 |
| monthly_cash_flows | income_total | BIGINT | درآمد ماه، ریال |
| monthly_cash_flows | essential_expense_total | BIGINT | هزینه ضروری ماه، ریال |
| accounts | current_balance | BIGINT | موجودی snapshot کاربر |
| assets | current_total_value | BIGINT | ارزش فعلی کل، ریال |
| assets | liquidity_class | TEXT | high/medium/low — نقدشوندگی |
| assets | is_emergency_eligible | INT | جزء منابع ضربه‌گیر؟ |
| liabilities | remaining_amount | BIGINT | مبلغ باقی‌مانده |
| liabilities | is_overdue | INT | سررسید گذشته |
| financial_goals | origin | TEXT | user/system (پیشنهاد با پذیرش کاربر) |
| goal_allocations | (source_type, source_id, goal_id) | UNIQUE | منبع یکبار تخصیص |
| emergency_fund_profiles | minimum_months=3 / recommended_months=6 | INT | اهداف ضربه‌گیر |
| pyramid_rule_sets | version + effective_from/to | INT/TS | نسخه‌بندی قواعد |
| pyramid_assessments | confidence_status | TEXT | sufficient/insufficient (سطح نامشخص) |
| sync_changes | idempotency_key | TEXT unique | batch تکرار امن |
| exchange_rates | rate REAL + effective_at | نرخ دستی مدیر | با تاریخ اعتبار |

مستند کامل ستون‌ها: `backend/src/Database/Schema.php` (منبع واحد حقیقت برای MySQL و SQLite).
