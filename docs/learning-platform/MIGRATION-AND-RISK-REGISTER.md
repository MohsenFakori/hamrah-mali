# راهبرد مهاجرت و ثبت ریسک‌ها

وضعیت: migration افزایشی و idempotent پیاده‌سازی شده؛ تست MySQL و اجرای روی دیتابیس واقعی هنوز لازم است.

## وضعیت فعلی کد

- Schema پایه در `backend/src/Database/Schema.php` نگهداری می‌شود.
- `MigrationRunner` در `backend/src/Database/MigrationRunner.php` نسخه migrationها را در `schema_migrations` ثبت می‌کند.
- migrationهای `20261208_learning_platform_v1` و `20261208_learning_platform_v2` جدول‌های جدید Learning، Engagement، Campaigns و توکن‌های دسترسی رسانه را می‌سازند.
- migration از ساختارهای موجود `users`، `lessons`، `notifications` و سایر جداول استفاده می‌کند و آن‌ها را حذف یا بازسازی نمی‌کند.
- migration در bootstrap API اجرا می‌شود؛ در نصب تازه نیز از مسیر `Schema::create` اجرا می‌شود.
- اجرای مجدد migration باید no-op باشد.
- مسیر نمونه شش‌درسی تنها زمانی ایجاد می‌شود که هیچ مسیر اصلی وجود نداشته باشد؛ محتوای آن قابل ویرایش از پنل است.
- پیشرفت فعلی `user_lesson_progress`، تمرین‌ها، چک‌لیست‌ها و `lesson_discussions` حفظ می‌شوند.

## راهبرد مهاجرت

1. پیش از هر اجرای Production، از دیتابیس backup کامل گرفته شود.
2. migration روی کپی دیتابیس واقعی ابتدا dry-run شود.
3. اجرای migration باید از طریق bootstrap نسخه جدید یا ابزار deployment انجام شود؛ اجرای دستی SQL لازم نیست.
4. نسخه migration پس از اجرای موفق ثبت می‌شود. در صورت شکست، چون عملیات DDL در MySQL implicit commit دارد، اجرای دوباره باید با `CREATE TABLE IF NOT EXISTS` و index checks امن باشد.
5. جداول موجود و داده‌های کاربر به‌صورت destructive تغییر نمی‌کنند.
6. شناسه‌های lesson حفظ می‌شوند تا progress و discussion به همان موجودیت متصل بمانند.
7. بلوک‌های محتوا و فرم‌ها revision دارند؛ داده تاریخی به‌جای overwrite حذف نمی‌شود.
8. برای تغییرات آینده روی جداول موجود، migration جدید و version جداگانه اضافه شود؛ migration قبلی ویرایش نشود.

## ریسک‌ها و کنترل‌ها

| ریسک | شدت | کنترل فعلی | وضعیت باقی‌مانده |
|---|---|---|---|
| دسترسی مستقیم به درس قفل‌شده | بحرانی | بررسی دسترسی در API درس، progress، تمرین و چک‌لیست | تست نفوذ دستی |
| شرط تکمیل بر اساس فلگ مرورگر | بحرانی | evaluator فقط از داده دامنه‌ای سرور استفاده می‌کند | توسعه checkerهای جدید برای ابزارهای آینده |
| افشای کلید پاسخ آزمون | بالا | serializer عمومی گزینه صحیح را حذف می‌کند | بازبینی API در تست نفوذ |
| مخلوط‌شدن پاسخ نسخه‌های فرم | بالا | snapshot فرم و نسخه submission؛ حفظ سؤال‌های آرشیوشده | تست داده واقعی |
| XSS در محتوای بلوکی | بحرانی | payload ساختاریافته، allowlist و renderer متنی | بررسی همه rendererها با ورودی خصمانه |
| تخریب progress | بالا | شناسه درس پایدار و archive به‌جای حذف | تست مهاجرت از داده‌های واقعی قدیمی |
| دسترسی غیرمجاز به فایل محلی | بالا | ذخیره خارج از public، URL امضاشده ۴ ساعته، hash توکن در DB، بررسی ارجاع به مسیر/ماژول/درس منتشرشده و پشتیبانی Range | لینک امضاشده bearer است و تا پایان اعتبار قابل اشتراک‌گذاری است؛ تست upload/download در Laragon و بررسی logها |
| URL خارجی مخرب | متوسط | فقط HTTPS و عدم fetch سمت سرور | allowlist میزبان و سیاست CSP |
| ارسال چندباره کمپین | متوسط | unique recipient در جدول delivery | retry queue و idempotency عملیاتی |
| شکست migration روی MySQL | بالا | branch-specific DDL/index handling | اجرای CI و smoke test روی MySQL واقعی |
| انتشار زمان‌بندی‌شده با تأخیر | متوسط | انتشار در اولین درخواست پس از موعد | cron/worker برای انتشار دقیق و مستقل از ترافیک |
| پاسخ ناشناس و حریم خصوصی | متوسط | در نسخه فعلی پاسخ‌دهنده احراز هویت می‌شود | طراحی anonymous token و retention policy |

## موارد الزامی پیش از Production

- [ ] backup و dry-run روی کپی دیتابیس واقعی.
- [x] تست یکپارچگی MySQL 8.4 در CI: Schema، migrationهای idempotent، مسیر ترتیبی، مدیریت درس/بلوک، snapshot، فرم/پاسخ/گزارش و تحویل اعلان.
- [ ] اجرای کل suite یکپارچه روی MySQL (suite اصلی فعلاً SQLite است).
- [ ] تست بارگذاری فایل واقعی با Laragon، URL امضاشده و Range playback؛ تنظیم `upload_max_filesize=100M` و `post_max_size=110M`.
- [ ] بررسی تنظیمات PHP برای upload_max_filesize و post_max_size.
- [ ] تست نقش‌های مدیریتی واقعی و دسترسی RBAC.
- [ ] تست API درس قفل‌شده با URL مستقیم و توکن کاربر عادی.
- [ ] تست فرم، پاسخ‌های تشریحی، آزمون و export CSV.
- [ ] بررسی retention و حذف/ناشناس‌سازی داده‌های پاسخ‌دهندگان طبق سیاست محصول.
- [ ] بررسی CSP و میزبان‌های مجاز رسانه خارجی.
- [ ] اجرای تست دستی رابط مدیریت و محیط یادگیری.
- [ ] بازبینی نهایی PR و تصمیم Merge.
