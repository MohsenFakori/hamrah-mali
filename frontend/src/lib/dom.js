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

const ICON_MARKUP = {
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  house: '<path d="m3 10 9-7 9 7"/><path d="M5 9v12h14V9"/><path d="M9 21v-7h6v7"/>',
  'chart-no-axes-combined': '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-5 5"/><path d="M15 9h4v4"/>',
  'plus-circle': '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
  'graduation-cap': '<path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5M22 10v6"/>',
  wallet: '<rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 9V6a2 2 0 0 1 2-2h13M17 14h4"/><circle cx="17" cy="14" r=".7"/>',
  receipt: '<path d="M4 3v18l3-2 3 2 2-2 3 2 2-2 3 2V3l-3 2-2-2-3 2-3-2-2 2-3-2Z"/><path d="M8 9h8M8 13h6"/>',
  'piggy-bank': '<path d="M19 9c0-2-3-4-7-4S5 7 5 10v5l-2 2 3 1 2-2h7l2 2 2-2v-3c2-1 3-3 3-5h-3Z"/><path d="M9 5V3M15 5V3M16 10h.01"/>',
  landmark: '<path d="m3 10 9-7 9 7"/><path d="M4 10h16M5 10v9M9 10v9M15 10v9M19 10v9M3 21h18M2 19h20"/>',
  'shield-check': '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
  'credit-card': '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>',
  'clipboard-list': '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h3"/>',
  target: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
  'file-chart-column': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 17v-3M12 17v-6M16 17v-5"/>',
  'notebook-pen': '<path d="M4 4h13a2 2 0 0 1 2 2v13H6a2 2 0 0 1-2-2V4Z"/><path d="M8 4v15M4 8h4M4 12h4"/><path d="m14 14 5-5 2 2-5 5-3 1Z"/>',
  bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/>',
  search: '<circle cx="10.8" cy="10.8" r="7"/><path d="m16 16 5 5"/>',
  'refresh-cw': '<path d="M20 7v5h-5M4 17v-5h5"/><path d="M5.5 9A7 7 0 0 1 18 6l2 6M4 12l2 6a7 7 0 0 0 12.5-3"/>',
  'life-buoy': '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><path d="m5.6 5.6 4.3 4.3m4.2 4.2 4.3 4.3m0-12.8-4.3 4.3m-4.2 4.2-4.3 4.3"/>',
  settings: '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/>',
  'user-round': '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
  'badge-check': '<path d="M12 3 15 5l4-.2.2 4L21 12l-1.8 3.2-.2 4-4-.2-3 2-3-2-4 .2-.2-4L3 12l1.8-3.2.2-4 4 .2 3-2Z"/><path d="m9 12 2 2 4-4"/>',
  shield: '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/>',
};
export function icon(name, cls = 'size-4', alt) {
  const cleanClass = cls.split(/\s+/).filter((token) => token && token !== 'invert').join(' ')
  if (ICON_MARKUP[name]) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg')
    svg.setAttribute('viewBox', '0 0 24 24')
    svg.setAttribute('fill', 'none')
    svg.setAttribute('stroke', 'currentColor')
    svg.setAttribute('stroke-width', '1.8')
    svg.setAttribute('stroke-linecap', 'round')
    svg.setAttribute('stroke-linejoin', 'round')
    svg.setAttribute('class', cleanClass + ' inline-block shrink-0')
    svg.innerHTML = ICON_MARKUP[name]
    if (alt) {
      svg.setAttribute('role', 'img')
      svg.setAttribute('aria-label', alt)
    } else svg.setAttribute('aria-hidden', 'true')
    return svg
  }
  const el = document.createElement('span')
  el.className = cleanClass + ' inline-block shrink-0 icon-mask'
  el.style.maskImage = \`url("/icons/\${name}.svg")\`
  el.style.webkitMaskImage = \`url("/icons/\${name}.svg")\`
  if (alt) {
    el.setAttribute('role', 'img')
    el.setAttribute('aria-label', alt)
  } else el.setAttribute('aria-hidden', 'true')
  return el
}
