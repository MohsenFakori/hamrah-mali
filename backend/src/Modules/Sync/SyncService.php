<?php

declare(strict_types=1);

namespace HamrahMali\Modules\Sync;

use HamrahMali\Core\AuthContext;
use HamrahMali\Core\Database;
use HamrahMali\Core\HttpException;
use HamrahMali\Core\Uuid;

/**
 * Sync Engine سمت سرور — PRD 8.4 / فاز ۴
 * push batch با idempotency، optimistic concurrency (base_version)،
 * pull با cursor، tombstone، conflict response استاندارد.
 */
final class SyncService
{
    /** موجودیت‌های قابل sync و مپینگ جدول — user-scoped (PRD 9.1) */
    public const ENTITIES = [
        'financial_periods' => ['table' => 'financial_periods', 'owner' => true],
        'monthly_cash_flows' => ['table' => 'monthly_cash_flows', 'owner' => true],
        'cash_flow_items' => ['table' => 'cash_flow_items', 'owner' => true],
        'accounts' => ['table' => 'accounts', 'owner' => true],
        'assets' => ['table' => 'assets', 'owner' => true],
        'liabilities' => ['table' => 'liabilities', 'owner' => true],
        'budgets' => ['table' => 'budgets', 'owner' => true],
        'budget_items' => ['table' => 'budget_items', 'owner' => false],
        'financial_goals' => ['table' => 'financial_goals', 'owner' => true],
        'goal_allocations' => ['table' => 'goal_allocations', 'owner' => false],
        'goal_milestones' => ['table' => 'goal_milestones', 'owner' => false],
        'emergency_fund_profiles' => ['table' => 'emergency_fund_profiles', 'owner' => true],
        'emergency_fund_contributions' => ['table' => 'emergency_fund_contributions', 'owner' => true],
        'financial_notes' => ['table' => 'financial_notes', 'owner' => true],
        'financial_snapshots' => ['table' => 'financial_snapshots', 'owner' => true],
        'pyramid_assessments' => ['table' => 'pyramid_assessments', 'owner' => true],
        'financial_alerts' => ['table' => 'financial_alerts', 'owner' => true],
        'action_recommendations' => ['table' => 'action_recommendations', 'owner' => true],
        'user_action_history' => ['table' => 'user_action_history', 'owner' => true],
        'user_lesson_progress' => ['table' => 'user_lesson_progress', 'owner' => true],
        'user_exercise_submissions' => ['table' => 'user_exercise_submissions', 'owner' => true],
        'user_checklist_progress' => ['table' => 'user_checklist_progress', 'owner' => true],
        'user_tool_runs' => ['table' => 'user_tool_runs', 'owner' => true],
        'notifications' => ['table' => 'notifications', 'owner' => true],
        'support_requests' => ['table' => 'support_requests', 'owner' => true],
        'feedback_entries' => ['table' => 'feedback_entries', 'owner' => true],
    ];

    /** فیلدهای سیستم که کلاینت نباید بنویسد */
    private const SYSTEM_FIELDS = ['id', 'created_at', 'updated_at', 'deleted_at', 'version', 'user_id', 'created_by', 'entered_by', 'actor_user_id'];

