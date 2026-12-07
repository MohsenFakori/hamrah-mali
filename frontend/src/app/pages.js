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
    h('div', { class: 'mt-2 flex items-center justify-between text-[10px] text-muted' },
      h('a', { href: '#/auth/recover', class: 'hover:text-white' }, 'فراموشی رمز؟'),
      h('a', { href: '#/auth/register', class: 'hover:text-white' }, 'ثبت‌نام'),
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
    const learningPaths = await api.get('/learning/paths').catch(() => [])
    const [goals, budgetCompare] = await Promise.all([
      api.get('/goals').catch(() => []),
      snap.cashflow?.period_key
        ? api.get('/goals/budget-compare?period=' + encodeURIComponent(snap.cashflow.period_key)).catch(() => null)
        : Promise.resolve(null),
    ])
    renderHome(snap, pyr?.assessment || null, learningPaths, { goals, budgetCompare })
  } catch (e) { errorPage(e.message, () => route('#/home')) }
})

function renderHome(snap, assessment, learningPaths = [], journeyData = {}) {
  const p = page()
  p.innerHTML = ''
  const cf = snap.cashflow
  const ef = snap.emergency_fund
  const nw = snap.net_worth
  const lessons = (learningPaths || []).flatMap((path) =>
    (path.modules || []).flatMap((module) => module.lessons || []),
  )
  const hasStartedLearning = lessons.some((lesson) => lesson.progress_status && lesson.progress_status !== 'not_started')
  const showLearningPrompt = lessons.length > 0 && !hasStartedLearning

  const metric = (label, value, iconName, color, surface) => h('div', {
    class: 'rounded-xl glass-lite p-3 sm:p-4',
  },
    h('div', { class: 'flex items-center gap-2' },
      h('span', { class: 'grid size-8 place-items-center rounded-lg ' + surface },
        icon(iconName, 'size-4 ' + color),
      ),
      h('span', { class: 'text-[10px] leading-5 text-muted' }, label),
    ),
    h('b', { class: 'mt-3 block break-words text-sm font-bold sm:text-base' }, value),
  )

  p.append(h('div', { class: 'space-y-5' },
    h('section', { class: 'relative overflow-hidden rounded-3xl border border-white/10 bg-gradient-to-br from-brand/20 via-card to-card p-5 sm:p-7' },
      h('div', { class: 'pointer-events-none absolute -left-16 -top-20 size-56 rounded-full bg-cta/10 blur-3xl' }),
      h('div', { class: 'relative flex flex-wrap items-center justify-between gap-4' },
        h('div', { class: 'max-w-2xl' },
          h('p', { class: 'text-[10px] font-bold tracking-widest text-brand' }, 'همراه مالی · مسیر رشد شما'),
          h('h1', { class: 'mt-2 text-2xl font-black leading-relaxed sm:text-3xl' }, 'از آگاهی مالی تا ', h('span', { class: 'gradient-text' }, 'آزادی مالی')),
          h('p', { class: 'mt-2 text-xs leading-7 text-muted sm:text-sm' }, 'هر تصمیم آگاهانه، یک گام به‌سوی آینده‌ای امن‌تر. وضعیت مالی‌تان را بشناسید و قدم بعدی را آگاهانه انتخاب کنید.'),
        ),
        h('span', { class: 'grid size-14 shrink-0 place-items-center rounded-2xl gradient-brand shadow-lg shadow-brand/20 sm:size-16' },
          icon('landmark', 'size-8'),
        ),
      ),
    ),

    h('section', { class: 'relative overflow-hidden rounded-2xl border border-violet/30 bg-gradient-to-br from-violet/20 via-brand/10 to-card p-5 shadow-lg shadow-violet/10 sm:p-6' },
      h('div', { class: 'pointer-events-none absolute -left-12 -top-14 size-44 rounded-full bg-violet/15 blur-3xl' }),
      h('div', { class: 'relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between' },
        h('div', { class: 'min-w-0 flex-1' },
          h('div', { class: 'flex items-center gap-2 text-violet' },
            icon('compass', 'size-5'),
            h('span', { class: 'text-sm font-bold' }, 'قدم بعدی شما'),
          ),
          h('h2', { class: 'mt-2 text-lg font-black leading-relaxed sm:text-xl' }, 'برای بهتر شدن وضعیت مالی، از همین‌جا شروع کنید'),
          h('div', { class: 'mt-2 text-sm leading-7 text-muted' }, nextActionCard(snap)),
          h('p', { class: 'mt-3 text-sm leading-7 text-muted' }, 'هم‌زمان، آموزش‌های همراه مالی را دنبال کنید تا دلیل هر اقدام و روش درست انجام آن را قدم‌به‌قدم یاد بگیرید.'),
        ),
        h('a', { href: '#/learn', class: 'inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-violet px-5 py-3 text-sm font-bold text-white shadow-lg shadow-violet/20 transition hover:brightness-110' },
          icon('graduation-cap', 'size-5'), 'رفتن به آموزش‌ها', icon('arrow-left', 'size-4'),
        ),
      ),
    ),

    h('div', { class: 'grid gap-4 xl:grid-cols-[1.35fr_.85fr]' },
      h('div', { class: 'space-y-4' },
        h('section', { class: 'glass rounded-2xl p-5 sm:p-6' },
          h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
            h('div', { class: 'flex items-center gap-3' },
              h('span', { class: 'grid size-11 place-items-center rounded-xl bg-brand/10 text-brand' }, icon('wallet', 'size-6 text-brand')),
              h('div', {},
                h('p', { class: 'text-xs text-muted' }, 'دارایی خالص تخمینی'),
                h('div', { class: 'mt-1 flex flex-wrap items-baseline gap-2' },
                  h('strong', { class: 'text-2xl font-black tracking-tight sm:text-3xl' }, money(nw.net_worth)),
                  h('span', { class: 'text-[10px] text-muted' }, 'تومان'),
                ),
              ),
            ),
            h('a', { href: '#/status', class: 'rounded-xl border border-line px-3 py-2 text-[10px] text-muted hover:bg-white/5' }, 'جزئیات وضعیت'),
          ),
          h('div', { class: 'mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4' },
            metric('درآمد ماه جاری', money(cf.income), 'wallet', 'text-brand', 'bg-brand/10'),
            metric('هزینه ماه جاری', money(cf.expense), 'receipt', 'text-cta', 'bg-cta/10'),
            metric('نرخ پس‌انداز', pct(cf.savings_rate !== null ? Math.round(cf.savings_rate * 10000) : null), 'piggy-bank', 'text-success', 'bg-success/10'),
            metric('بدهی جاری', money(nw.liabilities_total), 'landmark', 'text-violet', 'bg-violet/10'),
          ),
        ),

        h('section', { class: 'glass rounded-2xl p-5 sm:p-6' },
          h('div', { class: 'flex items-center justify-between gap-3' },
            h('div', { class: 'flex items-center gap-3' },
              h('span', { class: 'grid size-10 place-items-center rounded-xl bg-warning/10 text-warning' }, icon('shield-check', 'size-5 text-warning')),
              h('div', {},
                h('h2', { class: 'text-sm font-bold' }, 'ضربه‌گیر اقتصادی'),
                h('p', { class: 'mt-1 text-[10px] text-muted' }, 'میزان پوشش هزینه‌های ضروری'),
              ),
            ),
            badge(statusLabel(ef.status), statusTone(ef.status)),
          ),
          h('div', { class: 'mt-4 flex flex-wrap items-end justify-between gap-2' },
            h('b', { class: 'text-2xl font-black' }, months(ef.months_covered_x100)),
            h('span', { class: 'text-[10px] text-muted' }, 'هدف مطلوب: ۶ ماه هزینه ضروری'),
          ),
          progressBar(ef.ratio_to_recommended_x100 || 0, 'bg-warning'),
          h('p', { class: 'mt-2 text-[10px] leading-5 text-muted' }, 'هدف حداقل ۳ ماه و هدف پیشنهادی ۶ ماه هزینه ضروری است.'),
          h('a', { href: '#/emergency-fund', class: 'mt-3 inline-flex items-center gap-1 text-[10px] text-brand hover:underline' }, 'مشاهده جزئیات و گام‌های بعدی ', icon('arrow-left', 'size-3 text-brand')),
        ),
        renderSalvationJourney(snap, journeyData),
      ),

      h('div', { class: 'space-y-4' },
        h('section', { class: 'glass rounded-2xl p-5 sm:p-6' },
          h('div', { class: 'flex items-start justify-between gap-3' },
            h('div', {},
              h('h2', { class: 'text-base font-bold sm:text-lg' }, 'هرم رشد مالی'),
              h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, 'هفت گام برای ساختن وضعیت مالی پایدارتر'),
            ),
            assessment
              ? badge('سطح ' + faDigits(assessment.level_order || '؟') + ' از ۷', 'brand')
              : badge('در انتظار ارزیابی', 'warning'),
          ),
          h('div', { class: 'pyramid-frame mx-auto mt-4 w-full max-w-[440px] rounded-2xl px-3 py-4 sm:px-5 sm:py-5' },
            pyramidSvg({ currentOrder: assessment?.level_order || 0, onSelect: () => navigate('#/status') }),
          ),
          assessment?.level_name
            ? h('div', { class: 'mt-3 rounded-xl border border-success/20 bg-success/5 p-3' },
                h('span', { class: 'text-[10px] text-success' }, 'جایگاه فعلی شما'),
                h('h3', { class: 'mt-1 text-base font-bold' }, assessment.level_name),
                h('p', { class: 'mt-1 text-[10px] leading-5 text-muted' }, assessment.explanation || 'جایگاه شما بر اساس داده‌های ثبت‌شده ارزیابی شده است.'),
              )
            : h('div', { class: 'mt-3 rounded-xl border border-warning/20 bg-warning/5 p-3' },
                h('span', { class: 'text-[10px] font-bold text-warning' }, 'جایگاه شما هنوز مشخص نشده است'),
                h('p', { class: 'mt-1 text-[10px] leading-6 text-muted' }, 'هرم مسیر رشد مالی را از بی‌درآمدی تا آزادی مالی نشان می‌دهد. با تکمیل اطلاعات درآمد، هزینه و بدهی، جایگاه شما بر اساس معیارهای واقعی ارزیابی می‌شود؛ هیچ سطحی به‌صورت پیش‌فرض به شما نسبت داده نمی‌شود.'),
              ),
          h('a', { href: '#/status', class: 'mt-3 inline-flex items-center gap-1 text-[10px] text-brand hover:underline' }, 'مشاهده معیارهای هرم ', icon('arrow-left', 'size-3 text-brand')),
        ),

        showLearningPrompt
          ? h('section', { class: 'rounded-2xl border border-violet/20 bg-violet/10 p-4 sm:p-5' },
              h('div', { class: 'flex items-start gap-3' },
                h('span', { class: 'grid size-10 shrink-0 place-items-center rounded-xl bg-violet/15 text-violet' }, icon('graduation-cap', 'size-5 text-violet')),
                h('div', { class: 'min-w-0' },
                  h('h2', { class: 'text-xs font-bold text-violet' }, 'مسیر یادگیری همراه مالی'),
                  h('p', { class: 'mt-1 text-[10px] leading-6 text-muted' }, 'هنوز آموزش‌ها را شروع نکرده‌اید؟ با دیدن درس‌های همراه مالی، قدم‌به‌قدم دانش لازم برای تصمیم‌های مالی آگاهانه را به دست آورید.'),
                  h('a', { href: '#/learn', class: 'mt-3 inline-flex items-center gap-2 rounded-xl gradient-brand px-4 py-2.5 text-[10px] font-bold text-white' }, 'شروع یادگیری ', icon('arrow-left', 'size-3')),
                ),
              ),
            )
          : null,
      ),
    ),
  ))
}

