# ADR-001: معماری کلی — Modular Monolith با هسته دامنه و لایه‌بندی سخت‌گیرانه

## وضعیت
پذیرفته‌شده (فاز ۰)

## زمینه
PRD همراه مالی معماری هدف را «Modular Monolith + REST API نسخه‌بندی‌شده + Local-First» تعیین کرده است. در این محیط اجرایی، PHP و Composer از مدیر بسته سیستمی نصب نیستند؛ بنابراین Laravel به‌عنوان فریم‌ورک قابل نصب از composer در دسترس نیست. به PRD (بخش ۱۸ سند):
> پیشنهادهای فنی این سند برای تبدیل نیازمندی‌ها به طرح قابل اجرا هستند و در مواردی که انتخاب کارفرما را تغییر می‌دهند، باید پیش از اجرا تأیید شوند.

## تصمیم
1. **Modular Monolith بدون وابستگی به فریم‌ورک** پیاده می‌شود: یک هسته PHP خالص (PSR-12، PHP>=8.1 با target 8.3) که تمام نیازمندی‌های معماری PRD را برآورده می‌کند — کاملاً در `backend/`:
   - `public/index.php` front controller واحد؛ مسیر پایه `/api/v1`.
   - `src/Core/` زیرساخت مشترک (Kernel، Router، Request/Response، envelope، validation، RBAC middleware، Audit، event bus).
   - `src/Modules/{Identity,Access,Finance,Goals,Pyramid,Learning,Notifications,Admin,Reporting,Sync,Search,Entitlement}` هرکدام با فایل `routes.php` + Controllers + Services + Domain + Repositories خود؛ بدون وابستگی متقابل دامنه به UI.
   - لایه‌ها دقیقاً برابر بخش 8.3 PRD: Presentation / Application / Domain / Infrastructure.
2. **پایگاه داده**: بردارهای دوگانه —
   - **عقدی PRD**: طرح منطقی MySQL (migrations برای MySQL/MariaDB، فایل‌های SQL کامل با FK/UTFMB4) در `backend/database/migrations/` و `docs/ERD.md`.
   - **اجرای sandbox و درون‌سیلی**: PDO SQLite با همان شِمای منطقی (train-driver) برای `php serve` و تست‌ها؛ هر دو از یک منبع تولید می‌شوند تا همپوشانی دامنه تضمین شود. کلاس `Database\Schema\SqliteSchema` همان جداول/کلیدها/unique constraintها را می‌سازد.
3. **پول به‌صورت integer در خردترین واحد** (ریال برای IRT، ×10 تومان) در همه لایه‌ها — بدون float در محاسبات حساس (PRD 8.1).
4. **همه منطق مالی/هرم در Domain Services** پیاده و testable بدون HTTP (PRD 8.3، 10.2).

## پیامد
- عدم وابستگی به composer اجازه اجرا/تست کامل را می‌دهد و traceability با PRD حفظ می‌شود؛ حذف ORM/artisan هیچ‌یک از الزامات PRD را نمی‌شمارد (پوشش در ADR-002/004/005).
- مهاجرت به Laravel (در صورت نصب composer در محیط production) سیگنال واضح دارد: کلاسهای Core با ساختارحاصل از این طرح قابل حمل‌اند.
