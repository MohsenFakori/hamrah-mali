// app/shell.js — پوسته اصلی کاربر: هدر + bottom nav (PRD 5.3) + وضعیت sync + offline banner
import { h, icon } from '../lib/dom.js'
import { currentStatus, onStatus } from '../data/store.js'
import { clearToken, getToken, api } from '../lib/api.js'
import { navigate } from './router.js'
import { toast } from '../components/ui.js'

let mountEl = null
let contentEl = null

const NAV = [
  { hash: '#/home', label: 'خانه', ic: 'house' },
  { hash: '#/status', label: 'وضعیت مالی', ic: 'chart-no-axes-combined' },
  { hash: '#/entry', label: 'ثبت اطلاعات', ic: 'plus-circle' },
  { hash: '#/learn', label: 'یادگیری', ic: 'graduation-cap' },
  { hash: '#/tools', label: 'ابزارها', ic: 'wrench' },
]

export function mount(el) {
  mountEl = el
  document.body.classList.remove('admin-mode')
  el.innerHTML = ''
  const app = h('div', { class: 'mx-auto max-w-[1480px] px-4 pb-24 sm:px-7 md:pb-8' })
  let content = null

  // هدر
  app.append(h('header', { class: 'sticky top-0 z-40 -mx-4 mb-5 border-b border-white/10 bg-ink/85 px-4 backdrop-blur-xl sm:-mx-7 sm:px-7' },
    h('div', { class: 'flex h-16 items-center justify-between gap-3' },
      h('a', { href: '#/home', class: 'flex items-center gap-3', 'aria-label': 'همراه مالی — خانه' },
        h('span', { class: 'grid size-10 place-items-center rounded-2xl gradient-brand shadow-lg shadow-brand/20' }, icon('landmark', 'size-5 invert')),
        h('span', {},
          h('b', { class: 'block text-sm' }, 'همراه مالی'),
        ),
      ),
      h('div', { class: 'flex items-center gap-2' },
        syncBadge(),
        h('a', { href: '#/notifications', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'اعلان‌ها' }, icon('bell', 'size-4')),
        h('a', { href: '#/search', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'جست‌وجو' }, icon('search', 'size-4')),
      ),
    ),
    offlineBanner(),
  ))

  // سایدبار دسکتاپ با دسته‌بندی کامل؛ ناوبری موبایل در پایین صفحه حفظ می‌شود.
  const workspace = h('div', { class: 'grid min-w-0 gap-5 md:grid-cols-[250px_minmax(0,1fr)] md:gap-7' })
  const desktopGroups = [
    { title: 'نمای کلی', items: [
      { hash: '#/home', label: 'داشبورد', ic: 'house' },
      { hash: '#/status', label: 'وضعیت مالی', ic: 'chart-no-axes-combined' },
    ]},
    { title: 'مدیریت مالی', items: [
      { hash: '#/entry', label: 'ثبت اطلاعات', ic: 'plus-circle' },
      { hash: '#/accounts', label: 'حساب‌ها', ic: 'wallet' },
      { hash: '#/assets', label: 'دارایی‌ها', ic: 'landmark' },
      { hash: '#/liabilities', label: 'بدهی‌ها', ic: 'credit-card' },
      { hash: '#/budget', label: 'بودجه‌بندی', ic: 'clipboard-list' },
      { hash: '#/emergency-fund', label: 'ضربه‌گیر اقتصادی', ic: 'shield-check' },
      { hash: '#/goals', label: 'اهداف مالی', ic: 'target' },
    ]},
    { title: 'یادگیری و تحلیل', items: [
      { hash: '#/learn', label: 'آموزش‌ها', ic: 'graduation-cap' },
      { hash: '#/learn/supplementary', label: 'آموزش‌های تکمیلی', ic: 'library' },
      { hash: '#/tools', label: 'ابزارها و راهنماها', ic: 'wrench' },
      { hash: '#/pledge', label: 'پیمان رشد مالی', ic: 'file-check' },
      { hash: '#/reports', label: 'گزارش‌ها', ic: 'file-chart-column' },
    ]},
    { title: 'ابزارها و پشتیبانی', items: [
      { hash: '#/notes', label: 'یادداشت‌ها', ic: 'notebook-pen' },
      { hash: '#/notifications', label: 'اعلان‌ها', ic: 'bell' },
      { hash: '#/search', label: 'جست‌وجو', ic: 'search' },
      { hash: '#/sync', label: 'همگام‌سازی', ic: 'refresh-cw' },
      { hash: '#/support', label: 'پشتیبانی', ic: 'life-buoy' },
      { hash: '#/settings', label: 'تنظیمات', ic: 'settings' },
    ]},
  ]
  const desktopNav = h('aside', { class: 'hidden md:block', 'aria-label': 'منوی اصلی' },
    h('div', { class: 'sticky top-24 flex max-h-[calc(100vh-7rem)] flex-col overflow-y-auto rounded-2xl border border-white/10 bg-card/85 p-3 shadow-xl shadow-black/10 backdrop-blur-xl' },
      ...desktopGroups.map((group) => h('section', { class: 'mb-3 last:mb-0' },
        h('h2', { class: 'mb-1 px-3 pt-2 text-[11px] font-bold text-subtle' }, group.title),
        h('div', { class: 'space-y-1' }, ...group.items.map((item) => navItem(item, true))),
      )),
      h('div', { class: 'mt-3 border-t border-white/10 pt-3' },
        h('div', { id: 'sidebar-account', class: 'rounded-xl bg-white/[.04] p-3' },
          h('p', { class: 'text-sm font-bold text-white' }, 'در حال دریافت حساب کاربری…'),
        ),
        h('div', { id: 'sidebar-admin-entry', class: 'mt-2 hidden' }),
      ),
    ),
  )
  contentEl = h('main', { id: 'page', class: 'min-h-[50vh] min-w-0' })
  content = contentEl
  workspace.append(desktopNav, contentEl)
  app.append(workspace)

  // bottom nav موبایل — PRD 5.3: ۵ آیتم
  app.append(h('nav', { class: 'fixed bottom-0 inset-x-0 z-40 border-t border-white/10 bg-ink/90 backdrop-blur-xl md:hidden', 'aria-label': 'ناوبری اصلی' },
    h('div', { class: 'mx-auto flex max-w-md items-stretch justify-between px-2 py-2' },
      ...NAV.map((n) => navItem(n)),
      h('a', { href: '#/more', class: 'flex flex-1 flex-col items-center gap-1 rounded-xl px-2 py-1.5 text-[9px] text-muted hover:text-white', 'aria-label': 'بیشتر' },
        icon('menu', 'size-5'), 'بیشتر',
      ),
    ),
  ))
  el.append(app)
  updateActiveNavigation()
  window.addEventListener('hashchange', updateActiveNavigation)
  onStatus(() => updateSyncBadge())
  loadWorkspaceAccess()
}

