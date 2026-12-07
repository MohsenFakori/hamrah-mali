# ADR-003: مدل همگام‌سازی Local-First و حل تعارض

## وضعیت
پذیرفته‌شده (فاز ۰)

## زمینه
PRD 8.4 دقیقاً مدل sync را مشخص کرده است: IndexedDB، outbox/change log، UUID سمت کلاینت، فیلدهای `id/created_at/updated_at/version/deleted_at`، batch با idempotency key، وضعیت‌های `local_only/pending/syncing/synced/conflict/failed`، تعارض بدون last-write-wins خاموش، tombstone، cache داده مرجع.

## تصمیم
1. **IndexedDB** با DB `hamrah-mali` نسخه ۱؛ استورهای `meta, outbox, sync_state, changes, conflicts` + استورهای دامنه (بخش فاز ۴ PRD).
2. هر رکورد local schema دارد: `id:uuid v4, user_id?, created_at, updated_at, version:int, deleted_at?:string|null, fields...`.
3. **Outbox**: هر تغییر محلی یک رکورد `op=create|update|delete` + `entity, id, payload, base_version, idempotency_key` دارد. Sync engine به‌صورت batch به `POST /api/v1/sync/push` با همان idempotency key می‌فرستد.
4. **Pull**: `GET /api/v1/sync/pull?cursor=…` تغییرات سرور را برمی‌گرداند؛ کلاینت cursor محلی می‌پیماید. سرور event log سراسری `sync_changes` با cursor مبتنی بر autoincrement id دارد.
5. **تعارض**: سرور `base_version` را با version فعلی خود مقایسه می‌کند؛ اگر برابر نبود `409 conflict` با `{ours, theirs}` برمی‌گرداند. UI صفحه تعارض (هر دو نسخه + زمان/دستگاه/فیلدهای متفاوت + انتخاب کاربر) را نمایش می‌دهد؛ حل: انتخاب کاربر → ثبت به‌عنوان change جدید. تعارض وابستگی (حذف منبع تخصیص‌یافته هدف) با type `dependency_conflict` به‌صورت segregated داده می‌شود.
6. **Tombstone**: حذف = `deleted_at` set + op delete در outbox؛ پاک‌سازی فیزیکی فقط پس از retention سیاست‌گذاری‌شده (بخش 9.1 PRD).
7. **وضعیت هر تغییر** دقیقاً شش‌گانه PRD 8.4؛ نمای sync در هدر دائمی.
8. **Device identity فنی** (PRD 8.4) — `client_devices` ثبت فنی؛ بدون UI مدیریت دستگاه (PRD 12).

## پیامد
- retry با backoff نمایی + سرکش idempotency → تکرار امن.
- تعارض چنددستگاهی با دو کلاینت قابل تولید و test است (فاز ۱۸).
