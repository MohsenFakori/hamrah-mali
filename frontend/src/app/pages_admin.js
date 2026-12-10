// app/pages_admin.js — پنل مدیریت کامل (فاز ۱۳/۱۴) با همان زبان طراحی UI Kit
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api, setToken } from '../lib/api.js'
import { mountAdminShell } from './admin-shell.js'
import { faDigits, dateLabel, tomanToRial, formatAmountInput, money } from '../lib/fmt.js'
import { card, statTile, badge, button, emptyState, alertBox, loadingRow, toast, field, input, select, tableScroll } from '../components/ui.js'

const page = () => document.getElementById('page')
let currentAccess = null

async function requireAdmin() {
  const token = localStorage.getItem('hm_token')
  if (!token) { navigate('#/admin/login'); return false }
  try {
    const access = await api.get('/me/permissions')
    if (!access.is_admin) { navigate('#/admin/login'); return false }
    currentAccess = access
    if (location.hash === '#/admin' && !access.permissions.includes('admin.dashboard.view')) {
      const firstAllowed = [
        ['admin.users.manage', '#/admin/users'],
        ['admin.roles.manage', '#/admin/roles'],
        ['admin.plans.manage', '#/admin/plans'],
        ['admin.settings.manage', '#/admin/flags'],
        ['admin.content.manage', '#/admin/contents'],
        ['admin.learning.manage', '#/admin/learning'],
        ['admin.learning.manage', '#/admin/tools'],
        ['admin.learning.manage', '#/admin/pledge'],
        ['admin.pyramid.manage', '#/admin/pyramid'],
        ['admin.notifications.manage', '#/admin/notifications'],
        ['admin.support.manage', '#/admin/support'],
        ['admin.reports.view', '#/admin/reports'],
        ['admin.audit.view', '#/admin/audit'],
      ].find(([permission]) => access.permissions.includes(permission))
      navigate(firstAllowed ? firstAllowed[1] : '#/home')
      return false
    }
    // مسیر مدیریت باید پیش از دسترسی route handler به #page، پوسته را بسازد.
    adminShell(loadingRow())
    return true
  } catch (error) {
    if (error.status === 401) {
      localStorage.removeItem('hm_token')
      localStorage.removeItem('hm_user')
      setToken(null)
    }
    navigate('#/admin/login')
    return false
  }
}

const ADMIN_NAV = [
  ['#/admin', 'داشبورد', 'layout-dashboard'],
  ['#/admin/users', 'کاربران', 'users'],
  ['#/admin/roles', 'نقش‌ها', 'key-round'],
  ['#/admin/plans', 'پلن‌ها', 'package'],
  ['#/admin/flags', 'Feature Flags', 'flag'],
  ['#/admin/contents', 'محتوا (CMS)', 'file-text'],
  ['#/admin/pyramid', 'قواعد هرم', 'pyramid'],
  ['#/admin/rates', 'نرخ ارز', 'coins'],
  ['#/admin/notifications', 'اعلان‌ها', 'bell'],
  ['#/admin/support', 'پشتیبانی', 'life-buoy'],
  ['#/admin/reports', 'گزارش‌ها', 'bar-chart-3'],
  ['#/admin/audit', 'Audit', 'shield-check'],
]

function adminShell(content) {
  mountAdminShell(content, currentAccess)
}

