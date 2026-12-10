// محیط یادگیری داده‌محور؛ جایگزین صفحات نمونه و hardcoded قبلی
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { faDigits, dateLabel } from '../lib/fmt.js'
import { card, badge, button, emptyState, alertBox, loadingRow, toast } from '../components/ui.js'

const page = () => document.getElementById('page')
const requireLearner = () => {
  if (localStorage.getItem('hm_token')) return true
  navigate('#/auth/login')
  return false
}
const digits = (value) => faDigits(String(value ?? ''))
const statusText = (status) => ({ completed: 'تکمیل‌شده', in_progress: 'در حال مطالعه', not_started: 'شروع‌نشده' }[status] || status)

route('#/learn', async () => {
  if (!requireLearner()) return
  page().innerHTML = ''
  page().append(loadingRow('در حال دریافت مسیرهای آموزشی…'))
  try {
    const paths = await api.get('/learning/paths')
    renderLearningPaths(paths || [])
  } catch (error) {
    renderError(error.message)
  }
}, { replace: true })

function renderLearningPaths(paths) {
  const root = page()
  root.innerHTML = ''
  const primary = paths.find((path) => Number(path.is_primary) === 1)
  const primaryLessons = (primary?.modules || []).flatMap((module) => module.lessons || [])
  const completed = primaryLessons.filter((lesson) => lesson.progress_status === 'completed').length
  const total = primaryLessons.length
  const firstOpen = primaryLessons.find((lesson) => lesson.can_access)
  root.append(h('div', { class: 'space-y-5' },
    h('section', { class: 'rounded-2xl border border-brand/20 bg-gradient-to-l from-brand/15 to-panel p-5 sm:p-7' },
      h('div', { class: 'flex flex-wrap items-start justify-between gap-4' },
        h('div', { class: 'max-w-2xl' },
          badge('مسیر یادگیری', 'brand'),
          h('h1', { class: 'mt-3 text-2xl font-black sm:text-3xl' }, primary?.title || 'مسیر آموزشی همراه مالی'),
          h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, primary?.description || 'آموزش‌ها و فعالیت‌های عملی خود را در یک مسیر منظم دنبال کنید.'),
          h('div', { class: 'mt-4 flex flex-wrap gap-3 text-xs text-muted' },
            h('span', {}, icon('book-open', 'size-4 inline-block ml-1'), digits(primaryLessons.length) + ' درس'),
            h('span', {}, icon('check-circle-2', 'size-4 inline-block ml-1'), digits(completed) + ' درس تکمیل‌شده'),
          ),
        ),
        h('div', { class: 'min-w-[150px] rounded-xl border border-white/10 bg-black/10 p-4' },
          h('div', { class: 'text-3xl font-black tabular-nums' }, digits(completed) + ' / ' + digits(total)),
          h('p', { class: 'mt-1 text-xs text-muted' }, 'پیشرفت مسیر اصلی'),
          h('div', { class: 'mt-3 h-2 overflow-hidden rounded-full bg-black/20' },
            h('div', { class: 'h-full rounded-full bg-success', style: 'width:' + (total ? completed / total * 100 : 0) + '%' }),
          ),
          firstOpen ? h('a', { href: '#/learn/lesson/' + firstOpen.id, class: 'mt-3 inline-flex text-xs font-bold text-brand hover:underline' }, 'ادامه یادگیری ', icon('arrow-left', 'size-3')) : null,
        ),
      ),
    ),
    primary ? renderPath(primary, true) : emptyState('مسیر اصلی هنوز منتشر نشده است', 'پس از انتشار مسیر اصلی، درس‌ها در این بخش نمایش داده می‌شوند.'),

  ))
}

route('#/learn/supplementary', async () => {
  if (!requireLearner()) return
  page().innerHTML = ''
  page().append(loadingRow('در حال دریافت آموزش‌های تکمیلی…'))
  try {
    const paths = await api.get('/learning/paths')
    renderSupplementaryPaths(paths || [])
  } catch (error) {
    renderError(error.message)
  }
}, { replace: true })

