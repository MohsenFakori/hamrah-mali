// main.js — نقطه ورود اپ (فاز ۱) — همه ماژول‌های صفحه بارگذاری می‌شوند
import './styles/tokens.css'
import { start as routerStart, render as routerRender, setBeforeRender } from './app/router.js'
import { mount as shellMount } from './app/shell.js'
import { init as storeInit } from './data/store.js'
import { start as syncStart } from './data/sync.js'
import { setToken } from './lib/api.js'
import './app/pages.js'
import './app/pages_finance.js'
import './app/pages_misc.js'
import './app/pages_admin.js'

let userServicesReady = false;

setBeforeRender(async (path) => {
  const isAdmin = path.startsWith('/admin');
  setToken(localStorage.getItem(isAdmin ? 'hm_admin_token' : 'hm_token'));
  if (!isAdmin && !userServicesReady) {
    await storeInit();
    try {
      await syncStart();
    } catch (err) {
      console.error('[Hamrah Mali] Sync startup failed; local mode remains available:', err);
    }
    userServicesReady = true;
  }
});

async function boot() {
  try {
    await routerStart();
    shellMount(document.getElementById('app'));

    if (!location.hash) {
      location.hash = localStorage.getItem('hm_admin_token')
        ? '#/admin'
        : localStorage.getItem('hm_token') ? '#/home' : '#/auth/login';
    } else {
      const path = location.hash.replace(/^#/, '');
      const adminPublic = path === '/admin/login' || path === '/admin/register';
      const userPublic = path.startsWith('/auth');
      if (path.startsWith('/admin') && !adminPublic && !localStorage.getItem('hm_admin_token')) {
        location.hash = '#/admin/login';
      } else if (!path.startsWith('/admin') && !userPublic && !localStorage.getItem('hm_token')) {
        location.hash = '#/auth/login';
      }
    }
    await routerRender();
  } catch (err) {
    document.getElementById('app').innerHTML =
      '<div class="flex min-h-screen items-center justify-center p-6"><div class="glass max-w-md rounded-2xl p-6 text-center"><p class="text-sm font-bold text-danger">خطای راه‌اندازی برنامه</p><p class="mt-2 text-xs text-muted">لطفاً صفحه را بازآوری کنید. اگر مشکل ادامه داشت از بخش پشتیبانی گزارش دهید.</p></div></div>';
    console.error('boot error', err);
  }
}
boot()
