// main.js — نقطه ورود اپ (فاز ۱) — همه ماژول‌های صفحه بارگذاری می‌شوند
import './styles/tokens.css'
import { start as routerStart, render as routerRender } from './app/router.js'
import { mount as shellMount } from './app/shell.js'
import { init as storeInit } from './data/store.js'
import { start as syncStart } from './data/sync.js'
import { setToken } from './lib/api.js'
import './app/pages.js'
import './app/pages_finance.js'
import './app/pages_misc.js'
import './app/pages_admin.js'
import './app/pages_learning.js'
import './app/pages_admin_learning.js'
import './app/pages_admin_engagement.js'
import './app/pages_pledge.js'
import './app/pages_tools.js'

async function boot() {
  try {
    await storeInit()
    // بازگرداندن نشست ذخیره‌شده
    const saved = localStorage.getItem('hm_token')
    if (saved) setToken(saved)
    await routerStart()
    shellMount(document.getElementById('app'))
    // خطای راه‌اندازی sync نباید مانع استفاده محلی از برنامه شود.
    try {
      await syncStart()
    } catch (err) {
      console.error('[Hamrah Mali] Sync startup failed; local mode remains available:', err)
    }
    if (!location.hash) location.hash = saved ? '#/home' : '#/auth/login'
    else if (!saved && location.hash.startsWith('#/admin')) location.hash = '#/admin/login'
    else if (!saved && !location.hash.startsWith('#/auth')) location.hash = '#/auth/login'
    await routerRender()
  } catch (err) {
    document.getElementById('app').innerHTML =
      '<div class="flex min-h-screen items-center justify-center p-6"><div class="glass max-w-md rounded-2xl p-6 text-center"><p class="text-sm font-bold text-danger">خطای راه‌اندازی برنامه</p><p class="mt-2 text-xs text-muted">لطفاً صفحه را بازآوری کنید. اگر مشکل ادامه داشت از بخش پشتیبانی گزارش دهید.</p></div></div>'
    console.error('boot error', err)
  }
}
boot()
