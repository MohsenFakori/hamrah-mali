// app/pages_misc.js — گزارش‌ها/یادگیری/یادداشت/اعلان/جست‌وجو/تنظیمات/تعارض/sync/بیشتر
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api, getToken, clearToken } from '../lib/api.js'
import { money, pct, faDigits, periodLabel, tomanToRial, formatAmountInput, dateLabel, timeLabel } from '../lib/fmt.js'
import { card, statTile, badge, button, emptyState, alertBox, loadingRow, toast, field, input, select, modal } from '../components/ui.js'
import { page, requireAuth, renderLoading, errorPage } from './pages.js'
import { all, get, allLive, metaGet } from '../data/store.js'
import { resolveConflict } from '../data/sync.js'

// ————— گزارش‌ها (فاز ۱۰/۱۷) —————
route('#/reports', async () => {
  if (!requireAuth()) return
  renderLoading()
  const now = new Date()
  const to = `${now.getUTCFullYear()}-${String(now.getUTCMonth() + 1).padStart(2, '0')}`
  try {
    const rep = await api.get(`/reports?from=2026-01&to=${to}`)
    renderReports(rep, to)
  } catch (e) { errorPage(e.message) }
})

function renderReports(rep, to) {
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'space-y-4' },
    card('گزارش درآمد و هزینه', h('div', {},
      h('div', { class: 'mb-3 grid grid-cols-2 gap-3 sm:grid-cols-4' },
        statTile('درآمد دوره', money(rep.totals.income)),
        statTile('هزینه دوره', money(rep.totals.expense)),
        statTile('جریان خالص', money(rep.totals.net)),
        statTile('نرخ پس‌انداز', pct(rep.totals.savings_rate !== null ? Math.round(rep.totals.savings_rate * 10000) : null)),
      ),
      rep.flows.length ? h('div', { class: 'space-y-2' },
        ...rep.flows.map((f) => h('div', { class: 'rounded-xl glass-lite p-3 text-[10px]' },
          h('div', { class: 'flex items-center justify-between' },
            h('span', { class: 'text-muted' }, periodLabel(f.period_key)),
            h('b', {}, 'خالص: ' + money(Number(f.income_total) - Number(f.expense_total))),
          ),
        )),
      ) : emptyState('داده‌ای در این بازه نیست', 'ابتدا درآمد و هزینه ماه‌ها را ثبت کنید.'),
      h('div', { class: 'mt-4 flex gap-2' },
        h('a', { href: `/api/v1/reports/export/excel?from=2026-01&to=${to}`, class: 'rounded-xl gradient-brand px-4 py-2.5 text-xs font-bold' }, 'دانلود Excel'),
        h('a', { href: `/api/v1/reports/export/pdf?from=2026-01&to=${to}`, target: '_blank', class: 'rounded-xl border border-line px-4 py-2.5 text-xs' }, 'خروجی PDF'),
      ),
    )),
    // پیش‌بینی سناریویی — فرض‌ها شفاف (PRD 6.10)
    card('پیش‌بینی سناریویی', h('div', { class: 'space-y-3' },
      alertBox('info', 'پیش‌بینی صرفاً بر پایه فرض‌های ثابت شماست و قطعیت ندارد.'),
      h('div', { id: 'forecast-out' }),
      (() => {
        const incomeEl = input({ inputmode: 'numeric', placeholder: '۵۸٬۰۰۰٬۰۰۰', oninput: (e) => formatAmountInput(e.target) })
        const expenseEl = input({ inputmode: 'numeric', placeholder: '۴۲٬۰۰۰٬۰۰۰', oninput: (e) => formatAmountInput(e.target) })
        const monthsEl = select({}, [{ value: '6', label: '۶ ماه', selected: true }, { value: '12', label: '۱۲ ماه' }, { value: '24', label: '۲۴ ماه' }])
        const growthEl = input({ inputmode: 'decimal', placeholder: '۰' })
        return h('div', { class: 'space-y-3' },
          h('div', { class: 'grid grid-cols-2 gap-3' },
            field('درآمد ماهانه (تومان)', incomeEl),
            field('هزینه ماهانه (تومان)', expenseEl),
            field('بازه', monthsEl),
            field('رشد سالانه ٪', growthEl),
          ),
          button('محاسبه سناریو', { onclick: async () => {
            try {
              const f = await api.post('/reports/forecast', {
                monthly_income: String(tomanToRial(incomeEl.value)),
                monthly_expense: String(tomanToRial(expenseEl.value)),
                months: Number(monthsEl.value),
                annual_growth_rate: Number(growthEl.value.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))) || 0,
              })
              const host = document.getElementById('forecast-out')
              host.innerHTML = ''
              host.append(h('div', { class: 'space-y-2' },
                h('div', { class: 'rounded-xl bg-brand/10 p-3 text-[10px] leading-5 text-muted' },
                  'فرض‌ها: درآمد ' + money(f.assumptions.monthly_income) + ' / هزینه ' + money(f.assumptions.monthly_expense) + ' در ماه · رشد سالانه ' + faDigits(String(f.assumptions.annual_growth_rate)) + '٪ · ارزش خالص امروز ' + money(f.assumptions.starting_net_worth)),
                ...f.rows.filter((r) => r.month % Math.max(1, Math.floor(f.rows.length / 6)) === 0).map((r) =>
                  h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' },
                    h('span', { class: 'text-muted' }, 'ماه ' + faDigits(r.month)),
                    h('b', {}, 'ارزش خالص پیش‌بینی: ' + money(r.projected_net_worth)),
                  )),
              ))
            } catch (e) { toast(e.message, 'danger') }
          } }),
        )
      })(),
    )),
  ))
}

