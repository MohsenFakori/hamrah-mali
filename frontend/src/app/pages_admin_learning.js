// مدیریت مسیرها، جلسات، درس‌ها و اجزای اجرایی آموزش
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { mountAdminShell } from './admin-shell.js'
import { card, badge, button, field, input, select, alertBox, loadingRow, emptyState, modal, toast } from '../components/ui.js'

const faDigits = (value) => String(value).replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)])

const page = () => document.getElementById('page')
let access = null
let tools = []
let forms = []
let assets = []

async function prepareAdmin() {
  if (!localStorage.getItem('hm_token')) { navigate('#/admin/login'); return false }
  try {
    access = await api.get('/me/permissions')
    if (!access.is_admin || !access.permissions.includes('admin.learning.manage')) { navigate('#/admin/login'); return false }
    mountAdminShell(loadingRow('در حال دریافت داده‌های آموزش…'), access)
    return true
  } catch {
    navigate('#/admin/login')
    return false
  }
}

route('#/admin/learning', async () => {
  if (!(await prepareAdmin())) return
  await loadLearningAdmin()
})

async function loadLearningAdmin() {
  page().innerHTML = ''
  page().append(loadingRow('در حال دریافت مسیرها، ابزارها و فرم‌ها…'))
  try {
    const [paths, toolList, formList, assetList] = await Promise.all([
      api.get('/admin/learning/paths'),
      api.get('/admin/learning/tools'),
      api.get('/admin/engagement/forms'),
      api.get('/admin/learning/assets'),
    ])
    tools = toolList || []
    forms = formList || []
    assets = assetList || []
    renderPaths(paths || [])
  } catch (error) {
    page().innerHTML = ''
    page().append(alertBox('danger', error.message || 'دریافت اطلاعات آموزش ناموفق بود.'))
  }
}

function renderPaths(paths) {
  paths = (paths || []).filter((path) => path.status !== 'archived')
  const root = page()
  root.innerHTML = ''
  const createPath = button('ایجاد مسیر جدید', { onclick: () => pathEditor() })
  root.append(h('div', { class: 'space-y-4' },
    h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
      h('div', {}, h('h1', { class: 'text-xl font-black text-slate-900' }, 'مدیریت آموزش'), h('p', { class: 'mt-1 text-xs text-slate-500' }, 'مسیر اصلی و مجموعه‌های تکمیلی را بدون تغییر کد مدیریت کنید.')),
      h('div', { class: 'flex flex-wrap gap-2' },
        button('کتابخانه رسانه', { style: 'secondary', onclick: () => mediaLibrary() }),
        createPath,
      ),
    ),
    paths.length ? h('div', { class: 'space-y-4' }, ...paths.map((path) => pathCard(path))) : emptyState('هنوز مسیری ساخته نشده است', 'برای شروع، مسیر اصلی آموزش را ایجاد کنید.', createPath),
    h('div', { class: 'rounded-xl border border-blue-100 bg-blue-50 p-3 text-xs leading-6 text-blue-800' },
      'برای افزودن درس صفر، یک درس جدید در ماژول آغازین بسازید و ترتیب آن را قبل از درس‌های دیگر قرار دهید. مسیر اصلی فقط یک مورد می‌تواند باشد؛ مسیرهای دیگر آموزش تکمیلی هستند.',
    ),
  ))
}

async function mediaLibrary() {
  try { assets = await api.get('/admin/learning/assets') || [] }
  catch (error) { return toast(error.message, 'danger') }
  const url = input({ placeholder: 'https://cdn.example.com/video.mp4' })
  const mediaType = select({}, [
    { value: 'image', label: 'تصویر' },
    { value: 'audio', label: 'صوت' },
    { value: 'video', label: 'ویدئو' },
    { value: 'file', label: 'فایل' },
  ])
  const file = h('input', { type: 'file', class: 'mt-2 block w-full text-xs text-slate-600', accept: 'image/jpeg,image/png,image/webp,audio/mpeg,audio/mp4,audio/wav,audio/ogg,video/mp4,video/webm,application/pdf' })
  const host = h('div', { class: 'max-h-[55vh] space-y-3 overflow-y-auto' },
    h('div', { class: 'rounded-xl border border-slate-200 p-3' },
      h('b', { class: 'text-sm text-slate-800' }, 'بارگذاری مستقیم روی سرور'),
      h('p', { class: 'mt-1 text-[11px] text-slate-500' }, 'حداکثر ۱۰۰ مگابایت؛ فرمت‌های تصویر، صوت، ویدئو و PDF پشتیبانی می‌شوند.'),
      file,
      button('بارگذاری فایل', { style: 'secondary', onclick: async () => {
        if (!file.files?.[0]) return toast('ابتدا یک فایل انتخاب کنید.', 'warning')
        const data = new FormData()
        data.append('file', file.files[0])
        try {
          await api.upload('/admin/learning/assets/upload', data)
          toast('فایل بارگذاری شد.')
          document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
          mediaLibrary()
        } catch (error) { toast(error.message, 'danger') }
      } }),
    ),
    h('div', { class: 'rounded-xl border border-slate-200 p-3' },
      h('b', { class: 'text-sm text-slate-800' }, 'ثبت رسانه از سرویس خارجی'),
      field('آدرس HTTPS', url),
      field('نوع رسانه', mediaType),
      button('ثبت لینک', { style: 'secondary', onclick: async () => {
        try {
          await api.post('/admin/learning/assets/external', { url: url.value, media_type: mediaType.value })
          toast('رسانه خارجی ثبت شد.')
          document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
          mediaLibrary()
        } catch (error) { toast(error.message, 'danger') }
      } }),
    ),
    h('div', { class: 'border-t border-slate-100 pt-3' },
      h('b', { class: 'text-sm text-slate-800' }, 'رسانه‌های ثبت‌شده'),
      ...(assets.length ? assets.map((asset) => h('div', { class: 'mt-2 rounded-lg bg-slate-50 p-3 text-xs' },
        h('div', { class: 'flex items-center justify-between gap-2' }, h('b', {}, asset.media_type + ' · ' + asset.status), badge(asset.mime_type || 'external', 'muted')),
        h('p', { class: 'mt-1 break-all text-[10px] text-slate-500' }, 'شناسه: ' + asset.id),
        h('p', { class: 'mt-1 break-all text-[10px] text-slate-500' }, asset.storage_key),
      )) : [h('p', { class: 'mt-2 text-xs text-slate-400' }, 'هنوز رسانه‌ای ثبت نشده است.')]),
    ),
  )
  modal('کتابخانه رسانه', host)
}

