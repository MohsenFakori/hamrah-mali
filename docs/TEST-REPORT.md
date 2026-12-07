# گزارش تست — فاز ۱۸ (اجرای ۲۰۲۶-۱۲-۰۷)

**نتیجه: ۴۳ پاس / ۰ fail** (`php tests/run_all.php`)

- Unit دامنه: EmergencyFundCalculator (۸: اهداف ۳/۶ ماه، پوشش، کسری، منابع واجد شرایط، هدف‌های کوچک) · DebtRiskEvaluator (۳: چندمعیاره، تأخیر، سبک) · NetWorthCalculator (۳: بدون دوباره‌شماری، نرخ دستی، ارز بدون نرخ) · RuleEngine DSL (۷: pass/fail/unknown، رد metric/op نامعتبر، validateSchema).
- Integration: شِمای ۴۵+ جدول + tombstone + sync_changes · هرم: عناوین PRD 6.8، insufficient بدون داده، سطح ۳→۴ با ضربه‌گیر، فشار بدهی مشکل‌ساز · HTTP از طریق Kernel: health 200، ثبت‌نام/ورود+توکن، ثبت جریان، RBAC 403 کاربر عادی، sync create، idempotency duplicate، conflict دو-نسخه بدون LWW.
- Frontend: build Vite موفق بدون هیچ مرجع CDN؛ خروجی Excel RTL با integrity ZIP + باز شدن در LibreOffice (تبدیل CSV فارسی صحیح).

## سناریوهای دستی مؤیّد شده (smoke HTTP واقعی)
auth کامل، admin dashboard RBAC، snapshot، emergency-fund (۳/۶ ماه + small steps)، تخصیص هدف + منع تخصیص بیش از موجودی، گزارش بازه‌ای + پیش‌بینی فرض‌محور، هرم assess (سطح ۳ برای داده مثبت بدون بدهی؛ insufficient برای کاربر بی‌داده).
