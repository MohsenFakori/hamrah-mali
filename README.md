# همراه مالی — پلتفرم مدیریت مالی شخصی و راهنمای رشد مالی

پیاده‌سازی کامل PRD نسخه ۱.۰ (فازهای ۰ تا ۱۹) — فارسی، RTL، Local-First.

## معماری (PRD بخش ۸)
- **Backend**: Modular Monolith PHP 8.3 (بدون وابستگی composer در sandbox — ADR-001) با لایه‌های Presentation/Application/Domain/Infrastructure؛ API نسخه‌بندی‌شده `/api/v1` با envelope یکسان (PRD 10.1)؛ مبالغ integer ریال (ADR-004).
- **Frontend**: TypeScript-less vanilla JS (ESM) + Vite + Tailwind v4 با build محلی — هیچ CDN در production (PRD 7.2)؛ فونت Vazirmatn self-hosted؛ آیکون‌های SVG آفلاین.
- **Local-First**: IndexedDB منبع تعامل؛ outbox + sync engine (push/pull + idempotency + conflict UI + tombstone)؛ تعارض بدون LWW خاموش (ADR-003).
- **Database**: شِمای منطقی واحد → MySQL (تولید) / SQLite (اجرای داخلی و تست). 

## راه‌اندازی سریع
```bash
# Backend (PHP 8.3+ با ext: pdo_sqlite, mbstring, bcmath, curl, openssl)
cd backend && cp .env.example .env              # سپس ADMIN_PASSWORD و ADMIN_INVITE_CODE را تغییر دهید
php database/seeds/seed.php                     # شِما + seed idempotent
php -S 127.0.0.1:8088 -t public public/index.php  # APP_ENV=development

# Frontend (Node 20+)
cd frontend && npm install && npm run dev        # http://localhost:5173 (proxy /api)
npm run build                                    # خروجی dist/ بدون CDN

# تست جامع (فاز ۱۸) — ۴۳ assertion
php tests/run_all.php
```
**حساب‌های اولیه**: حساب مدیر با `ADMIN_MOBILE` و `ADMIN_PASSWORD` از `backend/.env` ساخته می‌شود؛ حساب نمونه‌ی کاربری دیگر به‌صورت خودکار seed نمی‌شود. برای ساخت مدیران بعدی، `ADMIN_INVITE_CODE` را در همان فایل تنظیم کنید. ورود مدیر از `#/admin/login` و ثبت‌نام دعوت‌نامه‌ای از `#/admin/register` انجام می‌شود. حساب کاربری عادی از `#/auth/login` و `#/auth/register` استفاده می‌کند.

## ساختار
```
backend/src/Core        Kernel/Router/Request/Response/Validator/RateLimiter/AuthContext/RBAC/Logger/Audit
backend/src/Modules     Identity Access Sync Finance Pyramid Goals Learning Notifications Entitlement Admin Reporting Search
backend/src/Database    Schema.php — ۴۵+ جدول PRD بخش ۹ (MySQL/SQLite)
backend/database/seeds  seed.php idempotent (ارز/دسته‌ها/سطوح هرم/قواعد v1/پلن/مدیر/مسیر پنج جلسه)
frontend/src            app(shell/router/صفحات) data(store/sync) lib(api/fmt/dom) components(UI Kit)
docs                    ADR×6 ERD واژه‌نامه traceability نقشه صفحات PHASES runbook CHANGELOG
tests                   run_all.php — unit+integration
```

## نقشه API (خلاصه — کامل: docs/openapi.yaml)
auth: POST register/login/admin.register/admin.login/otp.request/otp.login/recover/logout · me: GET/PATCH me, PUT password, GET sessions/permissions · sync: POST push/resolve, GET pull · finance: POST cash-flow, GET cash-flows/snapshot/categories/emergency-fund/debt-risk, PUT essential-expense · pyramid: GET levels/current, POST assess · goals: CRUD + decision/allocations/budget-compare · learning: GET paths/lessons, POST progress/exercises/checkmit · reports: GET + forecast/excel/pdf · notifications/feedback/support · search · admin×20 (RBAC).

## محدوده‌های مستند (PRD بخش ۱۲/۱۶)
انتقال وجه بین حساب‌ها غیرفعال · ایمیل اختیاری فقط برای بازیابی · پرداخت/درگاه خارج · PWA خارج · محتوای کامل پنج جلسه از CMS بارگذاری می‌شود (PDFها پیوست نبود).
