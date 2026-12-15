import { defineConfig } from 'vite'
import { getDirname } from '@adonisjs/core/helpers'
import inertia from '@adonisjs/inertia/client'
import vue from '@vitejs/plugin-vue'
import adonisjs from '@adonisjs/vite/client'

export default defineConfig({
  plugins: [
    inertia({ ssr: { enabled: false } }),
    vue({
      template: {
        transformAssetUrls: {
          base: null,
          includeAbsolute: false,
        },
      },
    }),
    adonisjs({
      entrypoints: ['resources/js/app.js'],
      reload: ['resources/views/**/*.edge'],
    }),
  ],

  optimizeDeps: {
    include: [
      'vue',
      '@inertiajs/vue3',
      '@adonisjs/inertia/helpers',
      'axios',
      'qrcode',
      'echarts',
      'vue-echarts',
      '@unovis/ts',
      '@unovis/vue',
      'reka-ui',
      'lucide-vue-next',
      'class-variance-authority',
      'clsx',
      'tailwind-merge',
    ],
  },

  server: {
    host: true,
  },

  resolve: {
    alias: {
      '@': `${getDirname(import.meta.url)}/resources/js`,
    },
  },
})