// ————— یادگیری (فاز ۱۱) —————
route('#/learn', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const paths = await api.get('/learning/paths')
    renderLearn(paths)
  } catch (e) { errorPage(e.message) }
})

function renderLearn(paths) {
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-[1fr_1fr]' },
    card('نقشه راه یادگیری', h('div', { class: 'space-y-3' },
      ...paths.flatMap((path) => (path.modules || []).map((mod) => h('div', { class: 'flex gap-3' },
        h('div', { class: 'grid size-8 shrink-0 place-items-center rounded-xl bg-violet/15 text-violet' }, icon('play', 'size-4')),
        h('div', { class: 'flex-1 border-b border-line pb-3' },
          h('b', { class: 'text-xs' }, mod.title),
          h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, mod.description || ''),
          h('div', { class: 'mt-2 flex flex-wrap gap-2' },
            ...(mod.lessons || []).map((l) => h('a', { href: `#/learn/lesson/${l.id}`, class: 'rounded-lg glass px-2.5 py-1 text-[10px] text-muted hover:text-white' }, l.title)),
          ),
        ),
      ))),
    )),
    card('ادامه یادگیری', h('div', {},
      h('div', { class: 'overflow-hidden rounded-xl border border-line' },
        h('div', { class: 'h-28 bg-gradient-to-br from-violet/30 via-brand/20 to-cta/20 p-4' },
          h('span', { class: 'rounded-full bg-black/20 px-2 py-1 text-[9px]' }, 'مسیر اصلی'),
          h('div', { class: 'mt-6 text-base font-black' }, 'از آگاهی مالی تا آزادی مالی'),
        ),
        h('div', { class: 'p-4' },
          h('p', { class: 'text-xs leading-6 text-muted' }, 'مسیر پنج‌جلسه همراه مالی: شناخت وضعیت، جریان نقدی، خروج از بدهی، امنیت مالی و انباشت ثروت. آموزش‌ها آزادانه قابل مشاهده‌اند؛ ابزارهای اجرایی به وضعیت شما متصل می‌شوند.'),
          button('شروع جلسه اول', { onclick: () => { const first = paths[0]?.modules?.[0]?.lessons?.[0]; if (first) navigate(`#/learn/lesson/${first.id}`) } }),
        ),
      ),
    )),
  ))
}

route('#/learn/lesson/:id', async (params) => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const lesson = await api.get(`/learning/lessons/${params.id}`)
    renderLesson(lesson)
  } catch (e) { errorPage(e.message) }
})

