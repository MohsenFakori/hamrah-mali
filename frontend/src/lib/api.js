// lib/api.js — کلاینت API با envelope استاندارد + مدیریت خطای همراه (PRD 10.1)
const BASE = '/api/v1'

let authToken = null
export function setToken(t) { authToken = t }
export function getToken() { return authToken }
export function clearToken() { authToken = null }

async function request(method, path, body, opts = {}) {
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData
  const headers = {}
  if (!isFormData) headers['Content-Type'] = 'application/json'
  if (authToken) headers['Authorization'] = 'Bearer ' + authToken
  if (opts.idempotencyKey) headers['Idempotency-Key'] = opts.idempotencyKey
  let res
  try {
    res = await fetch(BASE + path, {
      method,
      headers,
      body: body !== undefined ? (isFormData ? body : JSON.stringify(body)) : undefined,
    })
  } catch (e) {
    // آفلاین — برای sync engine
    const err = new Error('ارتباط با سرور برقرار نیست. تغییرات شما روی همین دستگاه ذخیره شد.')
    err.network = true
    throw err
  }
  // پاسخ 204 برای عملیات بدون بدنه معتبر است.
  if (res.status === 204) return null

  let data = null
  try { data = await res.json() } catch { /* پاسخ JSON معتبر نبود */ }
  if (!res.ok || (data && data.success === false)) {
    const serverMessage = data?.error?.message || data?.message || data?.error_description
    const err = new Error(serverMessage || 'خطای نامشخص سرور')
    err.code = data?.error?.code
    err.details = data?.error?.details
    err.status = res.status
    if (data?.error?.details) err.fieldErrors = data.error.details
    throw err
  }

  // تمام endpointهای این پروژه باید envelope استاندارد Response::success را برگردانند.
  // از برگرداندن undefined جلوگیری می‌کنیم تا خطای واقعی API واضح بماند.
  if (!data || typeof data !== 'object' || data.success !== true || !Object.prototype.hasOwnProperty.call(data, 'data')) {
    const err = new Error(`پاسخ نامعتبر از سرور برای ${method} ${path}. انتظار می‌رفت پاسخ JSON شامل success=true و data باشد.`)
    err.code = 'INVALID_API_ENVELOPE'
    err.status = res.status
    err.response = data
    throw err
  }

  return data.data
}

export const api = {
  get: (p) => request('GET', p),
  post: (p, b, o) => request('POST', p, b, o),
  put: (p, b, o) => request('PUT', p, b, o),
  patch: (p, b, o) => request('PATCH', p, b, o),
  delete: (p) => request('DELETE', p),
  upload: (p, formData) => request('POST', p, formData),
}
