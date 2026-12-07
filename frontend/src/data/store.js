// data/store.js — پایگاه داده محلی IndexedDB (PRD 8.4 / فاز ۴)
// منبع تعامل فوری کاربر؛ سرور مرجع همگام‌سازی.
const DB_NAME = 'hamrah-mali'
// نسخه ۳: بازسازی امن Object Storeها و indexهای مفقود در نصب‌های قبلی.
const DB_VERSION = 3

// استورهای دامنه + استورهای زیرساخت sync (PRD فاز ۴)
export const STORES = [
  'meta', 'outbox', 'sync_state', 'conflicts',
  'financial_periods', 'monthly_cash_flows', 'cash_flow_items',
  'accounts', 'assets', 'liabilities', 'budgets', 'budget_items',
  'financial_goals', 'goal_allocations', 'goal_milestones',
  'emergency_fund_profiles', 'emergency_fund_contributions',
  'financial_notes', 'financial_snapshots', 'pyramid_assessments',
  'financial_alerts', 'action_recommendations', 'user_action_history',
  'user_lesson_progress', 'user_exercise_submissions', 'user_checklist_progress',
  'user_tool_runs', 'notifications', 'support_requests', 'feedback_entries',
]

let db = null
export function getDb() { return db }

export function uuid() {
  if (crypto.randomUUID) return crypto.randomUUID()
  const b = crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6] & 0x0f) | 0x40
  b[8] = (b[8] & 0x3f) | 0x80
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}

const wrap = (req) => new Promise((resolve, reject) => {
  req.onsuccess = () => resolve(req.result)
  req.onerror = () => reject(req.error)
})

export async function init() {
  if (db) return db

  const connection = await new Promise((resolve, reject) => {
    const req = indexedDB.open(DB_NAME, DB_VERSION)

    req.onupgradeneeded = (event) => {
      const database = event.target.result
      const transaction = event.target.transaction

      // مهاجرت افزایشی: هیچ Store موجودی حذف یا بازنویسی نمی‌شود.
      for (const name of STORES) {
        let store
        if (!database.objectStoreNames.contains(name)) {
          store = database.createObjectStore(name, { keyPath: 'id' })
        } else {
          store = transaction.objectStore(name)
        }

        // نصب‌های قبلی ممکن است Store را بدون این index ساخته باشند.
        if (!store.indexNames.contains('updated_at')) {
          store.createIndex('updated_at', 'updated_at')
        }
      }
    }

    req.onblocked = () => {
      console.warn('[Hamrah Mali] IndexedDB upgrade is blocked. Close other app tabs and reload.')
    }
    req.onerror = () => reject(req.error || new Error('IndexedDB could not be opened.'))
    req.onsuccess = () => resolve(req.result)
  })

  // وقتی تب دیگری نسخه دیتابیس را ارتقا می‌دهد، این اتصال باید آزاد شود.
  connection.onversionchange = () => {
    connection.close()
    if (db === connection) db = null
  }

  // از اجرای برنامه با دیتابیس ناقص جلوگیری کن و خطای قابل تشخیص بده.
  const missingStores = STORES.filter((name) => !connection.objectStoreNames.contains(name))
  if (missingStores.length) {
    connection.close()
    throw new Error(`IndexedDB migration incomplete. Missing object stores: ${missingStores.join(', ')}`)
  }

  db = connection
  return db
}

function request(store, mode, fn) {
  if (!db) throw new Error('IndexedDB is not initialized. Call init() before using the local store.')
  if (!db.objectStoreNames.contains(store)) {
    throw new Error(`IndexedDB object store "${store}" does not exist. Reload the app to run its migration.`)
  }
  const t = db.transaction(store, mode)
  const out = fn(t.objectStore(store))
  return out instanceof IDBRequest ? wrap(out) : Promise.resolve(out)
}

// ————— CRUD محلی + صف outbox —————

/** وضعیت هر تغییر: local_only → pending → syncing → synced | conflict | failed (PRD 8.4) */
export async function put(store, record, { local = true } = {}) {
  const now = new Date().toISOString()
  const existing = await get(store, record.id)
  const row = {
    ...existing,
    ...record,
    created_at: existing?.created_at || now,
    updated_at: now,
    version: existing ? (existing.version || 1) : 1,
  }
  await request(store, 'readwrite', (os) => os.put(row))
  if (local) {
    await enqueue({
      entity: store,
      id: row.id,
      op: existing ? 'update' : 'create',
      payload: record,
      base_version: existing ? (existing.version || 1) : 0,
    })
  }
  return row
}

export async function softDelete(store, id) {
  const existing = await get(store, id)
  if (!existing) return
  const now = new Date().toISOString()
  existing.deleted_at = now
  existing.updated_at = now
  const prevVersion = existing.version || 1
  existing.version = prevVersion + 1
  await request(store, 'readwrite', (os) => os.put(existing))
  await enqueue({ entity: store, id, op: 'delete', payload: null, base_version: prevVersion })
}

export const get = (store, id) => request(store, 'readonly', (os) => os.get(id))
export const all = (store) => request(store, 'readonly', (os) => os.getAll())
export async function allLive(store) {
  const rows = await all(store)
  return rows.filter((r) => !r.deleted_at)
}

// ————— outbox —————
export async function enqueue(change) {
  const id = uuid()
  await request('outbox', 'readwrite', (os) => os.put({
    id,
    change_id: id,
    entity: change.entity,
    entity_id: change.id,
    op: change.op,
    payload: change.payload,
    base_version: change.base_version,
    idempotency_key: 'chg-' + id,
    status: 'local_only',
    created_at: new Date().toISOString(),
  }))
  notifyStatus()
}

export async function outboxPending() {
  const rows = await all('outbox')
  return rows.filter((r) => r.status !== 'synced')
}

// ————— وضعیت sync برای UI —————
let statusListeners = []
export function onStatus(fn) { statusListeners.push(fn) }
let lastStatus = { pending: 0, online: true, conflicts: 0 }
export function currentStatus() { return lastStatus }
export function notifyStatus() {
  // این تابع هنگام بارگذاری ماژول هم فراخوانی می‌شود؛ تا قبل از آماده‌شدن IndexedDB کاری نکن.
  if (!db) return
  outboxPending()
    .then((pending) => all('conflicts').then((conflicts) => ({ pending, conflicts })))
    .then(({ pending, conflicts }) => {
      lastStatus = { pending: pending.length, online: navigator.onLine, conflicts: conflicts.length }
      statusListeners.forEach((fn) => fn(lastStatus))
    })
    .catch((error) => console.error('[Hamrah Mali] Could not read local sync status:', error))
}
notifyStatus()
setInterval(notifyStatus, 4000)
window.addEventListener('online', notifyStatus)
window.addEventListener('offline', notifyStatus)

// ————— کلیدهای meta —————
export async function metaGet(key, dflt = null) {
  const row = await get('meta', key)
  return row ? row.value : dflt
}
export async function metaSet(key, value) {
  await request('meta', 'readwrite', (os) => os.put({ id: key, value }))
}