function renderLesson(lesson) {
  const p = page()
  p.innerHTML = ''
  const l = lesson.lesson
  if (!lesson.locked && (!lesson.progress || lesson.progress.status === 'not_started')) {
    api.post(`/learning/lessons/${l.id}/progress`, { status: 'in_progress' }).catch(() => {})
  }
  p.append(h('div', { class: 'space-y-4' },
    card(l.title, h('div', { class: 'space-y-3' },
      lesson.locked ? alertBox('warning', 'برای باز شدن این درس، درس‌های پیش‌نیاز را کامل کنید.') : null,
      h('div', { class: 'text-xs leading-7 text-muted', html: (l.body || l.summary || 'محتوای درس پس از بارگذاری از CMS تکمیل می‌شود.').replace(/\n/g, '<br>') }),
      h('div', { class: 'flex items-center gap-2 text-[10px] text-muted' },
        icon('clock', 'size-3'), 'زمان تقریبی: ' + faDigits(String(l.duration_estimate || 15)) + ' دقیقه',
      ),
      h('div', { class: 'flex gap-2' },
        button('تکمیل درس', { onclick: async () => {
          await api.post(`/learning/lessons/${l.id}/progress`, { status: 'completed' }).catch((e) => toast(e.message, 'danger'))
          toast('درس تکمیل شد.')
          navigate('#/learn')
        } }, 'تکمیل درس'),
        button('ادامه بعدی', { style: 'secondary', onclick: () => navigate('#/learn') }),
      ),
    )),
    (lesson.exercises || []).length ? card('تمرین‌ها', h('div', { class: 'space-y-3' },
      ...lesson.exercises.map((ex) => h('div', { class: 'rounded-xl glass-lite p-3' },
        h('b', { class: 'text-xs' }, ex.title),
        h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, ex.instructions || 'دستورالعمل تمرین'),
        h('textarea', { class: 'mt-2 w-full rounded-xl border border-line bg-panel p-2 text-[11px]', rows: '3', placeholder: 'پاسخ/یادداشت شما…' }),
        button('ارسال پاسخ', { onclick: async (ev) => {
          const ta = ev.target.closest('.rounded-xl').querySelector('textarea')
          try {
            await api.post(`/learning/exercises/${ex.id}/submit`, { response: { text: ta.value } })
            toast('پاسخ تمرین ثبت شد.')
          } catch (e) { toast(e.message, 'danger') }
        } }),
      )),
    )) : null,
    (lesson.checklists || []).length ? card('چک‌لیست', h('div', { class: 'space-y-2' },
      ...lesson.checklists.flatMap((cl) => (cl.items || []).map((it) => {
        const cb = h('input', { type: 'checkbox', class: 'size-4 accent-blue-500', onchange: async (e) => {
          await api.post(`/learning/checklist-items/${it.id}/toggle`, { completed: e.target.checked }).catch((err) => toast(err.message, 'danger'))
        } })
        return h('label', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' }, h('span', {}, it.label), cb)
      })),
    )) : null,
  ))
}

// ————— یادداشت‌ها —————
route('#/notes', async () => {
  if (!requireAuth()) return
  renderLoading()
  const notes = await allLive('financial_notes').catch(() => [])
  renderNotes(notes)
})

function renderNotes(notes) {
  const p = page()
  p.innerHTML = ''
  const textEl = h('textarea', { class: 'w-full rounded-xl border border-line bg-panel p-3 text-xs', rows: '4', placeholder: 'یادداشت مالی خود را بنویسید…' })
  p.append(card('یادداشت‌های متنی', h('div', { class: 'space-y-3' },
    textEl,
    button('افزودن یادداشت', { onclick: async () => {
      if (!textEl.value.trim()) return
      const { put, uuid } = await import('../data/store.js')
      await put('financial_notes', { id: uuid(), body: textEl.value })
      toast('یادداشت ذخیره شد (همگام‌سازی خودکار در صورت اتصال).')
      navigate('#/notes')
    } }),
    h('div', { class: 'space-y-2' },
      ...notes.map((n) => h('div', { class: 'rounded-xl glass-lite p-3 text-[11px] leading-6' },
        h('div', { class: 'mb-1 flex items-center justify-between text-[9px] text-muted' },
          h('span', {}, dateLabel(n.created_at)),
          h('button', { class: 'text-danger hover:underline', onclick: async () => {
            const { softDelete } = await import('../data/store.js')
            await softDelete('financial_notes', n.id)
            navigate('#/notes')
          } }, 'حذف'),
        ),
        n.body,
      )),
      !notes.length ? emptyState('یادداشتی ندارید', 'یادداشت‌های متنی ساده؛ فایل پیوست در این نسخه پشتیبانی نمی‌شود.') : null,
    ),
  )))
}