function pathCard(path) {
  return h('section', { class: 'rounded-2xl border border-slate-200 bg-white p-4 shadow-sm' },
    h('div', { class: 'flex flex-wrap items-start justify-between gap-3' },
      h('div', {}, h('div', { class: 'flex items-center gap-2' }, h('h2', { class: 'text-base font-bold text-slate-900' }, path.title), Number(path.is_primary) === 1 ? badge('مسیر اصلی', 'success') : badge('تکمیلی', 'muted'), badge(path.status, path.status === 'published' ? 'success' : 'warning')),
        h('p', { class: 'mt-1 text-xs leading-6 text-slate-500' }, path.description || 'بدون توضیحات'),
      ),
      h('div', { class: 'flex flex-wrap gap-2' },
        button('ویرایش مسیر', { style: 'secondary', onclick: () => pathEditor(path) }),
        button('افزودن بخش', { style: 'secondary', onclick: () => moduleEditor(path) }),
        button('حذف مسیر', { style: 'danger', onclick: () => archivePath(path) }),
      ),
    ),
    h('div', { class: 'mt-4 space-y-3' },
      ...(path.modules || []).filter((module) => module.status !== 'archived').map((module) => h('div', { class: 'rounded-xl border border-slate-100 bg-slate-50 p-3' },
        h('div', { class: 'flex flex-wrap items-center justify-between gap-2' },
          h('div', {}, h('b', { class: 'text-sm text-slate-800' }, module.title), h('span', { class: 'mr-2 text-[10px] text-slate-500' }, module.status)),
          h('div', { class: 'flex gap-2' },
            button('افزودن درس', { style: 'secondary', onclick: () => lessonEditor(module) }),
            button('ویرایش بخش', { style: 'ghost', onclick: () => moduleEditor(path, module) }),
            button('حذف بخش', { style: 'danger', onclick: () => archiveModule(path, module) }),
          ),
        ),
        (module.lessons || []).filter((lesson) => lesson.status !== 'archived').length ? h('div', { class: 'mt-3 space-y-2' }, ...module.lessons.filter((lesson) => lesson.status !== 'archived').map((lesson) => h('div', { class: 'flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white p-3' },
          h('div', {}, h('b', { class: 'text-xs text-slate-800' }, lesson.title), h('p', { class: 'mt-1 text-[10px] text-slate-500' }, lesson.status + ' · ترتیب ' + lesson.sort_order + ' · نسخه ' + lesson.version)),
          h('div', { class: 'flex gap-2' }, badge(lesson.status === 'published' ? 'منتشر' : 'پیش‌نویس', lesson.status === 'published' ? 'success' : 'warning'), button('ویرایش درس', { style: 'secondary', onclick: () => lessonEditor(module, lesson) }), button('حذف درس', { style: 'danger', onclick: () => archiveLesson(lesson) })),
        ))) : h('p', { class: 'mt-3 text-xs text-slate-400' }, 'هنوز درسی در این بخش وجود ندارد.'),
      )),
    ),
  )
}


async function archivePath(path) {
  if (!confirm('مسیر «' + path.title + '» از فهرست فعال خارج شود؟ این عملیات حذف دائمی نیست و مسیر به بایگانی منتقل می‌شود.')) return
  try {
    await api.post('/admin/learning/paths', {
      id: path.id, title: path.title, description: path.description || '',
      status: 'archived', sort_order: Number(path.sort_order) || 0, is_primary: false,
    })
    toast('مسیر به بایگانی منتقل شد.')
    await loadLearningAdmin()
  } catch (error) { toast(error.message, 'danger') }
}

async function archiveModule(path, module) {
  if (!confirm('بخش «' + module.title + '» از فهرست فعال خارج شود؟ درس‌های آن نیز همراه بخش پنهان می‌شوند؛ اطلاعات حذف دائمی نمی‌شود.')) return
  try {
    await api.post('/admin/learning/modules', {
      id: module.id, learning_path_id: path.id, title: module.title,
      description: module.description || '', status: 'archived',
      sort_order: Number(module.sort_order) || 0,
    })
    toast('بخش به بایگانی منتقل شد.')
    await loadLearningAdmin()
  } catch (error) { toast(error.message, 'danger') }
}

