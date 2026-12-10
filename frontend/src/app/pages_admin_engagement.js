// مدیریت فرم‌های تعاملی مشترک: آزمون، نظرسنجی، ارزیابی و بازخورد
import { h, icon } from '../lib/dom.js'
import { route, navigate } from './router.js'
import { api } from '../lib/api.js'
import { mountAdminShell } from './admin-shell.js'
import { faDigits } from '../lib/fmt.js'
import { card, badge, button, field, input, select, alertBox, loadingRow, emptyState, modal, toast } from '../components/ui.js'

const page = () => document.getElementById('page')
let access = null

async function prepareAdmin() {
  if (!localStorage.getItem('hm_token')) { navigate('#/admin/login'); return false }
  try {
    access = await api.get('/me/permissions')
    if (!access.is_admin || !access.permissions.includes('admin.learning.manage')) { navigate('#/admin/login'); return false }
    mountAdminShell(loadingRow('در حال دریافت فرم‌های تعاملی…'), access)
    return true
  } catch {
    navigate('#/admin/login')
    return false
  }
}

route('#/admin/engagement', async () => {
  if (!(await prepareAdmin())) return
  await loadForms()
})

async function loadForms() {
  page().innerHTML = ''
  page().append(loadingRow())
  try {
    const forms = await api.get('/admin/engagement/forms')
    renderForms(forms || [])
  } catch (error) {
    page().innerHTML = ''
    page().append(alertBox('danger', error.message))
  }
}

function renderForms(forms) {
  const root = page()
  root.innerHTML = ''
  const create = button('ساخت فرم جدید', { onclick: () => formEditor() })
  root.append(h('div', { class: 'space-y-4' },
    h('div', { class: 'flex flex-wrap items-center justify-between gap-3' },
      h('div', {}, h('h1', { class: 'text-xl font-black text-slate-900' }, 'آزمون و نظرسنجی'), h('p', { class: 'mt-1 text-xs text-slate-500' }, 'فرم‌ها مستقل از محل نمایش ساخته می‌شوند و می‌توانند به درس یا اعلان متصل شوند.')),
      create,
    ),
    forms.length ? h('div', { class: 'grid gap-3 md:grid-cols-2' }, ...forms.map((form) => h('article', { class: 'rounded-2xl border border-slate-200 bg-white p-4 shadow-sm' },
      h('div', { class: 'flex items-start justify-between gap-2' },
        h('div', {}, h('h2', { class: 'text-sm font-bold text-slate-900' }, form.title), h('p', { class: 'mt-1 text-xs text-slate-500' }, form.description || 'بدون توضیحات')),
        badge(statusLabel(form.status), form.status === 'published' ? 'success' : 'warning'),
      ),
      h('div', { class: 'mt-3 flex flex-wrap gap-2 text-[10px] text-slate-500' },
        badge(typeLabel(form.form_type), 'muted'),
        badge(faDigits(String(form.questions_count || 0)) + ' سؤال', 'muted'),
        badge(faDigits(String(form.submissions_count || 0)) + ' پاسخ', 'muted'),
        badge('نسخه ' + faDigits(String(form.version)), 'muted'),
      ),
      h('div', { class: 'mt-4 flex flex-wrap gap-2' },
        button('ویرایش', { style: 'secondary', onclick: () => formEditor(form) }),
        button('گزارش پاسخ‌ها', { style: 'secondary', onclick: () => showReport(form.id) }),
        form.status !== 'published' ? button('انتشار', { onclick: async () => {
          try { await api.post('/admin/engagement/forms/' + form.id + '/publish', {}); toast('فرم منتشر شد.'); await loadForms() }
          catch (error) { toast(error.message, 'danger') }
        } }) : null,
      ),
    ))) : emptyState('هنوز فرمی ساخته نشده است', 'اولین آزمون یا نظرسنجی را ایجاد کنید.', create),
  ))
}

