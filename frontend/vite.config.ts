import { readFileSync, writeFileSync } from 'node:fs'
import { defineConfig, type Plugin } from 'vite'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import path from 'path'
import { localesPlugin } from './locales-plugin'

/**
 * El widget se carga en webs ajenas. Si una no declara UTF-8, el navegador lee
 * mal los acentos del archivo: en ASCII puro se ve bien en cualquiera.
 */
function asciiWidget(): Plugin {
  const file = path.resolve(__dirname, 'dist/widget/imagina-audit-widget.js')
  return {
    name: 'imagina-ascii-widget',
    apply: 'build',
    closeBundle() {
      const escape = (c: string) => `\\u${c.charCodeAt(0).toString(16).padStart(4, '0')}`
      writeFileSync(file, readFileSync(file, 'utf8').replace(/[^\x00-\x7f]/g, escape))
    },
  }
}

export default defineConfig({
  plugins: [react(), tailwindcss(), localesPlugin(), asciiWidget()],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
  },
  build: {
    rolldownOptions: {
      output: {
        codeSplitting: {
          // Lo que toda página usa va junto; sin esto la portada pedía ~40
          // archivos de menos de 1 KB (un icono por archivo).
          groups: [
            { name: 'vendor', test: /node_modules[\\/](react|react-dom|scheduler|react-router|react-router-dom|i18next|i18next-browser-languagedetector|react-i18next|axios|zustand|sonner|clsx|tailwind-merge|class-variance-authority|@radix-ui[\\/]react-slot)[\\/]/, priority: 20 },
            { name: 'icons', test: /node_modules[\\/]lucide-react[\\/]/, priority: 10 },
          ],
        },
      },
    },
  },
  server: {
    proxy: {
      '/api': {
        target: 'http://localhost:8080',
        changeOrigin: true,
      },
    },
  },
})