// ————— ورود مستقل محیط مدیریت با همان حساب و نشست مشترک —————
route('#/admin/login', () => {
  document.body.classList.add('admin-mode')
  document.body.classList.remove('auth-mode')
  const root = document.getElementById('app')
  root.innerHTML = ''
  const box = h('section', { class: 'mx-auto my-16 w-full max-w-md rounded-2xl border border-slate-200 bg-white p-7 shadow-sm' },
    h('div', { class: 'mb-6 flex items-center gap-3' },
      h('span', { class: 'grid size-11 place-items-center rounded-xl bg-blue-700 text-white' }, icon('landmark', 'size-5')),
      h('div', {}, h('h1', { class: 'text-base font-black text-slate-900' }, 'ورود به مدیریت'), h('p', { class: 'mt-1 text-xs text-slate-500' }, 'با حساب همراه مالی خود وارد شوید.')),
    ),
    h('div', { id: 'admin-login-message', class: 'mb-4 hidden rounded-lg bg-amber-50 p-3 text-xs text-amber-800' }),
    h('form', { id: 'admin-authbox', class: 'space-y-3' },
      h('label', { class: 'block text-xs font-medium text-slate-700' }, 'شماره موبایل', h('input', { name: 'mobile', type: 'tel', autocomplete: 'username', required: true, class: 'mt-1 h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900' })),
      h('label', { class: 'block text-xs font-medium text-slate-700' }, 'رمز عبور', h('input', { name: 'password', type: 'password', autocomplete: 'current-password', required: true, class: 'mt-1 h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900' })),
      h('button', { type: 'submit', class: 'h-11 w-full rounded-lg bg-blue-700 text-sm font-bold text-white hover:bg-blue-800' }, 'ورود به پنل مدیریت'),
    ),
    h('a', { href: '#/auth/login', class: 'mt-4 block text-center text-xs text-slate-500 hover:text-blue-700' }, 'بازگشت به ورود کاربران'),
  )
  root.append(h('main', { class: 'min-h-screen bg-slate-50 px-4 py-8' }, box))

  const message = box.querySelector('#admin-login-message')
  const showMessage = (text) => { message.textContent = text; message.classList.remove('hidden') }
  const token = localStorage.getItem('hm_token')
  if (token) {
    api.get('/me/permissions').then((access) => {
      if (access.is_admin) navigate('#/admin')
      else showMessage('این حساب دسترسی مدیریتی ندارد. برای ورود با حساب دیگری، اطلاعات زیر را وارد کنید.')
    }).catch(() => { /* ورود دستی در ادامه در دسترس است */ })
  }
  box.querySelector('form').addEventListener('submit', async (event) => {
    event.preventDefault()
    const form = event.currentTarget
    const data = new FormData(form)
    const mobileRaw = String(data.get('mobile') || '').replace(/[۰-۹]/g, d => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d))).replace(/\D/g, '')
    const mobile = mobileRaw.startsWith('98') ? '0' + mobileRaw.slice(2) : mobileRaw
    const password = String(data.get('password') || '')
    const submit = form.querySelector('button[type="submit"]')
    submit.disabled = true
    submit.textContent = 'در حال بررسی…'
    try {
      const session = await api.post('/auth/login', { mobile, password })
      setToken(session.token)
      localStorage.setItem('hm_token', session.token)
      localStorage.setItem('hm_device', session.device_id)
      localStorage.setItem('hm_user', JSON.stringify(session.user))
      const access = await api.get('/me/permissions')
      if (!access.is_admin) {
        setToken(null)
        localStorage.removeItem('hm_token')
        localStorage.removeItem('hm_device')
        localStorage.removeItem('hm_user')
        throw new Error('این حساب مجوز ورود به محیط مدیریت را ندارد.')
      }
      navigate('#/admin')
    } catch (error) {
      showMessage(error.message || 'ورود ناموفق بود.')
    } finally {
      submit.disabled = false
      submit.textContent = 'ورود به پنل مدیریت'
    }
  })
})

// ————— داشبورد مدیریت —————
route('#/admin', async () => {
  if (!(await requireAdmin())) return
  const p = page()
  p.innerHTML = ''
  p.append(loadingRow())
  try {
    const d = await api.get('/admin/dashboard')
    adminShell(h('div', { class: 'space-y-4' },
      card('داشبورد مدیریتی', h('div', { class: 'grid grid-cols-2 gap-3 sm:grid-cols-3' },
        statTile('کاربران', faDigits(String(d.users_total))),
        statTile('اشتراک فعال', faDigits(String(d.active_subscriptions))),
        statTile('محتوای منتشر', faDigits(String(d.published_contents))),
        statTile('پشتیبانی جدید', faDigits(String(d.support_new))),
        statTile('بازخورد جدید', faDigits(String(d.feedback_new))),
        statTile('آخرین backup', d.last_backup_at ? dateLabel(d.last_backup_at) : 'ثبت نشده'),
      )),
    ))
  } catch (e) {
    adminShell(alertBox('danger', e.message || 'دسترسی مدیریتی لازم است.'))
  }
})

