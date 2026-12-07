// app/pages.js — ثبت همه صفحات SPA
import { h, icon } from '../lib/dom.js'
import { route, navigate, setNotFound } from './router.js'
import { page as shellPage } from './shell.js'
import { api, setToken, getToken } from '../lib/api.js'
import { money, pct, months, faDigits, periodLabel, dateLabel } from '../lib/fmt.js'
import { allLive, get, metaGet, all } from '../data/store.js'
import { card, statTile, progressBar, badge, button, emptyState, alertBox, loadingRow, toast, field, input, select } from '../components/ui.js'
import { pyramidSvg } from '../components/pyramid.js'

const page = () => shellPage()

// guard احراز هویت
function requireAuth() {
  if (!getToken()) { navigate('#/auth/login'); return false }
  return true
}

function renderLoading() {
  page().innerHTML = ''
  page().append(loadingRow())
}

function errorPage(msg, retry) {
  page().innerHTML = ''
  page().append(card(null, alertBox('danger', msg || 'خطا در دریافت اطلاعات.'), retry ? { cls: 'mt-6' } : {}))
  if (retry) page().append(h('div', { class: 'mt-3' }, button('تلاش دوباره', { onclick: retry })))
}

// ————— AUTH صفحات —————
route('#/auth/login', () => {
  const p = page()
  p.innerHTML = ''
  p.append(authLayout('ورود به حساب', 'با شماره موبایل و رمز عبور وارد شوید.', [
    field('شماره موبایل', input({ type: 'tel', inputmode: 'tel', placeholder: '۰۹…' })),
    field('رمز عبور', input({ type: 'password' })),
    h('div', { class: 'mt-2 flex flex-wrap items-center justify-between gap-2 text-[10px] text-muted' },
      h('a', { href: '#/auth/recover', class: 'hover:text-white' }, 'فراموشی رمز؟'),
      h('a', { href: '#/auth/register', class: 'hover:text-white' }, 'ثبت‌نام'),
      h('a', { href: '#/admin/login', class: 'font-bold text-brand hover:underline' }, 'ورود مدیران'),
    ),
    h('button', { class: 'mt-5 h-11 w-full rounded-xl gradient-brand text-sm font-bold', onclick: doLogin }, 'ورود'),
    h('button', { class: 'mt-2 h-11 w-full rounded-xl border border-line text-xs text-muted hover:bg-white/5', onclick: doOtpLogin }, 'ورود با کد یک‌بارمصرف'),
  ], doLogin))
})

function doLogin() {
  const inputs = document.querySelectorAll('#authbox input')
  api.post('/auth/login', { mobile: normalizeMobile(inputs[0].value), password: inputs[1].value })
    .then((d) => { saveSession(d); navigate('#/home') })
    .catch((e) => toast(e.message, 'danger'))
}

function doOtpLogin() {
  navigate('#/auth/otp')
}

route('#/auth/register', () => {
  const p = page()
  p.innerHTML = ''
  p.append(authLayout('ساخت حساب جدید', 'ثبت‌نام با شماره موبایل و رمز عبور.', [
    field('شماره موبایل', input({ type: 'tel', placeholder: '۰۹…' })),
    field('نام نمایشی (اختیاری)', input({})),
    field('رمز عبور (حداقل ۸ کاراکتر)', input({ type: 'password' })),
    h('button', { class: 'mt-5 h-11 w-full rounded-xl gradient-brand text-sm font-bold', onclick: doRegister }, 'ثبت‌نام و دریافت کد تأیید'),
    h('p', { class: 'mt-3 text-[10px] leading-5 text-muted' }, 'با ثبت‌نام، شرایط استفاده و حریم خصوصی همراه مالی را می‌پذیرید.'),
  ]))
})