async function archiveLesson(lesson) {
  if (!confirm('درس «' + lesson.title + '» بایگانی شود؟ این درس از فهرست فعال و مسیر یادگیری کاربران خارج می‌شود؛ سوابق و پاسخ‌های قبلی حفظ می‌شوند.')) return
  try {
    await api.post('/admin/learning/lessons/' + lesson.id + '/archive', {})
    toast('درس به بایگانی منتقل شد.')
    await loadLearningAdmin()
  } catch (error) { toast(error.message, 'danger') }
}

function pathEditor(path = null) {
  const title = input({ placeholder: 'عنوان مسیر', value: path?.title || '' })
  const description = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-800', rows: '3', placeholder: 'توضیح مسیر' }, path?.description || '')
  const status = select({}, [{ value: 'draft', label: 'پیش‌نویس' }, { value: 'published', label: 'منتشرشده' }, { value: 'archived', label: 'بایگانی' }])
  status.value = path?.status || 'draft'
  const primary = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(path?.is_primary)) })
  const order = input({ type: 'number', value: String(path?.sort_order ?? 0) })
  const body = h('div', { class: 'space-y-3' },
    field('عنوان مسیر', title), field('توضیحات', description), field('وضعیت', status), field('ترتیب نمایش', order),
    h('label', { class: 'flex items-center text-sm text-slate-700' }, primary, 'این مسیر، مسیر اصلی آموزش باشد'),
    h('p', { class: 'text-xs leading-5 text-slate-500' }, 'با اصلی‌کردن این مسیر، مسیر اصلی قبلی به مجموعه تکمیلی تبدیل می‌شود.'),
  )
  modal(path ? 'ویرایش مسیر' : 'ایجاد مسیر', body)
  body.append(button('ذخیره مسیر', { onclick: async () => {
    try {
      await api.post('/admin/learning/paths', { id: path?.id, title: title.value, description: description.value, status: status.value, sort_order: Number(order.value) || 0, is_primary: primary.checked })
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('مسیر ذخیره شد.')
      await loadLearningAdmin()
    } catch (error) { toast(error.message, 'danger') }
  } }))
}

function moduleEditor(path, module = null) {
  const title = input({ placeholder: 'عنوان بخش', value: module?.title || '' })
  const description = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-800', rows: '2', placeholder: 'توضیح بخش' }, module?.description || '')
  const status = select({}, [{ value: 'draft', label: 'پیش‌نویس' }, { value: 'published', label: 'منتشرشده' }, { value: 'archived', label: 'بایگانی' }])
  status.value = module?.status || 'draft'
  const order = input({ type: 'number', value: String(module?.sort_order ?? ((path.modules || []).length + 1)) })
  const body = h('div', { class: 'space-y-3' }, field('عنوان بخش', title), field('توضیحات', description), field('وضعیت', status), field('ترتیب', order))
  modal(module ? 'ویرایش بخش' : 'افزودن بخش', body)
  body.append(button('ذخیره بخش', { onclick: async () => {
    try {
      await api.post('/admin/learning/modules', { id: module?.id, learning_path_id: path.id, title: title.value, description: description.value, status: status.value, sort_order: Number(order.value) || 0 })
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('بخش ذخیره شد.')
      await loadLearningAdmin()
    } catch (error) { toast(error.message, 'danger') }
  } }))
}

const BLOCK_OPTIONS = [
  ['heading', 'عنوان'],
  ['paragraph', 'پاراگراف'],
  ['rich_text', 'متن چندخطی'],
  ['bullet_list', 'فهرست نشانه‌دار'],
  ['ordered_list', 'فهرست شماره‌دار'],
  ['link', 'پیوند'],
  ['table', 'جدول'],
  ['quote', 'نقل‌قول'],
  ['callout', 'کادر نکته'],
  ['image', 'تصویر'],
  ['audio', 'فایل صوتی'],
  ['video', 'ویدئو'],
  ['file', 'فایل دانلودی'],
  ['tool', 'ابزار مالی'],
  ['engagement', 'آزمون / نظرسنجی'],
  ['exercise', 'تمرین موجود'],
  ['checklist', 'چک‌لیست موجود'],
]

