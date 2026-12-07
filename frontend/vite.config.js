import { defineConfig } from 'vite'
import tailwindcss from '@tailwindcss/vite'
import { viteStaticCopy } from 'vite-plugin-static-copy'

export default defineConfig({
  plugins: [
    tailwindcss(),
    viteStaticCopy({
      targets: [
        // مسیر نسبی با glob توسط پلاگین resolve می‌شود؛ از fileURLToPath
        // برای الگوی wildcard استفاده نمی‌کنیم تا روی Windows مشکل مسیر ایجاد نشود.
        { src: 'node_modules/lucide-static/icons/*.svg', dest: 'icons' }
      ],
      // نبودن فایل‌های آیکون نباید اجرای dev server را متوقف کند.
      silent: true
    })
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
