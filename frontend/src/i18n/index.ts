import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import LanguageDetector from 'i18next-browser-languagedetector'
import loaders from 'virtual:locales'

/**
 * i18next initialization.
 *
 * Los textos base (en, es) vienen con la app, partidos (ver
 * locales-plugin.ts): `core` para la web pública, `report` para los informes,
 * `client` para lo que se comparte con un cliente y `app` para el panel y las
 * cuentas. Cada página pide las partes que necesita
 * con `ensureLocale()` y solo se descarga el idioma activo.
 *
 * Los demás idiomas (los que registre el admin) llegan completos desde
 * `/api/frontend-locales.php?lang=X`, con el inglés como respaldo. Para en/es
 * ese endpoint devuelve solo los textos que el admin editó.
 *
 * Orden de detección: localStorage → navegador → <html lang>. Respaldo: 'en'.
 */

export type SupportedLanguage = string

// Lista mínima que siempre está disponible — se usa como fallback si la
// llamada a /api/languages falla en el boot.
export const FALLBACK_LANGUAGES: SupportedLanguage[] = ['en', 'es']

// Mapa de nombres nativos para códigos comunes. Si el backend no provee un
// nombre nativo custom, caemos a este (o al código en mayúsculas).
export const COMMON_LANGUAGE_NAMES: Record<string, string> = {
  en: 'English',
  es: 'Español',
  pt: 'Português',
  fr: 'Français',
  de: 'Deutsch',
  it: 'Italiano',
  nl: 'Nederlands',
  ca: 'Català',
  gl: 'Galego',
  eu: 'Euskara',
  ja: '日本語',
  zh: '中文',
  ko: '한국어',
  ru: 'Русский',
  pl: 'Polski',
  tr: 'Türkçe',
}

export type LocalePart = 'core' | 'report' | 'client' | 'app'

const FALLBACK = 'en'
/** Partes que la sesión ya necesitó: al cambiar de idioma se recargan todas. */
const neededParts = new Set<LocalePart>()
const loaded = new Map<string, Promise<void>>()

/** Idioma del que salen los textos base de `lang`. */
const baseLang = (lang: string) => (loaders[lang] ? lang : FALLBACK)
const shortCode = (lang: string | undefined) => (lang || FALLBACK).split('-')[0]

function loadPart(lang: string, part: LocalePart): Promise<void> {
  const key = `${lang}/${part}`
  let p = loaded.get(key)
  if (!p) {
    p = loaders[lang][part]().then(
      // overwrite=false: si ya llegaron textos editados por el admin, ganan.
      m => { i18n.addResourceBundle(lang, 'translation', m.default, true, false) },
      err => { loaded.delete(key); throw err },
    )
    loaded.set(key, p)
  }
  return p
}

/** Carga las partes indicadas para el idioma activo. */
export async function ensureLocale(...parts: LocalePart[]): Promise<void> {
  parts.forEach(p => neededParts.add(p))
  const lang = baseLang(shortCode(i18n.language))
  await Promise.all(parts.map(p => loadPart(lang, p)))
}

/**
 * Trae del servidor los textos editados por el admin (en/es) o el idioma
 * completo (los demás) y los aplica encima de los de la app.
 */
export async function loadLanguageBundle(lang: string): Promise<boolean> {
  try {
    const { default: api } = await import('@/lib/api')
    const res = await api.get<{ success: boolean; data: { lang: string; bundle: Record<string, unknown> } }>(
      '/frontend-locales.php',
      { params: loaders[lang] ? { lang, scope: 'overrides' } : { lang } },
    )
    const bundle = res.data?.data?.bundle
    if (bundle && typeof bundle === 'object') {
      if (Object.keys(bundle).length > 0) i18n.addResourceBundle(lang, 'translation', bundle, true, true)
      return true
    }
  } catch { /* sin red seguimos con los textos de la app */ }
  return false
}

/** Lo que hay fuera de i18n y también depende del idioma (los textos del admin). */
let prepareLanguage: (lang: string) => Promise<void> = async () => {}
export function onLanguageChange(prepare: typeof prepareLanguage) { prepareLanguage = prepare }

/** Cambia el idioma activo cargando antes lo que haga falta. */
export async function changeLanguageSafe(lang: string): Promise<void> {
  await Promise.all([prepareLanguage(lang), ...[...neededParts].map(p => loadPart(baseLang(lang), p))])
  if (!loaders[lang] && !i18n.hasResourceBundle(lang, 'translation')) await loadLanguageBundle(lang)
  await i18n.changeLanguage(lang)
  if (loaders[lang]) void loadLanguageBundle(lang)
}

/**
 * Muestra la página en el idioma del documento compartido (una propuesta en
 * inglés se lee en inglés) sin cambiar el que eligió quien la abre.
 */
export async function showInLanguage(lang: string): Promise<void> {
  if (shortCode(i18n.language) === lang) return
  const chosen = localStorage.getItem(LANG_KEY)
  await changeLanguageSafe(lang)
  if (chosen) localStorage.setItem(LANG_KEY, chosen)
  else localStorage.removeItem(LANG_KEY)
}

/** Vuelve al idioma de quien visita después de `showInLanguage`. */
export async function restoreLanguage(): Promise<void> {
  const chosen = localStorage.getItem(LANG_KEY)
  if (chosen && shortCode(chosen) !== shortCode(i18n.language)) await changeLanguageSafe(chosen)
}

/** ¿Está la página en este idioma? */
export const isCurrentLanguage = (lang: string | undefined) => !lang || shortCode(i18n.language) === lang

/** Traductor de un idioma concreto, para generar un documento en ese idioma. */
export async function translatorFor(lang: string, ...parts: LocalePart[]) {
  await Promise.all([...parts, 'core' as const].map(p => loadPart(baseLang(lang), p)))
  if (!loaders[lang] && !i18n.hasResourceBundle(lang, 'translation')) await loadLanguageBundle(lang)
  return i18n.getFixedT(lang)
}

const LANG_KEY = 'imagina_lang'

export const i18nReady = i18n
  .use(LanguageDetector)
  .use(initReactI18next)
  .init({
    resources: {},
    fallbackLng: FALLBACK,
    // Sin supportedLngs hardcodeado — i18next acepta cualquier lang code,
    // la validación real vive en el backend (Languages::find).
    interpolation: { escapeValue: false }, // React ya escapa
    react: { useSuspense: false },
    detection: {
      order: ['localStorage', 'navigator', 'htmlTag'],
      caches: ['localStorage'],
      lookupLocalStorage: LANG_KEY,
    },
    // En dev, log de missing keys para detectar strings sin traducir
    saveMissing: import.meta.env.DEV,
    missingKeyHandler: import.meta.env.DEV
      ? (lngs, _ns, key) => console.warn(`[i18n] missing key "${key}" for ${lngs.join(',')}`)
      : undefined,
  })

function syncHtmlLang(lang: string) {
  if (typeof document !== 'undefined') document.documentElement.lang = shortCode(lang)
}
i18n.on('languageChanged', syncHtmlLang)

/** Arranque: textos públicos del idioma detectado, antes del primer render. */
export async function bootLocale(): Promise<void> {
  await i18nReady
  const lang = shortCode(i18n.language)
  syncHtmlLang(lang)
  await ensureLocale('core')
  // Un idioma sin textos base en la app se espera para no parpadear en inglés.
  const bundle = loadLanguageBundle(lang)
  if (!loaders[lang]) await bundle
}

export default i18n