function renderSupplementaryPaths(paths) {
  const root = page()
  root.innerHTML = ''
  const supplementary = paths.filter((path) => Number(path.is_primary) !== 1)
  const lessonCount = supplementary.reduce((sum, path) => sum + (path.modules || []).reduce((count, module) => count + (module.lessons || []).length, 0), 0)
  root.append(h('div', { class: 'space-y-5' },
    h('a', { href: '#/learn', class: 'inline-flex items-center gap-2 text-sm font-bold text-brand hover:underline' }, icon('arrow-right', 'size-4'), 'بازگشت به آموزش‌ها'),
    h('section', { class: 'rounded-2xl border border-brand/20 bg-gradient-to-l from-brand/10 to-panel p-5 sm:p-7' },
      badge('مسیر مستقل', 'brand'),
      h('h1', { class: 'mt-3 text-2xl font-black' }, 'آموزش‌های تکمیلی'),
      h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, 'این آموزش‌ها مستقل از مسیر اصلی هستند و می‌توانید متناسب با نیاز و علاقه خود آن‌ها را دنبال کنید.'),
      h('div', { class: 'mt-4 flex flex-wrap gap-3 text-xs text-muted' },
        h('span', {}, icon('library', 'size-4 inline-block ml-1'), digits(supplementary.length) + ' مسیر آموزشی'),
        h('span', {}, icon('book-open', 'size-4 inline-block ml-1'), digits(lessonCount) + ' درس'),
      ),
    ),
    supplementary.length
      ? h('div', { class: 'space-y-6' }, ...supplementary.map((path) => h('section', { class: 'rounded-2xl border border-line bg-panel/40 p-4 sm:p-5' },
          h('div', { class: 'mb-4' }, h('h2', { class: 'text-lg font-black' }, path.title), path.description ? h('p', { class: 'mt-1 text-sm leading-6 text-muted' }, path.description) : null),
          renderPath(path, false),
        )))
      : emptyState('هنوز آموزش تکمیلی منتشر نشده است', 'با انتشار مسیرهای تکمیلی، آن‌ها در این بخش نمایش داده می‌شوند.'),
  ))
}

function renderPath(path, primary) {
  const modules = path.modules || []
  const lessonCount = modules.reduce((sum, module) => sum + (module.lessons || []).length, 0)
  return h('section', { class: 'space-y-3' },
    !primary ? h('div', { class: 'flex items-center gap-2' }, icon('library', 'size-4 text-brand'), h('h2', { class: 'text-base font-black' }, path.title)) : h('h2', { class: 'text-lg font-black' }, 'فهرست مطالب مسیر اصلی'),
    !primary && path.description ? h('p', { class: 'text-sm leading-6 text-muted' }, path.description) : null,
    ...modules.map((module, index) => h('article', { class: 'rounded-2xl border border-line bg-panel/70 p-4 sm:p-5' },
      h('div', { class: 'mb-3 flex flex-wrap items-start justify-between gap-2' },
        h('div', {}, h('p', { class: 'text-[10px] font-bold text-brand' }, 'بخش ' + digits(index + 1)), h('h3', { class: 'mt-1 text-sm font-bold' }, module.title), module.description ? h('p', { class: 'mt-1 text-xs leading-6 text-muted' }, module.description) : null),
        badge(digits((module.lessons || []).length) + ' درس', 'muted'),
      ),
      (module.lessons || []).length ? h('div', { class: 'space-y-2' },
        ...module.lessons.map((lesson, lessonIndex) => {
          const locked = Boolean(lesson.locked)
          const status = lesson.progress_status || 'not_started'
          const content = h('div', { class: 'flex items-center gap-3 rounded-xl border border-line p-3 ' + (locked ? 'opacity-65' : 'hover:border-brand/40') },
            h('span', { class: 'grid size-9 shrink-0 place-items-center rounded-lg bg-white/5 text-muted' }, icon(status === 'completed' ? 'check-circle-2' : locked ? 'lock' : 'play-circle', 'size-4')),
            h('span', { class: 'min-w-0 flex-1' },
              h('b', { class: 'block text-sm' }, lesson.title),
              h('small', { class: 'mt-1 block text-xs text-muted' }, 'درس ' + digits(lessonIndex + 1) + ' · ' + statusText(status)),
              locked && lesson.lock_reasons?.length ? h('small', { class: 'mt-1 block text-xs text-warning' }, lesson.lock_reasons[0].message) : null,
            ),
            locked ? badge('قفل', 'warning') : badge(status === 'completed' ? 'تکمیل' : 'مشاهده', status === 'completed' ? 'success' : 'brand'),
          )
          return locked ? content : h('a', { href: '#/learn/lesson/' + lesson.id }, content)
        }),
      ) : emptyState('هنوز درسی در این بخش منتشر نشده است', 'مدیر آموزش می‌تواند درس‌های این بخش را از پنل اضافه کند.'),
    )),
    !modules.length ? emptyState('محتوایی منتشر نشده است', 'این مجموعه پس از انتشار درس‌ها نمایش داده می‌شود.') : null,
    h('p', { class: 'text-[10px] text-muted' }, digits(lessonCount) + ' درس در این مجموعه'),
  )
}