function doRegister() {
  const inputs = document.querySelectorAll('#authbox input')
  api.post('/auth/register', { mobile: normalizeMobile(inputs[0].value), display_name: inputs[1].value, password: inputs[2].value })
    .then(() => { toast('ثبت‌نام انجام شد. کد تأیید برای شما ارسال می‌شود.'); navigate('#/auth/otp') })
    .catch((e) => toast(e.message, 'danger'))
}

route('#/auth/otp', () => {
  const p = page()
  p.innerHTML = ''
  p.append(authLayout('کد تأیید', 'کد ۶ رقمی پیامک‌شده را وارد کنید.', [
    field('شماره موبایل', input({ type: 'tel' })),
    field('کد تأیید', input({ inputmode: 'numeric', maxlength: '6' })),
    h('button', { class: 'mt-5 h-11 w-full rounded-xl gradient-brand text-sm font-bold', onclick: doOtpRequest }, 'دریافت کد'),
    h('button', { class: 'mt-2 h-11 w-full rounded-xl border border-line text-xs text-muted hover:bg-white/5', onclick: doOtpVerify }, 'تأیید و ورود'),
  ]))
})

function doOtpRequest() {
  const inputs = document.querySelectorAll('#authbox input')
  api.post('/auth/otp/request', { mobile: normalizeMobile(inputs[0].value), purpose: 'login' })
    .then((d) => {
      toast('کد ارسال شد.')
      if (d.dev_otp) toast('کد توسعه: ' + faDigits(d.dev_otp))
      window.__otpChallenge = d.challenge_id
    })
    .catch((e) => toast(e.message, 'danger'))
}

function doOtpVerify() {
  const inputs = document.querySelectorAll('#authbox input')
  api.post('/auth/otp/login', { challenge_id: window.__otpChallenge, code: inputs[1].value })
    .then((d) => { saveSession(d); navigate('#/home') })
    .catch((e) => toast(e.message, 'danger'))
}

route('#/auth/recover', () => {
  const p = page()
  p.innerHTML = ''
  p.append(authLayout('بازیابی حساب', 'با کد پیامکی رمز جدید بگذارید.', [
    field('شماره موبایل', input({ type: 'tel' })),
    h('button', { class: 'mt-3 h-10 w-full rounded-xl border border-line text-xs', onclick: () => {
      const mobile = normalizeMobile(document.querySelector('#authbox input').value)
      api.post('/auth/otp/request', { mobile, purpose: 'recovery' })
        .then((d) => { window.__otpChallenge = d.challenge_id; toast('کد بازیابی ارسال شد.') })
        .catch((e) => toast(e.message, 'danger'))
    } }, '۱. ارسال کد بازیابی'),
    field('کد تأیید', input({ inputmode: 'numeric', maxlength: '6' })),
    field('رمز عبور جدید', input({ type: 'password' })),
    h('button', { class: 'mt-3 h-10 w-full rounded-xl gradient-brand text-xs font-bold', onclick: () => {
      const inputs = document.querySelectorAll('#authbox input')
      api.post('/auth/recover', { mobile: normalizeMobile(inputs[0].value), challenge_id: window.__otpChallenge, code: inputs[1].value, new_password: inputs[2].value })
        .then(() => { toast('رمز بازیابی شد. وارد شوید.'); navigate('#/auth/login') })
        .catch((e) => toast(e.message, 'danger'))
    } }, '۲. تغییر رمز و ورود'),
  ]))
})

function authLayout(title, desc, content) {
  const box = h('div', { id: 'authbox', class: 'glass w-full max-w-sm rounded-2xl p-6' },
    h('h1', { class: 'text-lg font-black' }, title),
    h('p', { class: 'mt-1 text-xs leading-6 text-muted' }, desc),
    h('div', { class: 'mt-5 space-y-3' }, content),
  )
  return h('div', { class: 'flex min-h-screen items-center justify-center p-4' },
    h('div', { class: 'w-full max-w-sm' },
      h('div', { class: 'mb-5 flex flex-col items-center gap-2' },
        h('span', { class: 'grid size-12 place-items-center rounded-2xl gradient-brand' }, icon('landmark', 'size-6 invert')),
        h('b', { class: 'text-sm' }, 'همراه مالی'),
      ),
      box,
    ),
  )
}

