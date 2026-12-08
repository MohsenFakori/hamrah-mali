<?php

declare(strict_types=1);

/**
 * Schema — شِمای منطقی واحد برای MySQL و SQLite (ADR-001)
 * جداول دقیقاً بر اساس PRD بخش ۹ (مدل داده) + جداول sync (فاز ۴) + rate_limits.
 * هر جدول user-scoped دارای user_id با ownership check در API است (PRD 9.1).
 */

namespace HamrahMali\Database;

use PDO;

final class Schema
{
    public static function create(PDO $pdo, ?string $driver = null): void
    {
        $driver = $driver ?? (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $sqlite = $driver === 'sqlite';
        $uuid = static fn() => $sqlite ? 'TEXT' : 'CHAR(36)';
        $money = static fn() => $sqlite ? 'INTEGER' : 'BIGINT'; // integer در خردترین واحد (ADR-004)
        $ts = static fn() => $sqlite ? 'TEXT' : 'DATETIME(6)';
        $pk = $sqlite ? 'TEXT PRIMARY KEY' : 'CHAR(36) PRIMARY KEY';
        $varchar = static fn(int $length = 191) => $sqlite ? 'TEXT' : "VARCHAR({$length})";
        $autoId = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $now = static fn(): string => $sqlite ? "DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))" : 'DEFAULT CURRENT_TIMESTAMP(6)';
        $nowSql = $now();
        $qi = static fn(string $n) => in_array($n, ['key', 'order', 'trigger'], true) ? ($sqlite ? '"' . $n . '"' : '`' . $n . '`') : $n;

        $stmts = [];

        // ————— 9.2 هویت و دسترسی —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS users (
            id {$pk}, mobile {$varchar(32)} UNIQUE NOT NULL, email {$varchar(191)} UNIQUE, password_hash TEXT,
            display_name TEXT, status {$varchar(24)} NOT NULL DEFAULT 'pending',
            mobile_verified_at {$ts()}, email_verified_at {$ts()}, last_login_at {$ts()},
            failed_login_count INTEGER DEFAULT 0, locked_until {$ts()},
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_profiles (
            id {$pk}, user_id {$uuid()} NOT NULL, birth_year INTEGER, locale {$varchar(16)} DEFAULT 'fa', timezone {$varchar(64)} DEFAULT 'Asia/Tehran',
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS roles (
            id {$pk}, code {$varchar(80)} UNIQUE NOT NULL, name TEXT NOT NULL, description TEXT, scope TEXT,
            is_system INTEGER DEFAULT 0, created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS permissions (
            id {$pk}, code {$varchar(120)} UNIQUE NOT NULL, description TEXT, created_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS role_permissions (
            role_id {$uuid()} NOT NULL, permission_id {$uuid()} NOT NULL,
            PRIMARY KEY (role_id, permission_id),
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
            FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_roles (
            user_id {$uuid()} NOT NULL, role_id {$uuid()} NOT NULL, created_at {$ts()} NOT NULL {$nowSql},
            PRIMARY KEY (user_id, role_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS auth_otp_challenges (
            id {$pk}, user_id {$uuid()}, mobile TEXT NOT NULL, purpose TEXT NOT NULL,
            otp_hash TEXT NOT NULL, expires_at {$ts()} NOT NULL, consumed_at {$ts()},
            attempt_count INTEGER DEFAULT 0, created_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS personal_access_tokens (
            id {$pk}, user_id {$uuid()} NOT NULL, token_hash {$varchar(64)} UNIQUE NOT NULL, device_id {$uuid()},
            user_agent TEXT, created_at {$ts()} NOT NULL {$nowSql}, expires_at {$ts()} NOT NULL,
            revoked_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS client_devices (
            id {$pk}, user_id {$uuid()} NOT NULL, label TEXT, created_at {$ts()} NOT NULL {$nowSql}, last_seen_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS rate_limits (
            {$qi('key')} {$varchar(120)} PRIMARY KEY, window_start INTEGER NOT NULL, count INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER, created_at {$ts()} NOT NULL {$nowSql}
        )";

        // ————— 9.3 اشتراک و دسترسی —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS plans (
            id {$pk}, code {$varchar(80)} UNIQUE NOT NULL, name TEXT NOT NULL, description TEXT,
            is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0,
            billing_period TEXT, price {$money()} NULL, created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS plan_entitlements (
            id {$pk}, plan_id {$uuid()} NOT NULL, feature_key TEXT NOT NULL, limit_value INTEGER NULL,
            access_mode {$varchar(16)} NOT NULL DEFAULT 'allow' CHECK (access_mode IN ('allow','deny','limited')),
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS subscriptions (
            id {$pk}, user_id {$uuid()} NOT NULL, plan_id {$uuid()} NOT NULL,
            status {$varchar(24)} NOT NULL DEFAULT 'active', starts_at {$ts()} NOT NULL, ends_at {$ts()},
            source {$varchar(40)} NOT NULL DEFAULT 'manual', created_by {$uuid()},
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (plan_id) REFERENCES plans(id)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS feature_flags (
            id {$pk}, {$qi('key')} {$varchar(100)} UNIQUE NOT NULL, description TEXT, is_enabled INTEGER DEFAULT 0,
            targeting_rules TEXT, environment {$varchar(32)} DEFAULT 'production', updated_by {$uuid()},
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";

        // ————— 9.4 داده مالی —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS currencies (
            code {$varchar(8)} PRIMARY KEY, name TEXT NOT NULL, minor_unit INTEGER NOT NULL DEFAULT 0,
            symbol TEXT, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS exchange_rates (
            id {$pk}, base_currency TEXT NOT NULL, quote_currency TEXT NOT NULL,
            rate REAL NOT NULL, effective_at {$ts()} NOT NULL, source_type {$varchar(80)} DEFAULT 'manual',
            entered_by {$uuid()}, created_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS financial_periods (
            id {$pk}, user_id {$uuid()} NOT NULL, period_key {$varchar(32)} NOT NULL,
            starts_on TEXT NOT NULL, ends_on TEXT NOT NULL, status {$varchar(24)} DEFAULT 'open',
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            UNIQUE (user_id, period_key),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS monthly_cash_flows (
            id {$pk}, user_id {$uuid()} NOT NULL, financial_period_id {$uuid()} NOT NULL,
            income_total {$money()} NOT NULL DEFAULT 0, expense_total {$money()} NOT NULL DEFAULT 0,
            essential_expense_total {$money()} NOT NULL DEFAULT 0,
            currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR', notes TEXT,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE CASCADE
        )";
        // اجزای دسته‌ای درآمد/هزینه (روش اصلی: مجموع ماهانه با دسته‌بندی — PRD 6.2)
        $stmts[] = "CREATE TABLE IF NOT EXISTS cash_flow_items (
            id {$pk}, user_id {$uuid()} NOT NULL, monthly_cash_flow_id {$uuid()} NOT NULL,
            direction {$varchar(16)} NOT NULL CHECK (direction IN ('income','expense')),
            category_id {$uuid()} NULL, label TEXT, amount {$money()} NOT NULL,
            is_essential INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (monthly_cash_flow_id) REFERENCES monthly_cash_flows(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS income_categories (
            id {$pk}, user_id {$uuid()} NULL, name TEXT NOT NULL, code {$varchar(80)} NOT NULL,
            parent_id {$uuid()} NULL, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0,
            is_system INTEGER DEFAULT 0, created_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (code)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS expense_categories (
            id {$pk}, user_id {$uuid()} NULL, name TEXT NOT NULL, code {$varchar(80)} NOT NULL,
            parent_id {$uuid()} NULL, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0,
            is_essential INTEGER DEFAULT 0, is_system INTEGER DEFAULT 0, created_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (code)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS accounts (
            id {$pk}, user_id {$uuid()} NOT NULL, name TEXT NOT NULL, account_type {$varchar(40)} NOT NULL,
            currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR',
            opening_balance {$money()} NOT NULL DEFAULT 0, current_balance {$money()} NOT NULL DEFAULT 0,
            is_active INTEGER DEFAULT 1, version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS asset_categories (
            id {$pk}, code {$varchar(80)} UNIQUE NOT NULL, name TEXT NOT NULL,
            default_liquidity_class {$varchar(16)} NOT NULL DEFAULT 'medium',
            is_emergency_eligible INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS assets (
            id {$pk}, user_id {$uuid()} NOT NULL, asset_category_id {$uuid()} NOT NULL,
            name TEXT NOT NULL, quantity REAL NOT NULL DEFAULT 1, unit {$varchar(24)} DEFAULT 'item',
            current_unit_value {$money()} NOT NULL DEFAULT 0, current_total_value {$money()} NOT NULL DEFAULT 0,
            currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR', valuation_date TEXT,
            liquidity_class {$varchar(16)} NOT NULL DEFAULT 'medium',
            is_emergency_eligible INTEGER DEFAULT 0,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (asset_category_id) REFERENCES asset_categories(id)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS liabilities (
            id {$pk}, user_id {$uuid()} NOT NULL, liability_type {$varchar(40)} NOT NULL, name TEXT NOT NULL,
            principal_amount {$money()} NOT NULL DEFAULT 0, remaining_amount {$money()} NOT NULL DEFAULT 0,
            interest_rate REAL, installment_amount {$money()} NULL,
            due_date TEXT, payment_frequency {$varchar(24)}, status {$varchar(24)} NOT NULL DEFAULT 'open',
            is_overdue INTEGER DEFAULT 0,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS budgets (
            id {$pk}, user_id {$uuid()} NOT NULL, financial_period_id {$uuid()} NOT NULL,
            name TEXT, status {$varchar(24)} DEFAULT 'active', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            UNIQUE (user_id, financial_period_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS budget_items (
            id {$pk}, budget_id {$uuid()} NOT NULL, expense_category_id {$uuid()} NOT NULL,
            planned_amount {$money()} NOT NULL DEFAULT 0, currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR',
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            UNIQUE (budget_id, expense_category_id),
            FOREIGN KEY (budget_id) REFERENCES budgets(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS financial_snapshots (
            id {$pk}, user_id {$uuid()} NOT NULL, snapshot_date TEXT NOT NULL, period_key TEXT,
            total_assets {$money()} NOT NULL DEFAULT 0, total_liabilities {$money()} NOT NULL DEFAULT 0,
            net_worth {$money()} NOT NULL DEFAULT 0, income_total {$money()} NOT NULL DEFAULT 0,
            expense_total {$money()} NOT NULL DEFAULT 0, savings_rate REAL,
            emergency_fund_eligible_total {$money()} NOT NULL DEFAULT 0,
            calculation_version TEXT, source_data_version TEXT,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS financial_notes (
            id {$pk}, user_id {$uuid()} NOT NULL, related_type TEXT, related_id {$uuid()},
            body TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";

        // ————— 9.5 اهداف و ضربه‌گیر —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS financial_goals (
            id {$pk}, user_id {$uuid()} NOT NULL, title TEXT NOT NULL, description TEXT,
            goal_type {$varchar(40)} DEFAULT 'custom', target_amount {$money()} NOT NULL DEFAULT 0,
            current_amount {$money()} NOT NULL DEFAULT 0,
            currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR', target_date TEXT,
            priority INTEGER DEFAULT 2, status {$varchar(24)} NOT NULL DEFAULT 'active',
            origin {$varchar(16)} NOT NULL DEFAULT 'user' CHECK (origin IN ('user','system')),
            accepted_at {$ts()}, version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS goal_allocations (
            id {$pk}, goal_id {$uuid()} NOT NULL, source_type {$varchar(80)} NOT NULL, source_id {$uuid()} NOT NULL,
            allocated_amount {$money()} NOT NULL DEFAULT 0, currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR',
            status {$varchar(24)} NOT NULL DEFAULT 'active', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (goal_id) REFERENCES financial_goals(id) ON DELETE CASCADE,
            UNIQUE (source_type, source_id, goal_id)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS emergency_fund_profiles (
            id {$pk}, user_id {$uuid()} NOT NULL,
            essential_monthly_expense {$money()} NOT NULL DEFAULT 0,
            minimum_months INTEGER NOT NULL DEFAULT 3, recommended_months INTEGER NOT NULL DEFAULT 6,
            minimum_target_amount {$money()} NOT NULL DEFAULT 0, recommended_target_amount {$money()} NOT NULL DEFAULT 0,
            eligible_amount {$money()} NOT NULL DEFAULT 0,
            calculation_date {$ts()}, calculation_version TEXT,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (user_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS emergency_fund_contributions (
            id {$pk}, user_id {$uuid()} NOT NULL, amount {$money()} NOT NULL DEFAULT 0,
            currency_code {$varchar(8)} NOT NULL DEFAULT 'IRR', contribution_date TEXT,
            source_account_id {$uuid()} NULL, goal_id {$uuid()} NULL, notes TEXT,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS goal_milestones (
            id {$pk}, goal_id {$uuid()} NOT NULL, title TEXT NOT NULL, target_amount {$money()} NOT NULL DEFAULT 0,
            target_date TEXT, cadence {$varchar(16)} DEFAULT 'monthly' CHECK (cadence IN ('weekly','monthly','custom')),
            status {$varchar(24)} NOT NULL DEFAULT 'open', completed_at {$ts()},
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (goal_id) REFERENCES financial_goals(id) ON DELETE CASCADE
        )";

        // ————— 9.6 هرم و موتور قواعد —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS pyramid_levels (
            id {$pk}, code TEXT NOT NULL, name TEXT NOT NULL, description TEXT,
            level_order INTEGER NOT NULL, is_optional INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1,
            version_id {$uuid()} NULL, created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS pyramid_rule_sets (
            id {$pk}, name TEXT NOT NULL, version INTEGER NOT NULL, status {$varchar(40)} NOT NULL DEFAULT 'draft',
            effective_from {$ts()} NULL, effective_to {$ts()} NULL,
            created_by {$uuid()} NULL, approved_by {$uuid()} NULL, created_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (version, status)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS pyramid_rules (
            id {$pk}, rule_set_id {$uuid()} NOT NULL, level_id {$uuid()} NOT NULL,
            rule_key TEXT NOT NULL, expression_schema TEXT NOT NULL,
            priority INTEGER DEFAULT 100, required_duration_days INTEGER NULL,
            explanation_template TEXT, is_active INTEGER DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (rule_set_id) REFERENCES pyramid_rule_sets(id) ON DELETE CASCADE,
            FOREIGN KEY (level_id) REFERENCES pyramid_levels(id)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS pyramid_assessments (
            id {$pk}, user_id {$uuid()} NOT NULL, rule_set_id {$uuid()} NOT NULL,
            assessed_at {$ts()} NOT NULL, current_level_id {$uuid()} NULL,
            confidence_status TEXT NOT NULL CHECK (confidence_status IN ('sufficient','insufficient')),
            missing_data TEXT, explanation TEXT, input_snapshot_id {$uuid()} NULL,
            {$qi('trigger')} {$varchar(24)} NOT NULL DEFAULT 'monthly' CHECK ({$qi('trigger')} IN ('monthly','user_requested')),
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (rule_set_id) REFERENCES pyramid_rule_sets(id)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS pyramid_level_history (
            id {$pk}, user_id {$uuid()} NOT NULL, from_level_id {$uuid()} NULL, to_level_id {$uuid()} NULL,
            reason_code TEXT, reason_text TEXT,
            effective_at {$ts()} NOT NULL, assessment_id {$uuid()} NULL,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS financial_alerts (
            id {$pk}, user_id {$uuid()} NOT NULL, alert_type {$varchar(40)} NOT NULL, severity {$varchar(16)} NOT NULL DEFAULT 'info',
            title TEXT NOT NULL, message TEXT NOT NULL,
            related_entity_type TEXT, related_entity_id {$uuid()},
            status {$varchar(24)} NOT NULL DEFAULT 'open', resolved_at {$ts()},
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";

        // ————— 9.7 آموزش و محتوا —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS content_items (
            id {$pk}, content_type {$varchar(24)} NOT NULL CHECK (content_type IN ('article','page','announcement','lesson')),
            title TEXT NOT NULL, slug {$varchar(191)} UNIQUE NOT NULL, summary TEXT, body TEXT,
            status {$varchar(24)} NOT NULL DEFAULT 'draft' CHECK (status IN ('draft','review','scheduled','published','archived')),
            published_at {$ts()}, version INTEGER NOT NULL DEFAULT 1,
            created_by {$uuid()} NULL,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}, deleted_at {$ts()}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS learning_paths (
            id {$pk}, title TEXT NOT NULL, description TEXT,
            status {$varchar(24)} NOT NULL DEFAULT 'draft', is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0,
            version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS learning_modules (
            id {$pk}, learning_path_id {$uuid()} NOT NULL, title TEXT NOT NULL, sort_order INTEGER DEFAULT 0,
            description TEXT, status {$varchar(24)} DEFAULT 'draft',
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (learning_path_id) REFERENCES learning_paths(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS lessons (
            id {$pk}, module_id {$uuid()} NULL, content_item_id {$uuid()} NULL,
            title TEXT NOT NULL, lesson_type {$varchar(24)} DEFAULT 'text',
            duration_estimate INTEGER NULL, required_level_id {$uuid()} NULL,
            sort_order INTEGER DEFAULT 0, status {$varchar(24)} NOT NULL DEFAULT 'draft',
            release_at {$ts()} NULL, version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (module_id) REFERENCES learning_modules(id) ON DELETE SET NULL,
            FOREIGN KEY (content_item_id) REFERENCES content_items(id) ON DELETE SET NULL
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS lesson_prerequisites (
            id {$pk}, lesson_id {$uuid()} NOT NULL, prerequisite_lesson_id {$uuid()} NOT NULL,
            condition_type {$varchar(24)} DEFAULT 'completed',
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (prerequisite_lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS media_assets (
            id {$pk}, storage_key {$varchar(255)} UNIQUE NOT NULL, media_type {$varchar(24)} NOT NULL,
            mime_type TEXT, file_size INTEGER NULL, duration_seconds INTEGER NULL,
            checksum TEXT, status {$varchar(24)} DEFAULT 'ready', created_by {$uuid()} NULL,
            created_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS lesson_media (
            id {$pk}, lesson_id {$uuid()} NOT NULL, media_asset_id {$uuid()} NOT NULL,
            display_order INTEGER DEFAULT 0, is_primary INTEGER DEFAULT 0,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (media_asset_id) REFERENCES media_assets(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS exercises (
            id {$pk}, lesson_id {$uuid()} NOT NULL, title TEXT NOT NULL, instructions TEXT,
            exercise_type {$varchar(24)} DEFAULT 'reflection', completion_rule {$varchar(24)} DEFAULT 'manual',
            status {$varchar(24)} DEFAULT 'draft', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS checklists (
            id {$pk}, lesson_id {$uuid()} NOT NULL, title TEXT NOT NULL, description TEXT,
            status {$varchar(24)} DEFAULT 'draft',
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS checklist_items (
            id {$pk}, checklist_id {$uuid()} NOT NULL, label TEXT NOT NULL,
            sort_order INTEGER DEFAULT 0, required INTEGER DEFAULT 0,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (checklist_id) REFERENCES checklists(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_lesson_progress (
            id {$pk}, user_id {$uuid()} NOT NULL, lesson_id {$uuid()} NOT NULL,
            status {$varchar(24)} NOT NULL DEFAULT 'not_started', started_at {$ts()}, completed_at {$ts()},
            last_position TEXT, version INTEGER NOT NULL DEFAULT 1,
            updated_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (user_id, lesson_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_exercise_submissions (
            id {$pk}, user_id {$uuid()} NOT NULL, exercise_id {$uuid()} NOT NULL,
            response_data TEXT, result_data TEXT, status {$varchar(24)} NOT NULL DEFAULT 'submitted',
            submitted_at {$ts()} NOT NULL {$nowSql}, reviewed_at {$ts()},
            version INTEGER NOT NULL DEFAULT 1,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (exercise_id) REFERENCES exercises(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_checklist_progress (
            id {$pk}, user_id {$uuid()} NOT NULL, checklist_item_id {$uuid()} NOT NULL,
            is_completed INTEGER DEFAULT 0, completed_at {$ts()}, updated_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (user_id, checklist_item_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (checklist_item_id) REFERENCES checklist_items(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS learning_unlock_rules (
            id {$pk}, target_type {$varchar(80)} NOT NULL, target_id {$uuid()} NULL,
            rule_schema TEXT NOT NULL, status {$varchar(24)} DEFAULT 'active', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";

        // ————— 9.8 ابزارهای اجرایی و اقدامات —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS tools (
            id {$pk}, name TEXT NOT NULL, slug {$varchar(191)} UNIQUE NOT NULL, description TEXT,
            tool_type {$varchar(24)} DEFAULT 'calculator', configuration_schema TEXT,
            status {$varchar(24)} DEFAULT 'active', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS lesson_tool_links (
            id {$pk}, lesson_id {$uuid()} NOT NULL, tool_id {$uuid()} NOT NULL,
            sort_order INTEGER DEFAULT 0, relationship_type {$varchar(24)} DEFAULT 'supporting',
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (tool_id) REFERENCES tools(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_tool_runs (
            id {$pk}, user_id {$uuid()} NOT NULL, tool_id {$uuid()} NOT NULL,
            input_data TEXT, result_data TEXT, status {$varchar(24)} DEFAULT 'completed',
            started_at {$ts()} NOT NULL {$nowSql}, completed_at {$ts()}, version INTEGER NOT NULL DEFAULT 1,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (tool_id) REFERENCES tools(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS action_recommendations (
            id {$pk}, user_id {$uuid()} NOT NULL, rule_key TEXT NOT NULL, title TEXT NOT NULL, description TEXT,
            priority INTEGER DEFAULT 2, reason TEXT, related_module TEXT,
            status {$varchar(24)} NOT NULL DEFAULT 'offered', created_at {$ts()} NOT NULL {$nowSql}, expires_at {$ts()},
            version INTEGER NOT NULL DEFAULT 1,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS user_action_history (
            id {$pk}, user_id {$uuid()} NOT NULL, recommendation_id {$uuid()} NULL,
            decision {$varchar(24)} NOT NULL CHECK (decision IN ('accepted','dismissed','deferred')),
            action_taken TEXT, outcome TEXT, created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";

        // ————— 9.9 اعلان و پیامک —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS notification_templates (
            id {$pk}, channel {$varchar(20)} NOT NULL CHECK (channel IN ('in_app','sms','email')),
            event_key {$varchar(120)} NOT NULL, title_template TEXT NOT NULL, body_template TEXT NOT NULL,
            status {$varchar(24)} DEFAULT 'active', version INTEGER NOT NULL DEFAULT 1,
            created_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (channel, event_key)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS notifications (
            id {$pk}, user_id {$uuid()} NOT NULL, channel {$varchar(20)} NOT NULL, template_id {$uuid()} NULL,
            payload TEXT, status {$varchar(24)} NOT NULL DEFAULT 'scheduled',
            scheduled_at {$ts()}, sent_at {$ts()}, read_at {$ts()},
            provider_message_id TEXT, failure_reason TEXT,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS notification_policies (
            id {$pk}, event_key {$varchar(120)} NOT NULL, channel {$varchar(20)} NOT NULL, is_enabled INTEGER DEFAULT 1,
            schedule_rule TEXT, targeting_rule TEXT, updated_by {$uuid()},
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (event_key, channel)
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS notification_delivery_logs (
            id {$pk}, notification_id {$uuid()} NOT NULL, attempted_at {$ts()} NOT NULL {$nowSql},
            result {$varchar(24)} NOT NULL, provider_response_redacted TEXT,
            FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE
        )";

        // ————— 9.10 پشتیبانی، بازخورد و مدیریت —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS support_requests (
            id {$pk}, user_id {$uuid()} NULL, subject TEXT NOT NULL, category {$varchar(80)}, message TEXT NOT NULL,
            status {$varchar(24)} NOT NULL DEFAULT 'new', resolved_at {$ts()},
            created_at {$ts()} NOT NULL {$nowSql}, updated_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS feedback_entries (
            id {$pk}, user_id {$uuid()} NULL, category {$varchar(80)}, message TEXT NOT NULL,
            rating INTEGER NULL, status {$varchar(24)} NOT NULL DEFAULT 'new',
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS admin_audit_events (
            id {$pk}, actor_user_id {$uuid()} NULL, event_key {$varchar(120)} NOT NULL,
            target_type {$varchar(80)}, target_id {$uuid()} NULL,
            before_summary TEXT, after_summary TEXT, ip_hash TEXT,
            created_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS system_settings (
            {$qi('key')} {$varchar(120)} PRIMARY KEY, value TEXT, schema_version INTEGER DEFAULT 1,
            updated_by {$uuid()}, updated_at {$ts()} NOT NULL {$nowSql}
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS search_documents (
            id {$pk}, entity_type {$varchar(80)} NOT NULL, entity_id {$uuid()} NOT NULL, user_id {$uuid()} NULL,
            title TEXT NOT NULL, snippet TEXT, searchable_text TEXT NOT NULL,
            weight INTEGER DEFAULT 0, status {$varchar(24)} DEFAULT 'active',
            updated_at {$ts()} NOT NULL {$nowSql},
            UNIQUE (entity_type, entity_id)
        )";

        // ————— فاز ۴: هسته sync —————
        $stmts[] = "CREATE TABLE IF NOT EXISTS sync_changes (
            id {$autoId},
            change_id {$uuid()} NOT NULL UNIQUE,
            user_id {$uuid()} NOT NULL, entity_type {$varchar(80)} NOT NULL, entity_id {$varchar(191)} NOT NULL,
            op {$varchar(16)} NOT NULL CHECK (op IN ('create','update','delete')),
            payload TEXT, base_version INTEGER, resulting_version INTEGER NOT NULL,
            device_id {$uuid()} NULL, idempotency_key {$varchar(191)} UNIQUE,
            created_at {$ts()} NOT NULL {$nowSql},
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )";
        $stmts[] = "CREATE TABLE IF NOT EXISTS sync_cursors (
            user_id {$uuid()} NOT NULL, device_id {$uuid()} NOT NULL, last_change_id INTEGER NOT NULL DEFAULT 0,
            updated_at {$ts()} NOT NULL {$nowSql},
            PRIMARY KEY (user_id, device_id)
        )";

        foreach ($stmts as $sql) {
            $pdo->exec($sql);
        }

        // جدول‌های افزایشی سامانه آموزش/تعامل پس از شِمای پایه ایجاد می‌شوند.
        MigrationRunner::migrate($pdo, $driver);
    }
}