route('#/learn/lesson/:id', async (params) => {
  if (!requireLearner()) return
  page().innerHTML = ''
  page().append(loadingRow('در حال دریافت محتوای درس…'))
  try {
    const lesson = await api.get('/learning/lessons/' + encodeURIComponent(params.id))
    renderLesson(lesson)
  } catch (error) {
    renderError(error.message || 'دریافت درس ممکن نشد.')
  }
}, { replace: true })

route('#/engagement/:id', async (params) => {
  if (!requireLearner()) return
  page().innerHTML = ''
  page().append(loadingRow('در حال دریافت فرم…'))
  try {
    const form = await api.get('/engagement/forms/' + encodeURIComponent(params.id))
    page().innerHTML = ''
    page().append(h('div', { class: 'space-y-4' },
      h('a', { href: '#/notifications', class: 'text-sm font-bold text-brand' }, 'بازگشت به اعلان‌ها'),
      card('فرم تعاملی همراه مالی', renderEngagementForm(form)),
    ))
  } catch (error) { renderError(error.message) }
}, { replace: true })

function renderLesson(data) {
  const root = page()
  root.innerHTML = ''
  const lesson = data.lesson
  if (data.progress?.status === 'not_started' || !data.progress?.status) {
    api.post('/learning/lessons/' + lesson.id + '/progress', { status: 'in_progress' }).catch(() => {})
  }
  const blocks = data.content_blocks || []
  const embeddedFormIds = blocks.filter((block) => block.block_type === 'engagement').map((block) => block.payload?.form_id).filter(Boolean)
  const linkedEngagements = (data.engagements || []).filter((item) => !embeddedFormIds.includes(item.id))
  const content = blocks.length
    ? blocks.map((block) => renderBlock(block)).filter(Boolean)
    : [h('div', { class: 'whitespace-pre-wrap text-sm leading-8 text-muted' }, lesson.body || lesson.summary || 'محتوای این درس هنوز تکمیل نشده است.')]
  const discussionHost = h('div', { class: 'space-y-3' }, loadingRow('در حال دریافت پرسش و پاسخ…'))
  const newQuestion = h('textarea', { class: 'w-full rounded-xl border border-line bg-panel p-3 text-sm leading-7', rows: '3', placeholder: 'پرسش خود را درباره محتوای این درس بنویس…' })
  const discussion = card('پرسش و پاسخ کاربران', h('div', { class: 'space-y-4' },
    h('p', { class: 'text-sm leading-7 text-muted' }, 'این گفت‌وگو برای همه کاربران قابل مشاهده است.'),
    newQuestion,
    button('ثبت پرسش', { onclick: async () => {
      if (!newQuestion.value.trim()) return toast('ابتدا متن پرسش را بنویسید.', 'warning')
      try {
        await api.post('/learning/lessons/' + lesson.id + '/discussion', { body: newQuestion.value.trim() })
        newQuestion.value = ''
        await loadDiscussion(lesson.id, discussionHost)
        toast('پرسش ثبت شد.')
      } catch (error) { toast(error.message, 'danger') }
    } }),
    discussionHost,
  ))
  root.append(h('div', { class: 'space-y-4' },
    h('a', { href: Number(lesson.path_is_primary) === 1 ? '#/learn' : '#/learn/supplementary', class: 'inline-flex items-center gap-2 text-sm font-bold text-brand hover:underline' }, icon('arrow-right', 'size-4'), Number(lesson.path_is_primary) === 1 ? 'بازگشت به مسیر اصلی' : 'بازگشت به آموزش‌های تکمیلی'),
    h('section', { class: 'rounded-2xl border border-brand/20 bg-gradient-to-l from-brand/15 to-panel p-4 sm:p-6' },
      h('p', { class: 'text-xs font-bold text-brand' }, data.lesson.path_title || 'آموزش همراه مالی'),
      h('h1', { class: 'mt-2 text-xl font-black sm:text-2xl' }, lesson.title),
      h('p', { class: 'mt-2 text-sm leading-7 text-muted' }, lesson.summary || ''),
      h('div', { class: 'mt-3 flex flex-wrap gap-2 text-xs text-muted' },
        badge(statusText(data.progress?.status || 'in_progress'), 'muted'),
        lesson.duration_estimate ? badge('حدود ' + digits(lesson.duration_estimate) + ' دقیقه', 'muted') : null,
      ),
    ),
    h('div', { class: 'grid gap-4 xl:grid-cols-[minmax(0,1fr)_280px]' },
      h('main', { class: 'space-y-4' },
        card('محتوای درس', h('div', { class: 'space-y-4' }, ...content)),
        ...linkedEngagements.map((item) => engagementCard(item.id)),
        (data.exercises || []).length ? card('تمرین‌های درس', h('div', { class: 'space-y-3' },
          ...data.exercises.map((exercise) => {
            const response = h('textarea', { class: 'mt-2 w-full rounded-xl border border-line bg-panel p-3 text-sm', rows: '3', placeholder: 'پاسخ خود را بنویسید…' })
            return h('div', { class: 'rounded-xl border border-line p-3' },
              h('div', { class: 'flex items-center justify-between gap-2' }, h('b', { class: 'text-sm' }, exercise.title), h('div', { class: 'flex flex-wrap gap-1' }, Number(exercise.is_required) ? badge('ضروری برای عبور', 'warning') : badge('اختیاری', 'muted'), Number(exercise.is_submitted) ? badge('ارسال شده', 'success') : null)),
              h('p', { class: 'mt-1 text-sm leading-7 text-muted' }, exercise.instructions || ''),
              exercise.last_feedback ? h('p', { class: 'mt-2 rounded-lg bg-brand/5 p-2 text-xs leading-6 text-muted' }, 'بازخورد مدیر: ' + exercise.last_feedback) : null,
              response,
              button('ارسال تمرین', { style: 'secondary', onclick: async () => {
                try { await api.post('/learning/exercises/' + exercise.id + '/submit', { response: { text: response.value } }); toast('تمرین ثبت شد.') }
                catch (error) { toast(error.message, 'danger') }
              } }),
            )
          }),
        )) : null,
        (data.checklists || []).length ? card('چک‌لیست اجرایی', h('div', { class: 'space-y-3' },
          ...data.checklists.map((checklist) => h('section', { class: 'space-y-2' },
            h('div', { class: 'flex items-center justify-between gap-2' }, h('b', { class: 'text-sm' }, checklist.title), Number(checklist.is_required) ? badge('ضروری برای عبور', 'warning') : badge('اختیاری', 'muted')),
            ...(checklist.items || []).map((item) => {
              const checkbox = h('input', { type: 'checkbox', checked: Boolean(Number(item.is_completed)), class: 'size-4 accent-blue-500', onchange: async (event) => {
                try { await api.post('/learning/checklist-items/' + item.id + '/toggle', { completed: event.target.checked }) }
                catch (error) { event.target.checked = !event.target.checked; toast(error.message, 'danger') }
              } })
              return h('label', { class: 'flex items-center gap-3 rounded-xl bg-panel p-3 text-sm' }, checkbox, item.label, item.required ? badge('ضروری', 'warning') : null)
            }),
          )),
        )) : null,
        discussion,
        h('div', { class: 'flex flex-wrap gap-2' },
          button(data.progress?.status === 'completed' ? 'درس تکمیل شده' : 'تکمیل این درس', { disabled: data.progress?.status === 'completed', onclick: async () => {
            try {
              await api.post('/learning/lessons/' + lesson.id + '/progress', { status: 'completed' })
              toast('درس تکمیل شد. شرایط دسترسی به درس بعدی بررسی می‌شود.')
              navigate('#/learn')
            } catch (error) { toast(error.message, 'danger') }
          } }),
          button('بازگشت به آموزش‌ها', { style: 'secondary', onclick: () => navigate('#/learn') }),
        ),
      ),
      h('aside', { class: 'space-y-4' },
        (data.tools || []).length ? card('ابزارهای مرتبط با این درس', h('div', { class: 'space-y-2' },
          ...data.tools.map((tool) => h('div', { class: 'rounded-xl border border-line p-3' },
            h('div', { class: 'flex items-center justify-between gap-2' }, h('b', { class: 'text-sm' }, tool.name), tool.relationship_type === 'required' ? badge('ضروری', 'warning') : badge('تکمیلی', 'muted')),
            h('p', { class: 'mt-1 text-xs leading-6 text-muted' }, tool.description || ''),
            h('a', { href: tool.slug ? toolHref(tool.slug) : '#/entry', class: 'mt-2 inline-flex text-xs font-bold text-brand' }, 'رفتن به ابزار ', icon('arrow-left', 'size-3')),
            tool.education_url ? h('a', { href: tool.education_url, target: '_blank', rel: 'noopener noreferrer', class: 'mt-2 mr-3 inline-flex text-xs font-semibold text-muted underline underline-offset-4' }, 'آموزش این ابزار ↗') : null,
          )),
        )) : null,
        card('پیشرفت درس', h('div', { class: 'space-y-2 text-sm' },
          badge(statusText(data.progress?.status || 'not_started'), data.progress?.status === 'completed' ? 'success' : 'brand'),
          h('p', { class: 'text-xs leading-6 text-muted' }, 'برای بازشدن درس بعدی ممکن است تکمیل ابزارهای مالی یا فعالیت‌های ضروری این درس لازم باشد.'),
        )),
      ),
    ),
  ))
  loadDiscussion(lesson.id, discussionHost)
}

