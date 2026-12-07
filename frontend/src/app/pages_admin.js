// app/pages_admin.js — پنل مدیریت کامل (فاز ۱۳/۱۴) با همان زبان طراحی UI Kit
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { faDigits, dateLabel, tomanToRial, formatAmountInput, money } from '../lib/fmt.js'
import { card, statTile, badge, button, emptyState, alertBox, loadingRow, toast, field, input, select, tableScroll } from '../components/ui.js'

const page = () => document.getElementById('page')

function requireAdmin() {
  const token = localStorage.getItem('hm_token')
  if (!token) { navigate('#/auth/login'); return false }
  return true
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
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-[220px_1fr]' },
    h('aside', { class: 'lg:sticky lg:top-20 self-start' },
      h('div', { class: 'glass rounded-2xl p-3' },
        h('a', { href: '#/home', class: 'mb-2 flex items-center gap-2 rounded-xl px-3 py-2 text-[10px] text-muted hover:bg-white/5' }, icon('arrow-right', 'size-3'), 'بازگشت به اپ کاربر'),
        h('div', { class: 'space-y-1' },
          ...ADMIN_NAV.map(([href, label, ic]) => h('a', {
            href,
            class: 'flex items-center gap-2 rounded-xl px-3 py-2 text-[11px] text-muted hover:bg-white/5 hover:text-white' + (location.hash === href ? ' tab-active' : ''),
          }, icon(ic, 'size-4'), label),
        ),
      ),
    ),
    ),
    h('div', { class: 'min-w-0 space-y-4' }, content),
  ))
}

// ————— داشبورد مدیریت —————
route('#/admin', async () => {
  if (!requireAdmin()) return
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

// ————— کاربران —————
route('#/admin/users', async () => {
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const titleEl = input({ placeholder: 'عنوان اعلان' })
    const bodyEl = input({ placeholder: 'متن اعلان' })
    const targetEl = select({}, [{ value: 'all', label: 'همه کاربران' }, { value: 'inactive_30d', label: 'غیرفعل ۳۰ روز' }])
    adminShell(card('اعلان هدفمند', h('div', { class: 'space-y-3' },
      h('p', { class: 'text-[10px] text-muted' }, 'اعلان‌ها کوتاه، محترمانه و غیراضطراب‌آفرین نوشته می‌شوند؛ پیامک‌های دوره‌ای هفتگی/ماهانه ارسال نمی‌شود.'),
      field('عنوان', titleEl),
      field('متن', bodyEl),
      field('مخاطب', targetEl),
      button('ارسال', { onclick: async () => {
        const res = await api.post('/admin/notifications/broadcast', { target: targetEl.value, title: titleEl.value, body: bodyEl.value }).catch((e) => { toast(e.message, 'danger'); return null })
        if (res) toast('برای ' + faDigits(String(res.sent)) + ' کاربر ارسال شد.')
      } }),
    )))
  } catch (e) { adminShell(alertBox('danger', e.message)) }
})

// ————— پشتیبانی/بازخورد —————
route('#/admin/support', async () => {
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
  if (!requireAdmin()) return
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
