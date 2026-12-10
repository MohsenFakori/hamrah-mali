// فهرست ابزارهای در دسترس کاربر و آموزش‌های مرتبط
import { h } from '../lib/dom.js'
import { route } from './router.js'
import { api } from '../lib/api.js'
import { card, alertBox, loadingRow, emptyState } from '../components/ui.js'

route('#/tools', async () => {
  const root = document.getElementById('page')
  if (!root) return
  root.innerHTML = ''
  root.append(loadingRow())
  try {
    const [tools, pledge] = await Promise.all([api.get('/tools'), api.get('/pledge')])
    root.innerHTML = ''
    const items = h('div', { class: 'grid gap-3 sm:grid-cols-2' })
    items.append(card(pledge.title || 'پیمان رشد مالی',
      h('div', { class: 'space-y-3' },
        h('p', { class: 'text-sm leading-7 text-muted' }, pledge.intro || 'تعهدی شخصی برای حرکت آگاهانه‌تر در مسیر رشد مالی.'),
        h('a', { href: '#/pledge', class: 'inline-flex rounded-lg bg-brand/10 px-3 py-2 text-xs font-bold text-brand hover:bg-brand/15' }, 'مشاهده و امضای پیمان'),
        pledge.learning_url ? h('a', { href: pledge.learning_url, target: '_blank', rel: 'noopener noreferrer', class: 'block text-xs font-semibold text-brand underline underline-offset-4' }, 'جلسه آموزشی پیمان ↗') : null,
      ),
    ))
    for (const tool of tools || []) {
      items.append(card(tool.name,
        h('div', { class: 'space-y-3' },
          tool.description ? h('p', { class: 'text-sm leading-7 text-muted' }, tool.description) : h('p', { class: 'text-xs text-muted' }, 'اطلاعات تکمیلی این ابزار به‌زودی ارائه می‌شود.'),
          tool.education_url ? h('a', { href: tool.education_url, target: '_blank', rel: 'noopener noreferrer', class: 'inline-flex items-center gap-2 text-xs font-bold text-brand underline underline-offset-4' }, 'مشاهده آموزش مرتبط ↗') : null,
        ),
      ))
    }
    root.append(
      h('div', { class: 'mb-5' },
        h('h1', { class: 'text-xl font-black text-main' }, 'ابزارها و راهنماها'),
        h('p', { class: 'mt-1 text-sm leading-7 text-muted' }, 'ابزارهای همراه مالی و آموزش‌های مرتبط با آن‌ها در این بخش در دسترس هستند.'),
      ),
      items,
    )
    if (!(tools || []).length) root.append(emptyState('ابزاری هنوز معرفی نشده است', 'ابزارهای فعال پس از ثبت در پنل مدیریت در اینجا نمایش داده می‌شوند.'))
  } catch (error) {
    root.innerHTML = ''
    root.append(alertBox('danger', error.message || 'دریافت فهرست ابزارها ناموفق بود.'))
  }
})