function renderRichText(value) {
  const content = String(value || '')
  const inline = (source) => {
    const nodes = []
    const pattern = /(\*\*[^*\n]+\*\*|\*[^*\n]+\*|~~[^~\n]+~~|\[([^\]\n]+)\]\((https:\/\/[^)\s]+)\))/g
    let cursor = 0
    for (const match of source.matchAll(pattern)) {
      const index = match.index ?? 0
      if (index > cursor) nodes.push(document.createTextNode(source.slice(cursor, index)))
      const token = match[0]
      if (token.startsWith('**')) nodes.push(h('strong', { class: 'font-bold text-current' }, token.slice(2, -2)))
      else if (token.startsWith('~~')) nodes.push(h('s', {}, token.slice(2, -2)))
      else if (token.startsWith('*')) nodes.push(h('em', {}, token.slice(1, -1)))
      else nodes.push(h('a', { href: match[3], target: '_blank', rel: 'noopener noreferrer', class: 'text-brand underline underline-offset-2' }, match[2]))
      cursor = index + token.length
    }
    if (cursor < source.length) nodes.push(document.createTextNode(source.slice(cursor)))
    return nodes
  }
  if (!content.trim()) return h('div', { class: 'text-sm leading-8 text-muted' })
  return h('div', { class: 'space-y-3 text-sm leading-8 text-muted' },
    ...content.split(/\n{2,}/).map((paragraph) => {
      const lines = paragraph.split('\n')
      const nodes = []
      lines.forEach((line, index) => {
        if (index) nodes.push(h('br', {}))
        nodes.push(...inline(line))
      })
      return h('p', {}, ...nodes)
    }),
  )
}