// ————— اعلان‌ها —————
route('#/notifications', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const list = await api.get('/notifications')
    renderNotifications(list)
  } catch (e) { errorPage(e.message) }
})

function renderNotifications(list) {
  const p = page()
  p.innerHTML = ''
  const items = list.map((n) => {
    let payload = {}
    try { payload = JSON.parse(n.payload || '{}') } catch { /* noop */ }
    return h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-3 text-[11px]' + (n.read_at ? ' opacity-60' : '') },
      h('div', {},
        h('b', { class: 'block' }, payload.title || 'اعلان'),
        h('span', { class: 'text-[10px] text-muted' }, payload.body || ''),
      ),
      n.read_at ? h('small', { class: 'text-[9px] text-muted' }, timeLabel(n.read_at)) : button('خواندم', { style: 'secondary', onclick: async () => {
        await api.post(`/notifications/${n.id}/read`).catch(() => {})
        navigate('#/notifications')
      } }),
    )
  })
  p.append(card('مرکز اعلان‌ها', h('div', { class: 'space-y-2' },
    ...items,
    !list.length ? emptyState('اعلانی ندارید', 'یادآوری هدف، اقساط و پیام‌های آموزشی اینجا نمایش داده می‌شوند.') : null,
  )))
}

// ————— جست‌وجوی یکپارچه (فاز ۱۶) —————
route('#/search', () => {
  if (!requireAuth()) return
  const p = page()
  p.innerHTML = ''
  const qEl = input({ placeholder: 'جست‌وجو در آموزش‌ها، حساب‌ها، اهداف، یادداشت‌ها…', class: 'mt-2 h-11 w-full rounded-xl border border-line bg-panel px-4 text-xs' })
  const out = h('div', { class: 'mt-4' }, emptyState('جست‌وجو کنید', 'نتایج فقط داده‌های خود شما و محتوای عمومی را شامل می‌شود.'))
  qEl.addEventListener('keydown', async (e) => {
    if (e.key !== 'Enter') return
    out.innerHTML = ''
    out.append(loadingRow('در حال جست‌وجو…'))
    try {
      const res = await api.get('/search?q=' + encodeURIComponent(qEl.value))
      out.innerHTML = ''
      out.append(res.results.length ? h('div', { class: 'space-y-2' },
        ...res.results.map((r) => h('a', { href: searchHref(r.entity_type, r.entity_id), class: 'block rounded-xl glass-lite p-3 text-[11px] hover:bg-white/5' },
          h('b', { class: 'block' }, r.title),
          h('span', { class: 'text-[10px] text-muted' }, r.snippet || ''),
        )),
      ) : emptyState('نتیجه‌ای یافت نشد', 'با کلمه دیگری جست‌وجو کنید.'))
    } catch (err) { out.innerHTML = ''; out.append(alertBox('danger', err.message)) }
  })
  p.append(card('جست‌وجوی یکپارچه', h('div', {}, qEl, out)))
})

function searchHref(type, id) {
  return { account: '#/accounts', asset: '#/assets', liability: '#/liabilities', goal: '#/goals', note: '#/notes', content: '#/learn' }[type] || '#/home'
}