// ————— کتابخانه متمرکز ابزارها —————
route('#/admin/tools', async () => {
  if (!(await requireAdmin())) return
  const p = page()
  p.innerHTML = ''
  p.append(loadingRow())
  try {
    const tools = await api.get('/admin/tools')
    const name = input({ placeholder: 'نام ابزار' })
    const slug = input({ placeholder: 'شناسه انگلیسی، مانند asset-register' })
    const description = h('textarea', { class: 'mt-2 w-full rounded-lg border border-slate-300 bg-white p-3 text-sm text-slate-800', rows: '3', placeholder: 'توضیح کوتاه ابزار' })
    const educationUrl = input({ placeholder: 'https://… لینک جلسه یا محتوای آموزشی' })
    const type = select({}, [
      { value: 'calculator', label: 'محاسبه‌گر' },
      { value: 'form', label: 'فرم / ثبت اطلاعات' },
      { value: 'planner', label: 'برنامه‌ریز' },
      { value: 'assessment', label: 'ارزیابی' },
    ])
    const status = select({}, [
      { value: 'active', label: 'فعال' },
      { value: 'inactive', label: 'غیرفعال' },
      { value: 'archived', label: 'بایگانی' },
    ])
    let editingId = null
    const list = h('div', { class: 'space-y-2' })
    const renderList = () => {
      list.innerHTML = ''
      if (!tools.length) list.append(emptyState('ابزاری ثبت نشده است', 'از فرم بالا ابزار جدیدی اضافه کنید.'))
      for (const tool of tools) {
        list.append(h('div', { class: 'flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-3' },
          h('div', { class: 'min-w-0 flex-1' },
            h('div', { class: 'flex flex-wrap items-center gap-2' },
              h('b', { class: 'text-sm text-slate-900' }, tool.name),
              badge(tool.status === 'active' ? 'فعال' : tool.status === 'inactive' ? 'غیرفعال' : 'بایگانی', tool.status === 'active' ? 'success' : 'muted'),
            ),
            h('p', { class: 'mt-1 text-[11px] text-slate-500' }, tool.slug + ' · ' + tool.tool_type),
            tool.description ? h('p', { class: 'mt-1 text-xs text-slate-600' }, tool.description) : null,
          ),
          button('ویرایش', { style: 'secondary', onclick: () => {
            editingId = tool.id
            name.value = tool.name || ''
            slug.value = tool.slug || ''
            description.value = tool.description || ''
            educationUrl.value = tool.education_url || ''
            type.value = tool.tool_type || 'calculator'
            status.value = tool.status || 'active'
            saveLabel.textContent = 'ذخیره تغییرات'
          } }),
        ))
      }
    }
    const saveLabel = h('span', {}, 'ثبت ابزار')
    const reset = () => {
      editingId = null
      name.value = ''
      slug.value = ''
      description.value = ''
      educationUrl.value = ''
      type.value = 'calculator'
      status.value = 'active'
      saveLabel.textContent = 'ثبت ابزار'
    }
    renderList()
    adminShell(h('div', { class: 'space-y-4' },
      h('div', {}, h('h1', { class: 'text-xl font-black text-slate-900' }, 'ابزارها'), h('p', { class: 'mt-1 text-xs text-slate-500' }, 'فهرست متمرکز ابزارهای مالی و مدیریت وضعیت آن‌ها.')),
      card('افزودن / ویرایش ابزار', h('div', { class: 'space-y-3' },
        field('نام ابزار', name),
        field('شناسه انگلیسی', slug),
        field('توضیحات', description),
        field('لینک آموزش مرتبط (اختیاری)', educationUrl),
        h('p', { class: 'text-[11px] leading-5 text-slate-500' }, 'اگر لینک جلسه یا محتوای آموزشی را وارد کنید، در فهرست ابزارهای کاربر نمایش داده می‌شود؛ در غیر این صورت هیچ پیوندی نشان داده نمی‌شود.'),
        h('div', { class: 'grid grid-cols-2 gap-3' }, field('نوع ابزار', type), field('وضعیت', status)),
        h('div', { class: 'flex flex-wrap gap-2' },
          button(saveLabel, { onclick: async () => {
            try {
              await api.post('/admin/tools', { id: editingId, name: name.value, slug: slug.value, description: description.value, education_url: educationUrl.value, tool_type: type.value, status: status.value })
              toast('ابزار ذخیره شد.')
              navigate('#/admin/tools')
            } catch (error) { toast(error.message || 'ذخیره ابزار ناموفق بود.', 'danger') }
          } }),
          button('پاک‌کردن فرم', { style: 'secondary', onclick: reset }),
        ),
      )),
      card('فهرست ابزارها', list),
    ))
  } catch (error) {
    adminShell(alertBox('danger', error.message || 'دریافت ابزارها ناموفق بود.'))
  }
})