function createBlockEditor(initial = [], lessonDetail = null) {
  const models = (initial || []).map((block) => ({ id: block.id, block_type: block.block_type, payload: { ...(block.payload || {}) }, read: null }))
  const host = h('div', { class: 'space-y-2' })
  const addType = select({}, BLOCK_OPTIONS.map(([value, label]) => ({ value, label })))
  const syncModels = () => models.forEach((model) => {
    if (!model.read) return
    const current = model.read()
    model.block_type = current.block_type
    model.payload = current.payload
  })
  const render = () => {
    host.innerHTML = ''
    models.forEach((model, index) => {
      const typeSelect = select({}, BLOCK_OPTIONS.map(([value, label]) => ({ value, label })))
      typeSelect.value = model.block_type
      const editor = h('div', { class: 'mt-2 space-y-2' })
      let readPayload = () => ({})
      const payload = model.payload || {}
      const textArea = (value, placeholder = 'محتوا را بنویسید…', rows = 3) => h('textarea', { class: 'w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800', rows: String(rows), placeholder }, value || '')
      if (['heading', 'paragraph', 'quote', 'rich_text', 'callout'].includes(model.block_type)) {
        const key = ['rich_text', 'callout'].includes(model.block_type) ? 'content' : 'text'
        const text = textArea(payload[key], model.block_type === 'heading' ? 'عنوان بخش' : 'متن محتوا', model.block_type === 'heading' ? 2 : 4)
        if (model.block_type === 'rich_text') {
          const wrap = (prefix, suffix = prefix) => {
            const start = text.selectionStart
            const end = text.selectionEnd
            const selected = text.value.slice(start, end) || 'متن'
            text.setRangeText(prefix + selected + suffix, start, end, 'select')
            text.focus()
          }
          editor.append(
            h('div', { class: 'flex flex-wrap gap-1' },
              button('B', { style: 'secondary', onclick: () => wrap('**'), tooltip: 'ضخیم' }),
              button('I', { style: 'secondary', onclick: () => wrap('*'), tooltip: 'ایتالیک' }),
              button('S', { style: 'secondary', onclick: () => wrap('~~'), tooltip: 'خط‌خورده' }),
              button('پیوند', { style: 'secondary', onclick: () => wrap('[', '](https://example.com)') }),
            ),
            field('متن و قالب‌بندی', text),
            h('p', { class: 'text-[10px] leading-5 text-slate-500' }, 'برای قالب‌بندی از دکمه‌ها استفاده کن. HTML خام پذیرفته نمی‌شود؛ پیوندهای درون‌متنی فقط با HTTPS نمایش داده می‌شوند.'),
          )
        } else {
          editor.append(field('محتوا', text))
        }
        readPayload = () => ({ [key]: text.value })
      } else if (['bullet_list', 'ordered_list'].includes(model.block_type)) {
        const items = textArea((payload.items || []).join('\n'), 'هر مورد را در یک خط بنویسید', 5)
        editor.append(field('موارد فهرست', items))
        readPayload = () => ({ items: items.value.split('\n').map((x) => x.trim()).filter(Boolean) })
      } else if (model.block_type === 'link') {
        const text = input({ placeholder: 'متن پیوند', value: payload.text || '' })
        const url = input({ placeholder: 'https://… یا مسیر داخلی', value: payload.url || '' })
        editor.append(field('متن پیوند', text), field('آدرس', url))
        readPayload = () => ({ text: text.value, url: url.value })
      } else if (model.block_type === 'table') {
        const headers = payload.headers || ['ستون ۱', 'ستون ۲']
        const rows = payload.rows || [['', '']]
        const tableData = textArea([headers.join(' | '), ...rows.map((row) => row.join(' | '))].join('\n'), 'ردیف اول سرستون‌هاست؛ ردیف‌های بعدی را با | جدا کنید.', 6)
        editor.append(
          field('جدول (هر ردیف یک خط؛ ستون‌ها با | جدا شوند)', tableData),
          h('p', { class: 'text-[10px] leading-5 text-slate-500' }, 'نمونه:\nماه | درآمد | هزینه\nمهر | ۲۰ | ۱۵\nآبان | ۲۲ | ۱۷'),
        )
        readPayload = () => {
          const lines = tableData.value.split(/\r?\n/).map((line) => line.trim()).filter(Boolean)
          if (!lines.length) throw new Error('برای جدول حداقل یک ردیف سرستون وارد کنید.')
          const parseRow = (line) => line.split('|').map((cell) => cell.trim())
          return { headers: parseRow(lines[0]), rows: lines.slice(1).map(parseRow) }
        }
      } else if (['image', 'audio', 'video', 'file'].includes(model.block_type)) {
        const asset = select({}, [{ value: '', label: 'انتخاب رسانه…' }, ...assets.filter((x) => x.media_type === model.block_type || (model.block_type === 'file' && x.media_type === 'file')).map((x) => ({ value: x.id, label: (x.mime_type || x.media_type) + ' · ' + x.id.slice(0, 8) }))])
        asset.value = payload.asset_id || ''
        const title = input({ placeholder: 'عنوان / توضیح رسانه', value: payload.title || payload.caption || '' })
        editor.append(field('رسانه', asset), field('عنوان یا توضیح', title))
        readPayload = () => ({ asset_id: asset.value, title: title.value, caption: title.value, alt: title.value })
      } else if (model.block_type === 'tool') {
        const tool = select({}, [{ value: '', label: 'انتخاب ابزار…' }, ...tools.map((x) => ({ value: x.id, label: x.name }))])
        tool.value = payload.tool_id || ''
        editor.append(field('ابزار مالی', tool))
        readPayload = () => ({ tool_id: tool.value })
      } else if (model.block_type === 'engagement') {
        const form = select({}, [{ value: '', label: 'انتخاب فرم منتشرشده…' }, ...forms.filter((x) => x.status === 'published').map((x) => ({ value: x.id, label: x.title }))])
        form.value = payload.form_id || ''
        editor.append(field('فرم تعاملی', form))
        readPayload = () => ({ form_id: form.value })
      } else if (model.block_type === 'exercise') {
        const exercise = select({}, [{ value: '', label: 'انتخاب تمرین…' }, ...(lessonDetail?.exercises || []).map((x) => ({ value: x.id, label: x.title }))])
        exercise.value = payload.exercise_id || ''
        editor.append(field('تمرین', exercise))
        readPayload = () => ({ exercise_id: exercise.value })
      } else if (model.block_type === 'checklist') {
        const checklist = select({}, [{ value: '', label: 'انتخاب چک‌لیست…' }, ...(lessonDetail?.checklists || []).map((x) => ({ value: x.id, label: x.title }))])
        checklist.value = payload.checklist_id || ''
        editor.append(field('چک‌لیست', checklist))
        readPayload = () => ({ checklist_id: checklist.value })
      }
      model.read = () => ({ ...(model.id ? { id: model.id } : {}), block_type: typeSelect.value, payload: readPayload() })
      typeSelect.addEventListener('change', () => { syncModels(); model.block_type = typeSelect.value; model.payload = {}; render() })
      const controls = h('div', { class: 'flex items-center gap-1' },
        button('↑', { style: 'ghost', disabled: index === 0, onclick: () => { [models[index - 1], models[index]] = [models[index], models[index - 1]]; render() } }),
        button('↓', { style: 'ghost', disabled: index === models.length - 1, onclick: () => { [models[index + 1], models[index]] = [models[index], models[index + 1]]; render() } }),
        button('حذف', { style: 'ghost', onclick: () => { models.splice(index, 1); render() } }),
      )
      host.append(h('article', { class: 'rounded-xl border border-slate-200 bg-slate-50 p-3' },
        h('div', { class: 'flex flex-wrap items-center justify-between gap-2' }, h('b', { class: 'text-xs text-slate-800' }, 'بلوک ' + faDigits(String(index + 1))), controls),
        field('نوع بلوک', typeSelect),
        editor,
      ))
    })
  }
  const addButton = button('افزودن بلوک', { style: 'secondary', onclick: () => {
    syncModels()
    models.push({ block_type: addType.value, payload: {}, read: null })
    render()
  } })
  render()
  return { host, controls: h('div', { class: 'mb-2 flex gap-2' }, addType, addButton), getBlocks: () => models.map((model) => model.read()) }
}

