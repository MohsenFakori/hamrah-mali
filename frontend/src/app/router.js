// app/router.js — مسیریابی hash ساده + route guard (PRD فاز ۳)
const routes = []
let notFound = null
let currentCleanup = null
let beforeRender = null

export function route(pattern, handler, opts = {}) {
  const normalizedPattern = pattern.replace(/^#/, '').replace(/\/$/, '') || '/'
  routes.push({ pattern: normalizedPattern, handler, auth: opts.auth !== false })
}

export function setNotFound(fn) { notFound = fn }
export function setBeforeRender(fn) { beforeRender = fn }

export async function start() {
  window.addEventListener('hashchange', () => render())
}

export function navigate(hash) {
  if (location.hash === hash) render()
  else location.hash = hash
}

function match(pattern, path) {
  const pParts = pattern.split('/')
  const pathParts = path.split('/')
  if (pParts.length !== pathParts.length) return null
  const params = {}
  for (let i = 0; i < pParts.length; i++) {
    if (pParts[i].startsWith(':')) params[pParts[i].slice(1)] = decodeURIComponent(pathParts[i])
    else if (pParts[i] !== pathParts[i]) return null
  }
  return params
}

export async function render() {
  const path = (location.hash || '#/').replace(/^#/, '') || '/'
  const adminRoute = path.startsWith('/admin')
  document.body.classList.toggle('admin-mode', adminRoute)
  document.body.classList.toggle('auth-mode', path.startsWith('/auth') || path === '/admin/login' || path === '/admin/register')
  if (beforeRender) await beforeRender(path)
  if (currentCleanup) { try { currentCleanup() } catch { /* noop */ } currentCleanup = null }
  for (const r of routes) {
    const params = match(r.pattern, path)
    if (params) {
      return r.handler(params, (fn) => { currentCleanup = fn })
    }
  }
  if (notFound) notFound()
}
