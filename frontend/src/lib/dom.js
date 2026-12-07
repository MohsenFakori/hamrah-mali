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
  // آیکن‌ها به‌صورت mask رندر می‌شوند تا رنگ text-* به‌درستی روی SVG اعمال شود.
  const el = document.createElement('span')
  el.className = cls.split(/\\s+/).filter((token) => token && token !== 'invert').join(' ') + ' inline-block shrink-0 icon-mask'
  el.style.maskImage = `url("/icons/${name}.svg")`
  el.style.webkitMaskImage = `url("/icons/${name}.svg")`
  if (alt) {
    el.setAttribute('role', 'img')
    el.setAttribute('aria-label', alt)
  } else {
    el.setAttribute('aria-hidden', 'true')
  }
  return el
}