function statusLabel(status) {
  return ({ draft: 'پیش‌نویس', published: 'منتشرشده', archived: 'بایگانی' }[status] || status)
}
function typeLabel(type) {
  return ({ survey: 'نظرسنجی', quiz: 'آزمون', assessment: 'ارزیابی', feedback: 'بازخورد' }[type] || type)
}

async function formEditor(existing = null) {
  let detail = null
  if (existing) {
    try { detail = await api.get('/admin/engagement/forms/' + existing.id) }
    catch (error) { return toast(error.message, 'danger') }
  }
  const title = input({ placeholder: 'عنوان فرم', value: detail?.title || '' })
  const description = h('textarea', { class: 'mt-2 w-full rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-800', rows: '2', placeholder: 'توضیحات کوتاه' }, detail?.description || '')
  const type = select({}, [
    { value: 'survey', label: 'نظرسنجی' },
    { value: 'quiz', label: 'آزمون نمره‌دار' },
    { value: 'assessment', label: 'ارزیابی' },
    { value: 'feedback', label: 'دریافت بازخورد' },
  ])
  type.value = detail?.form_type || 'survey'
  const passScore = input({ type: 'number', min: '0', max: '100', placeholder: 'حدنصاب قبولی آزمون (درصد)', value: String(detail?.pass_score ?? '') })
  const allowMultiple = h('input', { type: 'checkbox', class: 'ml-2', checked: Boolean(Number(detail?.allow_multiple_submissions)) })
  const maxAttempts = input({ type: 'number', min: '1', placeholder: 'حداکثر دفعات پاسخ (اختیاری)', value: String(detail?.max_attempts ?? '') })
  const questionHost = h('div', { class: 'space-y-3' })
  const questionRows = []

  const addQuestion = (question = null) => {
    const prompt = h('textarea', { class: 'mt-2 w-full rounded-lg border border-slate-200 bg-white p-2 text-sm text-slate-800', rows: '2', placeholder: 'متن سؤال' }, question?.prompt || '')
    const qType = select({}, [
      { value: 'single_choice', label: 'چندگزینه‌ای تک‌انتخابی' },
      { value: 'multiple_choice', label: 'چندگزینه‌ای چندانتخابی' },
      { value: 'short_text', label: 'پاسخ کوتاه' },
      { value: 'long_text', label: 'پاسخ تشریحی' },
      { value: 'yes_no', label: 'بله / خیر' },
      { value: 'rating', label: 'امتیازدهی ۱ تا ۵' },
    ])
    qType.value = question?.question_type || 'single_choice'
    const options = h('textarea', { class: 'mt-2 w-full rounded-lg border border-slate-200 bg-white p-2 text-xs text-slate-800', rows: '4', placeholder: 'هر گزینه را در یک خط بنویسید' }, (question?.options || []).map((o) => o.label).join('\n') || 'گزینه اول\nگزینه دوم')
    const correct = input({ placeholder: 'شماره گزینه صحیح؛ برای چندانتخابی چند شماره با کاما', value: question?.options?.map((o, i) => o.is_correct ? String(i + 1) : null).filter(Boolean).join(',') || '1' })
    const points = input({ type: 'number', min: '0', value: String(question?.points ?? 1) })
    const required = h('input', { type: 'checkbox', class: 'ml-2', checked: question ? Boolean(Number(question.is_required)) : true })
    const help = h('input', { class: 'mt-2 h-9 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-800', placeholder: 'راهنمای سؤال (اختیاری)', value: question?.help_text || '' })
    const optionBox = h('div', { class: 'space-y-2' }, field('گزینه‌ها (هر گزینه در یک خط)', options), field('شماره گزینه صحیح', correct))
    const row = h('article', { class: 'rounded-xl border border-slate-200 bg-slate-50 p-3' },
      h('div', { class: 'flex items-center justify-between gap-2' }, h('b', { class: 'text-xs text-slate-800' }, 'سؤال ' + faDigits(String(questionRows.length + 1))), button('حذف سؤال', { style: 'ghost', onclick: () => { row.remove(); const index = questionRows.findIndex((x) => x.row === row); if (index >= 0) questionRows.splice(index, 1) } })),
      field('نوع سؤال', qType), field('متن سؤال', prompt), field('راهنما', help),
      h('label', { class: 'mt-2 flex items-center text-xs text-slate-700' }, required, 'پاسخ الزامی است'),
      field('امتیاز (فقط آزمون)', points),
      optionBox,
    )
    const updateOptionVisibility = () => {
      const choice = ['single_choice', 'multiple_choice', 'yes_no'].includes(qType.value)
      optionBox.classList.toggle('hidden', !choice)
      correct.parentElement?.classList.toggle('hidden', type.value !== 'quiz')
      points.parentElement?.classList.toggle('hidden', type.value !== 'quiz')
    }
    qType.addEventListener('change', updateOptionVisibility)
    type.addEventListener('change', updateOptionVisibility)
    updateOptionVisibility()
    questionRows.push({ row, prompt, qType, options, correct, points, required, help })
    questionHost.append(row)
  }

  ;(detail?.questions || []).forEach(addQuestion)
  if (!questionRows.length) addQuestion()
  const body = h('div', { class: 'max-h-[70vh] space-y-3 overflow-y-auto pr-1' },
    field('عنوان فرم', title), field('توضیحات', description), field('نوع فرم', type),
    h('div', { class: 'grid grid-cols-2 gap-3' }, field('حدنصاب قبولی (درصد)', passScore), field('حداکثر دفعات پاسخ', maxAttempts)),
    h('label', { class: 'flex items-center text-xs text-slate-700' }, allowMultiple, 'امکان چند بار پاسخ‌دادن'),
    h('div', { class: 'border-t border-slate-100 pt-3' },
      h('div', { class: 'mb-2 flex items-center justify-between' }, h('b', { class: 'text-sm text-slate-800' }, 'سؤال‌های فرم'), button('افزودن سؤال', { style: 'secondary', onclick: () => addQuestion() })),
      questionHost,
    ),
    h('p', { class: 'text-[11px] leading-5 text-slate-500' }, 'در آزمون‌های چندگزینه‌ای، شماره گزینه صحیح را مشخص کنید. در نظرسنجی و فرم بازخورد، کلید پاسخ صحیح کاربرد ندارد.'),
  )
  modal(existing ? 'ویرایش فرم تعاملی' : 'ساخت فرم تعاملی', body)
  body.append(button('ذخیره پیش‌نویس', { onclick: async () => {
    try {
      const questions = questionRows.map((item) => {
        const qTypeValue = item.qType.value
        const labels = item.options.value.split('\n').map((x) => x.trim()).filter(Boolean)
        const correctIndexes = item.correct.value.split(',').map((x) => Number(x.trim()) - 1).filter((x) => Number.isInteger(x) && x >= 0)
        const choice = ['single_choice', 'multiple_choice', 'yes_no'].includes(qTypeValue)
        return {
          question_type: qTypeValue,
          prompt: item.prompt.value,
          help_text: item.help.value,
          is_required: item.required.checked,
          points: Number(item.points.value) || 0,
          options: choice ? labels.map((label, index) => ({ label, is_correct: type.value === 'quiz' && correctIndexes.includes(index) })) : [],
        }
      })
      const saved = await api.post('/admin/engagement/forms', {
        id: existing?.id,
        title: title.value,
        description: description.value,
        form_type: type.value,
        pass_score: passScore.value === '' ? null : Number(passScore.value),
        allow_multiple_submissions: allowMultiple.checked,
        max_attempts: maxAttempts.value === '' ? null : Number(maxAttempts.value),
        questions,
      })
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('پیش‌نویس فرم ذخیره شد. برای استفاده در درس یا اعلان، آن را منتشر کنید.')
      await loadForms()
    } catch (error) { toast(error.message, 'danger') }
  } }))
  if (existing) body.append(button('انتشار نسخه ذخیره‌شده', { style: 'secondary', onclick: async () => {
    try {
      await api.post('/admin/engagement/forms/' + existing.id + '/publish', {})
      document.querySelector('[role="dialog"]')?.closest('.fixed')?.remove()
      toast('فرم منتشر شد.')
      await loadForms()
    } catch (error) { toast(error.message, 'danger') }
  } }))
}

