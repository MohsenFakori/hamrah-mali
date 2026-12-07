// app/pages_finance.js — صفحات مالی: ثبت ماهانه/حساب/دارایی/بدهی/هدف/ضربه‌گیر/بودجه/یادداشت
import { h, icon } from '../lib/dom.js'
import { navigate } from './router.js'
import { api } from '../lib/api.js'
import { money, pct, months, faDigits, periodLabel, tomanToRial, formatAmountInput, parseAmountInput, dateLabel } from '../lib/fmt.js'
import { card, statTile, progressBar, badge, button, emptyState, alertBox, loadingRow, toast, field, input, select, modal } from '../components/ui.js'
import { page, requireAuth, renderLoading, errorPage } from './pages.js'
import { allLive, put, uuid, softDelete } from '../data/store.js'

function learningPrompt(session, title, description) {
  return card('آموزش مرتبط', h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
    h('div', { class: 'flex min-w-0 items-start gap-3' },
      icon('graduation-cap', 'size-5 mt-1 text-brand'),
      h('div', {}, h('b', { class: 'text-sm' }, title), h('p', { class: 'mt-1 text-sm leading-6 text-muted' }, description)),
    ),
    h('a', { href: '#/learn', class: 'shrink-0 rounded-xl border border-brand/30 bg-brand/10 px-4 py-2.5 text-sm font-bold text-brand hover:bg-brand/15' }, 'رفتن به آموزش‌ها ', icon('target', 'size-3 inline-block')),
  ))
}

// ————— ثبت اطلاعات: انتخاب و درآمد/هزینه ماهانه (فاز ۵) —————
import { route } from './router.js'

route('#/entry', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const flows = await api.get('/finance/cash-flows')
    renderEntry(flows)
  } catch (e) {
    // آفلاین: داده محلی
    const flows = await allLive('monthly_cash_flows')
    renderEntry(flows.map((f) => ({ ...f, period_key: f.period_key || '?' })))
  }
})

