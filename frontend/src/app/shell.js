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
]

export function mount(el) {
  mountEl = el
  document.body.classList.remove('admin-mode')
  el.innerHTML = ''
  const app = h('div', { class: 'mx-auto max-w-[1440px] px-4 pb-24 sm:px-7' })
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
        h('div', { id: 'workspace-switcher', class: 'hidden items-center gap-2' }),
        h('a', { href: '#/notifications', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'اعلان‌ها' }, icon('bell', 'size-4')),
        h('a', { href: '#/search', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'جست‌وجو' }, icon('search', 'size-4')),
        h('a', { href: '#/settings', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'بیشتر' }, icon('ellipsis', 'size-4')),
      ),
    ),
    offlineBanner(),
  ))

  contentEl = h('main', { id: 'page', class: 'min-h-[50vh]' })
  content = contentEl
  app.append(contentEl)

  // bottom nav موبایل — PRD 5.3: ۵ آیتم
  app.append(h('nav', { class: 'fixed bottom-0 inset-x-0 z-40 border-t border-white/10 bg-ink/90 backdrop-blur-xl md:hidden', 'aria-label': 'ناوبری اصلی' },
    h('div', { class: 'mx-auto flex max-w-md items-stretch justify-between px-2 py-2' },
      ...NAV.map((n) => navItem(n)),
      h('a', { href: '#/more', class: 'flex flex-1 flex-col items-center gap-1 rounded-xl px-2 py-1.5 text-[9px] text-muted hover:text-white', 'aria-label': 'بیشتر' },
        icon('menu', 'size-5'), 'بیشتر',
      ),
    ),
  ))
  // دسکتاپ nav
  app.append(h('nav', { class: 'fixed right-0 top-1/2 z-30 hidden -translate-y-1/2 flex-col gap-1 rounded-2xl glass p-2 md:flex', 'aria-label': 'ناوبری اصلی' },
    ...NAV.map((n) => h('a', { href: n.hash, class: 'flex items-center gap-2 rounded-xl px-3 py-2 text-xs text-muted hover:bg-white/5 hover:text-white' }, icon(n.ic, 'size-4'), n.label)),
    h('a', { href: '#/more', class: 'flex items-center gap-2 rounded-xl px-3 py-2 text-xs text-muted hover:bg-white/5 hover:text-white' }, icon('menu', 'size-4'), 'بیشتر'),
  ))

  el.append(app)
  onStatus(() => updateSyncBadge())
  loadWorkspaceAccess()
}

function navItem(n) {
  return h('a', { href: n.hash, class: 'flex flex-1 flex-col items-center gap-1 rounded-xl px-2 py-1.5 text-[9px] text-muted hover:text-white', 'aria-label': n.label },
    icon(n.ic, 'size-5'), n.label)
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
    const access = await api.get('/me/permissions')
    if (!access.is_admin) return
    const switcher = document.getElementById('workspace-switcher')
    if (!switcher) return
    const roleLabel = (access.roles || []).filter(role => role.code !== 'user').map(role => role.name).join('، ') || 'مدیر سامانه'
    switcher.append(
      h('span', { class: 'hidden rounded-full border border-blue-400/30 bg-blue-400/10 px-2 py-1 text-[9px] text-blue-200 sm:inline-flex' }, roleLabel),
      h('a', { href: '#/admin', class: 'rounded-lg border border-blue-400/30 px-2.5 py-2 text-[10px] text-blue-200 hover:bg-blue-400/10' }, 'ورود به پنل مدیریت'),
    )
    switcher.classList.remove('hidden')
    switcher.classList.add('flex')
  } catch { /* حساب یا نشست معتبر نیست؛ APIهای محافظت‌شده تصمیم نهایی را می‌گیرند. */ }
}

export function logout() {
  clearToken()
  localStorage.removeItem('hm_token')
  toast('از حساب خود خارج شدید.')
  navigate('#/auth/login')
}