async function showReport(formId) {
  try {
    const report = await api.get('/admin/engagement/forms/' + formId + '/report')
    const summary = report.summary || {}
    const body = h('div', { class: 'max-h-[70vh] space-y-3 overflow-y-auto' },
      h('div', { class: 'grid grid-cols-3 gap-2' },
        stat('تعداد پاسخ', summary.total || 0),
        stat('میانگین نمره', summary.average_score === null ? '—' : Number(summary.average_score).toFixed(1)),
        stat('قبول‌شده', summary.passed_count || 0),
      ),
      ...(report.questions || []).map((question) => h('section', { class: 'rounded-xl border border-slate-200 p-3' },
        h('div', { class: 'flex flex-wrap items-center gap-2' }, h('b', { class: 'text-sm text-slate-800' }, question.question), question.archived ? badge('نسخه قبلی', 'muted') : badge('نسخه فعال', 'success'), question.version ? badge('نسخه ' + faDigits(String(question.version)), 'muted') : null),
        h('p', { class: 'mt-1 text-[10px] text-slate-500' }, 'تعداد پاسخ: ' + faDigits(String(question.response_count))),
        ...(question.options || []).map((option) => h('div', { class: 'mt-2 flex items-center justify-between text-xs' }, h('span', {}, option.label), h('b', {}, faDigits(String(option.count))))),
        ...(question.text_answers || []).map((answer) => h('p', { class: 'mt-2 rounded-lg bg-slate-50 p-2 text-xs leading-6 text-slate-700' }, answer)),
      )),
      h('section', { class: 'rounded-xl border border-slate-200 p-3' },
        h('b', { class: 'text-sm text-slate-800' }, 'ارسال‌های اخیر'),
        ...(report.recent_submissions || []).map((submission) => h('div', { class: 'mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2 text-xs' },
          h('span', {}, submission.display_name || submission.mobile || 'کاربر ناشناس', ' · ', 'نسخه ', faDigits(String(submission.form_version))),
          h('span', { class: 'text-slate-500' }, submission.score === null ? 'بدون نمره' : faDigits(String(submission.score)) + ' / ' + faDigits(String(submission.max_score)), ' · ', submission.submitted_at),
        )),
      ),
    )
    modal('گزارش پاسخ‌ها · ' + report.form.title, body)
    body.append(button('دریافت خروجی CSV', { style: 'secondary', onclick: async () => {
      try {
        const exported = await api.get('/admin/engagement/forms/' + formId + '/export')
        const binary = atob(exported.csv_base64)
        const bytes = Uint8Array.from(binary, (char) => char.charCodeAt(0))
        const blob = new Blob([bytes], { type: 'text/csv;charset=utf-8' })
        const url = URL.createObjectURL(blob)
        const link = h('a', { href: url, download: exported.filename })
        document.body.append(link)
        link.click()
        link.remove()
        URL.revokeObjectURL(url)
      } catch (error) { toast(error.message, 'danger') }
    } }))
  } catch (error) { toast(error.message, 'danger') }
}

function stat(label, value) {
  return h('div', { class: 'rounded-xl bg-slate-50 p-3' }, h('span', { class: 'block text-[10px] text-slate-500' }, label), h('b', { class: 'mt-1 block text-base text-slate-900' }, faDigits(String(value))))
}