function createExerciseEditor(initial = []) {
  const models = (initial || []).map((item) => ({ ...item }))
  const host = h('div', { class: 'space-y-2' })
  const syncModels = () => models.forEach((model) => {
    if (model.read) Object.assign(model, model.read())
  })
  const render = () => {
    host.innerHTML = ''
    models.forEach((model, index) => {
      const title = input({ placeholder: 'عنوان تمرین', value: model.title || '' })
      const instructions = h('textarea', { class: 'w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800', rows: '3', placeholder: 'شرح و دستور انجام تمرین' }, model.instructions || '')
      const type = select({}, [
        { value: 'reflection', label: 'تأمل و پاسخ تشریحی' },
        { value: 'action', label: 'اقدام عملی' },
        { value: 'practice', label: 'تمرین مهارتی' },
      ])
      type.value = model.exercise_type || 'reflection'
      const status = select({}, [
        { value: 'active', label: 'فعال' },
        { value: 'draft', label: 'پیش‌نویس' },
        { value: 'archived', label: 'بایگانی' },
      ])
      status.value = model.status || 'active'
      const required = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(model.is_required)) })
      model.read = () => ({ ...(model.id ? { id: model.id } : {}), title: title.value, instructions: instructions.value, exercise_type: type.value, completion_rule: model.completion_rule || 'manual', status: status.value, is_required: required.checked })
      host.append(h('article', { class: 'rounded-xl border border-slate-200 bg-slate-50 p-3' },
        h('div', { class: 'mb-2 flex items-center justify-between gap-2' }, h('b', { class: 'text-xs text-slate-800' }, 'تمرین ' + faDigits(String(index + 1))), button('حذف', { style: 'ghost', onclick: () => { syncModels(); models.splice(index, 1); render() } })),
        field('عنوان تمرین', title), field('دستور انجام', instructions),
        h('div', { class: 'grid grid-cols-2 gap-2' }, field('نوع تمرین', type), field('وضعیت', status)),
        h('label', { class: 'flex items-center text-xs text-slate-700' }, required, 'ارسال این تمرین برای بازشدن درس بعدی ضروری باشد'),
      ))
    })
  }
  render()
  return {
    host,
    add: button('افزودن تمرین', { style: 'secondary', onclick: () => { syncModels(); models.push({ title: '', instructions: '', exercise_type: 'reflection', status: 'active', is_required: false }); render() } }),
    getExercises: () => models.map((model) => model.read()),
  }
}