// ————— وضعیت sync و تعارض‌ها (فاز ۴) —————
route('#/sync', async () => {
  if (!requireAuth()) return
  const p = page()
  p.innerHTML = ''
  const out = h('div', { class: 'space-y-4' })
  p.append(card('وضعیت همگام‌سازی', out))
  const render = async () => {
    const { all } = await import('../data/store.js')
    const outbox = (await all('outbox')).filter((o) => o.status !== 'synced')
    const conflicts = (await all('conflicts')).filter((c) => c.status === 'open')
    out.innerHTML = ''
    out.append(h('div', { class: 'grid grid-cols-2 gap-3' },
      statTile('تغییرات در صف', faDigits(String(outbox.length))),
      statTile('تعارض‌های باز', faDigits(String(conflicts.length))),
      statTile('وضعیت شبکه', navigator.onLine ? 'آنلاین' : 'آفلاین', { color: navigator.onLine ? 'text-success' : 'text-warning' }),
      statTile('آخرین همگام‌سازی', dateLabel(await metaGet('last_sync_at')) || '—'),
    ))
    // جزئیات هر تغییر در صف
    if (outbox.length) {
      out.append(h('div', { class: 'mt-4' }, card('تغییرات در انتظار', h('div', { class: 'space-y-1.5' },
        ...outbox.slice(0, 10).map((o) => h('div', { class: 'flex items-center justify-between rounded-lg glass-lite p-2 text-[10px]' },
          h('span', {}, faLabels(o.entity) + ' — ' + faOpLabel(o.op)),
          badge(o.status === 'failed' ? 'خطا' : 'در صف', o.status === 'failed' ? 'danger' : 'warning'),
        )),
      ))))
    }
    // تعارض‌ها: دو نسخه + زمان/فیلد + انتخاب کاربر (PRD 8.4)
    for (const c of conflicts) {
      out.append(card('تعارض نیازمند تصمیم شما', h('div', { class: 'space-y-3' },
        h('p', { class: 'text-[10px] text-muted' }, 'این رکورد در دو دستگاه تغییر کرده است. نسخه دلخواه خود را نگه دارید؛ با تأیید شما اعمال و همگام می‌شود.'),
        h('div', { class: 'grid gap-2 sm:grid-cols-2' },
          h('div', { class: 'rounded-xl bg-brand/10 p-3' },
            h('b', { class: 'text-[11px] text-brand block mb-1' }, 'نسخه سرور (دستگاه دیگر) — نسخه ' + faDigits(String(c.theirs?.version || '?'))),
            conflictFields(c.theirs?.payload),
          ),
          h('div', { class: 'rounded-xl bg-cta/10 p-3' },
            h('b', { class: 'text-[11px] text-cta block mb-1' }, 'نسخه این دستگاه'),
            conflictFields(c.yours?.payload),
          ),
        ),
        c.diff_fields?.length ? h('p', { class: 'text-[9px] text-muted' }, 'فیلدهای متفاوت: ' + c.diff_fields.join('، ')) : null,
        h('div', { class: 'flex gap-2' },
          button('نگه‌داشتن نسخه سرور', { style: 'secondary', onclick: async () => {
            await resolveConflict(c.id, 'theirs').catch((e) => toast(e.message, 'danger'))
            toast('نسخه سرور اعمال شد.')
            render()
          } }),
          button('نگه‌داشتن نسخه من', { onclick: async () => {
            await resolveConflict(c.id, 'yours').catch((e) => toast(e.message, 'danger'))
            toast('نسخه شما اعمال و همگام شد.')
            render()
          } }),
        ),
      )))
    }
  }
  render()
})

function conflictFields(payload) {
  if (!payload) return h('p', { class: 'text-[10px] text-muted' }, '—')
  return h('div', { class: 'space-y-1 text-[10px]' },
    ...Object.entries(payload).filter(([k]) => !['id', 'user_id', 'created_at', 'updated_at', 'version', 'deleted_at'].includes(k)).slice(0, 6)
      .map(([k, v]) => h('div', { class: 'flex justify-between gap-2' }, h('span', { class: 'text-muted' }, k), h('span', {}, String(v)))),
  )
}

function faLabels(entity) {
  return { accounts: 'حساب', assets: 'دارایی', liabilities: 'بدهی', financial_goals: 'هدف', financial_notes: 'یادداشت', monthly_cash_flows: 'جریان نقدی' }[entity] || entity
}
function faOpLabel(op) {
  return { create: 'ایجاد', update: 'ویرایش', delete: 'حذف' }[op] || op
}