function renderEntry(flows) {
  const p = page()
  p.innerHTML = ''
  const now = new Date()
  const curKey = `${now.getUTCFullYear()}-${String(now.getUTCMonth() + 1).padStart(2, '0')}`

  const monthInput = input({ inputmode: 'numeric', placeholder: '۱۴۰۵' }, '')
  const incomeEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  const expenseEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  const essentialEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  const notesEl = input({ placeholder: 'یادداشت ماه (اختیاری)' })

  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-[1fr_1fr]' },
    card('ثبت درآمد و هزینه ماهانه',
      h('div', { class: 'space-y-3' },
        field('ماه (شمسی)', monthInput, 'نمونه: ۱۴۰۵/۰۹'),
        field('درآمد مجموع ماه (تومان)', incomeEl),
        field('هزینه مجموع ماه (تومان)', expenseEl),
        field('هزینه ضروری ماه (تومان)', essentialEl,
          h('span', { class: 'block text-[9px] text-muted mt-1' }, 'مسکن، خوراک، سلامت، حمل‌ونقل پایه و قبوض ضروری')),
        field('یادداشت', notesEl),
        button('ذخیره ماه', { onclick: async () => {
          const periodJ = monthInput.value.trim().replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
          if (!/^\d{4}\/(0[1-9]|1[0-2])$/.test(periodJ)) { toast('قالب ماه باید ۱۴۰۵/۰۹ باشد.', 'danger'); return }
          const [jy, jm] = periodJ.split('/').map(Number)
          const [gy, gm] = j2g(jy, jm, 1)
          const key = `${gy}-${String(gm).padStart(2, '0')}`
          const payload = {
            period_key: key,
            income_total: String(tomanToRial(incomeEl.value)),
            expense_total: String(tomanToRial(expenseEl.value)),
            essential_expense_total: String(tomanToRial(essentialEl.value)),
            notes: notesEl.value || null,
          }
          try {
            await api.post('/finance/cash-flow', payload)
            toast('ماه مالی ذخیره شد.')
            navigate('#/entry')
          } catch (e) {
            // آفلاین — ذخیره محلی + صف sync
            const id = uuid()
            await put('monthly_cash_flows', { id, ...payload, period_key: key, income_total: tomanToRial(incomeEl.value), expense_total: tomanToRial(expenseEl.value), essential_expense_total: tomanToRial(essentialEl.value) })
            await put('financial_periods', { id, period_key: key })
            toast(e.network ? 'ذخیره محلی انجام شد؛ بعد از اتصال همگام می‌شود.' : e.message, e.network ? 'info' : 'danger')
          }
        } }),
        h('p', { class: 'text-[10px] leading-5 text-muted' }, 'روش اصلی ثبت، مجموع ماهانه است؛ تراکنش روزانه لازم نیست. اصلاح ماه‌های قبلی از فهرست کنار ممکن است.'),
      ),
    ),
    card('ماه‌های ثبت‌شده',
      flows.length ? h('div', { class: 'space-y-2' },
        ...flows.slice(0, 12).map((f) => h('div', { class: 'rounded-xl glass-lite p-3' },
          h('div', { class: 'flex items-center justify-between' },
            h('b', { class: 'text-xs' }, periodLabel(f.period_key)),
            h('small', { class: 'text-[10px] text-muted' }, 'جریان خالص: ' + money(Number(f.income_total) - Number(f.expense_total))),
          ),
          h('div', { class: 'mt-2 grid grid-cols-3 gap-2' },
            statTile('درآمد', money(f.income_total)),
            statTile('هزینه', money(f.expense_total)),
            statTile('ضروری', money(f.essential_expense_total)),
          ),
        )),
      ) : emptyState('هنوز ماه‌ای ثبت نشده', 'اولین ماه را با فرم کنار ثبت کنید.'),
    ),
  ))
  p.append(learningPrompt(1, 'بیداری مالی', 'برای ثبت درست اطلاعات مالی و شناخت نقطه شروع، این بخش آموزشی را ببین.'))
  p.append(learningPrompt(3, 'نشتی‌گیری مالی', 'روش شناسایی هزینه‌های پنهان و کنترل جریان نقدی را در این جلسه مرور کن.'))
}

function j2g(jy, jm, jd) {
  const gDaysInMonth = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31]
  let gy = jy <= 979 ? 621 : 1600
  let jy2 = jy <= 979 ? jy : jy - 979
  let days = 365 * jy2 + Math.floor(jy2 / 33) * 8 + Math.floor((jy2 % 33 + 3) / 4)
  for (let i = 0; i < jm - 1; i++) days += i < 6 ? 31 : 30
  days += jd
  let gd = gy
  let gm
  for (gm = 0; gm < 12 && days > gDaysInMonth[gm]; gm++) days -= gDaysInMonth[gm]
  gd = days
  return [gy + Math.floor((jy <= 979 ? jy : jy - 979) / 33) * 8 > 0 ? gy : gy, gm + 1, gd]
}

// ————— حساب‌ها (فاز ۵) —————
route('#/accounts', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const accounts = await api.get('/finance/accounts').catch(async () => await allLive('accounts'))
    renderAccounts(accounts)
  } catch (e) { errorPage(e.message) }
})

