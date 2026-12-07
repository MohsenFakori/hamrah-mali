# Runbook عملیات — همراه مالی ۱.۰

## راه‌اندازی محیط توسعه
1. PHP 8.3+ (با pdo_sqlite, mbstring, bcmath, curl, openssl) و Node 20+.
2. Backend: `cd backend && php database/seeds/seed.php` (idempotent) — شِما + seed کامل.
3. سرور API: `php -S 127.0.0.1:8088 -t public public/index.php` (env: APP_ENV=development).
4. Frontend: `cd frontend && npm install && npm run dev` → http://localhost:5173 (proxy /api→8088).
5. کاربران seed: مدیر `09120000000 / Admin@12345` — نمونه `09121111111 / Demo@12345`.

## Production (VPS)
- MySQL: `DB_DRIVER=mysql DB_HOST=... DB_NAME=hamrah_mali` — همان Schema؛ HTTPS اجباری (PRD 8.5)؛ `.env` از نمونه `backend/.env.example`.
- Frontend: `npm run build` → serve `dist/` پشت nginx + proxy `/api` به PHP-FPM.
- Cronها: `php scripts/backup.php` (شبانه)، `php scripts/notify_cron.php` (زمان‌بندی ثابت).
- سیاست retention پشتیبان: `deploy/backup_policy.md`.

## Backup/Restore (PRD 8.6)
- `scripts/backup.php`: SQLite file copy / mysqldump + رمزگذاری + ثبت `system_settings.last_backup_at`.
- Restore: فایل backup → جایگزینی DB → اجرای seed برای idempotency چک → health check.
- تست دوره‌ای بازیابی الزامی (PRD 8.6).

## Monitoring
- `GET /api/v1/health` (api+db)؛ لاگ ساخت‌یافته `backend/storage/logs/app.log` با request_id.
- رصد `sync_changes`/`notification_delivery_logs` برای صف‌ها.

## Rollback
- Seedها idempotent؛ migration یک‌طرفه در v1 (بدون تغییر گذشته)؛ rollback نسخه: git tag + backup قبل از هر انتشار.