function normalizeMobile(v) {
  const digits = String(v || '').replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d))).replace(/\D/g, '')
  return digits.startsWith('98') ? '0' + digits.slice(2) : digits
}

function saveSession(d) {
  setToken(d.token)
  localStorage.setItem('hm_token', d.token)
  localStorage.setItem('hm_device', d.device_id)
  localStorage.setItem('hm_user', JSON.stringify(d.user))
}

// ————— خانه / داشبورد (فاز ۱۰ — ساده با چند شاخص کلیدی) —————
route('#/home', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const snap = await api.get('/finance/snapshot')
    const pyr = await api.get('/pyramid/current').catch(() => null)
    renderHome(snap, pyr?.assessment || null)
  } catch (e) { errorPage(e.message, () => route('#/home')) }
})

function renderHome(snap, assessment) {
  const p = page()
  p.innerHTML = ''
  const cf = snap.cashflow
  const ef = snap.emergency_fund
  const nw = snap.net_worth

  p.append(h('div', { class: 'grid gap-4 xl:grid-cols-[1.35fr_.85fr]' },
    h('div', { class: 'space-y-4' },
      card(null,
        h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
          h('div', {},
            h('p', { class: 'text-xs text-muted' }, 'ارزش خالص (تخمینی)'),
            h('div', { class: 'mt-2 flex items-baseline gap-2' },
              h('strong', { class: 'text-2xl font-black tracking-tight sm:text-3xl' }, money(nw.net_worth)),
            ),
            h('p', { class: 'mt-1 text-[10px] text-muted' }, 'حساب‌ها + دارایی‌ها − بدهی‌ها · مبالغ به تومان'),
          ),
          h('a', { href: '#/status', class: 'rounded-xl border border-line px-3 py-2 text-[10px] text-muted hover:bg-white/5' }, 'جزئیات'),
        ),
        h('div', { class: 'mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4' },
          statTile('درآمد ماه جاری', money(cf.income)),
          statTile('هزینه ماه جاری', money(cf.expense)),
          statTile('نرخ پس‌انداز', pct(cf.savings_rate !== null ? Math.round(cf.savings_rate * 10000) : null)),
          statTile('بدهی جاری', money(nw.liabilities_total)),
        ),
      ),
      card('ضربه‌گیر اقتصادی',
        h('div', { class: 'flex items-center justify-between' },
          h('span', { class: 'text-xs text-muted' }, 'پوشش هزینه ضروری'),
          badge(statusLabel(ef.status), statusTone(ef.status)),
        ),
        h('b', { class: 'mt-3 block text-xl' }, months(ef.months_covered_x100)),
        progressBar(ef.ratio_to_minimum_x100 || 0, 'bg-warning'),
        h('p', { class: 'mt-2 text-[10px] text-muted' }, 'هدف حداقل: پوشش ۳ ماه · هدف مطلوب: ۶ ماه هزینه ضروری'),
        h('a', { href: '#/emergency-fund', class: 'mt-3 inline-block text-[10px] text-brand' }, 'مشاهده جزئیات و گام‌های بعدی ←'),
      ),
    ),
    h('div', { class: 'space-y-4' },
      // هرم + جایگاه
      card('هرم رشد مالی',
        h('div', { class: 'flex items-start justify-between' },
          h('div', {},
            h('p', { class: 'text-[10px] text-muted' }, 'جایگاه فعلی شما'),
            assessment?.level_name ? h('h4', { class: 'mt-1 text-sm font-bold' }, assessment.level_name)
              : h('h4', { class: 'mt-1 text-sm font-bold text-warning' }, 'اطلاعات کافی نیست'),
          ),
          assessment ? badge('سطح ' + faDigits(assessment.level_order || '؟') + ' از ۷') : null,
        ),
        h('div', { class: 'mt-3' }, pyramidSvg({ currentOrder: assessment?.level_order || 0, onSelect: () => navigate('#/status') })),
        assessment ? h('p', { class: 'mt-2 text-[10px] leading-5 text-muted' }, assessment.explanation || '')
          : h('p', { class: 'mt-2 text-[10px] leading-5 text-muted' }, 'با ثبت درآمد، هزینه و بدهی، سطح شما قابل تعیین می‌شود.'),
        h('a', { href: '#/status', class: 'mt-3 inline-block text-[10px] text-brand' }, 'مشاهده معیارها ←'),
      ),
      // اقدام بعدی
      card('اقدام پیشنهادی بعدی', nextActionCard(snap), { action: badge('اولویت', 'cta') }),
    ),
  ))
}