function renderAccounts(accounts) {
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'grid gap-4' },
    card('حساب‌ها', h('div', {},
      h('div', { class: 'mb-3 flex items-center justify-between' },
        h('p', { class: 'text-[10px] text-muted' }, 'حساب‌ها از دارایی‌ها جدا هستند تا در ارزش خالص دوباره‌شماری نشوند.'),
        button('افزودن حساب', { onclick: () => accountForm() }),
      ),
      accounts.length ? h('div', { class: 'grid gap-2 sm:grid-cols-2' },
        ...accounts.map((a) => h('div', { class: 'rounded-xl glass-lite p-3' },
          h('div', { class: 'flex items-center justify-between' },
            h('div', { class: 'flex items-center gap-2' }, icon('wallet', 'size-4 text-brand'), h('b', { class: 'text-xs' }, a.name)),
            a.is_active ? null : badge('غیرفعال', 'muted'),
          ),
          h('div', { class: 'mt-2 flex items-center justify-between text-[10px] text-muted' },
            h('span', {}, typeLabel(a.account_type)),
            h('b', { class: 'text-sm text-white' }, money(a.current_balance)),
          ),
        )),
      ) : emptyState('حسابی ثبت نشده', 'اولین حساب بانکی یا نقدی خود را اضافه کنید.', button('افزودن حساب', { onclick: () => accountForm() })),
    )),
  ))
  p.append(learningPrompt(1, 'بیداری مالی', 'در این جلسه با تفاوت حساب، دارایی و بدهی و ساخت تصویر مالی آشنا می‌شوی.'))
}

function accountForm() {
  const nameEl = input({ placeholder: 'مثلاً سپرده بانک ملت' })
  const typeEl = select({}, [
    { value: 'bank', label: 'حساب بانکی' },
    { value: 'cash', label: 'نقد/جیب' },
    { value: 'wallet', label: 'کیف پول' },
    { value: 'other', label: 'سایر' },
  ])
  const balEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  modal('حساب جدید', h('div', { class: 'space-y-3' },
    field('نام حساب', nameEl),
    field('نوع', typeEl),
    field('موجودی فعلی (تومان)', balEl),
    button('ذخیره', { onclick: async () => {
      const payload = { name: nameEl.value, account_type: typeEl.value, current_balance: String(tomanToRial(balEl.value)) }
      try {
        await api.post('/sync/push', { device_id: localStorage.getItem('hm_device') || '', changes: [{ change_id: uuid(), entity: 'accounts', id: uuid(), op: 'create', payload }] })
        toast('حساب ذخیره شد.')
        document.querySelector('[role=dialog]').closest('.fixed').remove()
        navigate('#/accounts')
      } catch (e) {
        await put('accounts', { id: uuid(), ...payload, current_balance: tomanToRial(balEl.value) })
        toast(e.network ? 'ذخیره محلی انجام شد.' : e.message, e.network ? 'info' : 'danger')
        document.querySelector('[role=dialog]').closest('.fixed').remove()
        navigate('#/accounts')
      }
    } }),
  ))
}

function typeLabel(t) {
  return { bank: 'بانکی', cash: 'نقدی', wallet: 'کیف پول', other: 'سایر' }[t] || t
}

// ————— دارایی‌ها (فاز ۶) —————
route('#/assets', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const snap = await api.get('/finance/snapshot')
    renderAssets(snap)
  } catch (e) { errorPage(e.message) }
})

function renderAssets(snap) {
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'grid gap-4' },
    card('دارایی‌ها', h('div', {},
      h('div', { class: 'mb-3 flex items-center justify-between' },
        h('p', { class: 'text-[10px] text-muted' }, 'موجودی حساب‌ها را دوباره به‌عنوان دارایی ثبت نکنید.'),
        button('افزودن دارایی', { onclick: () => assetForm() }),
      ),
      emptyState('مدیریت دارایی‌ها', 'ثبت دارایی‌های غیرحسابی مثل طلا، خودرو و ملک. مقدار، واحد و ارزش فعلی جداگانه ذخیره می‌شوند.', button('افزودن دارایی', { onclick: () => assetForm() })),
    )),
    card('ارزش خالص', h('div', { class: 'grid grid-cols-3 gap-3' },
      statTile('حساب‌ها', money(snap.net_worth.accounts_total)),
      statTile('دارایی‌ها', money(snap.net_worth.assets_total)),
      statTile('بدهی‌ها', money(snap.net_worth.liabilities_total)),
    )),
  ))
  p.append(learningPrompt(5, 'سرمایه‌گذاری اصولی', 'پیش از تصمیم درباره سبد دارایی، اصول ارزش‌گذاری، نقدشوندگی و ریسک را مرور کن.'))
}

