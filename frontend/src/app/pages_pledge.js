// پیمان رشد مالی — صفحه مستقل و اختیاری
import { h } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { card, button, alertBox } from '../components/ui.js'

route('#/pledge', async () => {
  const root = document.getElementById('page')
  if (!localStorage.getItem('hm_token')) {
    navigate('#/auth/login')
    return
  }
  root.innerHTML = ''
  root.append(h('main', { class: 'mx-auto max-w-3xl px-4 py-8' },
    h('div', { id: 'pledge-root' },
      h('div', { class: 'py-12 text-center text-sm text-muted' }, 'در حال بارگذاری پیمان…'),
    ),
  ))
  const host = root.querySelector('#pledge-root')
  try {
    const data = await api.get('/pledge')
    const accept = button(data.last_accepted_at ? 'تأیید دوباره پیمان' : 'پیمان را می‌پذیرم', {
      onclick: async () => {
        accept.disabled = true
        accept.textContent = 'در حال ثبت…'
        try {
          await api.post('/pledge/accept', {})
          const updated = await api.get('/pledge')
          host.querySelector('#pledge-status')?.replaceChildren(
            h('p', { class: 'text-sm text-success' }, 'پیمان با موفقیت ثبت شد. از همراه مالی استفاده کنید.'),
          )
          accept.textContent = 'پیمان ثبت شده است'
          accept.disabled = true
          const date = host.querySelector('#pledge-date')
          if (date) date.textContent = updated.last_accepted_at || ''
        } catch (error) {
          accept.disabled = false
          accept.textContent = 'تلاش دوباره برای ثبت پیمان'
          host.prepend(alertBox('danger', error.message || 'ثبت پیمان انجام نشد.'))
        }
      },
    })
    host.innerHTML = ''
    host.append(
      h('div', { class: 'mb-6' },
        h('div', { class: 'mb-3 grid size-12 place-items-center rounded-2xl bg-brand/15 text-brand' }, '✦'),
        h('h1', { class: 'text-2xl font-black text-main' }, data.title || 'پیمان رشد مالی'),
        h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, data.intro || 'این پیمان یادآوری کوتاهی برای حرکت آگاهانه در مسیر رشد مالی است.'),
      ),
      card('متن پیمان', h('div', { class: 'whitespace-pre-line text-sm leading-8 text-main' }, data.text || '')),
      data.learning_url ? h('a', { href: data.learning_url, target: '_blank', rel: 'noopener noreferrer', class: 'mt-4 flex items-center justify-between rounded-xl border border-brand/20 bg-brand/5 p-4 text-sm font-bold text-brand hover:bg-brand/10' },
        h('span', {}, 'مشاهده جلسه آموزشی مرتبط'),
        h('span', {}, '↗'),
      ) : null,
      h('div', { id: 'pledge-status', class: 'mt-4 rounded-xl border border-line bg-panel p-4' },
        data.last_accepted_at
          ? h('p', { class: 'text-xs text-muted' }, 'آخرین زمان ثبت پیمان: ', h('span', { id: 'pledge-date', class: 'font-semibold text-main' }, data.last_accepted_at))
          : h('p', { class: 'text-sm leading-7 text-muted' }, 'امضای این پیمان اختیاری است. می‌توانید آن را مطالعه کنید و هر زمان که آمادگی داشتید، ثبتش کنید. استفاده از بخش‌های دیگر همراه مالی به امضای پیمان وابسته نیست.'),
      ),
      h('div', { class: 'mt-5 flex flex-wrap items-center gap-3' },
        accept,
        h('a', { href: '#/home', class: 'rounded-xl border border-line px-4 py-3 text-sm font-semibold text-muted hover:bg-panel' }, 'بازگشت به همراه مالی'),
      ),
    )
  } catch (error) {
    host.innerHTML = ''
    host.append(alertBox('danger', error.message || 'دریافت پیمان ممکن نشد.'))
  }
})