function navItem(n, desktop = false) {
  return h('a', {
    href: n.hash,
    class: desktop
      ? 'app-nav-link flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted transition hover:bg-white/5 hover:text-white'
      : 'app-nav-link flex flex-1 flex-col items-center gap-1 rounded-xl px-2 py-1.5 text-[9px] text-muted hover:text-white',
    'aria-label': n.label,
  }, icon(n.ic, desktop ? 'size-[18px]' : 'size-5'), n.label)
}

function updateActiveNavigation() {
  const current = (location.hash || '#/home').split('?')[0]
  document.querySelectorAll('.app-nav-link').forEach((link) => {
    const active = link.getAttribute('href') === current
    link.classList.toggle('tab-active', active)
    link.classList.toggle('text-brand', active)
    if (active) link.setAttribute('aria-current', 'page')
    else link.removeAttribute('aria-current')
  })
}

let syncBadgeEl = null
function syncBadge() {
  syncBadgeEl = h('a', { href: '#/sync', class: 'hidden sm:inline-flex items-center gap-1.5 rounded-full border border-line glass px-3 py-1.5 text-[10px] text-muted', 'aria-label': 'وضعیت همگام‌سازی' },
    icon('refresh-cw', 'size-3'), h('span', { class: 'sync-text' }, 'همگام'),
  )
  return syncBadgeEl
}

function updateSyncBadge() {
  if (!syncBadgeEl) return
  const st = currentStatus()
  const txt = syncBadgeEl.querySelector('.sync-text')
  if (!txt) return
  txt.textContent = st.conflicts > 0 ? `${st.conflicts} تعارض` : st.pending > 0 ? `${st.pending} در صف` : 'همگام'
  syncBadgeEl.classList.toggle('text-warning', st.pending > 0)
  syncBadgeEl.classList.toggle('text-danger', st.conflicts > 0)
}