function assetForm() {
  const nameEl = input({ placeholder: 'مثلاً سکه امامی' })
  const catEl = select({}, [
    { value: 'gold_currency', label: 'طلا و ارز' },
    { value: 'real_estate', label: 'املاک' },
    { value: 'vehicle', label: 'خودرو' },
    { value: 'securities', label: 'سهام و صندوق' },
    { value: 'business_asset', label: 'کسب‌وکار' },
    { value: 'valuables', label: 'دارایی ارزشمند' },
    { value: 'other_asset', label: 'سایر' },
  ])
  const qtyEl = input({ inputmode: 'decimal', value: '۱' })
  const unitEl = input({ placeholder: 'سکه/گرم/متر/عدد' })
  const valEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  modal('دارایی جدید', h('div', { class: 'space-y-3' },
    field('نام دارایی', nameEl),
    field('دسته', catEl),
    h('div', { class: 'grid grid-cols-2 gap-3' },
      field('مقدار', qtyEl),
      field('واحد', unitEl),
    ),
    field('ارزش فعلی کل (تومان)', valEl),
    button('ذخیره', { onclick: async () => {
      const total = tomanToRial(valEl.value)
      const payload = {
        name: nameEl.value, asset_category_code: catEl.value,
        quantity: Number(qtyEl.value.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))) || 1,
        unit: unitEl.value || 'item',
        current_total_value: String(total), current_unit_value: String(total),
        liquidity_class: catEl.value === 'gold_currency' ? 'medium' : 'low',
      }
      try {
        await api.post('/sync/push', { device_id: localStorage.getItem('hm_device') || '', changes: [{ change_id: uuid(), entity: 'assets', id: uuid(), op: 'create', payload }] })
        toast('دارایی ذخیره شد.')
      } catch (e) {
        await put('assets', { id: uuid(), ...payload, current_total_value: total, current_unit_value: total })
        toast(e.network ? 'ذخیره محلی انجام شد.' : e.message, e.network ? 'info' : 'danger')
      }
      document.querySelector('[role=dialog]').closest('.fixed').remove()
      navigate('#/assets')
    } }),
  ))
}

// ————— بدهی‌ها (فاز ۶/۸) —————
route('#/liabilities', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const [snap, debtRisk] = await Promise.all([
      api.get('/finance/snapshot'),
      api.get('/finance/debt-risk').catch(() => null),
    ])
    renderLiabilities(snap, debtRisk)
  } catch (e) { errorPage(e.message) }
})

function renderLiabilities(snap, debtRisk) {
  const p = page()
  p.innerHTML = ''
  p.append(h('div', { class: 'grid gap-4' },
    debtRisk && debtRisk.is_problem ? card('هشدار بدهی مشکل‌ساز',
      h('div', { class: 'space-y-2' },
        alertBox('warning', 'بر اساس تحلیل چندمعیاره (نسبت بدهی به درآمد، فشار اقساط، تأخیر، نرخ سود و توان بازپرداخت)، یک یا چند بدهی شما «مشکل‌ساز» شناخته شده است. این هشدار با یک معیار منفرد صادر نشده است.'),
        ...debtRisk.signals.map((s) => h('div', { class: 'text-[10px] text-muted' }, '• ' + s.message)),
      ),
    ) : null,
    card('بدهی‌ها', h('div', {},
      h('div', { class: 'mb-3 flex items-center justify-between' },
        h('p', { class: 'text-[10px] text-muted' }, 'مجموع باقی‌مانده: ' + money(snap.net_worth.liabilities_total)),
        button('افزودن بدهی', { onclick: () => liabilityForm() }),
      ),
      emptyState('بدهی‌ها', 'وام، قسط یا قرض خود را با مبلغ باقی‌مانده، نرخ سود و سررسید ثبت کنید.', button('افزودن بدهی', { onclick: () => liabilityForm() })),
    )),
  ))
  p.append(learningPrompt(1, 'بیداری مالی', 'برای شناخت نسبت دارایی، بدهی و ارزش خالص، جلسه آغازین مسیر را مطالعه کن.'))
}

