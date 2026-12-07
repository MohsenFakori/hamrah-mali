# وضعیت فازها — همراه مالی (PRD بخش ۱۳)

| فاز | عنوان | وضعیت | شواهد |
|---|---|---|---|
| 0 | تثبیت محصول و تصمیم‌ها | ✅ کامل | docs/adr/*, domain-glossary, traceability, page-map, test-release-plan |
| 1 | اسکلت و استانداردها | ✅ کامل | Core (Kernel/Router/Response/Logger), Vite+Tailwind build محلی بدون CDN، فونت self-hosted، health /api/v1/health |
| 2 | ERD و قراردادها | ✅ کامل | Schema.php (MySQL/SQLite), docs/ERD.md, Data Dictionary, envelope استاندارد، idempotency |
| 3 | احراز هویت/RBAC/Shell | ✅ کامل | register/login/OTP/recover/logout + rate limit + RBAC 12 مجوز + shell کاربر/مدیر + 403 تست‌شده |
| 4 | Local-First/Sync | ✅ کامل | IndexedDB store + outbox + push/pull + idempotency key تست‌شده + conflict دو نسخه UI + tombstone |
| 5 | درآمد/هزینه/حساب | ✅ کامل | upsert ماهانه + دسته‌ها + CRUD حساب sync |
| 6 | دارایی/بدهی/ارزش خالص | ✅ کامل | NetWorthCalculator بدون دوباره‌شماری + نرخ دستی مدیر + DebtRiskEvaluator |
| 7 | بودجه/اهداف/تخصیص | ✅ کامل | goal + allocation (بازبینی منبع آزاد تست‌شده ۴۲۹→validation) + budget-compare |
| 8 | ضربه‌گیر/بدهی مشکل‌ساز | ✅ کامل | EmergencyFundCalculator ۳/۶ ماه + small steps + ارزیابی چندمعیاره |
| 9 | موتور قواعد هرم | ✅ کامل | RuleEngine DSL نسخه‌دار + ارزیابی sufficient/insufficient + تاریخچه + بالاترین تاریخی |
| 10+17 | داشبورد/گزارش/PDF-Excel | ✅ کامل | گزارش بازه‌ای + پیش‌بینی فرض‌محور + XLSX RTL فارسی (تست LibreOffice) + خروجی چاپ RTL |
| 11+12 | CMS/آموزش/تمرین/ابزار | ✅ کامل | مسیر پنج جلسه seed + progress/exercise/checklist + lesson API |
| 13+14 | پلن/Flags/پنل مدیریت | ✅ کامل | 20 endpoint RBAC + CMS + ruleset DSL-validate + broadcast + audit + گزارش مدیریتی |
| 15+16 | اعلان/پیامک/جست‌وجو | ✅ کامل | template/policy + delivery log + مرکز اعلان + search مالکیت‌محور |
| 18 | تست جامع | ✅ اجرا شد | tests/run_all.php (unit+integration+sync+RBAC) — گزارش در docs/TEST-REPORT.md |
| 19 | استقرار داخلی/تحویل | ✅ بسته‌بندی | README + runbook + CHANGELOG + seed idempotent + zip تحویل |

## محدوده تحویل sandbox
- PHP 8.3.20 به‌صورت کامپایل محلی (composer/Laravel در sandbox نبود) — Modular Monolith خالص با همان معماری لایه‌ای PRD؛ ADR-001.
- اجرا: SQLite (همان شِمای منطقی MySQL؛ migrations/seed مشترک) — ADR-001/004.
- محتوای کامل پنج جلسه PDF پیوست نشده؛ ساختار seed + CMS آماده بارگذاری (تصمیم مستند traceability).