function renderBlock(block) {
  const payload = block.payload || {}
  if (block.block_type === 'heading') return h('h2', { class: 'text-lg font-black leading-8' }, payload.text || '')
  if (block.block_type === 'paragraph') return h('p', { class: 'whitespace-pre-wrap text-sm leading-8 text-muted' }, payload.text || '')
  if (block.block_type === 'quote') return h('blockquote', { class: 'border-r-2 border-brand/50 bg-panel/70 px-4 py-3 text-sm leading-8 text-muted' }, payload.text || '')
  if (block.block_type === 'bullet_list') return h('ul', { class: 'list-disc space-y-2 pr-6 text-sm leading-7 text-muted' }, ...(payload.items || []).map((item) => h('li', {}, String(item))))
  if (block.block_type === 'ordered_list') return h('ol', { class: 'list-decimal space-y-2 pr-6 text-sm leading-7 text-muted' }, ...(payload.items || []).map((item) => h('li', {}, String(item))))
  if (block.block_type === 'link') return h('a', { href: payload.url || '#', target: String(payload.url || '').startsWith('https://') ? '_blank' : undefined, rel: 'noopener noreferrer', class: 'inline-flex items-center gap-2 rounded-xl border border-brand/20 bg-brand/5 px-3 py-2 text-sm font-bold text-brand' }, payload.text || payload.url || 'مشاهده پیوند', icon('external-link', 'size-4'))
  if (block.block_type === 'table') {
    const header = h('thead', { class: 'bg-panel' },
      h('tr', {}, ...(payload.headers || []).map((item) => h('th', { class: 'px-3 py-2 font-bold' }, String(item)))),
    )
    const rows = (payload.rows || []).map((row) =>
      h('tr', {}, ...(row || []).map((cell) => h('td', { class: 'px-3 py-2 leading-6 text-muted' }, String(cell)))),
    )
    return h('div', { class: 'overflow-x-auto rounded-xl border border-line' },
      h('table', { class: 'w-full text-right text-xs' }, header, h('tbody', { class: 'divide-y divide-line' }, ...rows)),
    )
  }
  if (block.block_type === 'checkbox_list') return h('div', { class: 'space-y-3 rounded-xl border border-line bg-panel p-4' }, ...(payload.items || []).map((item) => h('label', { class: 'flex items-start gap-3 text-sm leading-7 text-main' }, h('input', { type: 'checkbox', class: 'mt-1 size-4 shrink-0 accent-blue-600' }), h('span', {}, String(item)))))
  if (block.block_type === 'rich_text') return renderRichText(payload.content || '')
  if (block.block_type === 'callout') return h('div', { class: 'rounded-xl border border-brand/20 bg-brand/5 p-4' }, renderRichText(payload.content || ''))
  if (block.block_type === 'image' && block.asset?.url) return h('figure', { class: 'space-y-2' }, h('img', { src: block.asset.url, alt: payload.alt || '', class: 'max-h-[560px] w-full rounded-xl object-contain' }), payload.caption ? h('figcaption', { class: 'text-center text-xs text-muted' }, payload.caption) : null)
  if (block.block_type === 'audio' && block.asset?.url) return card(payload.title || 'فایل صوتی', h('audio', { controls: true, preload: 'metadata', class: 'w-full', src: block.asset.url }))
  if (block.block_type === 'video' && block.asset?.url) return card(payload.title || 'ویدئوی آموزشی', h('video', { controls: true, preload: 'metadata', class: 'w-full rounded-xl', src: block.asset.url }))
  if (block.block_type === 'file' && block.asset?.url) return h('a', { href: block.asset.url, target: '_blank', rel: 'noopener noreferrer', class: 'flex items-center gap-3 rounded-xl border border-line p-3 text-sm hover:border-brand/40' }, icon('file-down', 'size-5 text-brand'), h('span', { class: 'flex-1' }, payload.title || 'دریافت فایل آموزشی'), icon('external-link', 'size-4'))
  if (block.block_type === 'tool') {
    const tool = block.tool
    return tool ? h('div', { class: 'rounded-xl border border-brand/20 bg-brand/5 p-3' },
      h('b', { class: 'text-sm' }, tool.name),
      h('p', { class: 'mt-1 text-xs leading-6 text-muted' }, tool.description || 'ابزار اجرایی مرتبط با این درس'),
      h('a', { href: toolHref(tool.slug), class: 'mt-2 inline-flex items-center gap-1 text-xs font-bold text-brand' }, 'بازکردن ابزار', icon('arrow-left', 'size-3')),
      tool.education_url ? h('a', { href: tool.education_url, target: '_blank', rel: 'noopener noreferrer', class: 'mt-2 mr-3 inline-flex text-xs font-semibold text-muted underline underline-offset-4' }, 'آموزش این ابزار ↗') : null,
    ) : null
  }
  if (block.block_type === 'engagement') return engagementCard(payload.form_id)
  if (block.block_type === 'exercise') return h('div', { class: 'rounded-xl bg-panel p-3 text-sm' }, payload.title || 'تمرین', h('p', { class: 'mt-1 text-xs text-muted' }, payload.instructions || ''))
  if (block.block_type === 'checklist') return h('div', { class: 'rounded-xl bg-panel p-3 text-sm' }, payload.title || 'چک‌لیست')
  return null
}