// ————— بیشتر / تنظیمات —————
route('#/more', async () => {
  if (!requireAuth()) return
  const p = page()
  p.innerHTML = ''
  const links = [
    ['#accounts', 'حساب‌ها', 'wallet'], ['#assets', 'دارایی‌ها', 'coins'], ['#liabilities', 'بدهی‌ها', 'receipt'],
    ['#goals', 'اهداف', 'target'], ['#emergency-fund', 'ضربه‌گیر', 'shield-check'], ['#budget', 'بودجه دسته‌ای', 'pie-chart'],
    ['#reports', 'گزارش‌ها', 'chart-no-axes-combined'], ['#notes', 'یادداشت‌ها', 'notebook-pen'], ['#search', 'جست‌وجو', 'search'],
    ['#notifications', 'اعلان‌ها', 'bell'], ['#sync', 'وضعیت همگام‌سازی', 'refresh-cw'], ['#support', 'پشتیبانی و بازخورد', 'life-buoy'],
    ['#settings', 'تنظیمات', 'settings'],
  ]
  const access = await api.get('/me/permissions').catch(() => null)
  if (access?.is_admin) {
    const roleLabel = (access.roles || []).filter(role => role.code !== 'user').map(role => role.name).join('، ')
    links.push(['#/admin', roleLabel ? 'پنل مدیریت · ' + roleLabel : 'ورود به پنل مدیریت', 'shield-check'])
  }
  p.append(card('همه بخش‌ها', h('div', { class: 'grid grid-cols-2 gap-2 sm:grid-cols-3' },
    ...links.map(([href, label, ic]) => h('a', { href, class: 'flex items-center gap-2 rounded-xl glass-lite p-3 text-[11px] hover:bg-white/5' },
      icon(ic, 'size-4 text-brand'), label)),
  )))
})

route('#/settings', async () => {
  if (!requireAuth()) return
  renderLoading()
  const me = await api.get('/me').catch(() => null)
  const sessions = await api.get('/me/sessions').catch(() => [])
  const p = page()
  p.innerHTML = ''
  const nameEl = input({}, me?.display_name || '')
  const emailEl = input({ type: 'email', placeholder: 'example@mail.com' }, me?.email || '')
  const curEl = input({ type: 'password' }, '')
  const newEl = input({ type: 'password' }, '')
  p.append(h('div', { class: 'space-y-4' },
    card('پروفایل', h('div', { class: 'space-y-3' },
      field('نام نمایشی', nameEl),
      field('ایمیل (اختیاری — برای بازیابی)', emailEl),
      button('ذخیره پروفایل', { onclick: async () => {
        try {
          await api.patch('/me', { display_name: nameEl.value, email: emailEl.value || null })
          toast('پروفایل ذخیره شد.')
        } catch (e) { toast(e.message, 'danger') }
      } }),
    )),
    card('تغییر رمز عبور', h('div', { class: 'space-y-3' },
      field('رمز فعلی', curEl),
      field('رمز جدید', newEl),
      button('تغییر رمز', { onclick: async () => {
        try {
          await api.put('/me/password', { current_password: curEl.value, new_password: newEl.value })
          toast('رمز تغییر کرد.')
        } catch (e) { toast(e.message, 'danger') }
      } }),
    )),
    card('نشست‌های فعال', h('div', { class: 'space-y-2' },
      ...sessions.map((s) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' },
        h('span', {}, (s.user_agent || 'دستگاه') + ' — ' + dateLabel(s.created_at)),
        s.revoked_at ? badge('خارج شده', 'muted') : badge('فعال', 'success'),
      )),
      h('p', { class: 'text-[10px] text-muted' }, 'خروج فقط از همین دستگاه انجام می‌شود؛ لغو دسترسی از راه دور در این نسخه وجود ندارد.'),
    )),
    card('خروج از حساب', h('button', { class: 'h-10 w-full rounded-xl border border-danger/40 text-xs text-danger hover:bg-danger/10', onclick: async () => {
      await api.post('/auth/logout').catch(() => {})
      clearToken()
      localStorage.removeItem('hm_token')
      localStorage.removeItem('hm_device')
      localStorage.removeItem('hm_user')
      location.hash = '#/auth/login'
    } }, 'خروج در این دستگاه')),
  ))
})

