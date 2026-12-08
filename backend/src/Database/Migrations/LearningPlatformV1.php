<?php

declare(strict_types=1);

namespace HamrahMali\Database\Migrations;

use PDO;

/**
 * افزونه افزایشی سامانه آموزش و تعامل.
 * فقط جدول‌های جدید می‌سازد؛ جدول‌های موجود و داده‌های کاربران را دست‌کاری نمی‌کند.
 */
final class LearningPlatformV1
{
    public static function up(PDO $pdo, string $driver): void
    {
        $id = $driver === 'sqlite' ? 'TEXT' : 'CHAR(36)';
        $ts = $driver === 'sqlite' ? 'TEXT' : 'DATETIME(6)';
        $now = $driver === 'sqlite'
            ? "DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now'))"
            : 'DEFAULT CURRENT_TIMESTAMP(6)';

        $statements = [];

        $statements[] = "CREATE TABLE IF NOT EXISTS learning_content_blocks (
            id {$id} PRIMARY KEY,
            lesson_id {$id} NOT NULL,
            block_type VARCHAR(40) NOT NULL,
            schema_version INTEGER NOT NULL DEFAULT 1,
            payload TEXT NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'published',
            created_at {$ts} NOT NULL {$now},
            updated_at {$ts} NOT NULL {$now},
            deleted_at {$ts},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS learning_lesson_revisions (
            id {$id} PRIMARY KEY,
            lesson_id {$id} NOT NULL,
            version INTEGER NOT NULL,
            title TEXT NOT NULL,
            summary TEXT,
            content_snapshot TEXT NOT NULL,
            created_by {$id},
            created_at {$ts} NOT NULL {$now},
            UNIQUE (lesson_id, version),
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS learning_lesson_requirements (
            id {$id} PRIMARY KEY,
            lesson_id {$id} NOT NULL,
            requirement_type VARCHAR(40) NOT NULL,
            target_id {$id},
            config TEXT,
            is_required INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at {$ts} NOT NULL {$now},
            updated_at {$ts} NOT NULL {$now},
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_forms (
            id {$id} PRIMARY KEY,
            title TEXT NOT NULL,
            description TEXT,
            form_type VARCHAR(24) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            version INTEGER NOT NULL DEFAULT 1,
            is_anonymous_allowed INTEGER NOT NULL DEFAULT 0,
            allow_multiple_submissions INTEGER NOT NULL DEFAULT 0,
            max_attempts INTEGER,
            pass_score REAL,
            opens_at {$ts},
            closes_at {$ts},
            created_by {$id},
            created_at {$ts} NOT NULL {$now},
            updated_at {$ts} NOT NULL {$now},
            deleted_at {$ts},
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_form_revisions (
            id {$id} PRIMARY KEY,
            form_id {$id} NOT NULL,
            version INTEGER NOT NULL,
            snapshot_json TEXT NOT NULL,
            created_by {$id},
            created_at {$ts} NOT NULL {$now},
            UNIQUE (form_id, version),
            FOREIGN KEY (form_id) REFERENCES engagement_forms(id) ON DELETE CASCADE,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_questions (
            id {$id} PRIMARY KEY,
            form_id {$id} NOT NULL,
            question_type VARCHAR(32) NOT NULL,
            prompt TEXT NOT NULL,
            help_text TEXT,
            is_required INTEGER NOT NULL DEFAULT 1,
            points REAL NOT NULL DEFAULT 0,
            settings_json TEXT,
            sort_order INTEGER NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at {$ts} NOT NULL {$now},
            updated_at {$ts} NOT NULL {$now},
            FOREIGN KEY (form_id) REFERENCES engagement_forms(id) ON DELETE CASCADE
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_options (
            id {$id} PRIMARY KEY,
            question_id {$id} NOT NULL,
            label TEXT NOT NULL,
            value TEXT,
            is_correct INTEGER NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at {$ts} NOT NULL {$now},
            FOREIGN KEY (question_id) REFERENCES engagement_questions(id) ON DELETE CASCADE
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_submissions (
            id {$id} PRIMARY KEY,
            form_id {$id} NOT NULL,
            user_id {$id},
            anonymous_key VARCHAR(80),
            form_version INTEGER NOT NULL,
            attempt_no INTEGER NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'submitted',
            score REAL,
            max_score REAL,
            passed INTEGER,
            definition_snapshot TEXT NOT NULL,
            started_at {$ts},
            submitted_at {$ts} NOT NULL {$now},
            UNIQUE (form_id, user_id, attempt_no),
            FOREIGN KEY (form_id) REFERENCES engagement_forms(id) ON DELETE RESTRICT,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS engagement_answers (
            id {$id} PRIMARY KEY,
            submission_id {$id} NOT NULL,
            question_id {$id} NOT NULL,
            answer_text TEXT,
            selected_option_ids TEXT,
            numeric_value REAL,
            is_correct INTEGER,
            points_awarded REAL,
            created_at {$ts} NOT NULL {$now},
            FOREIGN KEY (submission_id) REFERENCES engagement_submissions(id) ON DELETE CASCADE,
            FOREIGN KEY (question_id) REFERENCES engagement_questions(id) ON DELETE RESTRICT
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS lesson_engagements (
            id {$id} PRIMARY KEY,
            lesson_id {$id} NOT NULL,
            form_id {$id} NOT NULL,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_required INTEGER NOT NULL DEFAULT 0,
            minimum_score REAL,
            created_at {$ts} NOT NULL {$now},
            UNIQUE (lesson_id, form_id),
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            FOREIGN KEY (form_id) REFERENCES engagement_forms(id) ON DELETE RESTRICT
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS notification_campaigns (
            id {$id} PRIMARY KEY,
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            target_type VARCHAR(32) NOT NULL DEFAULT 'all',
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            scheduled_at {$ts},
            published_at {$ts},
            created_by {$id},
            created_at {$ts} NOT NULL {$now},
            updated_at {$ts} NOT NULL {$now},
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS campaign_engagements (
            id {$id} PRIMARY KEY,
            campaign_id {$id} NOT NULL,
            form_id {$id} NOT NULL,
            created_at {$ts} NOT NULL {$now},
            UNIQUE (campaign_id, form_id),
            FOREIGN KEY (campaign_id) REFERENCES notification_campaigns(id) ON DELETE CASCADE,
            FOREIGN KEY (form_id) REFERENCES engagement_forms(id) ON DELETE RESTRICT
        )";

        $statements[] = "CREATE TABLE IF NOT EXISTS notification_campaign_deliveries (
            id {$id} PRIMARY KEY,
            campaign_id {$id} NOT NULL,
            user_id {$id} NOT NULL,
            notification_id {$id},
            delivered_at {$ts},
            status VARCHAR(20) NOT NULL DEFAULT 'queued',
            created_at {$ts} NOT NULL {$now},
            UNIQUE (campaign_id, user_id),
            FOREIGN KEY (campaign_id) REFERENCES notification_campaigns(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE SET NULL
        )";

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        $indexes = [
            'idx_learning_blocks_lesson_order' => ['learning_content_blocks', 'lesson_id, sort_order'],
            'idx_learning_requirements_lesson' => ['learning_lesson_requirements', 'lesson_id, status, sort_order'],
            'idx_engagement_questions_form' => ['engagement_questions', 'form_id, sort_order'],
            'idx_engagement_submissions_form' => ['engagement_submissions', 'form_id, submitted_at'],
            'idx_engagement_submissions_user' => ['engagement_submissions', 'user_id, form_id'],
            'idx_engagement_answers_submission' => ['engagement_answers', 'submission_id'],
        ];
        foreach ($indexes as $name => [$table, $columns]) {
            if ($driver === 'sqlite') {
                $pdo->exec("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$columns})");
            } else {
                $check = $pdo->prepare("SHOW INDEX FROM {$table} WHERE Key_name = ?");
                $check->execute([$name]);
                if (!$check->fetch()) $pdo->exec("CREATE INDEX {$name} ON {$table} ({$columns})");
            }
        }
    }
}