function statusLabel(s) {
  return { building: 'در حال ساخت', empty: 'شروع کنید', achieved_minimum: 'هدف حداقل ✓', achieved_recommended: 'هدف مطلوب ✓', insufficient_data: 'داده ناکافی' }[s] || s
}
function statusTone(s) {
  return { building: 'warning', empty: 'warning', achieved_minimum: 'success', achieved_recommended: 'success' }[s] || 'muted'
}

function nextActionCard(snap) {
  const ef = snap.emergency_fund
  if (ef.status === 'insufficient_data') {
    return h('div', {},
      h('b', { class: 'text-xs' }, 'ثبت اولین داده ماهانه'),
      h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, 'برای شروع مسیر رشد، درآمد و هزینه این ماه را ثبت کنید.'),
      h('a', { href: '#/entry', class: 'mt-3 block h-10 rounded-xl gradient-brand text-center text-xs font-bold leading-10' }, 'شروع ثبت'),
    )
  }
  if (snap.debt_risk.is_problem) {
    return h('div', {},
      h('b', { class: 'text-xs' }, 'برنامه مدیریت بدهی'),
      h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, 'بر اساس تحلیل چندمعیاره، یک بدهی مشکل‌ساز شناسایی شده است. برنامه بازپرداخت بریزید.'),
      h('a', { href: '#/liabilities', class: 'mt-3 block h-10 rounded-xl gradient-cta text-center text-xs font-bold leading-10 text-ink' }, 'مشاهده بدهی‌ها'),
    )
  }
  return h('div', {},
    h('b', { class: 'text-xs' }, 'تکمیل ضربه‌گیر اقتصادی'),
    h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, 'برای رسیدن به امنیت مالی، پوشش هزینه ضروری را به ۶ ماه برسانید. کسری فعلی: ' + money(ef.gap_to_recommended)),
    h('a', { href: '#/emergency-fund', class: 'mt-3 block h-10 rounded-xl gradient-brand text-center text-xs font-bold leading-10' }, 'شروع برنامه‌ریزی'),
  )
}

// ————— وضعیت مالی / هرم (فاز ۹) —————
route('#/status', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const snap = await api.get('/finance/snapshot')
    const current = await api.get('/pyramid/current').catch(() => ({ assessment: null, history: [] }))
    renderStatus(snap, current)
  } catch (e) { errorPage(e.message) }
})

