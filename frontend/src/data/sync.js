// data/sync.js — موتور همگام‌سازی Local-First (PRD 8.4 / فاز ۴)
// batch push با idempotency، pull با cursor، backoff نمایی، تعارض → انتخاب کاربر.
import { api } from '../lib/api.js'
import { getDb, all, get, put, outboxPending, metaGet, metaSet, notifyStatus } from './store.js'

const MAX_BATCH = 100
const BACKOFF = [5, 15, 60, 300] // ثانیه

let running = false
let timer = null
let deviceId = null

export async function start() {
  deviceId = await metaGet('device_id')
  if (!deviceId) {
    deviceId = crypto.randomUUID()
    await metaSet('device_id', deviceId)
  }
  schedule(3)
  window.addEventListener('online', () => runOnce())
}

function schedule(sec) {
  if (timer) clearTimeout(timer)
  timer = setTimeout(() => runOnce(), sec * 1000)
}

export function isSyncing() { return running }

async function runOnce() {
  if (running || !navigator.onLine) { schedule(30); return }
  running = true
  try {
    await pushOutbox()
    await pullChanges()
    schedule(60)
  } catch (e) {
    // backoff نمایی — قطع شبکه وسط sync داده گم نمی‌کند (PRD فاز ۴)
    const failures = (await metaGet('sync_failures', 0)) + 1
    await metaSet('sync_failures', failures)
    const idx = Math.min(failures - 1, BACKOFF.length - 1)
    schedule(BACKOFF[idx])
  } finally {
    running = false
  }
}

async function pushOutbox() {
  const pending = await outboxPending()
  if (!pending.length) return
  // وضعیت pending
  for (const c of pending) {
    c.status = 'pending'
    await put('outbox', c, { local: false })
  }
  const batch = pending.slice(0, MAX_BATCH)
  const body = {
    device_id: deviceId,
    changes: batch.map((c) => ({
      change_id: c.change_id,
      entity: c.entity,
      id: c.entity_id,
      op: c.op,
      payload: c.payload,
      base_version: c.base_version,
      idempotency_key: c.idempotency_key,
    })),
  }
  const out = await api.post('/sync/push', body, { idempotencyKey: 'batch-' + batch[0].change_id })
  await metaSet('sync_failures', 0)

  // نتیجه هر change
  const byChangeId = {}
  for (const r of out.results || []) byChangeId[r.change_id] = r
  for (const c of batch) {
    const r = byChangeId[c.change_id]
    if (r && r.status === 'synced') {
      c.status = 'synced'
      await put('outbox', c, { local: false })
      // نسخه سرور را روی رکورد محلی اعمال کن
      const local = await get(c.entity, c.entity_id)
      if (local) {
        local.version = r.version
        local.sync_status = 'synced'
        await put(c.entity, local, { local: false })
      }
    } else if (r && r.status === 'failed') {
      c.status = 'failed'
      await put('outbox', c, { local: false })
    }
  }
  // تعارض‌ها → صف conflicts برای انتخاب کاربر (PRD 8.4: هیچ LWW خاموش)
  for (const conflict of out.conflicts || []) {
    await put('conflicts', {
      id: conflict.change_id,
      type: conflict.type,
      entity: conflict.entity,
      entity_id: conflict.entity_id,
      op: conflict.op,
      theirs: conflict.theirs,
      yours: conflict.yours,
      diff_fields: conflict.diff_fields,
      created_at: new Date().toISOString(),
      status: 'open',
    })
    const oc = batch.find((b) => b.change_id === conflict.change_id)
    if (oc) { oc.status = 'conflict'; await put('outbox', oc, { local: false }) }
  }
}

async function pullChanges() {
  let cursor = await metaGet('sync_cursor', 0)
  for (let page = 0; page < 20; page++) {
    const out = await api.get(`/sync/pull?device_id=${deviceId}&cursor=${cursor}`)
    if (!out.changes.length) break
    for (const ch of out.changes) {
      // تغییر سرور را روی استور محلی اعمال کن (بدون enqueue مجدد)
      if (ch.op === 'delete') {
        const local = await get(ch.entity, ch.entity_id)
        if (local) {
          local.deleted_at = ch.at
          local.version = ch.version
          await put(ch.entity, local, { local: false })
        }
      } else if (ch.payload) {
        await put(ch.entity, { ...ch.payload, id: ch.entity_id, version: ch.version }, { local: false })
      }
    }
    cursor = out.next_cursor
    await metaSet('sync_cursor', cursor)
    if (!out.has_more) break
  }
}

/** حل تعارض با انتخاب کاربر — PRD 8.4: رابط دو نسخه + زمان/فیلدهای متفاوت */
export async function resolveConflict(conflictId, choice) {
  const c = await get('conflicts', conflictId)
  if (!c) return
  const base = choice === 'theirs' ? c.theirs : { ...c.yours }
  const change = {
    change_id: 'resolve-' + conflictId,
    entity: c.entity,
    id: c.entity_id,
    op: 'update',
    payload: choice === 'theirs' ? payloadOf(c.theirs.payload) : c.yours.payload,
    base_version: c.theirs.version, // انتخاب کاربر بر پایه نسخه سرور اعمال می‌شود
    idempotency_key: 'resolve-' + conflictId,
  }
  await api.post('/sync/resolve', { device_id: deviceId, change })
  c.status = 'resolved'
  c.resolution = choice
  await put('conflicts', c, { local: false })
  if (choice === 'yours' && c.yours?.payload) {
    await put(c.entity, { ...payloadOf(c.yours.payload), id: c.entity_id, version: c.theirs.version + 1 }, { local: false })
  }
  notifyStatus()
}

function payloadOf(p) { return p || {} }