function createChecklistEditor(initial = []) {
  const models = (initial || []).map((item) => ({ ...item, items: (item.items || []).map((entry) => ({ ...entry })) }))
  const host = h('div', { class: 'space-y-2' })
  const syncModels = () => models.forEach((model) => {
    if (model.read) Object.assign(model, model.read())
  })
  const syncItems = (model) => model.items.forEach((item) => {
    if (item.read) Object.assign(item, item.read())
  })
  const render = () => {
    host.innerHTML = ''
    models.forEach((model, index) => {
      const title = input({ placeholder: 'عنوان چک‌لیست', value: model.title || '' })
      const description = h('textarea', { class: 'w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800', rows: '2', placeholder: 'توضیح چک‌لیست' }, model.description || '')
      const required = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(model.is_required)) })
      const itemsHost = h('div', { class: 'mt-2 space-y-2' })
      const renderItems = () => {
        itemsHost.innerHTML = ''
        model.items.forEach((item, itemIndex) => {
          const label = input({ placeholder: 'شرح اقدام', value: item.label || '' })
          const itemRequired = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(item.required)) })
          item.read = () => ({ label: label.value, required: itemRequired.checked })
          itemsHost.append(h('div', { class: 'flex flex-wrap items-center gap-2 rounded-lg bg-white p-2' },
            h('span', { class: 'text-[10px] text-slate-400' }, faDigits(String(itemIndex + 1))),
            h('div', { class: 'min-w-[140px] flex-1' }, label),
            h('label', { class: 'flex items-center text-[10px] text-slate-600' }, itemRequired, 'ضروری'),
            button('×', { style: 'ghost', onclick: () => { syncItems(model); model.items.splice(itemIndex, 1); renderItems() } }),
          ))
        })
      }
      renderItems()
      model.read = () => ({ ...(model.id ? { id: model.id } : {}), title: title.value, description: description.value, is_required: required.checked, items: model.items.map((item) => item.read()) })
      host.append(h('article', { class: 'rounded-xl border border-slate-200 bg-slate-50 p-3' },
        h('div', { class: 'mb-2 flex items-center justify-between gap-2' }, h('b', { class: 'text-xs text-slate-800' }, 'چک‌لیست ' + faDigits(String(index + 1))), button('حذف', { style: 'ghost', onclick: () => { syncModels(); models.splice(index, 1); render() } })),
        field('عنوان چک‌لیست', title), field('توضیح', description),
        h('label', { class: 'flex items-center text-xs text-slate-700' }, required, 'تکمیل این چک‌لیست برای بازشدن درس بعدی ضروری باشد'),
        h('div', { class: 'mt-3 border-t border-slate-200 pt-2' }, h('div', { class: 'mb-2 flex items-center justify-between' }, h('b', { class: 'text-xs text-slate-700' }, 'موارد چک‌لیست'), button('افزودن مورد', { style: 'secondary', onclick: () => { syncItems(model); model.items.push({ label: '', required: true }); renderItems() } })), itemsHost),
      ))
    })
  }
  render()
  return {
    host,
    add: button('افزودن چک‌لیست', { style: 'secondary', onclick: () => { syncModels(); models.push({ title: '', description: '', is_required: false, items: [{ label: '', required: true }] }); render() } }),
    getChecklists: () => models.map((model) => model.read()),
  }
}