function liabilityForm() {
  const nameEl = input({ placeholder: 'مثلاً وام مسکن' })
  const typeEl = select({}, [
    { value: 'loan', label: 'وام بانکی' },
    { value: 'installment', label: 'اقساط فروشگاهی' },
    { value: 'credit_card', label: 'کارتعتباری' },
    { value: 'borrowed', label: 'قرض اشخاص' },
    { value: 'other', label: 'سایر' },
  ])
  const remainingEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  const rateEl = input({ inputmode: 'decimal', placeholder: 'مثلاً ۲۳' })
  const installmentEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  modal('بدهی جدید', h('div', { class: 'space-y-3' },
    field('نام', nameEl),
    field('نوع', typeEl),
    field('مبلغ باقی‌مانده (تومان)', remainingEl),
    h('div', { class: 'grid grid-cols-2 gap-3' },
      field('نرخ سود سالانه ٪ (اختیاری)', rateEl),
      field('قسط ماهانه (تومان)', installmentEl),
    ),
    button('ذخیره', { onclick: async () => {
      const payload = {
        name: nameEl.value, liability_type: typeEl.value,
        remaining_amount: String(tomanToRial(remainingEl.value)),
        principal_amount: String(tomanToRial(remainingEl.value)),
        interest_rate: rateEl.value ? Number(rateEl.value.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))) : null,
        installment_amount: installmentEl.value ? String(tomanToRial(installmentEl.value)) : null,
      }
      try {
        await api.post('/sync/push', { device_id: localStorage.getItem('hm_device') || '', changes: [{ change_id: uuid(), entity: 'liabilities', id: uuid(), op: 'create', payload }] })
        toast('بدهی ذخیره شد.')
      } catch (e) {
        await put('liabilities', { id: uuid(), ...payload, remaining_amount: tomanToRial(remainingEl.value), principal_amount: tomanToRial(remainingEl.value), installment_amount: installmentEl.value ? tomanToRial(installmentEl.value) : null })
        toast(e.network ? 'ذخیره محلی انجام شد.' : e.message, e.network ? 'info' : 'danger')
      }
      document.querySelector('[role=dialog]').closest('.fixed').remove()
      navigate('#/liabilities')
    } }),
  ))
}

// ————— ضربه‌گیر (فاز ۸) —————
route('#/emergency-fund', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const ef = await api.get('/finance/emergency-fund')
    renderEmergencyFund(ef)
  } catch (e) { errorPage(e.message) }
})