// ————— تنظیمات پیمان رشد مالی —————
route('#/admin/pledge', async () => {
  if (!(await requireAdmin())) return
  const p = page()
  p.innerHTML = ''
  p.append(loadingRow())
  try {
    const settings = await api.get('/admin/pledge')
    const title = input({ value: settings.title || 'پیمان رشد مالی', placeholder: 'عنوان پیمان' })
    const intro = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm leading-7 text-slate-800', rows: '3' }, settings.intro || '')
    const text = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-300 bg-white p-3 text-sm leading-7 text-slate-800', rows: '14' }, settings.text || '')
    const pledgeLearningUrl = input({ value: settings.learning_url || '', placeholder: 'https://… لینک جلسه آموزشی پیمان (اختیاری)' })
    const renewal = h('input', { type: 'number', min: '0', max: '3650', value: String(settings.renewal_days ?? 365), class: 'mt-2 h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-sm text-slate-900' })
    adminShell(h('div', { class: 'space-y-4' },
      h('div', {}, h('h1', { class: 'text-xl font-black text-slate-900' }, 'پیمان رشد مالی'), h('p', { class: 'mt-1 text-xs text-slate-500' }, 'متن پیمان و فاصله زمانی تجدید آن را مدیریت کنید.')),
      card('متن پیمان', h('div', { class: 'space-y-3' },
        field('عنوان', title),
        field('توضیح کوتاه برای کاربر', intro),
        field('متن کامل پیمان', text),
        field('لینک جلسه آموزشی مرتبط (اختیاری)', pledgeLearningUrl),
        field('فاصله تجدید (روز)', renewal),
        h('p', { class: 'text-[11px] leading-6 text-slate-500' }, 'عدد صفر یعنی پس از تأیید اولیه، تجدید دوره‌ای غیرفعال باشد. تغییر متن، تاریخ تأیید قبلی کاربران را پاک نمی‌کند؛ پیمان فقط در زمان سررسید یا برای کاربران جدید نمایش داده می‌شود.'),
        button('ذخیره تنظیمات پیمان', { onclick: async () => {
          try {
            await api.put('/admin/pledge', { title: title.value, intro: intro.value, text: text.value, learning_url: pledgeLearningUrl.value, renewal_days: Number(renewal.value) })
            toast('تنظیمات پیمان ذخیره شد.')
          } catch (error) { toast(error.message || 'ذخیره تنظیمات پیمان ناموفق بود.', 'danger') }
        } }),
      )),
    ))
  } catch (error) {
    adminShell(alertBox('danger', error.message || 'دریافت تنظیمات پیمان ناموفق بود.'))
  }
})