async function lessonEditor(module, lesson = null) {
  let detail = null
  if (lesson) {
    try { detail = await api.get('/admin/learning/lessons/' + lesson.id) }
    catch (error) { return toast(error.message, 'danger') }
  }
  const title = input({ placeholder: 'عنوان درس', value: lesson?.title || '' })
  const summary = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-800', rows: '3', placeholder: 'خلاصه و توضیح درس' }, detail?.summary || '')
  const status = select({}, [{ value: 'draft', label: 'پیش‌نویس' }, { value: 'published', label: 'انتشار فوری' }, { value: 'scheduled', label: 'زمان‌بندی انتشار' }, { value: 'archived', label: 'بایگانی' }])
  status.value = lesson?.status || 'draft'
  const order = input({ type: 'number', value: String(lesson?.sort_order ?? ((module.lessons || []).length + 1)) })
  const duration = input({ type: 'number', value: String(lesson?.duration_estimate || 15) })
  const releaseAt = input({ type: 'datetime-local', value: detail?.release_at ? new Date(detail.release_at).toISOString().slice(0, 16) : '' })
  const blockEditor = createBlockEditor(detail?.blocks || [], detail)
  const blockHelp = h('p', { class: 'text-[11px] leading-5 text-slate-500' }, 'بلوک‌ها را اضافه و جابه‌جا کنید. عنوان، پاراگراف، فهرست، پیوند، جدول، نکته و رسانه در دسترس هستند. شناسه بلوک‌های موجود برای حفظ تاریخچه ثابت می‌ماند.')
  const exerciseEditor = createExerciseEditor(detail?.exercises || [])
  const checklistEditor = createChecklistEditor(detail?.checklists || [])
  const toolRows = tools.map((tool) => {
    const existing = (detail?.tools || []).find((item) => item.tool_id === tool.id)
    const enabled = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(existing) })
    const required = h('input', { type: 'checkbox', class: 'ml-2', checked: existing?.relationship_type === 'required' })
    const check = select({}, [
      { value: 'tool_run', label: 'اجرای ابزار' },
      { value: 'assets_registered', label: 'ثبت حداقل یک دارایی' },
      { value: 'income_registered', label: 'ثبت درآمد ماهیانه' },
      { value: 'expenses_registered', label: 'ثبت مخارج ماهیانه' },
      { value: 'cashflow_registered', label: 'ثبت جریان نقدی' },
    ])
    check.value = existing?.completion_check || 'tool_run'
    return { tool, enabled, required, check, row: h('div', { class: 'flex flex-wrap items-center gap-2 rounded-lg border border-slate-100 p-2 text-xs' }, enabled, h('span', { class: 'min-w-[130px] flex-1' }, tool.name), required, h('span', {}, 'ضروری'), check) }
  })
  const formRows = forms.filter((form) => form.status === 'published').map((form) => {
    const existing = (detail?.engagements || []).find((item) => item.id === form.id)
    const enabled = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(existing) })
    const required = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(existing?.is_required)) })
    const minScore = input({ type: 'number', min: '0', max: '100', placeholder: 'حدنصاب٪', value: String(existing?.minimum_score ?? '') })
    return { form, enabled, required, minScore, row: h('div', { class: 'flex flex-wrap items-center gap-2 rounded-lg border border-slate-100 p-2 text-xs' }, enabled, h('span', { class: 'min-w-[130px] flex-1' }, form.title), required, h('span', {}, 'ضروری'), minScore) }
  })
  const body = h('div', { class: 'max-h-[70vh] space-y-3 overflow-y-auto pr-1' },
    field('عنوان درس', title), field('خلاصه درس', summary), field('وضعیت', status),
    h('div', { class: 'grid grid-cols-2 gap-3' }, field('ترتیب در بخش', order), field('مدت تقریبی (دقیقه)', duration)),
    field('زمان انتشار (برای زمان‌بندی)', releaseAt),
    h('div', { class: 'border-t border-slate-100 pt-3' }, h('b', { class: 'text-sm text-slate-800' }, 'محتوای بلوکی'), blockHelp, blockEditor.controls, blockEditor.host),
    h('div', { class: 'border-t border-slate-100 pt-3' }, h('div', { class: 'mb-2 flex items-center justify-between' }, h('b', { class: 'text-sm text-slate-800' }, 'تمرین‌ها'), exerciseEditor.add), exerciseEditor.host),
    h('div', { class: 'border-t border-slate-100 pt-3' }, h('div', { class: 'mb-2 flex items-center justify-between' }, h('b', { class: 'text-sm text-slate-800' }, 'چک‌لیست‌ها'), checklistEditor.add), checklistEditor.host),
    h('div', { class: 'border-t border-slate-100 pt-3' }, h('b', { class: 'text-sm text-slate-800' }, 'ابزارهای مالی متصل'), h('p', { class: 'my-2 text-[11px] text-slate-500' }, 'ابزارهای ضروری، شرط بازشدن درس بعدی خواهند بود.'), ...(toolRows.length ? toolRows.map((x) => x.row) : [h('p', { class: 'text-xs text-slate-400' }, 'ابزار فعالی تعریف نشده است.')])),
    h('div', { class: 'border-t border-slate-100 pt-3' }, h('b', { class: 'text-sm text-slate-800' }, 'آزمون‌ها و نظرسنجی‌های متصل'), h('p', { class: 'my-2 text-[11px] text-slate-500' }, 'فرم‌های ضروری، شرط عبور به درس بعدی هستند.'), ...(formRows.length ? formRows.map((x) => x.row) : [h('p', { class: 'text-xs text-slate-400' }, 'فرم منتشرشده‌ای وجود ندارد. ابتدا از بخش آزمون و نظرسنجی فرم بسازید.')])),
  )
  if (lesson) {
    body.prepend(button('مشاهده تاریخچه نسخه‌های منتشرشده', { style: 'secondary', onclick: async () => {
      try {
        const revisions = await api.get('/admin/learning/lessons/' + lesson.id + '/revisions')
        const host = h('div', { class: 'max-h-[60vh] space-y-2 overflow-y-auto' })
        const renderList = () => {
          host.innerHTML = ''
          if (!revisions.length) {
            host.append(emptyState('هنوز نسخه منتشرشده‌ای ثبت نشده است', 'پس از انتشار درس، snapshot هر نسخه در این بخش نگهداری می‌شود.'))
            return
          }
          revisions.forEach((revision) => host.append(h('div', { class: 'flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 p-3' },
            h('div', {}, h('b', { class: 'text-sm text-slate-800' }, 'نسخه ' + revision.version), h('p', { class: 'mt-1 text-[10px] text-slate-500' }, revision.created_at), h('p', { class: 'mt-1 text-xs text-slate-600' }, revision.title)),
            button('مشاهده محتوا', { style: 'secondary', onclick: async () => {
              try {
                const detail = await api.get('/admin/learning/lessons/' + lesson.id + '/revisions/' + revision.id)
                const snapshot = detail.content_snapshot || {}
                const blocks = snapshot.blocks || []
                const preview = h('div', { class: 'max-h-[60vh] space-y-3 overflow-y-auto' },
                  h('div', { class: 'rounded-xl bg-slate-50 p-3' }, h('b', { class: 'text-sm text-slate-900' }, detail.title), h('p', { class: 'mt-2 text-xs leading-6 text-slate-600' }, detail.summary || 'بدون خلاصه')),
                  h('p', { class: 'text-[11px] text-slate-500' }, 'نسخه ' + detail.version + ' · ' + detail.created_at),
                  h('div', { class: 'space-y-2' }, ...(blocks.length ? blocks.map((block, index) => {
                    const payload = block.payload || {}
                    const excerpt = payload.text || payload.content || payload.title || (payload.items || []).join('، ') || payload.caption || 'بلوک رسانه‌ای یا تعاملی'
                    return h('div', { class: 'rounded-lg border border-slate-200 p-3' }, h('b', { class: 'text-[11px] text-slate-700' }, (index + 1) + '. ' + block.block_type), h('p', { class: 'mt-1 whitespace-pre-wrap text-xs leading-6 text-slate-600' }, String(excerpt).slice(0, 500)))
                  }) : [emptyState('این نسخه بلوک محتوایی ندارد', '')])),
                  h('p', { class: 'text-[10px] text-slate-500' }, 'تمرین‌ها: ' + ((snapshot.exercises || []).length) + ' · چک‌لیست‌ها: ' + ((snapshot.checklists || []).length) + ' · ابزارها: ' + ((snapshot.tools || []).length) + ' · فرم‌ها: ' + ((snapshot.engagements || []).length)),
                  button('بازگشت به فهرست نسخه‌ها', { style: 'secondary', onclick: renderList }),
                )
                host.innerHTML = ''
                host.append(preview)
              } catch (error) { toast(error.message, 'danger') }
            } }),
          )))
        }
        modal('تاریخچه نسخه‌های درس', host)
        renderList()
      } catch (error) { toast(error.message, 'danger') }
    } }))
  }
  modal(lesson ? 'ویرایش درس' : 'افزودن درس', body)
  body.append(button('ذخیره تغییرات', { onclick: async () => {
    try {
      let saved = await api.post('/admin/learning/lessons', { id: lesson?.id, module_id: module.id, title: title.value, summary: summary.value, status: status.value, sort_order: Number(order.value) || 0, duration_estimate: Number(duration.value) || null, release_at: releaseAt.value ? new Date(releaseAt.value).toISOString() : null })
      const lessonId = saved.id
      const parsedBlocks = blockEditor.getBlocks()
      await api.post('/admin/learning/lessons/' + lessonId + '/blocks', { blocks: parsedBlocks })
      await api.post('/admin/learning/lessons/' + lessonId + '/exercises', { exercises: exerciseEditor.getExercises() })
      await api.post('/admin/learning/lessons/' + lessonId + '/checklists', { checklists: checklistEditor.getChecklists() })
      await api.post('/admin/learning/lessons/' + lessonId + '/tools', { tools: toolRows.filter((x) => x.enabled.checked).map((x) => ({ tool_id: x.tool.id, is_required: x.required.checked, completion_check: x.check.value })) })
      await api.post('/admin/learning/lessons/' + lessonId + '/engagements', { forms: formRows.filter((x) => x.enabled.checked).map((x) => ({ form_id: x.form.id, is_required: x.required.checked, minimum_score: x.minScore.value === '' ? null : Number(x.minScore.value) })) })
      if (['published', 'scheduled'].includes(status.value)) await api.post('/admin/learning/lessons/' + lessonId + '/publish', {})
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('درس و تنظیمات آن ذخیره شد.')
      await loadLearningAdmin()
    } catch (error) { toast(error.message, 'danger') }
  } }))
  if (lesson) body.append(button('مشاهده پاسخ تمرین‌ها', { style: 'secondary', onclick: async () => {
    try {
      const submissions = await api.get('/admin/learning/lessons/' + lesson.id + '/submissions')
      const host = h('div', { class: 'max-h-[65vh] space-y-3 overflow-y-auto' })
      if (!submissions.length) host.append(emptyState('هنوز پاسخی ثبت نشده است', 'پس از ارسال تمرین توسط کاربران، پاسخ‌ها در این بخش نمایش داده می‌شوند.'))
      for (const submission of submissions) {
        const responseText = submission.response_data?.text || JSON.stringify(submission.response_data || {}, null, 2)
        const feedback = h('textarea', { class: 'mt-2 w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800', rows: '3', placeholder: 'بازخورد مدیر برای کاربر' }, submission.result_data?.feedback || '')
        host.append(h('article', { class: 'rounded-xl border border-slate-200 p-3' },
          h('div', { class: 'flex flex-wrap items-center justify-between gap-2' }, h('b', { class: 'text-sm text-slate-800' }, submission.display_name || submission.mobile), badge(submission.status === 'reviewed' ? 'بررسی‌شده' : 'در انتظار بررسی', submission.status === 'reviewed' ? 'success' : 'warning')),
          h('p', { class: 'mt-1 text-xs text-slate-500' }, submission.exercise_title + ' · ' + submission.submitted_at),
          h('pre', { class: 'mt-2 whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-xs leading-6 text-slate-700' }, responseText),
          field('بازخورد', feedback),
          button('ثبت بازخورد و بررسی', { style: 'secondary', onclick: async () => {
            try { await api.post('/admin/learning/exercise-submissions/' + submission.id + '/review', { result: { feedback: feedback.value } }); toast('بازخورد ثبت شد.') }
            catch (error) { toast(error.message, 'danger') }
          } }),
        ))
      }
      modal('پاسخ‌های تمرین', host)
    } catch (error) { toast(error.message, 'danger') }
  } }))
  if (lesson) body.append(button('انتشار نسخه فعلی', { style: 'secondary', onclick: async () => {
    try {
      await api.post('/admin/learning/lessons/' + lesson.id + '/publish', {})
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('درس منتشر شد.')
      await loadLearningAdmin()
    } catch (error) { toast(error.message, 'danger') }
  } }))
}
