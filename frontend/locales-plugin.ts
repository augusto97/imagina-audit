import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import type { Plugin } from 'vite'

/**
 * Parte los JSON de idiomas para que cada página cargue solo lo suyo.
 *
 * `src/i18n/locales/{en,es}.json` siguen siendo un archivo por idioma (el
 * backend sirve una copia idéntica), pero la web pública no tiene por qué
 * descargar los textos del panel en dos idiomas: `virtual:locales` expone un
 * cargador por idioma y parte (core / report / client / app).
 */
const LANGS = ['en', 'es']
const CORE = ['common', 'nav', 'languages', 'public', 'login']
/** Lo que se comparte por enlace con un cliente, además del informe. */
const CLIENT = ['monitor', 'siteaudit', 'proposal', 'share']
const PARTS: Record<string, (section: string) => boolean> = {
  core: s => CORE.includes(s),
  report: s => s === 'report',
  client: s => CLIENT.includes(s),
  app: s => !CORE.includes(s) && !CLIENT.includes(s) && s !== 'report',
}

export function localesPlugin(): Plugin {
  const file = (lang: string) => resolve(__dirname, `src/i18n/locales/${lang}.json`)
  return {
    name: 'imagina-locales',
    resolveId: id => (id.startsWith('virtual:locale') ? '\0' + id : undefined),
    load(id) {
      if (id === '\0virtual:locales') {
        const langs = LANGS.map(l => `${l}: { ${Object.keys(PARTS)
          .map(p => `${p}: () => import('virtual:locale/${l}/${p}')`).join(', ')} }`)
        return `export default { ${langs.join(', ')} }`
      }
      const m = /^\0virtual:locale\/(\w+)\/(\w+)$/.exec(id)
      if (!m) return
      this.addWatchFile(file(m[1]))
      const all = JSON.parse(readFileSync(file(m[1]), 'utf8')) as Record<string, unknown>
      const part = Object.fromEntries(Object.entries(all).filter(([s]) => PARTS[m[2]](s)))
      return `export default JSON.parse(${JSON.stringify(JSON.stringify(part))})`
    },
  }
}
