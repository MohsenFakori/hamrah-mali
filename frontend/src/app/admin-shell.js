// پوسته مستقل محیط مدیریت — هدر، ناوبری و رنگ‌بندی روشن
import { h, icon } from '../lib/dom.js'
import { api, clearToken } from '../lib/api.js'

const NAV_GROUPS = [
  { title: 'نمای کلی', items: [
    ['#/admin', 'داشبورد', 'layout-dashboard', 'admin.dashboard.view'],
  ]},
  { title: 'مدیریت کاربران', items: [
    ['#/admin/users', 'کاربران', 'users', 'admin.users.manage'],
    ['#/admin/roles', 'نقش‌ها و مجوزها', 'key-round', 'admin.roles.manage'],
    ['#/admin/plans', 'پلن‌ها', 'package', 'admin.plans.manage'],
  ]},
  { title: 'محتوا و یادگیری', items: [
    ['#/admin/flags', 'تنظیمات قابلیت‌ها', 'flag', 'admin.settings.manage'],
    ['#/admin/contents', 'محتوا', 'file-text', 'admin.content.manage'],
    ['#/admin/learning', 'مدیریت آموزش', 'graduation-cap', 'admin.learning.manage'],
    ['#/admin/engagement', 'آزمون و نظرسنجی', 'clipboard-check', 'admin.learning.manage'],
  ]},
  { title: 'ابزارها', items: [
    ['#/admin/tools', 'کتابخانه ابزارها', 'wrench', 'admin.learning.manage'],
    ['#/admin/pledge', 'پیمان رشد مالی', 'handshake', 'admin.learning.manage'],
    ['#/admin/pyramid', 'قواعد هرم', 'pyramid', 'admin.pyramid.manage'],
    ['#/admin/rates', 'نرخ ارز', 'coins', 'admin.pyramid.manage'],
  ]},
  { title: 'ارتباط و گزارش', items: [
    ['#/admin/notifications', 'اعلان‌ها', 'bell', 'admin.notifications.manage'],
    ['#/admin/support', 'پشتیبانی', 'life-buoy', 'admin.support.manage'],
    ['#/admin/reports', 'گزارش‌ها', 'bar-chart-3', 'admin.reports.view'],
    ['#/admin/audit', 'رویدادهای امنیتی', 'shield-check', 'admin.audit.view'],
  ]},
]

export function mountAdminShell(content, access = null) {
  document.body.classList.add('admin-mode')
  document.body.classList.remove('auth-mode')
  const root = document.getElementById('app')
  root.innerHTML = ''
  const active = location.hash
  const permissions = new Set(access?.permissions || [])
  const visibleGroups = NAV_GROUPS.map((group) => ({
    ...group,
    items: group.items.filter(([, , , permission]) => permissions.has(permission)),
  })).filter((group) => group.items.length)
  const frame = h('div', { class: 'admin-shell min-h-screen bg-slate-50 text-slate-800' },
    h('header', { class: 'sticky top-0 z-40 border-b border-slate-200 bg-white/95 backdrop-blur' },
      h('div', { class: 'mx-auto flex h-16 max-w-[1600px] items-center justify-between gap-4 px-4 sm:px-6' },
        h('div', { class: 'flex items-center gap-3' },
          h('span', { class: 'grid size-10 place-items-center rounded-xl bg-blue-700 text-white' }, icon('landmark', 'size-5')),
          h('div', {},
            h('b', { class: 'block text-sm text-slate-900' }, 'همراه مالی'),
            h('span', { class: 'text-[11px] text-slate-500' }, 'فضای مدیریت سامانه'),
          ),
        ),
        h('div', { class: 'flex items-center gap-2' },
          h('span', { class: 'hidden rounded-full bg-blue-50 px-3 py-1.5 text-[11px] font-semibold text-blue-700 sm:inline-flex' }, 'مدیر سامانه'),
          h('a', { href: '#/home', class: 'rounded-lg border border-slate-200 px-3 py-2 text-xs text-slate-700 hover:bg-slate-50' }, 'محیط کاربری'),
          h('button', { id: 'admin-logout', type: 'button', class: 'rounded-lg border border-slate-200 px-3 py-2 text-xs text-slate-500 hover:bg-slate-50' }, 'خروج از حساب'),
        ),
      ),
    ),
    h('div', { class: 'mx-auto grid max-w-[1600px] gap-5 px-4 py-6 sm:px-6 lg:grid-cols-[250px_minmax(0,1fr)]' },
      h('aside', { class: 'self-start rounded-2xl border border-slate-200 bg-white p-3 shadow-sm lg:sticky lg:top-20' },
        h('div', { class: 'mb-3 px-3 py-2 text-[10px] font-bold tracking-wide text-slate-400' }, 'مدیریت سامانه'),
        h('nav', { class: 'space-y-4', 'aria-label': 'ناوبری مدیریت' },
          ...visibleGroups.map((group) => h('section', { class: 'space-y-1' },
            h('div', { class: 'px-3 pt-1 text-[10px] font-bold text-slate-400' }, group.title),
            ...group.items.map(([href, label, ic]) => h('a', {
              href,
              class: 'flex items-center gap-3 rounded-xl px-3 py-2.5 text-xs transition ' + (active === href ? 'bg-blue-50 font-bold text-blue-700' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'),
            }, icon(ic, 'size-4'), label)),
          )),
        ),
        h('div', { class: 'mt-4 border-t border-slate-100 pt-3' },
          h('a', { href: '#/home', class: 'flex items-center gap-3 rounded-xl px-3 py-2.5 text-xs text-slate-500 hover:bg-slate-50' }, icon('arrow-right', 'size-4'), 'بازگشت به محیط کاربری'),
        ),
      ),
      h('main', { id: 'page', class: 'min-w-0 space-y-4' }, content),
    ),
    h('footer', { class: 'mx-auto max-w-[1600px] px-6 pb-6 text-[10px] text-slate-400' }, 'همراه مالی · محیط مدیریت'),
  )
  root.append(frame)
  root.querySelector('#admin-logout')?.addEventListener('click', () => {
    // ابطال نشست با توکن فعال؛ خروج محلی نباید به در دسترس بودن API وابسته باشد.
    api.post('/auth/logout', {}).catch(() => {})
    clearToken()
    for (const key of ['hm_token', 'hm_device', 'hm_user']) localStorage.removeItem(key)
    document.body.classList.remove('admin-mode')
    location.hash = '#/auth/login'
  })
  return document.getElementById('page')
}