function renderEmergencyFund(ef) {
  const p = page()
  p.innerHTML = ''
  const essentialEl = input({ inputmode: 'numeric', oninput: (e) => formatAmountInput(e.target) })
  essentialEl.value = faDigits(Math.floor(ef.essential_monthly_expense / 10).toLocaleString('en-US'))

  p.append(h('div', { class: 'grid gap-4 lg:grid-cols-[1fr_1fr]' },
    card('ضربه‌گیر اقتصادی', h('div', { class: 'space-y-4' },
      h('div', { class: 'flex items-center justify-between' },
        h('span', { class: 'text-xs text-muted' }, 'پوشش فعلی'),
        badge(ef.status === 'achieved_recommended' ? 'هدف مطلوب ✓' : ef.status === 'achieved_minimum' ? 'هدف حداقل ✓' : 'در حال ساخت', ef.status.startsWith('achieved') ? 'success' : 'warning'),
      ),
      h('b', { class: 'block text-2xl' }, months(ef.months_covered_x100)),
      h('div', {},
        h('div', { class: 'mb-1 flex justify-between text-[10px]' }, h('span', { class: 'text-muted' }, 'تا هدف حداقل (۳ ماه)'), h('b', {}, pct(ef.ratio_to_minimum_x100))),
        progressBar(ef.ratio_to_minimum_x100 || 0, 'bg-warning'),
      ),
      h('div', {},
        h('div', { class: 'mb-1 flex justify-between text-[10px]' }, h('span', { class: 'text-muted' }, 'تا هدف مطلوب (۶ ماه)'), h('b', {}, pct(ef.ratio_to_recommended_x100))),
        progressBar(ef.ratio_to_recommended_x100 || 0, 'gradient-brand'),
      ),
      h('div', { class: 'grid grid-cols-2 gap-3' },
        statTile('منابع واجد شرایط', money(ef.eligible_amount)),
        statTile('کسری تا حداقل', money(ef.gap_to_minimum)),
        statTile('کسری تا مطلوب', money(ef.gap_to_recommended)),
        statTile('هزینه ضروری ماه', money(ef.essential_monthly_expense)),
      ),
      h('p', { class: 'text-[10px] leading-5 text-muted' }, 'منابع واجد شرایط: حساب‌های فعال + دارایی‌های نقدشونده علامت‌خورده. دارایی غیرنقدشونده (مثل ملک) به‌عنوان ضربه‌گیر کامل حساب نمی‌شود.'),
    )),
    h('div', { class: 'space-y-4' },
      card('اصلاح هزینه ضروری ماهانه', h('div', { class: 'space-y-3' },
        field('هزینه ضروری ماهانه (تومان)', essentialEl),
        button('ذخیره', { onclick: async () => {
          try {
            const r = await api.put('/finance/emergency-fund/essential-expense', { amount: String(tomanToRial(essentialEl.value)) })
            toast('هزینه ضروری به‌روزرسانی شد.')
            navigate('#/emergency-fund')
          } catch (e) { toast(e.message, 'danger') }
        } }),
        h('p', { class: 'text-[10px] text-muted' }, 'دسته «ضروری» در بخش دسته‌های هزینه قابل تنظیم است.'),
      )),
      ef.small_steps && ef.small_steps.length ? card('گام‌های کوچک پیشنهادی', h('div', { class: 'space-y-2' },
        ...ef.small_steps.map((s) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-3 text-[10px]' },
          h('span', {}, s.title),
          h('b', {}, money(s.target)),
        )),
        h('p', { class: 'text-[10px] leading-5 text-muted' }, 'این هدف‌های کوچک هفتگی/ماهانه برای رسیدن تدریجی به پوشش کامل پیشنهاد شده‌اند — بدون فشار، قدم‌به‌قدم.'),
      )) : null,
      ef.resources && ef.resources.length ? card('منابع واجد شرایط', h('div', { class: 'space-y-2' },
        ...ef.resources.map((r) => h('div', { class: 'flex items-center justify-between rounded-xl glass-lite p-2.5 text-[10px]' },
          h('span', {}, r.name),
          h('b', {}, money(r.amount)),
        )),
      )) : null,
    ),
  ))
  p.append(learningPrompt(1, 'بیداری مالی', 'در این جلسه با تصویر کلی وضعیت مالی و جایگاه ذخیره اضطراری در مسیر امنیت مالی آشنا می‌شوی.'))
}

// ————— اهداف (فاز ۷) —————
route('#/goals', async () => {
  if (!requireAuth()) return
  renderLoading()
  try {
    const goals = await api.get('/goals')
    renderGoals(goals)
  } catch (e) { errorPage(e.message) }
})

