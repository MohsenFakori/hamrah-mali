# برنامه تست و Release (فاز ۰ فعالیت ۱۰)

## استراتژی تست (PRD 10.3)
- **Unit (PHP)**: محاسبات مالی، EmergencyFundCalculator، DebtRiskEvaluator، PyramidRuleEngine، Jalali، Money — اجرای `tests/run_all.php`.
- **Unit (TS/Node)**: موتور sync محلی (outbox، merge، conflict detection) با یک تست‌رانر خالص Node.
- **Integration**: API HTTP کامل روی SQLite — auth، RBAC، sync push/pull/idempotency، CRUD مالی، گزارش.
- **E2E دود**: سناریوی کاربر کامل با curl script (`tests/e2e_smoke.sh`).
- **اجرای CI**: `scripts/ci.sh` (پوشش lint PHP syntax، تست‌ها، build فرانت‌اند).

## Branching (PRD 10.5)
`main` محافظت‌شده + فازهای merge قابل بازبینی. Repo این تحویل: main با تاریخچه فازها.

## Definition of Done هر فاز
از PRD بخش ۱۴ استفاده می‌شود و در `docs/PHASES.md` ثبت می‌شود.

## Release
نسخه‌بندی semver؛ CHANGELOG در `docs/CHANGELOG.md`؛ runbook استقرار `docs/runbook.md`؛ rollback با seed/migration قابل تکرار (idempotent).
