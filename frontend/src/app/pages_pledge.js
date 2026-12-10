// پیمان رشد مالی — نخستین مرحله ورود کاربر و تجدید دوره‌ای
import { h } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { card, button, alertBox } from '../components/ui.js'

route('#/pledge', async () => {
  const root = document.getElementById('app')
  if (!localStorage.getItem('hm_token')) {
    navigate('#/auth/login')
    return
  }
  root.innerHTML = ''
  root.append(h('main', { class: 'mx-auto flex min-h-screen max-w-3xl items-center px-4 py-8' },
    h('div', { class: 'w-full', id: 'pledge-root' },
      h('div', { class: 'py-12 text-center text-sm text-muted' }, 'در حال بارگذاری پیمان…'),
    ),
  ))
  const host = root.querySelector('#pledge-root')
  try {
    const data = await api.get('/pledge')
    const confirmation = h('input', { type: 'checkbox', class: 'mt-1 size-4 shrink-0 accent-blue-700' })
    const accept = button('پیمان را می‌پذیرم و ادامه می‌دهم', {
      disabled: true,
      onclick: async () => {
        accept.disabled = true
        accept.textContent = 'در حال ثبت…'
        try {
          await api.post('/pledge/accept', {})
          navigate('#/home')
        } catch (error) {
          accept.disabled = !confirmation.checked
          accept.textContent = 'پیمان را می‌پذیرم و ادامه می‌دهم'
          host.prepend(alertBox('danger', error.message || 'ثبت تأیید پیمان انجام نشد.'))
        }
      },
    })
    confirmation.addEventListener('change', () => { accept.disabled = !confirmation.checked })
    host.innerHTML = ''
    host.append(
      h('div', { class: 'mb-6 text-center' },
        h('div', { class: 'mx-auto mb-4 grid size-14 place-items-center rounded-2xl bg-brand/15 text-brand' }, '✦'),
        h('h1', { class: 'text-2xl font-black text-main' }, data.title || 'پیمان رشد مالی'),
        h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, 'پیش از شروع استفاده از همراه مالی، این پیمان را با دقت مطالعه کنید.'),
      ),
      card('پیمان رشد مالی', h('div', { class: 'whitespace-pre-line text-sm leading-8 text-main' }, data.text || '')),
      h('div', { class: 'mt-4 rounded-2xl border border-line bg-panel p-4' },
        h('label', { class: 'flex cursor-pointer items-start gap-3 text-sm leading-7 text-main' },
          confirmation,
          h('span', {}, 'متن پیمان را مطالعه کرده‌ام و با آگاهی و اختیار، مفاد آن را می‌پذیرم.'),
        ),
      ),
      h('div', { class: 'mt-5 flex justify-center' }, accept),
      h('p', { class: 'mt-4 text-center text-[11px] leading-6 text-muted' }, 'تاریخ تأیید شما ثبت می‌شود. در صورت تعیین دوره تجدید توسط مدیریت، ممکن است لازم باشد پیمان را دوباره تأیید کنید.'),
    )
  } catch (error) {
    host.innerHTML = ''
    host.append(alertBox('danger', error.message || 'دریافت پیمان ممکن نشد.'))
  }
})
