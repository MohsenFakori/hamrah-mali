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
  p.append(card('آموزش مرتبط', h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
    h('div', {}, h('b', { class: 'text-sm' }, 'نشتی‌گیری مالی و سرمایه‌گذاری اصولی'), h('p', { class: 'mt-1 text-sm leading-6 text-muted' }, 'در این جلسه‌ها یاد می‌گیری داده‌های مالی را تحلیل کنی و تصمیم‌ها را با توجه به هدف و ریسک بگیری.')),
    h('a', { href: '#/learn', class: 'rounded-xl border border-brand/30 bg-brand/10 px-4 py-2.5 text-sm font-bold text-brand' }, 'مشاهده آموزش‌ها'),
  )))
}

// ————— محیط یادگیری —————
const CORE_SESSIONS = [
  { title: 'بیداری مالی', subtitle: 'دیدن واقعیت مالی، بدون قضاوت و فرار', description: 'تصویر روشنی از وضعیت امروزت بساز؛ درآمد، هزینه، بدهی و دارایی را بشناس و نقطه شروع مسیر را مشخص کن.', duration: '۶۰ تا ۹۰ دقیقه', icon: 'sunrise', tools: [{ title: 'ثبت اطلاعات مالی', href: '#/entry' }, { title: 'حساب‌ها و دارایی‌ها', href: '#/accounts' }, { title: 'وضعیت مالی من', href: '#/status' }], lessons: ['نقطه شروع: مواجهه با واقعیت مالی', 'تهیه تصویر کامل از وضعیت مالی'] },
  { title: 'روان‌شناسی ثروت', subtitle: 'شناخت باورها و رفتارهای مالی', description: 'رابطه ذهنی خودت با پول را بررسی کن؛ الگوهای تصمیم‌گیری، هیجان‌ها و باورهایی را بشناس که بر انتخاب‌های مالی اثر می‌گذارند.', duration: '۶۰ تا ۹۰ دقیقه', icon: 'brain', tools: [{ title: 'یادداشت‌های مالی', href: '#/notes' }, { title: 'هدف‌های مالی', href: '#/goals' }], lessons: ['باورهای پنهان درباره پول', 'رفتار، هیجان و تصمیم مالی'] },
  { title: 'نشتی‌گیری مالی', subtitle: 'پیداکردن نشتی‌ها و آزادکردن منابع', description: 'هزینه‌ها را بررسی کن، مخارج کم‌ارزش را پیدا کن و برای جریان نقدی خودت یک برنامه قابل اجرا بساز.', duration: '۹۰ تا ۱۲۰ دقیقه', icon: 'scan-search', tools: [{ title: 'ثبت درآمد و هزینه', href: '#/entry' }, { title: 'گزارش‌های مالی', href: '#/reports' }], lessons: ['ردیابی هزینه‌ها و کشف نشتی‌ها', 'طراحی برنامه کنترل هزینه'] },
  { title: 'افزایش درآمد', subtitle: 'ساخت ظرفیت درآمدی و مازاد پایدار', description: 'توانمندی‌ها و فرصت‌های درآمدی را ارزیابی کن و یک برنامه واقع‌بینانه برای افزایش درآمد و ایجاد مازاد ماهانه بنویس.', duration: '۶۰ تا ۹۰ دقیقه', icon: 'trending-up', tools: [{ title: 'هدف‌های مالی', href: '#/goals' }, { title: 'جریان نقدی', href: '#/entry' }], lessons: ['ارزیابی ظرفیت درآمدی', 'برنامه اقدام برای رشد درآمد'] },
  { title: 'سرمایه‌گذاری اصولی', subtitle: 'رشد دارایی با شناخت ریسک و افق زمانی', description: 'پیش از انتخاب ابزار سرمایه‌گذاری، هدف، افق زمانی، نقدشوندگی و تحمل ریسک را روشن کن و اصول تنوع‌بخشی را بیاموز.', duration: '۹۰ تا ۱۲۰ دقیقه', icon: 'chart-no-axes-combined', tools: [{ title: 'فهرست دارایی‌ها', href: '#/assets' }, { title: 'گزارش وضعیت مالی', href: '#/reports' }], lessons: ['هدف‌گذاری و شناخت ریسک', 'اصول ساخت سبد دارایی'] },
]
const DEMO_LESSONS = {
  'demo-session-1': { title: 'نقطه شروع: مواجهه با واقعیت مالی', summary: 'اولین قدم برای تغییر وضعیت مالی، دیدن دقیق نقطه‌ای است که امروز در آن قرار داری.', body: 'در این درس یاد می‌گیری به‌جای حدس‌زدن یا قضاوت‌کردن درباره وضعیت مالی، داده‌های واقعی را کنار هم قرار دهی.\n\nدرآمد، هزینه، بدهی و دارایی چهار بخش اصلی تصویر مالی تو هستند. تا زمانی که این تصویر روشن نباشد، تصمیم‌های بعدی بر پایه حدس و احساس گرفته می‌شوند.\n\n**تمرین:** اطلاعات مالی فعلی خودت را در همراه مالی ثبت کن و موارد نامشخص را یادداشت کن.', media: [{ type: 'audio', title: 'فایل صوتی درس اول', meta: 'نمونه نمایشی · ۸ دقیقه' }, { type: 'video', title: 'ویدئوی معرفی مسیر مالی', meta: 'نمونه نمایشی · ۴ دقیقه' }, { type: 'image', title: 'نقشه چهار بخش وضعیت مالی', meta: 'تصویر آموزشی نمونه' }], files: ['کاربرگ ثبت وضعیت مالی', 'چک‌لیست شروع مسیر'] },
  'demo-session-2': { title: 'باورهای پنهان درباره پول', summary: 'باورها و تجربه‌های گذشته می‌توانند بدون آنکه متوجه باشیم تصمیم‌های مالی امروزمان را شکل دهند.', body: 'در این درس، باورهای آموخته‌شده درباره پول را شناسایی می‌کنی و تفاوت میان واقعیت، برداشت شخصی و واکنش هیجانی را می‌آموزی.\n\n**تمرین:** سه جمله‌ای را که درباره پول زیاد با خودت تکرار می‌کنی بنویس و شواهد موافق و مخالف هرکدام را بررسی کن.', media: [{ type: 'audio', title: 'روایت صوتی: داستان‌های ذهنی ما درباره پول', meta: 'نمونه نمایشی · ۱۲ دقیقه' }], files: ['کاربرگ بازنگری باورهای مالی'] },
  'demo-session-3': { title: 'ردیابی هزینه‌ها و کشف نشتی‌ها', summary: 'هزینه‌های کوچک و تکرارشونده را ببین و بدون سخت‌گیری غیرواقعی، الگوی خرج‌کردن را اصلاح کن.', body: 'نشتی مالی همیشه به معنی خرید بزرگ نیست. گاهی مجموعه‌ای از هزینه‌های کوچک، تکراری یا فراموش‌شده بخش مهمی از جریان نقدی را مصرف می‌کند.\n\n**تمرین:** هزینه‌های یک ماه را دسته‌بندی کن؛ سپس هر مورد را از نظر ضرورت، ارزش دریافتی و امکان جایگزینی بررسی کن.', media: [{ type: 'audio', title: 'راهنمای صوتی نشتی‌یابی', meta: 'نمونه نمایشی · ۱۰ دقیقه' }, { type: 'image', title: 'نمونه جدول بررسی هزینه‌ها', meta: 'تصویر آموزشی نمونه' }], files: ['جدول نشتی‌یابی هزینه‌ها', 'چک‌لیست بازبینی اشتراک‌ها و پرداخت‌های تکراری'] },
  'demo-session-4': { title: 'ارزیابی ظرفیت درآمدی', summary: 'مهارت‌ها، زمان، شبکه ارتباطی و فرصت‌های قابل تبدیل به درآمد را شناسایی کن.', body: 'افزایش درآمد فقط به کار بیشتر وابسته نیست. باید منابع ارزش‌آفرینی، مسئله‌ای که می‌توانی حل کنی و مخاطبی که حاضر است برای آن ارزش پرداخت کند را بشناسی.\n\n**تمرین:** سه مسیر احتمالی برای افزایش درآمد بنویس و آن‌ها را بر اساس زمان، هزینه شروع، ریسک و ظرفیت رشد مقایسه کن.', media: [{ type: 'audio', title: 'فایل صوتی طراحی مسیر درآمدی', meta: 'نمونه نمایشی · ۹ دقیقه' }], files: ['کاربرگ فرصت‌های درآمدی'] },
  'demo-session-5': { title: 'هدف‌گذاری و شناخت ریسک سرمایه‌گذاری', summary: 'پیش از انتخاب دارایی، هدف و افق زمانی را مشخص کن و ریسک را درست بشناس.', body: 'سرمایه‌گذاری اصولی از انتخاب یک دارایی خاص شروع نمی‌شود؛ از شناخت هدف، زمان موردنیاز، نیاز نقدینگی و ظرفیت تحمل زیان آغاز می‌شود.\n\n**تمرین:** برای یک هدف مالی، افق زمانی و میزان نوسانی را که می‌توانی تحمل کنی مشخص کن. این تمرین توصیه خرید یا فروش هیچ دارایی نیست.', media: [{ type: 'video', title: 'مبانی ریسک و تنوع‌بخشی', meta: 'نمونه نمایشی · ۷ دقیقه' }, { type: 'audio', title: 'مرور صوتی مفاهیم سرمایه‌گذاری', meta: 'نمونه نمایشی · ۱۱ دقیقه' }], files: ['کاربرگ هدف و افق سرمایه‌گذاری'] },
}
function normalizeLearningPaths(paths) {
  const modules = (paths || []).flatMap((path) => path.modules || [])
  return CORE_SESSIONS.map((session, index) => {
    const mod = modules[index]
    const lessons = (mod?.lessons || []).map((lesson, lessonIndex) => ({
      ...lesson,
      displayTitle: session.lessons[lessonIndex] || lesson.title,
      href: '#/learn/lesson/' + lesson.id,
      demo: false,
    }))
    if (!lessons.length) lessons.push({ id: 'demo-session-' + (index + 1), title: session.lessons[0], displayTitle: session.lessons[0], href: '#/learn/lesson/demo-session-' + (index + 1), demo: true, progress_status: 'not_started' })
    return { ...session, module: mod, lessons, index }
  })
}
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
  const sessions = normalizeLearningPaths(paths)
  const totalLessons = sessions.reduce((sum, s) => sum + s.lessons.length, 0)
  const completed = sessions.reduce((sum, s) => sum + s.lessons.filter((l) => l.progress_status === 'completed').length, 0)
  const firstLesson = sessions[0]?.lessons[0]
  p.append(h('div', { class: 'space-y-5' },
    h('section', { class: 'overflow-hidden rounded-2xl border border-brand/20 bg-gradient-to-l from-brand/20 via-violet/10 to-panel p-5 sm:p-7' },
      h('div', { class: 'flex flex-wrap items-start justify-between gap-4' },
        h('div', { class: 'max-w-2xl' },
          badge('مسیر اصلی یادگیری', 'brand'),
          h('h1', { class: 'mt-3 text-2xl font-black sm:text-3xl' }, 'از آگاهی مالی تا آزادی مالی'),
          h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, 'پنج جلسه اصلی برای شناخت وضعیت مالی، اصلاح رفتار، مدیریت منابع، افزایش درآمد و تصمیم‌گیری آگاهانه درباره سرمایه‌گذاری.'),
          h('div', { class: 'mt-4 flex flex-wrap gap-3 text-xs text-muted' }, h('span', {}, icon('clipboard-list', 'size-4 inline-block ml-1'), '۵ جلسه اصلی'), h('span', {}, icon('file-chart-column', 'size-4 inline-block ml-1'), 'آموزش متن و صوت، همراه با ویدئو و فایل'), h('span', {}, icon('life-buoy', 'size-4 inline-block ml-1'), 'پرسش و پاسخ جمعی')),
        ),
        h('div', { class: 'min-w-[150px] rounded-xl border border-white/10 bg-black/10 p-4' },
          h('div', { class: 'text-3xl font-black tabular-nums' }, faDigits(String(completed)) + ' / ' + faDigits(String(totalLessons))),
          h('p', { class: 'mt-1 text-xs text-muted' }, 'درس تکمیل‌شده'),
          h('div', { class: 'mt-3 h-2 overflow-hidden rounded-full bg-black/20' }, h('div', { class: 'h-full rounded-full bg-success', style: 'width:' + (totalLessons ? completed / totalLessons * 100 : 0) + '%' })),
          firstLesson ? h('a', { href: firstLesson.href, class: 'mt-3 inline-flex text-xs font-bold text-brand hover:underline' }, 'شروع یادگیری ', icon('landmark', 'size-3')) : null,
        ),
      ),
    ),
    h('div', { class: 'grid gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(260px,.8fr)]' },
      h('section', { class: 'space-y-3' },
        h('div', { class: 'flex items-center justify-between' }, h('h2', { class: 'text-lg font-black' }, 'فهرست مطالب دوره'), badge('۵ جلسه', 'muted')),
        ...sessions.map((session) => h('article', { id: 'session-' + (session.index + 1), class: 'rounded-2xl border border-line bg-panel/70 p-4 sm:p-5' },
          h('div', { class: 'flex items-start gap-3' },
            h('div', { class: 'grid size-11 shrink-0 place-items-center rounded-xl bg-brand/10 text-brand' }, icon(session.icon, 'size-5')),
            h('div', { class: 'min-w-0 flex-1' },
              h('div', { class: 'flex flex-wrap items-center gap-2' }, h('h3', { class: 'text-base font-extrabold' }, faDigits(String(session.index + 1)) + '. ' + session.title), badge(session.duration, 'muted')),
              h('p', { class: 'mt-1 text-xs font-semibold text-brand' }, session.subtitle),
              h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, session.description),
            ),
          ),
          h('div', { class: 'mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3' },
            h('span', { class: 'text-xs text-muted' }, 'سرفصل‌های این جلسه'),
            h('a', { href: '#/learn/lesson/demo-session-' + (session.index + 1), class: 'rounded-lg bg-violet/10 px-3 py-2 text-xs font-bold text-violet hover:bg-violet/15' }, 'پیش‌نمایش نمونه درس'),
          ),
          h('div', { class: 'space-y-2' },
            ...session.lessons.map((lesson, i) => h('a', { href: lesson.href, class: 'flex items-center gap-3 rounded-xl p-3 transition hover:bg-white/5' },
              h('span', { class: 'grid size-8 shrink-0 place-items-center rounded-lg bg-white/5 text-muted' }, icon(lesson.progress_status === 'completed' ? 'check-circle-2' : 'play-circle', 'size-4')),
              h('span', { class: 'min-w-0 flex-1' }, h('b', { class: 'block text-sm' }, lesson.displayTitle), h('small', { class: 'mt-1 block text-xs text-muted' }, 'درس ' + faDigits(String(i + 1)) + ' · متن، صوت و منابع تکمیلی')),
              icon('landmark', 'size-4 text-muted'),
            )),
          ),
        )),
      ),
      h('aside', { class: 'space-y-4' },
        card('ابزارهای همراه یادگیری', h('div', { class: 'space-y-3' },
          h('p', { class: 'text-sm leading-7 text-muted' }, 'ابزارهای مالی در کنار آموزش قرار گرفته‌اند تا آموخته‌ها را همان‌جا به عمل تبدیل کنی.'),
          ...[{ title: 'ثبت اطلاعات مالی', href: '#/entry', icon: 'notebook-pen' }, { title: 'حساب‌ها و دارایی‌ها', href: '#/accounts', icon: 'wallet' }, { title: 'هدف‌های مالی', href: '#/goals', icon: 'target' }, { title: 'گزارش‌ها', href: '#/reports', icon: 'chart-no-axes-combined' }].map(t => h('a', { href: t.href, class: 'flex items-center gap-3 rounded-xl border border-line p-3 hover:border-brand/40' }, icon(t.icon, 'size-4 text-brand'), h('span', { class: 'flex-1 text-sm font-bold' }, t.title), icon('target', 'size-3 text-muted'))),
        )),
        card('یادگیری فقط مطالعه نیست', h('div', { class: 'space-y-2 text-sm leading-7 text-muted' },
          h('p', {}, 'هر جلسه شامل محتوای آموزشی و فعالیت‌های عملی است.'),
          h('p', {}, 'فایل‌های صوتی و تصویری، کاربرگ‌ها و چک‌لیست‌ها در همان درس قرار می‌گیرند.'),
          h('p', {}, 'پرسش‌ها و پاسخ‌ها زیر درس می‌مانند تا همه اعضا از تجربه یکدیگر استفاده کنند.'),
        )),
      ),
    ),
  ))
}