// ————— کاربران —————
route('#/admin/users', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  const qEl = input({ placeholder: 'جست‌وجو موبایل/نام…', class: 'mt-2 h-10 w-full rounded-xl border border-line bg-panel px-3 text-xs' })
  const out = h('div', {})
  const load = async (q) => {
    try {
      const res = await api.get('/admin/users' + (q ? '?q=' + encodeURIComponent(q) : ''))
      out.innerHTML = ''
      out.append(res.items.length ? h('div', { class: 'overflow-x-auto' },
        h('table', { class: 'w-full min-w-[560px] text-right text-xs' },
          h('thead', { class: 'bg-white/[.035] text-[10px] text-muted' }, h('tr', {},
            h('th', { class: 'px-4 py-3 font-medium' }, 'موبایل'), h('th', { class: 'px-4 py-3 font-medium' }, 'نام'),
            h('th', { class: 'px-4 py-3 font-medium' }, 'وضعیت'), h('th', { class: 'px-4 py-3 font-medium' }, 'ثبت‌نام'),
            h('th', { class: 'px-4 py-3 font-medium' }, 'اقدام'),
          )),
          h('tbody', { class: 'divide-y divide-line' },
            ...res.items.map((u) => h('tr', {},
              h('td', { class: 'px-4 py-3' }, faDigits(u.mobile)),
              h('td', { class: 'px-4 py-3' }, u.display_name || '—'),
              h('td', { class: 'px-4 py-3' }, statusBadge(u.status)),
              h('td', { class: 'px-4 py-3 text-muted' }, dateLabel(u.created_at)),
              h('td', { class: 'px-4 py-3' }, u.status === 'active'
                ? button('تعلیق', { style: 'secondary', onclick: async () => { await api.patch(`/admin/users/${u.id}/status`, { status: 'suspended' }).catch((e) => toast(e.message, 'danger')); load(qEl.value) } })
                : button('فعال‌سازی', { onclick: async () => { await api.patch(`/admin/users/${u.id}/status`, { status: 'active' }).catch((e) => toast(e.message, 'danger')); load(qEl.value) } })),
            )),
          ),
        ),
      ) : emptyState('کاربری یافت نشد', 'با فیلتر دیگری جست‌وجو کنید.'))
    } catch (e) { out.innerHTML = ''; out.append(alertBox('danger', e.message)) }
  }
  qEl.addEventListener('input', () => { clearTimeout(window.__uq); window.__uq = setTimeout(() => load(qEl.value), 400) })
  load('')
  adminShell(h('div', { class: 'space-y-3' }, card('مدیریت کاربران', h('div', {}, qEl, h('div', { class: 'mt-4' }, out)))))
})

function statusBadge(s) {
  const map = { active: ['فعال', 'success'], pending: ['در انتظار', 'warning'], suspended: ['معلق', 'danger'], closed: ['بسته', 'muted'] }
  const [label, tone] = map[s] || [s, 'muted']
  return badge(label, tone)
}

// ————— نقش‌ها —————
route('#/admin/roles', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const roles = await api.get('/admin/roles')
    adminShell(h('div', { class: 'space-y-3' },
      card('نقش‌ها و مجوزها', h('div', { class: 'space-y-2' },
        h('p', { class: 'text-[10px] text-muted' }, 'نقش‌ها پویا هستند؛ تخصیص از بخش کاربران انجام می‌شود.'),
        ...roles.map((r) => h('div', { class: 'rounded-xl glass-lite p-3' },
          h('div', { class: 'flex items-center justify-between' },
            h('b', { class: 'text-xs' }, r.name + ' (' + r.code + ')'),
            r.is_system ? badge('سیستمی', 'muted') : null,
          ),
          h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, (r.permissions || 'بدون مجوز').split(',').join(' · ')),
        )),
      )),
    ))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— پلن‌ها —————