function renderStatus(snap, current) {
  const p = page()
  p.innerHTML = ''
  const assessment = current.assessment
  const pyr = current

  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-[1fr_1fr]' },
    card('هرم رشد مالی',
      h('div', {},
        assessment?.level_name
          ? h('div', { class: 'rounded-xl bg-brand/10 p-3' },
              h('span', { class: 'text-[10px] text-brand' }, 'سطح فعلی'),
              h('h4', { class: 'mt-1 text-sm font-bold' }, assessment.level_name),
              h('p', { class: 'mt-2 text-[10px] leading-6 text-muted' }, assessment.explanation || ''),
            )
          : alertBox('warning', 'برای تعیین سطح، اطلاعات کافی نیست. سطح پیش‌فرض پایین‌ترین در نظر گرفته نمی‌شود.'),
        h('div', { class: 'mt-4' }, pyramidSvg({ currentOrder: assessment?.level_order || 0 })),
        h('button', { class: 'mt-4 h-10 w-full rounded-xl gradient-brand text-xs font-bold', onclick: async () => {
          try {
            const res = await api.post('/pyramid/assess')
            toast(res.confidence === 'sufficient' ? 'ارزیابی انجام شد: ' + (res.current_level?.name || 'نامشخص') : 'برای ارزیابی دقیق، داده‌های بیشتری ثبت کنید.')
            navigate('#/status')
          } catch (e) { toast(e.message, 'danger') }
        } }, 'ارزیابی مجدد با داده فعلی'),
      ),
    ),
    card('معیارهای سطوح',
      h('div', { class: 'space-y-2 text-[10px] text-muted' },
        ...[1, 2, 3, 4, 5, 6, 7].map((i) => {
          const cl = (pyr.assessment?.checklist || []).find((c) => c.order === i)
          const name = cl?.name || ['', 'بی‌درآمدی', 'بدهکاری', 'توانایی مالی', 'امنیت مالی', 'انباشت ثروت', 'آزادی مالی', 'فراتر از آزادی مالی'][i]
          const status = cl?.status || 'unknown'
          return h('div', { class: 'flex items-center gap-2 rounded-xl glass-lite p-2.5' },
            icon(status === 'pass' ? 'check-circle-2' : status === 'fail' ? 'circle' : 'circle-dashed', 'size-3.5 ' + (status === 'pass' ? 'text-success' : 'text-muted')),
            h('span', { class: cl?.is_current ? 'text-white font-bold' : '' }, faDigits(i) + '. ' + name),
            cl?.is_current ? badge('شما اینجایید', 'brand') : null,
          )
        }),
      ),
    ),
    card('شاخص‌های مالی',
      h('div', { class: 'grid grid-cols-2 gap-3' },
        statTile('نرخ پس‌انداز', pct(snap.cashflow.savings_rate !== null ? Math.round(snap.cashflow.savings_rate * 10000) : null), { color: 'text-success' }),
        statTile('پوشش ضربه‌گیر', months(snap.emergency_fund.months_covered_x100)),
        statTile('ریسک بدهی', snap.debt_risk.is_problem ? 'مشکل‌ساز' : 'قابل مدیریت', { color: snap.debt_risk.is_problem ? 'text-danger' : 'text-success' }),
        statTile('ارزش خالص', money(snap.net_worth.net_worth)),
      ),
      h('p', { class: 'mt-3 text-[10px] leading-5 text-muted' }, 'روش محاسبه: ارزش خالص = حساب‌ها + دارایی‌ها − بدهی‌ها. پوشش ضربه‌گیر = منابع واجد شرایط ÷ هزینه ضروری ماهانه. هیچ مبلغی دوباره شمرده نمی‌شود.'),
    ),
    card('تاریخچه سطح',
      h('div', { class: 'space-y-2' },
        ...(pyr.history || []).slice(0, 8).map((hh) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' },
          h('span', { class: 'text-muted' }, dateLabel(hh.effective_at)),
          h('span', {}, (hh.from_name || 'شروع') + ' ← ' + (hh.to_name || '؟')),
        )),
        !(pyr.history || []).length ? h('p', { class: 'text-[10px] text-muted' }, 'هنوز ارزیابی‌ای ثبت نشده است.') : null,
      ),
    ),
  ))
}

setNotFound(() => {
  page().innerHTML = ''
  page().append(emptyState('صفحه پیدا نشد', 'آدرس واردشده وجود ندارد.', button('بازگشت به خانه', { onclick: () => navigate('#/home') })))
})

export { page, requireAuth, renderLoading, errorPage }
export { }
