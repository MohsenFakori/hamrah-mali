// components/ui.js — کامپوننت‌های پایه از UI Kit مرجع (PRD 7.2 / فاز ۱)
import { h, icon } from '../lib/dom.js'

export function card(title, body, opts = {}) {
  return h('section', { class: 'glass rounded-2xl p-4 sm:p-5 ' + (opts.cls || '') },
    title ? h('div', { class: 'mb-3 flex items-center justify-between gap-2' },
      h('h3', { class: 'text-sm font-bold' }, title),
      opts.action || null,
    ) : null,
    body,
  )
}

export function statTile(label, value, opts = {}) {
  return h('div', { class: 'rounded-xl glass-lite p-3' },
    h('span', { class: 'text-[10px] text-muted' }, label),
    h('b', { class: 'mt-1 block text-sm ' + (opts.color || '') }, value),
    opts.hint ? h('small', { class: 'text-[9px] text-muted block mt-0.5' }, opts.hint) : null,
  )
}

export function progressBar(x100, color = 'gradient-brand') {
  const pct = Math.max(0, Math.min(100, x100 / 100))
  return h('div', { class: 'h-2 rounded-full bg-white/10', role: 'progressbar', 'aria-valuenow': String(Math.round(pct)), 'aria-valuemin': '0', 'aria-valuemax': '100' },
    h('div', { class: `h-full rounded-full progress-fill ${color}`, style: `width:${pct}%` }),
  )
}

export function badge(text, tone = 'brand') {
  const tones = { brand: 'text-brand bg-brand/10', success: 'text-success bg-success/10', warning: 'text-warning bg-warning/10', danger: 'text-danger bg-danger/10', violet: 'text-violet bg-violet/10', cta: 'text-cta bg-cta/10', muted: 'text-muted bg-white/5' }
  return h('span', { class: `rounded-lg px-2.5 py-1 text-[10px] ${tones[tone] || tones.brand}` }, text)
}

export function button(text, opts = {}) {
  const styles = {
    primary: 'gradient-brand text-white shadow-lg shadow-brand/20',
    cta: 'gradient-cta text-ink',
    secondary: 'border border-line text-slate-100 hover:bg-white/5',
    ghost: 'text-muted hover:bg-white/5',
    danger: 'bg-red-600 text-white shadow-sm hover:bg-red-700',
  }
  const btn = h('button', {
    class: `rounded-xl px-4 py-2.5 text-xs font-bold ${styles[opts.style || 'primary']} ${opts.disabled ? 'opacity-40 cursor-not-allowed' : ''}`,
    ...(opts.disabled ? { disabled: '' } : {}),
    ...(opts.onclick ? { onclick: opts.onclick } : {}),
    ...(opts.type ? { type: opts.type } : {}),
  }, text, opts.icon)
  return btn
}

export function field(label, inputEl, error) {
  return h('label', { class: 'block' },
    h('span', { class: 'text-[10px] text-muted' }, label),
    inputEl,
    error ? h('span', { class: 'mt-1 block text-[10px] text-danger', role: 'alert' }, error) : null,
  )
}

export function input(attrs = {}, initial = '') {
  const el = h('input', {
    class: 'mt-2 h-10 w-full rounded-xl border border-line bg-panel px-3 text-xs text-white placeholder:text-subtle',
    ...attrs,
  })
  if (initial) el.value = initial
  return el
}

export function select(attrs = {}, options = []) {
  return h('select', {
    class: 'mt-2 h-10 w-full rounded-xl border border-line bg-panel px-3 text-xs text-white',
    ...attrs,
  }, ...options.map((o) => h('option', { value: o.value, ...(o.selected ? { selected: '' } : {}) }, o.label)))
}

export function alertBox(kind, text) {
  const kinds = {
    success: 'bg-success/10 text-success',
    warning: 'bg-warning/10 text-warning',
    danger: 'bg-danger/10 text-danger',
    info: 'bg-brand/10 text-brand',
  }
  const icons = { success: 'check-circle', warning: 'alert-triangle', danger: 'alert-circle', info: 'info' }
  return h('div', { class: `flex gap-2 rounded-xl p-3 text-[10px] leading-5 ${kinds[kind] || kinds.info}`, role: kind === 'danger' ? 'alert' : 'status' },
    icon(icons[kind] || 'info', 'size-4 shrink-0'),
    h('span', {}, text),
  )
}

export function emptyState(title, desc, actionBtn) {
  return h('div', { class: 'rounded-2xl glass-lite p-6 text-center' },
    h('div', { class: 'mx-auto mb-3 grid size-12 place-items-center rounded-2xl bg-white/5' }, icon('inbox', 'size-6 text-muted')),
    h('p', { class: 'text-sm font-bold' }, title),
    h('p', { class: 'mt-1 text-[11px] leading-6 text-muted' }, desc),
    actionBtn ? h('div', { class: 'mt-4' }, actionBtn) : null,
  )
}

export function loadingRow(label = 'در حال بارگذاری…') {
  return h('div', { class: 'glass rounded-2xl p-5', 'aria-busy': 'true' },
    h('div', { class: 'space-y-3' },
      ...[1, 2, 3].map(() => h('div', { class: 'h-4 w-2/3 animate-pulse rounded bg-white/10' })),
    ),
    h('p', { class: 'mt-3 text-[10px] text-muted' }, label),
  )
}

export function toast(message, tone = 'info') {
  let host = document.getElementById('app-toast')
  if (!host) {
    host = h('div', { id: 'app-toast', class: 'pointer-events-none fixed bottom-5 left-1/2 z-[100] -translate-x-1/2' })
    document.body.append(host)
  }
  host.innerHTML = ''
  const el = h('div', {
    class: `rounded-xl border border-line bg-elevated px-4 py-3 text-xs shadow-2xl ${tone === 'danger' ? 'text-danger' : 'text-slate-100'}`,
  }, message)
  host.append(el)
  setTimeout(() => { el.remove() }, 2600)
}

export function tableScroll(...cols) {
  return h('div', { class: 'overflow-x-auto' },
    h('table', { class: 'w-full min-w-[560px] text-right text-xs' },
      h('thead', { class: 'bg-white/[.035] text-[10px] text-muted' },
        h('tr', {}, ...cols.map((c) => h('th', { class: 'px-4 py-3 font-medium' }, c))),
      ),
    ),
  )
}

export function modal(title, contentEl, onOpen) {
  const backdrop = h('div', { class: 'fixed inset-0 z-[90] bg-black/60 p-4 overflow-y-auto', onclick: (e) => { if (e.target === backdrop) backdrop.remove() } })
  const box = h('div', { class: 'mx-auto my-10 w-full max-w-md' },
    h('div', { class: 'glass rounded-2xl p-5', role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
      h('div', { class: 'mb-4 flex items-center justify-between' },
        h('h3', { class: 'text-sm font-bold' }, title),
        h('button', { class: 'grid size-8 place-items-center rounded-xl glass-lite text-muted hover:text-white', 'aria-label': 'بستن', onclick: () => backdrop.remove() }, icon('x', 'size-4')),
      ),
      contentEl,
    ),
  )
  backdrop.append(box)
  document.body.append(backdrop)
  if (onOpen) onOpen()
  return backdrop
}