function engagementCard(formId) {
  const host = h('div', { class: 'rounded-xl border border-brand/20 bg-brand/5 p-4 text-sm' }, loadingRow('در حال دریافت فرم…'))
  api.get('/engagement/forms/' + encodeURIComponent(formId)).then((form) => {
    host.innerHTML = ''
    host.append(renderEngagementForm(form))
  }).catch((error) => {
    host.innerHTML = ''
    host.append(alertBox('warning', error.message || 'فرم در دسترس نیست.'))
  })
  return host
}

function renderEngagementForm(form) {
  const controls = new Map()
  const questions = (form.questions || []).map((question) => {
    let control
    if (['single_choice', 'yes_no'].includes(question.question_type)) {
      control = h('div', { class: 'mt-2 space-y-2' }, ...(question.options || []).map((option) => {
        const radio = h('input', { type: 'radio', name: 'q-' + question.id, value: option.id, class: 'size-4 accent-blue-600' })
        return h('label', { class: 'flex items-center gap-2 rounded-lg bg-panel p-2 text-sm' }, radio, option.label)
      }))
    } else if (question.question_type === 'multiple_choice') {
      control = h('div', { class: 'mt-2 space-y-2' }, ...(question.options || []).map((option) => {
        const checkbox = h('input', { type: 'checkbox', value: option.id, class: 'size-4 accent-blue-600' })
        return h('label', { class: 'flex items-center gap-2 rounded-lg bg-panel p-2 text-sm' }, checkbox, option.label)
      }))
    } else if (question.question_type === 'rating') {
      control = h('select', { class: 'mt-2 h-10 w-full rounded-lg border border-line bg-panel px-3 text-sm' },
        h('option', { value: '' }, 'انتخاب امتیاز…'),
        ...[1,2,3,4,5].map((n) => h('option', { value: String(n) }, digits(n))),
      )
    } else {
      control = h(question.question_type === 'long_text' ? 'textarea' : 'input', { class: 'mt-2 w-full rounded-lg border border-line bg-panel p-3 text-sm', ...(question.question_type === 'long_text' ? { rows: '3' } : { type: 'text' }), placeholder: 'پاسخ شما…' })
    }
    controls.set(question.id, { question, control })
    return h('div', { class: 'rounded-xl border border-line p-3' },
      h('p', { class: 'text-sm font-bold' }, question.prompt, question.is_required ? h('span', { class: 'mr-1 text-danger' }, '*') : null),
      question.help_text ? h('p', { class: 'mt-1 text-xs text-muted' }, question.help_text) : null,
      control,
    )
  })
  const status = h('p', { class: 'text-xs text-muted' })
  return h('section', { class: 'space-y-3' },
    h('div', {}, h('h3', { class: 'text-base font-bold' }, form.title), form.description ? h('p', { class: 'mt-1 text-xs leading-6 text-muted' }, form.description) : null),
    ...questions,
    button('ثبت پاسخ‌ها', { onclick: async () => {
      const answers = []
      for (const [questionId, item] of controls) {
        const q = item.question
        const node = item.control
        let answer = { question_id: questionId }
        if (['single_choice', 'yes_no'].includes(q.question_type)) {
          const selected = node.querySelector('input:checked')
          answer.option_ids = selected ? [selected.value] : []
        } else if (q.question_type === 'multiple_choice') {
          answer.option_ids = [...node.querySelectorAll('input:checked')].map((el) => el.value)
        } else if (q.question_type === 'rating') answer.numeric_value = Number(node.value)
        else answer.text = node.value
        answers.push(answer)
      }
      try {
        const result = await api.post('/engagement/forms/' + form.id + '/submissions', { answers })
        status.textContent = result.score !== null && result.score !== undefined ? 'نمره شما: ' + digits(result.score) + ' از ' + digits(result.max_score) : 'پاسخ شما ثبت شد. از مشارکت شما سپاسگزاریم.'
        toast('پاسخ‌ها با موفقیت ثبت شد.')
      } catch (error) { status.textContent = error.message; toast(error.message, 'danger') }
    } }),
    status,
  )
}

