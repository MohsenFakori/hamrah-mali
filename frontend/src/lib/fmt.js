// lib/fmt.js — فرمت فارسی اعداد/پول/تاریخ (مبنای UI Kit: ارقام فارسی + جداکننده ٬)
export const faDigits = (s) => String(s).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d])

export function money(rials, { unit = 'تومان' } = {}) {
  if (rials === null || rials === undefined) return '—'
  const tumans = Math.floor(Number(rials) / 10)
  return faDigits(tumans.toLocaleString('en-US')) + (unit ? ' ' + unit : '')
}

export function moneyRaw(rials) {
  const tumans = Math.floor(Number(rials) / 10)
  return faDigits(tumans.toLocaleString('en-US'))
}

export function pct(x100) {
  if (x100 === null || x100 === undefined) return '—'
  return faDigits((x100 / 100).toFixed(2).replace(/\.?0+$/, '')) + '٪'
}

export function months(x100) {
  if (x100 === null || x100 === undefined) return '—'
  return faDigits((x100 / 100).toFixed(1)) + ' ماه'
}

// شمسی — تبدیل از میلادی
const jMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند']
export function g2j(gy, gm, gd) {
  const g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334]
  let jy = gy <= 1600 ? 0 : 979
  gy -= gy <= 1600 ? 621 : 1600
  const gy2 = gm > 2 ? gy + 1 : gy
  let days =
    365 * gy +
    Math.floor((gy2 + 3) / 4) -
    Math.floor((gy2 + 99) / 100) +
    Math.floor((gy2 + 399) / 400) -
    80 +
    gd +
    g_d_m[gm - 1]
  jy += 33 * Math.floor(days / 12053)
  days %= 12053
  jy += 4 * Math.floor(days / 1461)
  days %= 1461
  if (days > 365) {
    jy += Math.floor((days - 1) / 365)
    days = (days - 1) % 365
  }
  const jm = days < 186 ? 1 + Math.floor(days / 31) : 7 + Math.floor((days - 186) / 30)
  const jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30)
  return [jy, jm, jd]
}

export function periodLabel(periodKey) {
  // 'YYYY-MM' میلادی → «آذر ۱۴۰۵» شمسی
  const [y, m] = periodKey.split('-').map(Number)
  const [jy, jm] = g2j(y, m, 15)
  return jMonths[jm - 1] + ' ' + faDigits(jy)
}

export function dateLabel(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  const [jy, jm, jd] = g2j(d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate())
  return faDigits(`${jy}/${String(jm).padStart(2, '0')}/${String(jd).padStart(2, '0')}`)
}

export function timeLabel(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  return faDigits(`${String(d.getUTCHours()).padStart(2, '0')}:${String(d.getUTCMinutes()).padStart(2, '0')}`)
}

// تبدیل ورودی تومان کاربر به ریال (integer)
export function tomanToRial(input) {
  const n = String(input).replace(/[^\d۰-۹]/g, (d) => (/[۰-۹]/.test(d) ? String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)) : ''))
    .replace(/[^\d]/g, '')
  if (!n) return 0
  return Number(n) * 10
}

// فرمت input حین تایپ
export function formatAmountInput(el) {
  let n = el.value.replace(/[^\d۰-۹]/g, '')
  n = n.replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)))
  el.value = n ? faDigits(Number(n).toLocaleString('en-US')) : ''
}

export function parseAmountInput(el) {
  const n = el.value.replace(/[^\d]/g, '')
  return n ? Number(n) : 0
}
