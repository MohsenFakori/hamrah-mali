import { defineConfig } from 'vite'
import tailwindcss from '@tailwindcss/vite'
import { copyFileSync, existsSync, mkdirSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

// فایل‌های آیکن مورد استفاده رابط کاربری.
// نام‌های قدیمی پروژه به نام فعلی آیکن در Lucide نگاشت شده‌اند.
const iconFiles = {
  'arrow-right': 'arrow-right',
  bell: 'bell',
  clock: 'clock',
  ellipsis: 'ellipsis',
  inbox: 'inbox',
  landmark: 'landmark',
  menu: 'menu',
  play: 'play',
  'refresh-cw': 'refresh-cw',
  search: 'search',
  wallet: 'wallet',
  x: 'x',
  house: 'house',
  'chart-no-axes-combined': 'chart-no-axes-combined',
  'plus-circle': 'circle-plus',
  'graduation-cap': 'graduation-cap',
  'check-circle': 'circle-check',
  'alert-triangle': 'triangle-alert',
  'alert-circle': 'circle-alert',
  info: 'info',
  // آیکن‌های ناوبری پنل مدیریت
  'layout-dashboard': 'layout-dashboard',
  users: 'users',
  'key-round': 'key-round',
  package: 'package',
  flag: 'flag',
  'file-text': 'file-text',
  pyramid: 'chart-no-axes-column-increasing',
  coins: 'coins',
  'life-buoy': 'life-buoy',
  'bar-chart-3': 'chart-no-axes-column-increasing',
  'shield-check': 'shield-check',
}

const frontendRoot = fileURLToPath(new URL('.', import.meta.url))
const lucideIconsDir = resolve(frontendRoot, 'node_modules/lucide-static/icons')
const publicIconsDir = resolve(frontendRoot, 'public/icons')

function ensureLucideIcons() {
  mkdirSync(publicIconsDir, { recursive: true })

  for (const [publicName, lucideName] of Object.entries(iconFiles)) {
    const source = resolve(lucideIconsDir, `${lucideName}.svg`)
    const destination = resolve(publicIconsDir, `${publicName}.svg`)

    if (existsSync(source)) {
      copyFileSync(source, destination)
      continue
    }

    // دو آیکن هشدار در نسخه‌های مختلف Lucide نام متفاوت داشته‌اند؛
    // این SVGهای ساده جایگزین مستقل و پایدار آن‌ها هستند.
    if (publicName === 'alert-triangle') {
      writeFileSync(destination, '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m10.29 3.86-8.1 14.02A2 2 0 0 0 3.92 21h16.16a2 2 0 0 0 1.73-3.12l-8.1-14.02a2 2 0 0 0-3.42 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>')
      continue
    }
    if (publicName === 'alert-circle') {
      writeFileSync(destination, '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>')
      continue
    }

    throw new Error(`Lucide icon not found: ${lucideName}.svg (install frontend dependencies with npm install)`)
  }
}

// آیکن‌ها باید هم در dev server و هم در build در public/icons موجود باشند.
const copyIconsPlugin = {
  name: 'hamrah-copy-lucide-icons',
  configResolved() {
    ensureLucideIcons()
  },
}

export default defineConfig({
  plugins: [
    tailwindcss(),
    copyIconsPlugin,
  ],
  build: {
    outDir: 'dist',
    emptyOutDir: true
  },
  server: {
    proxy: {
      '/api': 'http://127.0.0.1:8088'
    }
  }
})