route('#/admin/plans', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const plans = await api.get('/admin/plans')
    const planCards = plans.map((p) => h('div', { class: 'rounded-xl glass-lite p-3' },
      h('div', { class: 'flex items-center justify-between' },
        h('b', { class: 'text-xs' }, p.name + ' — ' + p.code),
        p.is_active ? badge('فعال', 'success') : badge('غیرفعال', 'muted'),
      ),
      h('div', { class: 'mt-2 flex flex-wrap gap-1' },
        ...(p.entitlements || []).map((e) => badge(e.feature_key + (e.limit_value ? ':' + faDigits(String(e.limit_value)) : '') + ' — ' + e.access_mode, 'brand')),
      ),
    ))
    adminShell(card('پلن‌ها و Entitlements', h('div', { class: 'space-y-3' },
      h('p', { class: 'text-[10px] text-muted' }, 'زیرساخت پلن فعال است؛ پرداخت آنلاین در نسخه اول پیاده نمی‌شود.'),
      ...planCards,
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— Feature Flags —————
route('#/admin/flags', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const flags = await api.get('/admin/feature-flags')
    const keyEl = input({ placeholder: 'نام فلگ جدید' })
    adminShell(card('Feature Flags', h('div', { class: 'space-y-3' },
      ...flags.map((f) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-3 text-[11px]' },
        h('div', {},
          h('b', {}, f.key || f['key']),
          h('p', { class: 'text-[10px] text-muted' }, f.description || ''),
        ),
        h('div', { class: 'flex items-center gap-2' },
          f.is_enabled ? badge('فعال', 'success') : badge('غیرفعال', 'muted'),
          button(f.is_enabled ? 'خاموش' : 'روشن', { style: 'secondary', onclick: async () => {
            await api.post('/admin/feature-flags', { key: f.key, enabled: !f.is_enabled, description: f.description }).catch((e) => toast(e.message, 'danger'))
            navigate('#/admin/flags')
          } }),
        ),
      )),
      h('div', { class: 'mt-3 flex gap-2' },
        keyEl,
        button('افزودن', { onclick: async () => {
          await api.post('/admin/feature-flags', { key: keyEl.value, enabled: false, description: null }).catch((e) => toast(e.message, 'danger'))
          navigate('#/admin/flags')
        } }),
      ),
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— CMS —————
route('#/admin/contents', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const contents = await api.get('/admin/contents')
    adminShell(card('مدیریت محتوا', h('div', { class: 'space-y-3' },
      ...contents.map((c) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-3 text-[11px]' },
        h('div', {},
          h('b', {}, c.title),
          h('p', { class: 'text-[10px] text-muted' }, c.content_type + ' · ' + c.slug),
        ),
        statusBadge(c.status),
      )),
      h('p', { class: 'text-[10px] text-muted' }, 'نسخه‌بندی و انتشار تدریجی محتوا از این بخش کنترل می‌شود؛ محتوای draft برای کاربر عادی قابل دسترس نیست.'),
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— قواعد هرم —————
route('#/admin/pyramid', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const sets = await api.get('/admin/pyramid/rule-sets')
    adminShell(h('div', { class: 'space-y-3' },
      card('نسخه‌های قواعد هرم', h('div', { class: 'space-y-3' },
        h('p', { class: 'text-[10px] text-muted' }, 'هر تغییر قاعده نسخه جدید می‌سازد؛ ارزیابی تاریخی نسخه خود را حفظ می‌کند.'),
        ...sets.map((s) => h('div', { class: 'rounded-xl glass-lite p-3' },
          h('div', { class: 'flex items-center justify-between' },
            h('b', { class: 'text-xs' }, s.name + ' — v' + faDigits(String(s.version))),
            badge(s.status === 'active' ? 'فعال' : s.status === 'draft' ? 'پیش‌نویس' : 'بایگانی', s.status === 'active' ? 'success' : 'muted'),
          ),
          h('details', { class: 'mt-2' },
            h('summary', { class: 'text-[10px] text-muted cursor-pointer' }, faDigits(String(s.rules.length)) + ' قاعده — نمایش DSL'),
            h('div', { class: 'mt-2 space-y-1' },
              ...s.rules.map((r) => h('pre', { class: 'overflow-x-auto rounded-lg bg-panel p-2 text-[9px] leading-4' }, r.level_name + ': ' + r.expression_schema)),
            ),
          ),
          s.status !== 'active' ? button('فعال‌سازی این نسخه', { onclick: async () => {
            await api.post(`/admin/pyramid/rule-sets/${s.id}/activate`).catch((e) => toast(e.message, 'danger'))
            toast('نسخه فعال شد؛ نسخه‌های قبلی بایگانی می‌شوند.')
            navigate('#/admin/pyramid')
          } }) : null,
        )),
      )),
    ))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— نرخ ارز —————
route('#/admin/rates', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const rates = await api.get('/admin/exchange-rates').catch(() => [])
    const baseEl = select({}, [['USD', 'دلار'], ['EUR', 'یورو'], ['AED', 'درهم'], ['TRY', 'لیر'], ['GBP', 'پوند']].map(([v, l]) => ({ value: v, label: l })))
    const rateEl = input({ inputmode: 'decimal', placeholder: 'مثلاً ۸۰۰۰۰۰' })
    adminShell(card('نرخ‌های دستی (به ریال)', h('div', { class: 'space-y-3' },
      h('p', { class: 'text-[10px] text-muted' }, 'اتصال آنلاین به بازار در نسخه اول نیست؛ نرخ‌ها دستی با تاریخ اعتبار ثبت می‌شوند.'),
      h('div', { class: 'grid grid-cols-2 gap-3' },
        field('ارز', baseEl),
        field('نرخ به ریال', rateEl),
      ),
      button('ثبت نرخ', { onclick: async () => {
        await api.post('/admin/exchange-rates', { base_currency: baseEl.value, rate: Number(rateEl.value.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))) }).catch((e) => toast(e.message, 'danger'))
        toast('نرخ ثبت شد.')
      } }),
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— اعلان هدفمند —————
route('#/admin/notifications', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const [forms] = await Promise.all([api.get('/admin/engagement/forms')])
    const titleEl = input({ placeholder: 'عنوان اعلان' })
    const bodyEl = h('textarea', { class: 'mt-2 w-full rounded-xl border border-line bg-panel p-3 text-xs', rows: '3', placeholder: 'متن اعلان' })
    const targetEl = select({}, [{ value: 'all', label: 'همه کاربران فعال' }, { value: 'inactive_30d', label: 'غیرفعال در ۳۰ روز گذشته' }])
    const formEl = select({}, [{ value: '', label: 'بدون فرم تعاملی' }, ...(forms || []).filter((f) => f.status === 'published').map((f) => ({ value: f.id, label: f.title + ' · ' + (f.form_type === 'survey' ? 'نظرسنجی' : f.form_type === 'quiz' ? 'آزمون' : 'فرم') }))])
    adminShell(card('اعلان هدفمند و تعاملی', h('div', { class: 'space-y-3' },
      h('p', { class: 'text-[10px] text-muted' }, 'می‌توانید یک فرم منتشرشده را به اعلان متصل کنید. کاربر از مرکز اعلان‌ها وارد فرم می‌شود و پاسخ‌ها در گزارش همان فرم ثبت خواهند شد.'),
      field('عنوان', titleEl),
      field('متن', bodyEl),
      field('مخاطب', targetEl),
      field('فرم متصل (اختیاری)', formEl),
      button('ارسال اعلان', { onclick: async () => {
        const res = await api.post('/admin/notifications/broadcast', { target: targetEl.value, title: titleEl.value, body: bodyEl.value, engagement_form_id: formEl.value || null }).catch((e) => { toast(e.message, 'danger'); return null })
        if (res) toast('برای ' + faDigits(String(res.sent)) + ' کاربر ارسال شد.')
      } }),
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— پشتیبانی/بازخورد —————
route('#/admin/support', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const [support, feedback] = await Promise.all([
      api.get('/admin/support'),
      api.get('/admin/feedback'),
    ])
    adminShell(h('div', { class: 'space-y-4' },
      card('درخواست‌های پشتیبانی', h('div', { class: 'space-y-2' },
        ...support.map((s) => h('div', { class: 'rounded-xl glass-lite p-3 text-[11px]' },
          h('div', { class: 'flex items-center justify-between' },
            h('b', {}, s.subject),
            s.status === 'resolved' ? badge('حل‌شده', 'success') : badge('جدید', 'warning'),
          ),
          h('p', { class: 'mt-1 text-[10px] text-muted' }, s.message),
          s.status !== 'resolved' ? button('علامت‌گذاری حل‌شده', { style: 'secondary', onclick: async () => {
            await api.post(`/admin/support/${s.id}/resolve`, { note: '' }).catch((e) => toast(e.message, 'danger'))
            navigate('#/admin/support')
          } }) : null,
        )),
        !support.length ? emptyState('درخواستی نیست', 'درخواست‌های پشتیبانی کاربران اینجا می‌آید.') : null,
      )),
      card('بازخوردها', h('div', { class: 'space-y-2' },
        ...feedback.map((f) => h('div', { class: 'rounded-xl glass-lite p-3 text-[11px]' },
          h('div', { class: 'flex items-center justify-between' },
            h('span', { class: 'text-muted' }, f.category || 'عمومی'),
            f.rating ? badge('★' + faDigits(String(f.rating)), 'cta') : null,
          ),
          h('p', { class: 'mt-1' }, f.message),
        )),
        !feedback.length ? emptyState('بازخوردی نیست', 'بازخوردهای کاربران اینجا نمایش می‌یابد.') : null,
      )),
    ))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— گزارش مدیریتی —————
route('#/admin/reports', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const rep = await api.get('/admin/reports')
    adminShell(h('div', { class: 'space-y-4' },
      card('توزیع سطح هرم کاربران', h('div', { class: 'space-y-2' },
        ...(rep.pyramid_level_distribution || []).map((r) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[11px]' },
          h('span', {}, r.name), h('b', {}, faDigits(String(r.c)) + ' کاربر'),
        )),
        !(rep.pyramid_level_distribution || []).length ? emptyState('داده‌ای نیست', 'پس از اولین ارزیابی کاربران توزیع نمایش می‌یابد.') : null,
      )),
      card('پیشرفت آموزش', h('div', { class: 'space-y-2' },
        ...(rep.lesson_completion || []).slice(0, 10).map((l) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' },
          h('span', {}, l.title),
          h('span', { class: 'text-muted' }, faDigits(String(l.completions || 0)) + ' تکمیل از ' + faDigits(String(l.starts || 0))),
        )),
      )),
      card('کاربران جدید ماهانه', h('div', { class: 'space-y-1.5' },
        ...(rep.users_by_month || []).reverse().map((r) => h('div', { class: 'flex items-center justify-between text-[10px]' },
          h('span', { class: 'text-muted' }, r.ym), h('b', {}, faDigits(String(r.new_users))),
        )),
      )),
    ))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— Audit —————
route('#/admin/audit', async () => {
  if (!(await requireAdmin())) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const events = await api.get('/admin/audit')
    adminShell(card('رویدادهای امنیتی و مدیریتی', h('div', { class: 'space-y-1.5' },
      ...events.slice(0, 50).map((ev) => h('div', { class: 'flex items-center justify-between rounded-lg glass-lite p-2 text-[10px]' },
        h('span', {}, ev.event_key + (ev.actor_mobile ? ' — ' + faDigits(ev.actor_mobile) : '')),
        h('span', { class: 'text-muted' }, dateLabel(ev.created_at)),
      )),
      !events.length ? emptyState('رویدادی ثبت نشده', 'رویدادهای حساس امنیتی/مدیریتی اینجا ثبت می‌شوند؛ بدون ثبت عمومی همه رفتار کاربران.') : null,
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})
