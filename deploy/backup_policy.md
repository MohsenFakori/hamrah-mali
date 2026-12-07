# سیاست Backup — PRD 8.6
- اجرای روزانه scripts/backup.php (cron 02:30)؛ نگهداری ۱۴ نسخه محلی + انتقال رمزگذاری‌شده به مقصد امن.
- ثبت زمان آخرین backup موفق در system_settings.last_backup_at (نمایش در داشبورد مدیریت).
- تست بازیابی فصلی در محیط جدا: جایگزینی فایل → seed idempotency → health check (runbook).
