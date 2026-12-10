<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Admin;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Request;
use HamrahMali\Core\Response;
use HamrahMali\Core\Uuid;
use HamrahMali\Modules\Identity\Audit;
use HamrahMali\Modules\Notifications\NotificationCampaignService;

/**
 * AdminService — فاز ۱۴: مدیریت کاربران/نقش‌ها/پلن/محتوا/قواعد هرم/نرخ ارز/گزارش/audit
 * همه endpointها با permission RBAC محافظت می‌شوند (PRD 8.5: پنهان‌کردن دکمه امنیت نیست).
 */
final class AdminService
{
    // ————— داشبورد —————
    private static function now(): string
    {
        return Database::pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? gmdate('Y-m-d H:i:s')
            : gmdate('c');
    }

    public static function dashboard(): array
    {
        $pdo = Database::pdo();
        $users = (int)$pdo->query('SELECT COUNT(*) c FROM users WHERE deleted_at IS NULL')->fetch()['c'];
        $activeSubs = (int)$pdo->query("SELECT COUNT(*) c FROM subscriptions WHERE status='active'")->fetch()['c'];
        $supportNew = (int)$pdo->query("SELECT COUNT(*) c FROM support_requests WHERE status='new'")->fetch()['c'];
        $feedbackNew = (int)$pdo->query("SELECT COUNT(*) c FROM feedback_entries WHERE status='new'")->fetch()['c'];
        $contents = (int)$pdo->query("SELECT COUNT(*) c FROM content_items WHERE status='published'")->fetch()['c'];
        $lastBackup = $pdo->query('SELECT value FROM system_settings WHERE key=\'last_backup_at\'')->fetch();
        return [
            'users_total' => $users,
            'active_subscriptions' => $activeSubs,
            'support_new' => $supportNew,
            'feedback_new' => $feedbackNew,
            'published_contents' => $contents,
            'last_backup_at' => $lastBackup['value'] ?? null,
        ];
    }

