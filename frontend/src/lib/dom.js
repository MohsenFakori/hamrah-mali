// DOM ابزارهای رندر سبک — بدون فریم‌ورک (ADR-002)
export function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag)
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v == null || v === false) continue
    if (k === 'class') el.className = v
    else if (k === 'dataset') Object.assign(el.dataset, v)
    else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v)
    else if (k === 'html') el.innerHTML = v
    else if (v === true) el.setAttribute(k, '')
    else el.setAttribute(k, v)
  }
  for (const c of children.flat()) {
    if (c == null || c === false) continue
    el.append(c.nodeType ? c : document.createTextNode(String(c)))
  }
  return el
}
export const frag = (...children) => { const f = document.createDocumentFragment(); for (const c of children.flat()) { if (c != null) f.append(c.nodeType ? c : document.createTextNode(String(c))) } return f }

export function icon(name, cls = 'size-4', alt) {
  const img = document.createElement('img')
  img.src = `/icons/${name}.svg`
  img.alt = alt || ''
  img.setAttribute('aria-hidden', alt ? 'false' : 'true')
  img.className = cls + ' inline-block shrink-0'
  img.loading = 'lazy'
  return img
}