function offlineBanner() {
  const el = h('div', { class: 'hidden border-t border-warning/20 bg-warning/10 px-4 py-2 text-center text-[10px] text-warning', role: 'status' }, 'اتصال قطع است — تغییرات روی همین دستگاه ذخیره می‌شوند و بعد از اتصال خودکار همگام می‌شوند.')
  const upd = () => { el.classList.toggle('hidden', navigator.onLine) }
  window.addEventListener('online', upd)
  window.addEventListener('offline', upd)
  upd()
  return el
}

export function page() {
  if (!contentEl || !contentEl.isConnected) {
    if (mountEl) mount(mountEl)
    else contentEl = document.getElementById('page')
  }
  return contentEl
}

async function loadWorkspaceAccess() {
  if (!getToken()) return
  try {
    const [user, access] = await Promise.all([api.get('/me'), api.get('/me/permissions')])
    const account = document.getElementById('sidebar-account')
    if (account) {
      account.innerHTML = ''
      const roleLabel = (access.roles || []).filter(role => role.code !== 'user').map(role => role.name).join('، ')
      const primaryLabel = access.is_admin ? (roleLabel || 'مدیر سامانه') : (access.plan?.name || 'پلن رایگان')
      account.append(
        h('div', { class: 'flex items-center gap-2' },
          h('span', { class: 'grid size-9 shrink-0 place-items-center rounded-xl bg-brand/15 text-brand' }, icon('user-round', 'size-5')),
          h('div', { class: 'min-w-0 flex-1' },
            h('p', { class: 'truncate text-sm font-bold text-white' }, user.display_name || 'کاربر همراه مالی'),
            h('p', { class: 'mt-0.5 truncate text-xs text-muted' }, user.mobile || ''),
          ),
        ),
        h('div', { class: 'mt-3 flex items-center gap-2 rounded-lg border border-brand/20 bg-brand/10 px-2.5 py-2' },
          icon(access.is_admin ? 'shield-check' : 'badge-check', 'size-4 text-brand'),
          h('span', { class: 'text-xs font-bold text-brand' }, primaryLabel),
        ),
      )
    }
    // پیمان همیشه از محیط کاربر در دسترس است؛ در صورت نیاز فقط یادآوری نمایش داده می‌شود.
    try {
      const pledge = await api.get('/pledge')
      if (pledge.needs_acceptance) {
        account?.append(h('a', { href: '#/pledge', class: 'mt-3 block rounded-xl border border-amber-400/25 bg-amber-400/10 p-3 text-xs leading-6 text-amber-200 hover:bg-amber-400/15' },
          h('span', { class: 'block font-bold' }, 'یادآوری پیمان رشد مالی'),
          h('span', {}, 'برای ثبت تعهد شخصی خود می‌توانید پیمان را مطالعه و امضا کنید.'),
        ))
      }
    } catch { /* یادآوری پیمان نباید مانع نمایش محیط کاربری شود. */ }
    if (access.is_admin) {
      const adminEntry = document.getElementById('sidebar-admin-entry')
      if (adminEntry) {
        adminEntry.classList.remove('hidden')
        adminEntry.append(h('a', { href: '#/admin', class: 'flex items-center gap-2 rounded-xl border border-blue-400/25 bg-blue-400/10 px-3 py-2.5 text-xs font-bold text-blue-200 hover:bg-blue-400/15' }, icon('shield', 'size-4'), 'ورود به پنل مدیریت'))
      }
    }
  } catch { /* APIهای محافظت‌شده مرجع نهایی دسترسی هستند. */ }
}

export function logout() {
  // درخواست ابطال نشست با توکن فعلی ارسال می‌شود؛ پاک‌سازی محلی مستقل از پاسخ سرور است.
  api.post('/auth/logout', {}).catch(() => {})
  clearToken()
  for (const key of ['hm_token', 'hm_device', 'hm_user']) localStorage.removeItem(key)
  document.body.classList.remove('admin-mode')
  toast('از حساب خود خارج شدید.')
  navigate('#/auth/login')
}