    // ————— کاربران —————
    public static function listUsers(int $page = 1, int $perPage = 20, ?string $q = null): array
    {
        $pdo = Database::pdo();
        $where = 'deleted_at IS NULL';
        $params = [];
        if ($q) {
            $where .= ' AND (mobile LIKE ? OR display_name LIKE ?)';
            $like = "%$q%";
            $params = [$like, $like];
        }
        $total = (int)$pdo->query("SELECT COUNT(*) c FROM users WHERE $where")->fetch()['c'];
        $st = $pdo->prepare("SELECT id, mobile, display_name, email, status, mobile_verified_at, created_at, last_login_at FROM users WHERE $where ORDER BY created_at DESC LIMIT " . (int)$perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $st->execute($params);
        return ['items' => $st->fetchAll(), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    public static function setUserStatus(string $adminId, string $userId, string $status): void
    {
        if (!in_array($status, ['pending', 'active', 'suspended', 'closed'], true)) {
            throw HttpException::unprocessable('وضعیت معتبر نیست.');
        }
        $pdo = Database::pdo();
        $before = self::userBrief($userId);
        $pdo->prepare('UPDATE users SET status=?, updated_at=? WHERE id=?')->execute([$status, self::now(), $userId]);
        Audit::log($adminId, 'admin.user_status_changed', 'user', $userId, ['status' => $before['status'] ?? null], ['status' => $status]);
    }

    private static function userBrief(string $userId): array
    {
        $st = Database::pdo()->prepare('SELECT id, status FROM users WHERE id=?');
        $st->execute([$userId]);
        return $st->fetch() ?: [];
    }

    // ————— کتابخانه ابزارها —————
    public static function listTools(): array
    {
        return Database::pdo()->query('SELECT id,name,slug,description,education_url,tool_type,status,version,created_at,updated_at FROM tools ORDER BY name')->fetchAll();
    }

    public static function saveTool(array $input, string $adminId): array
    {
        $id = (string)($input['id'] ?? Uuid::v4());
        $name = trim((string)($input['name'] ?? ''));
        $slug = strtolower(trim((string)($input['slug'] ?? '')));
        $description = trim((string)($input['description'] ?? ''));
        $educationUrl = trim((string)($input['education_url'] ?? ''));
        if ($educationUrl !== '' && (!filter_var($educationUrl, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($educationUrl, PHP_URL_SCHEME)), ['http', 'https'], true))) throw HttpException::unprocessable('لینک آموزش باید یک نشانی معتبر HTTP یا HTTPS باشد.');
        $type = strtolower(trim((string)($input['tool_type'] ?? 'calculator')));
        $status = (string)($input['status'] ?? 'active');
        if ($name === '' || mb_strlen($name) > 160) throw HttpException::unprocessable('نام ابزار الزامی و حداکثر ۱۶۰ نویسه است.');
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 191) throw HttpException::unprocessable('شناسه ابزار باید به‌صورت انگلیسی و با خط تیره باشد.');
        if (!preg_match('/^[a-z][a-z0-9_-]{1,23}$/', $type)) throw HttpException::unprocessable('نوع ابزار معتبر نیست.');
        if (!in_array($status, ['active', 'inactive', 'archived'], true)) throw HttpException::unprocessable('وضعیت ابزار معتبر نیست.');
        if (mb_strlen($description) > 3000) throw HttpException::unprocessable('توضیحات ابزار بیش از حد طولانی است.');
        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM tools WHERE id=?');
        $check->execute([$id]);
        if ($check->fetch()) {
            $pdo->prepare('UPDATE tools SET name=?,slug=?,description=?,education_url=?,tool_type=?,status=?,version=version+1,updated_at=? WHERE id=?')
                ->execute([$name, $slug, $description ?: null, $educationUrl ?: null, $type, $status, self::now(), $id]);
        } else {
            $pdo->prepare('INSERT INTO tools (id,name,slug,description,education_url,tool_type,status,version,created_at,updated_at) VALUES (?,?,?,?,?,?,?,1,?,?)')
                ->execute([$id, $name, $slug, $description ?: null, $educationUrl ?: null, $type, $status, self::now(), self::now()]);
        }
        Audit::log($adminId, 'admin.tool_saved', 'tool', $id, null, ['slug' => $slug, 'status' => $status]);
        $st = $pdo->prepare('SELECT id,name,slug,description,education_url,tool_type,status,version,created_at,updated_at FROM tools WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    // ————— پلن‌ها —————
    public static function listPlans(): array
    {
        $pdo = Database::pdo();
        $plans = $pdo->query('SELECT * FROM plans ORDER BY sort_order')->fetchAll();
        foreach ($plans as &$p) {
            $st = $pdo->prepare('SELECT id, feature_key, limit_value, access_mode FROM plan_entitlements WHERE plan_id=?');
            $st->execute([$p['id']]);
            $p['entitlements'] = $st->fetchAll();
        }
        return $plans;
    }

    public static function upsertPlan(array $input): array
    {
        $pdo = Database::pdo();
        $id = $input['id'] ?? Uuid::v4();
        $st = $pdo->prepare('SELECT id FROM plans WHERE id=?');
        $st->execute([$id]);
        if ($st->fetch()) {
            $pdo->prepare('UPDATE plans SET code=?, name=?, description=?, is_active=?, sort_order=?, billing_period=?, price=?, updated_at=? WHERE id=?')
                ->execute([$input['code'], $input['name'], $input['description'] ?? null, (int)($input['is_active'] ?? 1), (int)($input['sort_order'] ?? 0), $input['billing_period'] ?? null, isset($input['price']) ? (int)$input['price'] : null, self::now(), $id]);
        } else {
            $pdo->prepare('INSERT INTO plans (id, code, name, description, is_active, sort_order, billing_period, price, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)')
                ->execute([$id, $input['code'], $input['name'], $input['description'] ?? null, (int)($input['is_active'] ?? 1), (int)($input['sort_order'] ?? 0), $input['billing_period'] ?? null, isset($input['price']) ? (int)$input['price'] : null, self::now(), self::now()]);
        }
        Audit::log(AuthContext::userId(), 'admin.plan_upserted', 'plan', $id);
        $st = $pdo->prepare('SELECT * FROM plans WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    public static function setEntitlement(string $planId, string $featureKey, string $mode, ?int $limit): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id FROM plan_entitlements WHERE plan_id=? AND feature_key=?');
        $st->execute([$planId, $featureKey]);
        if ($st->fetch()) {
            $pdo->prepare('UPDATE plan_entitlements SET access_mode=?, limit_value=?, updated_at=? WHERE plan_id=? AND feature_key=?')
                ->execute([$mode, $limit, self::now(), $planId, $featureKey]);
        } else {
            $pdo->prepare('INSERT INTO plan_entitlements (id, plan_id, feature_key, limit_value, access_mode, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $planId, $featureKey, $limit, $mode, self::now(), self::now()]);
        }
        Audit::log(AuthContext::userId(), 'admin.entitlement_changed', 'plan', $planId, null, ['feature_key' => $featureKey, 'mode' => $mode, 'limit' => $limit]);
    }

    // ————— محتوا (CMS) —————
    public static function listContents(?string $status = null): array
    {
        $pdo = Database::pdo();
        $sql = 'SELECT id, content_type, title, slug, status, published_at, version, created_at, updated_at FROM content_items';
        $params = [];
        if ($status) { $sql .= ' WHERE status=?'; $params[] = $status; }
        $sql .= ' ORDER BY updated_at DESC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function upsertContent(array $input): array
    {
        $pdo = Database::pdo();
        $id = $input['id'] ?? Uuid::v4();
        $st = $pdo->prepare('SELECT * FROM content_items WHERE id=?');
        $st->execute([$id]);
        $existing = $st->fetch();
        $status = $input['status'] ?? 'draft';
        $publishedAt = $existing ? $existing['published_at'] : null;
        if ($status === 'published' && $publishedAt === null) $publishedAt = self::now();
        if ($existing) {
            $pdo->prepare('UPDATE content_items SET content_type=?, title=?, slug=?, summary=?, body=?, status=?, published_at=?, version=version+1, updated_at=? WHERE id=?')
                ->execute([$input['content_type'] ?? $existing['content_type'], $input['title'] ?? $existing['title'], $input['slug'] ?? $existing['slug'], $input['summary'] ?? $existing['summary'], $input['body'] ?? $existing['body'], $status, $publishedAt, self::now(), $id]);
        } else {
            $pdo->prepare('INSERT INTO content_items (id, content_type, title, slug, summary, body, status, published_at, version, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?,?)')
                ->execute([$id, $input['content_type'] ?? 'article', $input['title'], $input['slug'], $input['summary'] ?? null, $input['body'] ?? null, $status, $publishedAt, AuthContext::userId(), self::now(), self::now()]);
        }
        Audit::log(AuthContext::userId(), 'admin.content_upserted', 'content_item', $id, null, ['title' => $input['title'] ?? null, 'status' => $status]);
        // index جست‌وجو بازسازی (فاز ۱۶)
        \HamrahMali\Modules\Search\SearchService::rebuildForUser(AuthContext::userId());
        $st = $pdo->prepare('SELECT * FROM content_items WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    // ————— قواعد هرم —————
    public static function listRuleSets(): array
    {
        $pdo = Database::pdo();
        $sets = $pdo->query('SELECT * FROM pyramid_rule_sets ORDER BY version DESC')->fetchAll();
        foreach ($sets as &$s) {
            $st = $pdo->prepare('SELECT pr.*, pl.name AS level_name, pl.level_order FROM pyramid_rules pr JOIN pyramid_levels pl ON pl.id = pr.level_id WHERE pr.rule_set_id=? ORDER BY pl.level_order');
            $st->execute([$s['id']]);
            $s['rules'] = $st->fetchAll();
        }
        return $sets;
    }

    public static function createRuleSetVersion(array $rules, string $name): array
    {
        $pdo = Database::pdo();
        $engine = new \HamrahMali\Modules\Pyramid\RuleEngine();
        // اعتبارسنجی DSL همه قواعد قبل از ذخیره (PRD 9.6: expression DSL محدود)
        foreach ($rules as $rule) {
            $expr = json_decode($rule['expression'] ?? 'null', true);
            if (!is_array($expr) || !$engine->validateSchema($expr)) {
                throw HttpException::unprocessable('ساختار قاعده سطح ' . ($rule['level_order'] ?? '?') . ' معتبر نیست.');
            }
        }
        return Database::transactional(function (\PDO $pdo) use ($rules, $name, $engine): array {
            $maxV = (int)$pdo->query('SELECT COALESCE(MAX(version),0) v FROM pyramid_rule_sets')->fetch()['v'];
            $id = Uuid::v4();
            $pdo->prepare('INSERT INTO pyramid_rule_sets (id, name, version, status, effective_from, created_by, created_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id, $name, $maxV + 1, 'draft', null, AuthContext::userId(), self::now()]);
            $levels = $pdo->query('SELECT id, level_order FROM pyramid_levels')->fetchAll();
            $levelIdsByOrder = [];
            foreach ($levels as $l) $levelIdsByOrder[(int)$l['level_order']] = $l['id'];
            foreach ($rules as $rule) {
                $order = (int)($rule['level_order'] ?? 0);
                if (!isset($levelIdsByOrder[$order])) continue;
                $pdo->prepare('INSERT INTO pyramid_rules (id, rule_set_id, level_id, rule_key, expression_schema, priority, required_duration_days, explanation_template, is_active, created_at) VALUES (?,?,?,?,?,?,100,?,?,1,?)')
                    ->execute([
                        Uuid::v4(), $id, $levelIdsByOrder[$order], "level_{$order}_v" . ($maxV + 1),
                        json_encode(json_decode($rule['expression'], true), JSON_UNESCAPED_UNICODE),
                        $rule['required_duration_days'] ?? null, $rule['explanation_template'] ?? null, self::now(),
                    ]);
            }
            Audit::log(AuthContext::userId(), 'admin.ruleset_created', 'pyramid_rule_set', $id);
            return ['id' => $id, 'version' => $maxV + 1, 'rules_count' => count($rules)];
        });
    }

    /** فعال‌سازی نسخه — نسخه‌های قبلی effective_to می‌گیرند؛ تاریخی بازنویسی نمی‌شود (PRD 6.8) */
    public static function activateRuleSet(string $ruleSetId): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT * FROM pyramid_rule_sets WHERE id=?');
        $st->execute([$ruleSetId]);
        $rs = $st->fetch();
        if (!$rs) throw HttpException::notFound('نسخه قواعد یافت نشد.');
        $now = self::now();
        $pdo->prepare("UPDATE pyramid_rule_sets SET status='archived', effective_to=? WHERE status='active'")->execute([$now]);
        $pdo->prepare("UPDATE pyramid_rule_sets SET status='active', effective_from=?, effective_to=NULL WHERE id=?")->execute([$now, $ruleSetId]);
        Audit::log(AuthContext::userId(), 'admin.ruleset_activated', 'pyramid_rule_set', $ruleSetId);
        return ['activated' => true, 'version' => (int)$rs['version']];
    }

    // ————— نرخ ارز دستی —————
    public static function setExchangeRate(string $base, float $rate): array
    {
        $pdo = Database::pdo();
        $id = Uuid::v4();
        $pdo->prepare('INSERT INTO exchange_rates (id, base_currency, quote_currency, rate, effective_at, source_type, entered_by, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$id, $base, 'IRR', $rate, self::now(), 'manual', AuthContext::userId(), self::now()]);
        Audit::log(AuthContext::userId(), 'admin.exchange_rate_set', 'exchange_rate', $id, null, ['base' => $base, 'rate' => $rate]);
        $st = $pdo->prepare('SELECT * FROM exchange_rates WHERE id=?');
        $st->execute([$id]);
        return $st->fetch();
    }

    // ————— اعلان هدفمند —————
    public static function broadcastNotification(array $input): array
    {
        $actorId = AuthContext::userId();
        $result = NotificationCampaignService::broadcast($input, $actorId);
        Audit::log($actorId, 'admin.notification_broadcast', 'notification_campaign', $result['campaign_id'], null, [
            'targeted' => $result['targeted'],
            'sent' => $result['sent'],
            'failed' => $result['failed'],
            'engagement_form_id' => $result['engagement_form_id'],
        ]);
        return $result;
    }

    // ————— پشتیبانی و بازخورد —————
    public static function listSupport(?string $status = null): array
    {
        $pdo = Database::pdo();
        $sql = 'SELECT s.*, u.mobile FROM support_requests s LEFT JOIN users u ON u.id = s.user_id';
        $params = [];
        if ($status) { $sql .= ' WHERE s.status=?'; $params[] = $status; }
        $sql .= ' ORDER BY s.created_at DESC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function resolveSupport(string $id, string $note): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE support_requests SET status=?, resolved_at=?, updated_at=? WHERE id=?')
            ->execute(['resolved', self::now(), self::now(), $id]);
        Audit::log(AuthContext::userId(), 'admin.support_resolved', 'support_request', $id);
    }

    public static function listFeedback(?string $status = null): array
    {
        $pdo = Database::pdo();
        $sql = 'SELECT f.*, u.mobile FROM feedback_entries f LEFT JOIN users u ON u.id = f.user_id';
        $params = [];
        if ($status) { $sql .= ' WHERE f.status=?'; $params[] = $status; }
        $sql .= ' ORDER BY f.created_at DESC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    // ————— Feature Flags —————
    public static function listFlags(): array
    {
        return Database::pdo()->query('SELECT * FROM feature_flags ORDER BY "key"')->fetchAll();
    }

    public static function setFlag(string $key, bool $enabled, ?string $description = null): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('SELECT id FROM feature_flags WHERE "key"=?');
        $st->execute([$key]);
        if ($st->fetch()) {
            $pdo->prepare('UPDATE feature_flags SET is_enabled=?, description=COALESCE(?, description), updated_by=?, updated_at=? WHERE "key"=?')
                ->execute([(int)$enabled, $description, AuthContext::userId(), self::now(), $key]);
        } else {
            $pdo->prepare('INSERT INTO feature_flags (id, "key", description, is_enabled, updated_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?)')
                ->execute([Uuid::v4(), $key, $description, (int)$enabled, AuthContext::userId(), self::now(), self::now()]);
        }
        Audit::log(AuthContext::userId(), 'admin.flag_changed', 'feature_flag', $key, null, ['enabled' => $enabled]);
        $st = $pdo->prepare('SELECT * FROM feature_flags WHERE "key"=?');
        $st->execute([$key]);
        return $st->fetch();
    }

    // ————— گزارش مدیریتی —————
    public static function managementReport(): array
    {
        $pdo = Database::pdo();
        $byMonth = $pdo->query(
            "SELECT substr(created_at,1,7) ym, COUNT(*) new_users FROM users WHERE created_at IS NOT NULL GROUP BY ym ORDER BY ym DESC LIMIT 12"
        )->fetchAll();
        $assessments = $pdo->query(
            'SELECT l.name, COUNT(*) c FROM pyramid_assessments a JOIN pyramid_levels l ON l.id = a.current_level_id GROUP BY l.name'
        )->fetchAll();
        $lessonCompletion = $pdo->query(
            "SELECT l.title, COUNT(p.id) starts, SUM(CASE WHEN p.status='completed' THEN 1 ELSE 0 END) completions
             FROM lessons l LEFT JOIN user_lesson_progress p ON p.lesson_id = l.id GROUP BY l.id ORDER BY completions DESC LIMIT 20"
        )->fetchAll();
        return [
            'users_by_month' => $byMonth,
            'pyramid_level_distribution' => $assessments,
            'lesson_completion' => $lessonCompletion,
        ];
    }

    // ————— audit —————
    public static function listAudit(int $limit = 100): array
    {
        $st = Database::pdo()->prepare(
            'SELECT a.*, u.mobile AS actor_mobile FROM admin_audit_events a LEFT JOIN users u ON u.id = a.actor_user_id ORDER BY a.created_at DESC LIMIT ' . (int)$limit
        );
        $st->execute();
        return $st->fetchAll();
    }
}