// ————— پشتیبانی و بازخورد —————
route('#/support', () => {
  if (!requireAuth()) return
  const p = page()
  p.innerHTML = ''
  const subjectEl = input({ placeholder: 'موضوع درخواست' })
  const catEl = select({}, [
    { value: 'general', label: 'عمومی' }, { value: 'technical', label: 'فنی' }, { value: 'financial', label: 'محتوای مالی' }, { value: 'account', label: 'حساب کاربری' },
  ])
  const msgEl = h('textarea', { class: 'mt-2 w-full rounded-xl border border-line bg-panel p-3 text-xs', rows: '4', placeholder: 'شرح درخواست…' })
  const fbEl = h('textarea', { class: 'mt-2 w-full rounded-xl border border-line bg-panel p-3 text-xs', rows: '3', placeholder: 'بازخورد شما درباره محصول…' })
  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-2' },
    card('درخواست پشتیبانی', h('div', { class: 'space-y-3' },
      field('موضوع', subjectEl),
      field('دسته', catEl),
      field('پیام', msgEl),
      button('ارسال درخواست', { onclick: async () => {
        try {
          await api.post('/support', { subject: subjectEl.value, category: catEl.value, message: msgEl.value })
          toast('درخواست شما ثبت شد؛ از بخش پنل پشتیبانی پیگیری می‌شود.')
        } catch (e) { toast(e.message, 'danger') }
      } }),
    )),
    card('بازخورد محصول', h('div', { class: 'space-y-3' },
      field('پیام بازخورد', fbEl),
      button('ارسال بازخورد', { style: 'cta', onclick: async () => {
        try {
          await api.post('/feedback', { message: fbEl.value })
          toast('بازخورد شما ثبت شد. سپاس!')
        } catch (e) { toast(e.message, 'danger') }
      } }),
    )),
  ))
})

// ————— بودجه (فاز ۷) —————
route('#/budget', async () => {
  if (!requireAuth()) return
  renderLoading()
  const now = new Date()
  const period = `${now.getUTCFullYear()}-${String(now.getUTCMonth() + 1).padStart(2, '0')}`
  try {
    const cmp = await api.get(`/goals/budget-compare?period=${period}`)
    renderBudget(cmp, period)
  } catch (e) {
    renderBudget({ items: [], period_key: period }, period)
  }
})

function renderBudget(cmp, period) {
  const p = page()
  p.innerHTML = ''
  p.append(card('بودجه‌بندی دسته‌ای — ' + periodLabel(period), h('div', {},
    h('p', { class: 'mb-3 text-[10px] text-muted' }, 'بودجه هر دسته هزینه را با عملکرد واقعی همان ماه مقایسه کنید.'),
    cmp.items && cmp.items.length ? h('div', { class: 'space-y-2' },
      ...cmp.items.map((it) => h('div', { class: 'rounded-xl glass-lite p-3' },
        h('div', { class: 'flex items-center justify-between text-[11px]' },
          h('b', {}, it.category_name),
          it.usage_x100 !== null && it.usage_x100 > 10000 ? badge('بیش از بودجه', 'danger') : null,
        ),
        h('div', { class: 'mt-1 flex justify-between text-[10px] text-muted' },
          h('span', {}, 'بودجه: ' + money(it.planned)),
          h('span', {}, 'عملکرد: ' + money(it.actual)),
        ),
      )),
    ) : emptyState('بودجه‌ای تنظیم نشده', 'برای ماه جاری بودجه دسته‌ای تعریف کنید؛ مقایسه با هزینه واقعی همین ماه نمایش می‌شود.', button('تنظیم بودجه', { onclick: () => toast('فرم تنظیم بودجه دسته‌ای در پنل مدیریت قابل تنظیم است.') })),
  )))
}
