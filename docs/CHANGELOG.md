# CHANGELOG — همراه مالی 1.0.0 (2026-12-07)

## Added
- Modular Monolith PHP 8.3: Core (Kernel/Router/Envelope/Validator/RateLimiter/AuthContext/RBAC/Audit/Logger) + ماژول‌های Identity/Access/Sync/Finance/Pyramid/Goals/Learning/Notifications/Entitlement/Admin/Reporting/Search.
- API /api/v1: auth (register/login/OTP/recover/logout), me, sync (push/pull/resolve + idempotency + conflict), finance (cash-flow/snapshot/emergency-fund/debt-risk), pyramid (levels/assess/current), goals (+allocations/decision/budget-compare), learning (paths/lessons/progress/exercises/checklists), reports (+forecast/excel RTL/pdf html), notifications/feedback/support, search, admin (۲۰ endpoint).
- دامنه خالص: EmergencyFundCalculator، DebtRiskEvaluator (چندمعیاره)، NetWorthCalculator (بدون دوباره‌شماری)، PyramidService + RuleEngine DSL نسخه‌بندی‌شده.
- Local-First فرانت: IndexedDB (۳۰+ استور)، outbox، sync engine با backoff، UI تعارض دو نسخه، وضعیت هر تغییر.
- UI Kit کامpliant: تم تیره، توکن‌های PRD 7.2، فونت Vazirmatn self-hosted، آیکون‌های آفلاین lucide-static، responsive RTL.
- خروجی Excel: XLSX RTL فارسی (writer ZIP خالص PHP) + گزارش چاپی RTL.
- مستندات: ۶ ADR، ERD، Data Dictionary، traceability، واژه‌نامه، نقشه صفحات، برنامه تست، runbook، README.