    public function push(string $userId, string $deviceId, array $changes, ?string $idempotencyKey): array
    {
        $results = [];
        $accepted = 0;
        $conflicts = [];

        Database::transactional(function (\PDO $pdo) use ($userId, $deviceId, $changes, $idempotencyKey, &$results, &$accepted, &$conflicts) {
            foreach ($changes as $change) {
                $entity = $change['entity'] ?? null;
                $op = $change['op'] ?? null;
                $id = $change['id'] ?? null;
                $payload = $change['payload'] ?? [];
                $baseVersion = (int)($change['base_version'] ?? 0);
                $changeId = $change['change_id'] ?? Uuid::v4();
                $idemKey = $change['idempotency_key'] ?? ($idempotencyKey ? $idempotencyKey . ':' . $changeId : 'chg:' . $changeId);

                // idempotency: اگر این تغییر قبلاً ثبت شده، همان نتیجه برگردد
                $st = $pdo->prepare('SELECT resulting_version, entity_id, op FROM sync_changes WHERE idempotency_key = ?');
                $st->execute([$idemKey]);
                $existing = $st->fetch();
                if ($existing) {
                    $results[] = [
                        'change_id' => $changeId, 'entity' => $entity, 'entity_id' => $existing['entity_id'],
                        'status' => 'synced', 'version' => (int)$existing['resulting_version'], 'duplicate' => true,
                    ];
                    continue;
                }

                if (!isset(self::ENTITIES[$entity])) {
                    $results[] = ['change_id' => $changeId, 'status' => 'failed', 'error' => 'entity_unknown'];
                    continue;
                }

                $table = self::ENTITIES[$entity]['table'];
                $owned = self::ENTITIES[$entity]['owner'];

                // مالکیت داده — PRD 10.1: بررسی ownership در تمام endpointهای user-scoped
                $st = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
                $st->execute([$id]);
                $current = $st->fetch();

                if ($current !== false && $owned && ($current['user_id'] ?? null) !== $userId) {
                    throw HttpException::forbidden('داده متعلق به شما نیست.');
                }

                if ($op === 'create') {
                    if ($current !== false) {
                        // رکورد از قبل وجود دارد → تعارض create-duplicate
                        $conflicts[] = $this->makeConflict($change, $current, $table);
                        continue;
                    }
                    $newVersion = 1;
                    $row = $this->cleanPayload($payload);
                    if ($owned) $row['user_id'] = $userId;
                    $row['id'] = $id;
                    $row['version'] = $newVersion;
                    $now = gmdate('c');
                    $row['created_at'] = $now;
                    $row['updated_at'] = $now;
                    $this->insertRow($pdo, $table, $row);
                    $this->recordChange($pdo, $userId, $changeId, $entity, $id, 'create', $payload, 0, $newVersion, $deviceId, $idemKey);
                    $results[] = ['change_id' => $changeId, 'entity' => $entity, 'entity_id' => $id, 'status' => 'synced', 'version' => $newVersion];
                    $accepted++;
                } elseif ($op === 'update') {
                    if ($current === false) {
                        $results[] = ['change_id' => $changeId, 'status' => 'failed', 'error' => 'not_found'];
                        continue;
                    }
                    if ((int)$current['version'] !== $baseVersion) {
                        // optimistic concurrency conflict — نسخه‌های متعارض برگردند (PRD 8.4)
                        $conflicts[] = $this->makeConflict($change, $current, $table);
                        continue;
                    }
                    $newVersion = (int)$current['version'] + 1;
                    $row = $this->cleanPayload($payload);
                    $row['version'] = $newVersion;
                    $row['updated_at'] = gmdate('c');
                    $this->updateRow($pdo, $table, $row, $id);
                    $this->recordChange($pdo, $userId, $changeId, $entity, $id, 'update', $payload, $baseVersion, $newVersion, $deviceId, $idemKey);
                    $results[] = ['change_id' => $changeId, 'entity' => $entity, 'entity_id' => $id, 'status' => 'synced', 'version' => $newVersion];
                    $accepted++;
                } elseif ($op === 'delete') {
                    if ($current === false) {
                        $results[] = ['change_id' => $changeId, 'status' => 'skipped', 'error' => 'already_absent'];
                        $this->recordChange($pdo, $userId, $changeId, $entity, $id, 'delete', null, 0, 0, $deviceId, $idemKey);
                        continue;
                    }
                    if ((int)$current['version'] !== $baseVersion) {
                        $conflicts[] = $this->makeConflict($change, $current, $table);
                        continue;
                    }
                    if (array_key_exists('deleted_at', $current)) {
                        // tombstone soft delete
                        $pdo->prepare("UPDATE {$table} SET deleted_at = ?, version = version + 1 WHERE id = ?")
                            ->execute([gmdate('c'), $id]);
                    } else {
                        $pdo->prepare("DELETE FROM {$table} WHERE id = ?")->execute([$id]);
                    }
                    $this->recordChange($pdo, $userId, $changeId, $entity, $id, 'delete', null, $baseVersion, (int)$current['version'] + 1, $deviceId, $idemKey);
                    $results[] = ['change_id' => $changeId, 'entity' => $entity, 'entity_id' => $id, 'status' => 'synced', 'version' => (int)$current['version'] + 1];
                    $accepted++;
                } else {
                    $results[] = ['change_id' => $changeId, 'status' => 'failed', 'error' => 'op_unknown'];
                }
            }
        });

        return ['results' => $results, 'conflicts' => $conflicts, 'accepted' => $accepted];
    }

