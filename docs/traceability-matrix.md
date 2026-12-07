# ماتریس Traceability — PRD ↔ پیاده‌سازی (فاز ۰ فعالیت ۱)

هر نیازمندی PRD به شناسه دارد (FR-x.y / NFR / AR). ستون «وضعیت» در تحویل نهایی به‌روز می‌شود.

| شناسه PRD | شرح | فاز(ها) | محل پیاده‌سازی |
|---|---|---|---|
| FR6.1 | ثبت‌نام/ورود/OTP/بازیابی/rate-limit | 3 | `Modules/Identity`, `frontend/src/pages/auth` |
| FR6.2 | درآمد/هزینه ماهانه + دسته + اصلاح + تاریخچه | 5,7 | `Modules/Finance`, `pages/income-expense` |
| FR6.3 | حساب‌ها؛ تفکیک از دارایی؛ بدون انتقال وجه | 5 | `Finance/AccountService`, `pages/accounts` |
| FR6.4 | دارایی‌ها؛ مقدار/واحد/ارزش تفکیک؛ نرخ دستی | 6 | `Finance/AssetService`, `pages/assets` |
| FR6.5 | بدهی‌ها + بدهی مشکل‌ساز چندمعیاره | 6,8 | `Finance/DebtRiskEvaluator`, `pages/liabilities` |
| FR6.6 | اهداف + پیشنهادی + تخصیص بدون دوباره‌شماری | 7 | `Modules/Goals`, `pages/goals` |
| FR6.7 | ضربه‌گیر ۳/۶ ماه + طبقه‌بندی نقدشوندگی + هدف‌های کوچک | 8 | `Finance/EmergencyFundCalculator`, `pages/emergency-fund` |
| FR6.8 | هرم ۷ سطح + نسخه‌بندی + insufficient data | 9 | `Modules/Pyramid`, `pages/status` |
| FR6.9 | آموزش + مسیر + پیش‌نیاز + قواعد بازشدن | 11,12 | `Modules/Learning`, `pages/learn` |
| FR6.10 | گزارش/روند/سناریو/PDF/Excel | 10,17 | `Modules/Reporting`, `pages/reports` |
| FR6.11 | اعلان درون‌برنامه‌ای/پیامک + policy | 15 | `Modules/Notifications`, `pages/notifications` |
| FR6.12 | جست‌وجو/یادداشت/بازخورد/پشتیبانی | 15,16 | `Modules/Search`,`pages/notes,support` |
| FR6.13 | پنل مدیریت کامل + CMS + پلن + flags | 13,14 | `Modules/Admin`,Entitlement, `pages/admin/*` |
| NFR7 | UX سادگی/RTL/responsive/dark-only | همه | `frontend/src/styles/tokens.css`, کامپوننت‌ها |
| NFR8.1 | Modular monolith + API v1 + integer money | 1,2 | `Core/Kernel`, `ADR-004` |
| NFR8.4 | Local-First + sync + conflict | 4 | `frontend/src/data/*`, `Modules/Sync` |
| NFR8.5 | امنیت/audit/RBAC backend-enforce | 3,14,18 | `Core/Middleware`, `Admin/Audit` |
| NFR8.6 | backup/retention/runbook | 19 | `deploy/backup*`, `docs/runbook` |
| NFR9 | مدل داده کامل | 2 | `backend/database/migrations`, `docs/ERD.md` |
| NFR10 | استاندارد API envelope/OpenAPI/کدنویسی | 1,2 | `Core/Response`, `docs/openapi.yaml` |
| AR11 | معیار پذیرش سراسری ۱۰بندی | 18 | `tests/`, گزارش تست |
| AR13 | فازبندی ۰ تا ۱۹ | همه | این repo + `docs/PHASES.md` |

## ابهام‌های PRD بخش ۱۲ و تصمیم فاز صفر

| موضوع | تصمیم مستند | مبنای PRD |
|---|---|---|
| فریم‌ورک فرانت | Vanilla TS + Vite + Tailwind v4 | ADR-002 (ارزیابی الزامی انجام شد) |
| انتقال وجه بین حساب‌ها | **فعال نیست**؛ مدل داده و ledger آینده مسدود نیست | PRD 6.3 |
| منبع حقیقت موجودی | snapshot معلن کاربر؛ فیلد نهایی `current_balance` | PRD فاز۰-۴ |
| تاریخچه/قیمت خرید دارایی | خارج MVP؛ schema آماده | PRD 12 |
| عناوین هفت سطح | هفت‌گانه PRD 6.8 (نه UI Kit)؛ قابل تغییر از پنل | PRD 6.8 |
| ایمیل | اختیاری؛ فقط برای بازیابی | PRD 12 |
| پرداخت | زیرساخت پلن بدون درگاه | PRD 6.13/فاز ۱۳ |
| اعلان کاربر-کنترل | ندارد؛ مدیریت سیستم/مدیر | PRD 6.11 |
| خروجی پشتیبان کاربر | فقط PDF/Excel | PRD 6.10/106 |
| مدیریت دستگاه‌ها | فقط خروج همان دستگاه | PRD 8.4 |
| هزینه ضروری | دسته‌های essential قابل اصلاح | PRD 12 |
| محتوای پنج جلسه | PDFها پیوست نشده؛ ساختار مسیر پنج‌گانه seed مستند و قابل بارگذاری از CMS | PRD فاز ۰-۱۲ |
