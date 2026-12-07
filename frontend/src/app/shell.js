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
        h('div', { id: 'workspace-switcher', class: 'hidden items-center gap-2' }),
        h('a', { href: '#/notifications', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'اعلان‌ها' }, icon('bell', 'size-4')),
        h('a', { href: '#/search', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'جست‌وجو' }, icon('search', 'size-4')),
        h('a', { href: '#/settings', class: 'grid size-9 place-items-center rounded-xl glass hover:bg-white/10', 'aria-label': 'بیشتر' }, icon('ellipsis', 'size-4')),
      ),
    ),
    offlineBanner(),
  ))

  // چیدمان دسکتاپ: سایدبار واقعی در کنار محتوای اصلی؛ موبایل از bottom nav استفاده می‌کند.
  const workspace = h('div', { class: 'grid min-w-0 gap-5 md:grid-cols-[220px_minmax(0,1fr)] md:gap-7' })
  const desktopNav = h('aside', { class: 'hidden md:block', 'aria-label': 'منوی اصلی' },
    h('div', { class: 'sticky top-24 rounded-2xl border border-white/10 bg-card/80 p-3 shadow-xl shadow-black/10 backdrop-blur-xl' },
      h('div', { class: 'mb-3 px-3 pt-2 pb-3' },
        h('p', { class: 'text-[10px] font-bold tracking-wider text-muted' }, 'فضای کاربری'),
        h('p', { class: 'mt-1 text-xs text-subtle' }, 'مدیریت امور مالی شما'),
      ),
      h('div', { class: 'space-y-1' },
        ...NAV.map((n) => navItem(n, true)),
        navItem({ hash: '#/more', label: 'بیشتر', ic: 'menu' }, true),
      ),
      h('div', { class: 'mt-4 border-t border-white/10 pt-3' },
        h('a', { href: '#/settings', class: 'flex items-center gap-3 rounded-xl px-3 py-3 text-xs text-muted transition hover:bg-white/5 hover:text-white' }, icon('settings', 'size-4'), 'تنظیمات'),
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
      ? 'app-nav-link flex items-center gap-3 rounded-xl px-3 py-3 text-xs text-muted transition hover:bg-white/5 hover:text-white'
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