function renderGoals(goals) {
  const p = page()
  p.innerHTML = ''
  p.append(card('اهداف مالی', h('div', {},
    h('div', { class: 'mb-3 flex items-center justify-between' },
      h('p', { class: 'text-[10px] text-muted' }, 'منابع تخصیص‌یافته به هدف، دیگر پول آزاد محسوب نمی‌شوند.'),
      button('هدف جدید', { onclick: () => goalForm() }),
    ),
    goals.length ? h('div', { class: 'grid gap-3 sm:grid-cols-2' },
      ...goals.map((g) => h('div', { class: 'rounded-xl glass-lite p-3' },
        h('div', { class: 'flex items-center justify-between' },
          h('b', { class: 'text-xs' }, g.title),
          g.origin === 'system' ? badge('پیشنهاد سیستم', 'violet') : null,
        ),
        h('div', { class: 'mt-2 flex justify-between text-[10px] text-muted' },
          h('span', {}, 'هدف: ' + money(g.target_amount)),
          h('b', { class: 'text-white' }, 'پیشرفت: ' + pct(g.progress_x100 || 0)),
        ),
        progressBar(g.progress_x100 || 0),
        h('div', { class: 'mt-2 flex gap-2' },
          button('تخصیص منبع', { style: 'secondary', onclick: () => allocationForm(g) }),
          g.origin === 'system' ? button('پذیرش', { style: 'cta', onclick: async () => {
            await api.post(`/goals/${g.id}/decision`, { decision: 'accept' }).catch((e) => toast(e.message, 'danger'))
            navigate('#/goals')
          } }) : null,
        ),
        h('p', { class: 'mt-1 text-[9px] text-muted' }, 'مبلغ فعلی: ' + money(g.current_amount)),
      )),
    ) : emptyState('هدفی تعریف نشده', 'هدف مالی با مبلغ و مهلت تعریف کنید؛ سیستم نیز بر اساس وضعیت شما هدف پیشنهادی می‌دهد.', button('هدف جدید', { onclick: () => goalForm() })),
  )))
  p.append(learningPrompt(4, 'افزایش درآمد', 'هدف‌گذاری و برنامه اقدام از بخش‌های مهم تبدیل رشد درآمد به پیشرفت مالی است.'))
}

function goalForm() {
  const titleEl = input({ placeholder: 'مثلاً خرید لپ‌تاپ' })
  const amountEl = input({ inputmode: 'numeric', placeholder: '۰', oninput: (e) => formatAmountInput(e.target) })
  const dateEl = input({ type: 'date' })
  modal('هدف جدید', h('div', { class: 'space-y-3' },
    field('عنوان', titleEl),
    field('مبلغ هدف (تومان)', amountEl),
    field('مهلت (اختیاری)', dateEl),
    button('ذخیره', { onclick: async () => {
      try {
        await api.post('/goals', { title: titleEl.value, target_amount: String(tomanToRial(amountEl.value)), target_date: dateEl.value || null })
        toast('هدف ذخیره شد.')
      } catch (e) { toast(e.message, 'danger') }
      document.querySelector('[role=dialog]').closest('.fixed').remove()
      navigate('#/goals')
    } }),
  ))
}

async function allocationForm(goal) {
  // منابع آزاد: حساب‌ها + دارایی‌های واجد شرایط
  const accounts = await api.get('/finance/accounts').catch(() => [])
  const content = h('div', { class: 'space-y-3' },
    h('p', { class: 'text-[10px] text-muted' }, 'منبع تخصیص‌یافته به هدف دیگر به‌عنوان پول آزاد قابل استفاده نیست و دوباره شمرده نمی‌شود.'),
    ...accounts.map((a) => h('button', {
      class: 'flex w-full items-center justify-between rounded-xl glass-lite p-3 text-xs hover:bg-white/5',
      onclick: async () => {
        const amt = prompt('مبلغ تخصیص (تومان):', String(Math.floor(Number(a.current_balance) / 10)))
        if (!amt) return
        try {
          await api.post(`/goals/${goal.id}/allocations`, { source_type: 'account', source_id: a.id, allocated_amount: String(Number(amt) * 10) })
          toast('منبع به هدف تخصیص یافت.')
        } catch (e) { toast(e.message, 'danger') }
        document.querySelector('[role=dialog]').closest('.fixed').remove()
        navigate('#/goals')
      },
    }, h('span', {}, a.name), h('b', {}, money(a.current_balance)))),
  )
  modal('تخصیص منبع به «' + goal.title + '»', content)
}