route('#/learn/lesson/:id', async (params) => {
  if (!requireAuth()) return
  renderLoading()
  try {
    if (DEMO_LESSONS[params.id]) {
      const index = Number(params.id.split('-').at(-1)) - 1
      renderLesson({ lesson: { id: params.id, title: DEMO_LESSONS[params.id].title, summary: DEMO_LESSONS[params.id].summary, body: DEMO_LESSONS[params.id].body, duration_estimate: 20 }, progress: { status: 'not_started' }, locked: false, exercises: [], checklists: [], demo: true, session: CORE_SESSIONS[index], sample: DEMO_LESSONS[params.id] })
      return
    }
    const lesson = await api.get('/learning/lessons/' + params.id)
    const paths = await api.get('/learning/paths').catch(() => [])
    const sessions = normalizeLearningPaths(paths)
    const session = sessions.find(s => s.lessons.some(l => l.id === params.id)) || sessions[0]
    const sample = DEMO_LESSONS['demo-session-' + ((session.index ?? 0) + 1)]
    renderLesson({ ...lesson, session, sample })
  } catch (e) { errorPage(e.message) }
})

function renderLesson(lesson) {
  const p = page()
  p.innerHTML = ''
  const l = lesson.lesson
  if (!lesson.demo && !lesson.locked && (!lesson.progress || lesson.progress.status === 'not_started')) {
    api.post('/learning/lessons/' + l.id + '/progress', { status: 'in_progress' }).catch(() => {})
  }
  const session = lesson.session || CORE_SESSIONS[0]
  const relatedTools = session.tools || []
  const sample = lesson.sample || {}
  const selectedLesson = (session.lessons || []).find(item => item.id === l.id)
  const lessonTitle = selectedLesson?.displayTitle || l.title
  const hasPublishedBody = Boolean(l.body && !l.body.includes('محتوای کامل پس از بارگذاری') && !l.body.startsWith('خلاصه جلسه'))
  const bodyText = hasPublishedBody ? l.body : (sample.body || l.body || l.summary || 'محتوای کامل این درس پس از بارگذاری متن اصلی منتشر می‌شود.')
  const body = h('div', { class: 'prose-learning text-sm leading-8 text-muted', html: bodyText.replace(/\n/g, '<br>') })
  const mediaItems = sample.media || []
  const fileItems = sample.files || []
  const discussionHost = h('div', { class: 'space-y-3' }, loadingRow('در حال دریافت گفت‌وگوی این درس…'))
  let demoDiscussion = [
    { id: 'demo-q1', parent_id: null, author_name: 'کاربر نمونه', body: 'برای شروع ثبت وضعیت مالی، اگر بعضی از مبلغ‌ها دقیق نباشند چه کار کنیم؟', created_at: '2026-12-01T10:00:00Z' },
    { id: 'demo-a1', parent_id: 'demo-q1', author_name: 'کاربر نمونه دیگر', body: 'می‌توانی ابتدا برآورد واقع‌بینانه ثبت کنی و بعد از دسترسی به اطلاعات دقیق‌تر آن را اصلاح کنی.', created_at: '2026-12-01T12:00:00Z' },
  ]
  const renderDiscussion = (items) => {
    discussionHost.innerHTML = ''
    const questions = items.filter(item => !item.parent_id)
    if (!questions.length) discussionHost.append(emptyState('هنوز پرسشی ثبت نشده است', 'اولین پرسش را مطرح کن تا گفت‌وگوی این درس شکل بگیرد.'))
    questions.forEach(q => {
      const replies = items.filter(item => item.parent_id === q.id)
      const replyInput = h('textarea', { class: 'w-full rounded-xl border border-line bg-panel p-3 text-sm leading-6', rows: '2', placeholder: 'پاسخ خود را بنویس…' })
      discussionHost.append(h('article', { class: 'rounded-xl border border-line bg-panel/60 p-4' },
        h('div', { class: 'flex flex-wrap items-center justify-between gap-2' }, h('b', { class: 'text-sm' }, q.author_name || 'کاربر همراه مالی'), h('small', { class: 'text-xs text-muted' }, dateLabel(q.created_at))),
        h('p', { class: 'mt-2 whitespace-pre-wrap text-sm leading-7' }, q.body),
        ...replies.map(reply => h('div', { class: 'mt-3 mr-4 rounded-lg border-r-2 border-brand/40 bg-brand/5 p-3' },
          h('div', { class: 'flex items-center justify-between gap-2' }, h('b', { class: 'text-xs' }, reply.author_name || 'کاربر همراه مالی'), h('small', { class: 'text-[11px] text-muted' }, dateLabel(reply.created_at))),
          h('p', { class: 'mt-1 whitespace-pre-wrap text-sm leading-7 text-muted' }, reply.body),
        )),
        h('div', { class: 'mt-3 space-y-2' }, replyInput, button('ثبت پاسخ', { style: 'secondary', onclick: async () => {
          if (!replyInput.value.trim()) return toast('متن پاسخ را بنویسید.', 'warning')
          try { if (lesson.demo) { demoDiscussion.push({ id: 'demo-' + Date.now(), parent_id: q.id, author_name: 'شما · پیش‌نمایش', body: replyInput.value.trim(), created_at: new Date().toISOString() }); renderDiscussion(demoDiscussion) } else { await api.post('/learning/lessons/' + l.id + '/discussion', { parent_id: q.id, body: replyInput.value.trim() }); renderDiscussion(await api.get('/learning/lessons/' + l.id + '/discussion')) } toast('پاسخ ثبت شد.') } catch (e) { toast(e.message, 'danger') }
        } })),
      ))
    })
  }
  const newQuestion = h('textarea', { class: 'w-full rounded-xl border border-line bg-panel p-3 text-sm leading-7', rows: '3', placeholder: 'پرسش خود را درباره محتوای این درس بنویس…' })
  const discussion = card('پرسش و پاسخ کاربران', h('div', { class: 'space-y-4' },
    h('p', { class: 'text-sm leading-7 text-muted' }, 'این گفت‌وگو عمومی است؛ همه کاربران همراه مالی می‌توانند پرسش‌ها و پاسخ‌ها را ببینند و مشارکت کنند.'),
    newQuestion,
    button('ثبت پرسش', { onclick: async () => {
      if (!newQuestion.value.trim()) return toast('ابتدا متن پرسش را بنویسید.', 'warning')
      try { if (lesson.demo) { demoDiscussion.push({ id: 'demo-' + Date.now(), parent_id: null, author_name: 'شما · پیش‌نمایش', body: newQuestion.value.trim(), created_at: new Date().toISOString() }); renderDiscussion(demoDiscussion) } else { await api.post('/learning/lessons/' + l.id + '/discussion', { body: newQuestion.value.trim() }); renderDiscussion(await api.get('/learning/lessons/' + l.id + '/discussion')) } newQuestion.value = ''; toast('پرسش ثبت شد.') } catch (e) { toast(e.message, 'danger') }
    } }),
    discussionHost,
  ))
  p.append(h('div', { class: 'space-y-4' },
    h('a', { href: '#/learn', class: 'inline-flex items-center gap-2 text-sm font-bold text-brand hover:underline' }, icon('landmark', 'size-4'), 'بازگشت به فهرست آموزش‌ها'),
    h('section', { class: 'rounded-2xl border border-brand/20 bg-gradient-to-l from-brand/15 to-panel p-4 sm:p-6' },
      h('p', { class: 'text-xs font-bold text-brand' }, 'جلسه ' + faDigits(String((session.index ?? 0) + 1)) + ' · ' + session.title),
      h('h1', { class: 'mt-2 text-xl font-black sm:text-2xl' }, lessonTitle),
      h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, l.summary || session.subtitle),
      h('div', { class: 'mt-3 flex flex-wrap gap-2 text-xs text-muted' }, badge('متن آموزشی', 'muted'), badge('صوت و ویدئو', 'muted'), badge('تمرین و ابزار', 'muted'), h('span', { class: 'self-center' }, icon('file-chart-column', 'size-3 inline-block ml-1'), 'حدود ' + faDigits(String(l.duration_estimate || 20)) + ' دقیقه')),
    ),
    h('div', { class: 'grid gap-4 xl:grid-cols-[minmax(0,1fr)_280px]' },
      h('main', { class: 'space-y-4' },
        card('متن درس', h('div', { class: 'space-y-4' }, body,
          h('div', { class: 'rounded-xl border border-brand/15 bg-brand/5 p-4' }, h('b', { class: 'text-sm text-brand' }, 'تمرین این درس'), h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, sample.summary || 'پس از مطالعه، نکته اصلی درس را در یک یا دو جمله برای خودت بنویس و یک اقدام کوچک انتخاب کن.')),
        )),
        mediaItems.length ? card('رسانه‌های آموزشی', h('div', { class: 'grid gap-3 sm:grid-cols-2' }, ...mediaItems.map(m => h('div', { class: 'rounded-xl border border-line bg-panel p-4' },
          h('div', { class: 'flex items-center gap-2 text-brand' }, icon(m.type === 'audio' ? 'headphones' : m.type === 'video' ? 'video' : 'image', 'size-5'), h('b', { class: 'text-sm' }, m.title)),
          h('p', { class: 'mt-2 text-xs text-muted' }, m.meta),
          h('span', { class: 'mt-3 inline-flex rounded-lg bg-warning/10 px-2 py-1 text-[11px] text-warning' }, 'جایگاه نمونه · فایل واقعی بعداً بارگذاری می‌شود'),
        )))) : card('رسانه‌های آموزشی', h('div', { class: 'grid gap-3 sm:grid-cols-3' }, ...['فایل صوتی','ویدئوی آموزشی','تصاویر و نمودارها'].map((x,i) => h('div', { class: 'rounded-xl border border-dashed border-line p-4 text-center text-sm text-muted' }, icon(i===0?'headphones':i===1?'video':'images','size-5 mx-auto mb-2'), x, h('p',{class:'mt-1 text-xs'} ,'محل بارگذاری محتوا'))))),
        fileItems.length ? card('فایل‌ها و کاربرگ‌ها', h('div', { class: 'space-y-2' }, ...fileItems.map(f => h('div', { class: 'flex items-center gap-2 rounded-lg bg-panel p-3 text-sm' }, icon('notebook-pen','size-4 text-brand'), h('span',{},f), badge('نمونه','warning'))))) : null,
        (lesson.exercises || []).length ? card('تمرین‌های تکمیلی', h('div', { class: 'space-y-3' }, ...lesson.exercises.map(ex => h('div', { class: 'rounded-xl bg-panel p-3' }, h('b',{class:'text-sm'},ex.title), h('p',{class:'mt-2 text-sm leading-7 text-muted'},ex.instructions||''), h('textarea',{class:'mt-3 w-full rounded-xl border border-line bg-panel p-3 text-sm',rows:'3',placeholder:'پاسخ و یادداشت شما…'}), button('ثبت تمرین',{style:'secondary',onclick:async ev=>{const ta=ev.target.closest('.rounded-xl').querySelector('textarea');try{await api.post('/learning/exercises/'+ex.id+'/submit',{response:{text:ta.value}});toast('تمرین ثبت شد.')}catch(e){toast(e.message,'danger')}}}))))) : null,
        (lesson.checklists || []).length ? card('چک‌لیست اجرایی', h('div', { class: 'space-y-2' }, ...lesson.checklists.flatMap(cl => (cl.items||[]).map(it => h('label',{class:'flex items-center gap-3 rounded-xl bg-panel p-3 text-sm'},h('input',{type:'checkbox',class:'size-4 accent-blue-500',onchange:e=>api.post('/learning/checklist-items/'+it.id+'/toggle',{completed:e.target.checked}).catch(err=>toast(err.message,'danger'))}),it.label))))) : null,
        discussion,
        h('div', { class: 'flex flex-wrap gap-2' },
          button('تکمیل این درس', { onclick: async () => { if (!lesson.demo) { try { await api.post('/learning/lessons/' + l.id + '/progress', { status: 'completed' }) } catch(e) { return toast(e.message, 'danger') } } toast('درس به‌عنوان تکمیل‌شده علامت خورد.'); navigate('#/learn') } }),
          button('بازگشت به فهرست', { style: 'secondary', onclick: () => navigate('#/learn') }),
        ),
      ),
      h('aside', { class: 'space-y-4' },
        card('فهرست مطالب این جلسه', h('div', { class: 'space-y-2' }, ...session.lessons.map((item, i) => h('a', { href: item.href || '#/learn/lesson/demo-session-' + (session.index+1), class: 'flex items-center gap-2 rounded-lg p-2 text-sm hover:bg-white/5' }, icon('graduation-cap','size-4 text-brand'), h('span',{class:'flex-1'},item.displayTitle || item.title))))),
        card('ابزارهای مرتبط با این درس', h('div', { class: 'space-y-2' }, ...relatedTools.map(t => h('a', { href:t.href, class:'flex items-center justify-between gap-2 rounded-xl border border-line p-3 text-sm hover:border-brand/40' }, h('span',{},t.title), icon('target','size-3 text-brand'))))),
        card('پیشنهاد مطالعه', h('p', { class: 'text-sm leading-7 text-muted' }, 'پس از مطالعه این درس، تمرین را انجام بده و در صورت نیاز پرسشت را در گفت‌وگوی پایین صفحه مطرح کن.')),
      ),
    ),
  ))
  if (lesson.demo) renderDiscussion(demoDiscussion)
  else api.get('/learning/lessons/' + l.id + '/discussion').then(renderDiscussion).catch(e => { discussionHost.innerHTML = ''; discussionHost.append(alertBox('warning', 'دریافت پرسش و پاسخ ممکن نشد: ' + e.message)) })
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