    public function pull(string $userId, string $deviceId, int $cursor, int $limit = 200): array
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            'SELECT * FROM sync_changes WHERE user_id = ? AND id > ? ORDER BY id ASC LIMIT ?'
        );
        $st->execute([$userId, $cursor, $limit]);
        $rows = $st->fetchAll();

        $changes = [];
        $lastId = $cursor;
        foreach ($rows as $row) {
            $lastId = (int)$row['id'];
            $c = [
                'change_id' => $row['change_id'],
                'entity' => $row['entity_type'],
                'entity_id' => $row['entity_id'],
                'op' => $row['op'],
                'version' => (int)$row['resulting_version'],
                'at' => $row['created_at'],
                'payload' => null,
            ];
            if ($row['op'] !== 'delete') {
                $table = self::ENTITIES[$row['entity_type']]['table'] ?? null;
                if ($table) {
                    $st2 = $pdo->prepare("SELECT * FROM {$table} WHERE id = ?");
                    $st2->execute([$row['entity_id']]);
                    $ent = $st2->fetch();
                    if ($ent) $c['payload'] = $this->publicRow($ent);
                }
            }
            $changes[] = $c;
        }
        // cursor دستگاه را جلو ببر
        $pdo->prepare('INSERT INTO sync_cursors (user_id, device_id, last_change_id, updated_at) VALUES (?,?,?,?)
                       ON CONFLICT (user_id, device_id) DO UPDATE SET last_change_id = MAX(last_change_id, excluded.last_change_id), updated_at = excluded.updated_at')
            ->execute([$userId, $deviceId, $lastId, gmdate('c')]);

        return ['changes' => $changes, 'next_cursor' => $lastId, 'has_more' => count($rows) === $limit];
    }

    private function cleanPayload(array $payload): array
    {
        $row = [];
        foreach ($payload as $k => $v) {
            if (in_array($k, self::SYSTEM_FIELDS, true)) continue;
            if ($v === null) continue;
            $row[$k] = $v;
        }
        return $row;
    }

    private function insertRow(\PDO $pdo, string $table, array $row): void
    {
        $cols = array_keys($row);
        $ph = array_fill(0, count($cols), '?');
        $sql = "INSERT INTO {$table} (" . implode(',', $cols) . ') VALUES (' . implode(',', $ph) . ')';
        $pdo->prepare($sql)->execute(array_values($row));
    }

    private function updateRow(\PDO $pdo, string $table, array $row, string $id): void
    {
        if (!$row) return;
        $sets = [];
        foreach (array_keys($row) as $c) $sets[] = "$c = ?";
        $vals = array_values($row);
        $vals[] = $id;
        $sql = "UPDATE {$table} SET " . implode(', ', $sets) . ' WHERE id = ?';
        $pdo->prepare($sql)->execute($vals);
    }

    private function recordChange(\PDO $pdo, string $userId, string $changeId, string $entity, string $id, string $op, ?array $payload, int $base, int $resulting, string $deviceId, string $idemKey): void
    {
        $pdo->prepare(
            'INSERT INTO sync_changes (change_id, user_id, entity_type, entity_id, op, payload, base_version, resulting_version, device_id, idempotency_key, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $changeId, $userId, $entity, $id, $op,
            $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
            $base, $resulting, $deviceId, $idemKey, gmdate('c'),
        ]);
    }

    /** ساخت پاسخ تعارض استاندارد: نسخه محلی کلاینت + نسخه فعلی سرور + فیلدهای متفاوت */
    private function makeConflict(array $change, array $current, string $table): array
    {
        $localPayload = $this->cleanPayload($change['payload'] ?? []);
        $serverPayload = $this->publicRow($current);
        $diff = [];
        foreach ($localPayload as $k => $v) {
            if (!array_key_exists($k, $serverPayload) || (string)$serverPayload[$k] !== (string)$v) {
                $diff[] = $k;
            }
        }
        foreach ($serverPayload as $k => $v) {
            if (!array_key_exists($k, $localPayload)) $diff[] = $k;
        }
        return [
            'type' => 'version_conflict',
            'change_id' => $change['change_id'] ?? Uuid::v4(),
            'entity' => $change['entity'] ?? null,
            'entity_id' => $change['id'] ?? null,
            'op' => $change['op'] ?? 'update',
            'theirs' => ['version' => (int)$current['version'], 'payload' => $serverPayload, 'at' => $current['updated_at'] ?? null, 'updated_at' => $current['updated_at'] ?? null],
            'yours' => ['version' => (int)($change['base_version'] ?? 0), 'payload' => $change['payload'] ?? null],
            'diff_fields' => array_values(array_unique($diff)),
        ];
    }

    private function publicRow(array $row): array
    {
        unset($row['password_hash'], $row['token_hash'], $row['otp_hash']);
        return $row;
    }
}