async function loadDiscussion(lessonId, host) {
  try {
    const items = await api.get('/learning/lessons/' + lessonId + '/discussion')
    host.innerHTML = ''
    const questions = (items || []).filter((item) => !item.parent_id)
    if (!questions.length) host.append(emptyState('هنوز پرسشی ثبت نشده است', 'اولین پرسش را مطرح کنید.'))
    for (const question of questions) {
      const replies = items.filter((item) => item.parent_id === question.id)
      host.append(h('article', { class: 'rounded-xl border border-line bg-panel/60 p-4' },
        h('div', { class: 'flex flex-wrap items-center justify-between gap-2' }, h('b', { class: 'text-sm' }, question.author_name || 'کاربر همراه مالی'), h('small', { class: 'text-xs text-muted' }, dateLabel(question.created_at))),
        h('p', { class: 'mt-2 whitespace-pre-wrap text-sm leading-7' }, question.body),
        ...replies.map((reply) => h('div', { class: 'mt-3 mr-4 rounded-lg border-r-2 border-brand/40 bg-brand/5 p-3' },
          h('b', { class: 'text-xs' }, reply.author_name || 'کاربر همراه مالی'),
          h('p', { class: 'mt-1 whitespace-pre-wrap text-sm leading-7 text-muted' }, reply.body),
        )),
        h('div', { class: 'mt-3 flex gap-2' }, (() => {
          const input = h('input', { class: 'min-w-0 flex-1 rounded-lg border border-line bg-panel px-3 py-2 text-xs', placeholder: 'پاسخ کوتاه…' })
          return h('div', { class: 'flex w-full gap-2' }, input, button('پاسخ', { style: 'secondary', onclick: async () => {
            if (!input.value.trim()) return
            try { await api.post('/learning/lessons/' + lessonId + '/discussion', { parent_id: question.id, body: input.value.trim() }); await loadDiscussion(lessonId, host) }
            catch (error) { toast(error.message, 'danger') }
          } }))
        })()),
      ))
    }
  } catch (error) {
    host.innerHTML = ''
    host.append(alertBox('warning', 'دریافت گفت‌وگو ممکن نشد: ' + error.message))
  }
}

function toolHref(slug) {
  const routes = { 'cash-flow': '#/entry', 'cashflow': '#/entry', 'assets': '#/assets', 'asset-register': '#/assets', 'goals': '#/goals', 'reports': '#/reports' }
  return routes[slug] || '#/entry'
}

function renderError(message) {
  const root = page()
  root.innerHTML = ''
  root.append(h('div', { class: 'space-y-4' },
    alertBox('warning', message || 'محتوا در دسترس نیست.'),
    button('بازگشت به فهرست آموزش‌ها', { style: 'secondary', onclick: () => navigate('#/learn') }),
  ))
}
