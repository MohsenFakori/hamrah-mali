// components/pyramid.js — هرم هفت لایه SVG مطابق UI Kit مرجع (PRD 7.2 / فاز ۹)
import { h } from '../lib/dom.js'

const LAYER_COLORS = ['#475569', '#64748B', '#3972B5', '#2784F5', '#62B99A', '#E8A95C', '#F5C76A']

export function pyramidSvg({ currentOrder = 0, onSelect, heightOrder = 7 }) {
  // SVG باید با namespace خودش ساخته شود؛ document.createElement('svg') عنصر HTML می‌سازد و ممکن است در DOM رندر نشود.
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg')
  svg.setAttribute('viewBox', '0 0 300 280')
  svg.setAttribute('width', '100%')
  svg.setAttribute('height', 'auto')
  svg.setAttribute('preserveAspectRatio', 'xMidYMid meet')
  svg.setAttribute('class', 'financial-pyramid w-full overflow-visible')
  svg.setAttribute('role', 'group')
  svg.setAttribute('aria-label', 'هرم هفت لایه رشد مالی')
  const ns = 'http://www.w3.org/2000/svg'
  const layers = []
  for (let i = 1; i <= 7; i++) {
    const poly = document.createElementNS(ns, 'polygon')
    // هندسه هرم: لایه ۷ بالا (رأس)، لایه ۱ پایین
    const top = 8 + (7 - i) * 38
    const bottom = i === 1 ? 266 : top + 33
    // عرض هر لایه از رأس به سمت قاعده افزایش می‌یابد؛ هم‌هندسه با UI Kit مرجع
    const topHalf = i === 7 ? 0 : (7 - i) * 23 - 4
    const bottomHalf = i === 7 ? 19 : i === 1 ? 149 : topHalf + 21
    poly.setAttribute('points', ` ${150 - topHalf},${top} ${150 + topHalf},${top} ${150 + bottomHalf},${bottom} ${150 - bottomHalf},${bottom} `)
    poly.setAttribute('fill', LAYER_COLORS[i - 1])
    poly.setAttribute('class', `pyramid-layer${i === currentOrder ? ' active' : ''}`)
    poly.setAttribute('tabindex', '0')
    poly.setAttribute('role', 'button')
    poly.setAttribute('data-level', String(i))
    poly.setAttribute('aria-label', 'سطح ' + String(i))
    if (i === currentOrder) { poly.setAttribute('stroke', '#fff'); poly.setAttribute('aria-current', 'step') }
    layers.push(poly)
    svg.append(poly)
    const text = document.createElementNS(ns, 'text')
    text.setAttribute('x', '150')
    text.setAttribute('y', String(bottom - 12))
    text.setAttribute('fill', '#fff')
    text.setAttribute('font-size', '10')
    text.setAttribute('font-family', 'Vazirmatn')
    text.setAttribute('text-anchor', 'middle')
    text.setAttribute('pointer-events', 'none')
    text.setAttribute('opacity', currentOrder ? (i === currentOrder ? '1' : '.78') : '.82')
    text.textContent = String(i).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])
    svg.append(text)
  }
  if (onSelect) {
    layers.forEach((p) => {
      const choose = () => {
        layers.forEach((x) => x.classList.remove('active'))
        p.classList.add('active')
        onSelect(Number(p.dataset.level))
      }
      p.addEventListener('click', choose)
      p.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose() } })
    })
  }
  return svg
}