function renderSalvationJourney(snap, journeyData = {}) {
  const cf = snap.cashflow || {}
  const ef = snap.emergency_fund || {}
  const counts = snap.counts || {}
  const goals = Array.isArray(journeyData.goals) ? journeyData.goals : []
  const budgetItems = journeyData.budgetCompare?.items || []
  const inventoryCount = Number(counts.accounts || 0) + Number(counts.assets || 0)
  const budgetReady = Boolean(cf.period_key) && inventoryCount > 0
  const bufferReady = Number(ef.months_covered_x100 || 0) >= 300
  const budgetReviewed = budgetItems.length > 0 && budgetItems.every((item) => Number(item.actual || 0) <= Number(item.planned || 0))
  const assetListReady = Number(counts.assets || 0) > 0
  const goalReady = goals.some((goal) => goal.status === 'active')
  const incomeReady = Number(cf.income || 0) > Number(cf.expense || 0)

  const steps = [
    { title: 'بودجه‌بندی و فهرست دارایی', detail: 'درآمد و هزینه ماهانه را ثبت کن و فهرست دارایی‌ها و حساب‌ها را کامل کن.', done: budgetReady, href: '#/entry', action: 'ثبت اطلاعات مالی', note: budgetReady ? 'اطلاعات پایه جریان نقدی و دست‌کم یک دارایی یا حساب ثبت شده‌اند.' : 'برای شروع، درآمد و هزینه ماهانه و فهرست دارایی‌ها/حساب‌ها را ثبت کن.' },
    { title: 'ساخت ضربه‌گیر اقتصادی', detail: 'هدف حداقل، پوشش سه ماه هزینه ضروری است.', done: bufferReady, href: '#/emergency-fund', action: 'برنامه ضربه‌گیر', note: bufferReady ? 'حداقل سه ماه هزینه ضروری پوشش داده شده است.' : 'پوشش فعلی: ' + months(ef.months_covered_x100 || 0) + '؛ هدف اولیه سه ماه است.' },
    { title: 'نشتی‌یابی و کنترل هزینه‌ها', detail: 'هزینه واقعی را با بودجه دسته‌ای مقایسه کن.', done: budgetReviewed, href: budgetItems.length ? '#/entry' : null, action: budgetItems.length ? 'بازبینی هزینه‌ها' : null, note: !budgetItems.length ? 'برای تأیید این مرحله، مقایسه بودجه دسته‌ای با هزینه واقعی لازم است؛ این قابلیت هنوز در رابط کاربری کامل نشده و آن را به‌اشتباه انجام‌شده نشان نمی‌دهیم.' : budgetReviewed ? 'در داده‌های مقایسه‌شده، عبور از سقف بودجه دیده نمی‌شود.' : 'در یک یا چند دسته، هزینه واقعی از بودجه ثبت‌شده بیشتر است.' },
    { title: 'به‌روزرسانی سبد دارایی', detail: 'ارزش روز دارایی‌های غیرنقدی را بازبینی کن.', done: assetListReady, href: '#/assets', action: 'بازبینی دارایی‌ها', note: assetListReady ? 'دارایی ثبت شده است؛ ارزش روز آن را دوره‌ای بازبینی کن.' : 'هنوز دارایی غیرحسابی ثبت نشده است.' },
    { title: 'تعیین هدف مالی', detail: 'یک هدف روشن، قابل‌اندازه‌گیری و زمان‌دار انتخاب کن.', done: goalReady, href: '#/goals', action: 'تعیین هدف مالی', note: goalReady ? 'حداقل یک هدف مالی فعال داری.' : 'هنوز هدف مالی فعالی ثبت نشده است.' },
    { title: 'تقویت درآمد و مازاد ماهانه', detail: 'درآمد را نسبت به هزینه‌ها بسنج و برای ایجاد مازاد برنامه‌ریزی کن.', done: incomeReady, href: '#/entry', action: 'بررسی جریان نقدی', note: incomeReady ? 'در آخرین ماه ثبت‌شده، درآمد از هزینه بیشتر بوده است.' : 'در آخرین ماه ثبت‌شده هنوز مازاد درآمد بر هزینه دیده نمی‌شود.' },
  ]
  const currentIndex = Math.max(0, steps.findIndex((step) => !step.done))
  const allDone = steps.every((step) => step.done)
  const completed = steps.filter((step) => step.done).length
  const stageTitle = allDone ? 'وقت بازبینی سه‌ماهه است' : steps[currentIndex].title

  return h('section', { class: 'glass rounded-2xl p-5 sm:p-6' },
    h('div', { class: 'flex flex-wrap items-start justify-between gap-3' },
      h('div', {},
        h('p', { class: 'text-sm font-bold tracking-wide text-brand' }, 'نقشه راه مالی شما'),
        h('h2', { class: 'mt-1 text-2xl font-black sm:text-3xl' }, 'چارت رستگاری'),
        h('p', { class: 'mt-1 text-base leading-7 text-muted' }, 'مسیر مرحله‌به‌مرحله از سامان‌دهی وضعیت مالی تا رشد و آرامش بیشتر'),
      ),
      badge(allDone ? '۶ گام تکمیل شد' : 'گام ' + faDigits(String(currentIndex + 1)) + ' از ۶', allDone ? 'success' : 'brand'),
    ),
    h('div', { class: 'mt-4' }, progressBar(completed / steps.length * 100, 'bg-success')),
    h('div', { class: 'mt-4 rounded-xl border border-brand/20 bg-brand/10 p-3 sm:p-4' },
      h('p', { class: 'text-sm text-brand' }, allDone ? 'مرحله بعدی شما' : 'اکنون در این مرحله هستید'),
      h('h3', { class: 'mt-1 text-lg font-bold' }, stageTitle),
      h('p', { class: 'mt-1 text-sm leading-6 text-muted' }, allDone ? 'سه ماه آینده را صرف تثبیت عادت‌ها کنید و سپس بودجه، دارایی‌ها و اهداف را دوباره ارزیابی کنید.' : steps[currentIndex].note),
      !allDone && steps[currentIndex].href ? h('a', { href: steps[currentIndex].href, class: 'mt-3 inline-flex items-center gap-2 rounded-xl gradient-brand px-4 py-2.5 text-sm font-bold text-white' }, steps[currentIndex].action, icon('arrow-left', 'size-3')) : null,
    ),
    h('div', { class: 'mt-4 grid gap-2 sm:grid-cols-2' },
      ...steps.map((step, index) => {
        const isCurrent = !allDone && index === currentIndex
        const isUpcoming = !step.done && !isCurrent
        return h('div', { class: 'relative flex gap-3' },
          h('div', { class: 'relative flex w-8 shrink-0 justify-center' },
            h('span', { class: 'relative z-10 grid size-9 place-items-center rounded-full border ' + (step.done ? 'border-success/40 bg-success/15 text-success' : isCurrent ? 'border-brand/50 bg-brand/15 text-brand' : 'border-line bg-panel text-muted') },
              icon(step.done ? 'check' : isCurrent ? 'circle-dot' : 'circle', 'size-4'),
            ),
            index < steps.length - 1 ? h('span', { class: 'absolute top-9 bottom-[-10px] w-px bg-line sm:hidden' }) : null,
          ),
          h('div', { class: 'mb-1 min-w-0 flex-1 rounded-xl border p-4 ' + (isCurrent ? 'border-brand/30 bg-brand/5' : step.done ? 'border-success/10 bg-success/[.035]' : 'border-line/60 bg-white/[.015]') },
            h('div', { class: 'flex flex-wrap items-center justify-between gap-2' },
              h('b', { class: 'text-sm ' + (isCurrent ? 'text-brand' : step.done ? 'text-success' : 'text-white') }, faDigits(String(index + 1)) + '. ' + step.title),
              badge(step.done ? 'انجام‌شده' : isCurrent ? 'مرحله فعلی' : 'در انتظار', step.done ? 'success' : isCurrent ? 'brand' : 'muted'),
            ),
            h('p', { class: 'mt-1 text-sm leading-6 text-muted' }, step.detail),
            h('p', { class: 'mt-1 text-sm leading-7 ' + (isCurrent ? 'text-brand/90' : 'text-subtle') }, step.note),
            isCurrent && step.href ? h('a', { href: step.href, class: 'mt-2 inline-flex items-center gap-1 text-sm font-bold text-brand hover:underline' }, step.action, icon('arrow-left', 'size-3')) : null,
          ),
        )
      }),
    ),
    h('p', { class: 'mt-3 text-[11px] leading-6 text-subtle' }, 'وضعیت گام‌ها از اطلاعات ثبت‌شده در همراه مالی محاسبه می‌شود؛ مواردی که داده کافی ندارند، تکمیل‌شده فرض نمی‌شوند.'),
  )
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
        h('div', { class: 'pyramid-frame mt-4 rounded-2xl px-3 py-4 sm:px-5 sm:py-5' }, pyramidSvg({ currentOrder: assessment?.level_order || 0 })),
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
