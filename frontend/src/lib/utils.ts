import { type ClassValue, clsx } from 'clsx'
import { twMerge } from 'tailwind-merge'
import i18n from '@/i18n'

/**
 * Combina clases CSS con soporte para Tailwind merge
 */
export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs))
}

/**
 * Formatea un número como moneda usando el idioma activo de i18n.
 * Antes hardcodeaba 'es-CO' — un usuario con UI en inglés veía el
 * impacto económico formateado a la colombiana ($1.234.567 en vez
 * de $1,234,567).
 */
export function formatCurrency(amount: number, currency = 'USD', locale = i18n.language || 'en-US'): string {
  return new Intl.NumberFormat(locale, {
    style: 'currency',
    currencyDisplay: 'code',
    currency,
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  }).format(amount)
}

/** Precio en el idioma del documento: sin decimales si no los tiene. */
export function formatPrice(amount: number, currency: string, lang: string): string {
  const digits = Number.isInteger(amount) ? 0 : 2
  return new Intl.NumberFormat(lang, { style: 'currency', currencyDisplay: 'code', currency, minimumFractionDigits: digits, maximumFractionDigits: digits }).format(amount)
}

/** Tiempo legible en el idioma activo: "450 ms", "2,5 s". */
export function formatMs(ms: number | null | undefined): string {
  if (ms === null || ms === undefined || !Number.isFinite(ms)) return '—'
  return ms < 1000 ? `${Math.round(ms)} ms` : `${localNumber(ms / 1000, 1)} s`
}

/** Tamaño legible en el idioma activo: "12,4 KB", "1,85 MB". */
export function formatSize(bytes: number): string {
  if (bytes < 1024) return `${Math.round(bytes)} B`
  if (bytes < 1024 ** 2) return `${localNumber(bytes / 1024, 1)} KB`
  if (bytes < 1024 ** 3) return `${localNumber(bytes / 1024 ** 2, 2)} MB`
  return `${localNumber(bytes / 1024 ** 3, 2)} GB`
}

/**
 * Obtiene el color CSS para un nivel de semáforo
 */
export function getLevelColor(level: string): string {
  const colors: Record<string, string> = {
    critical: 'var(--color-critical)',
    warning: 'var(--color-warning)',
    good: 'var(--color-good)',
    excellent: 'var(--color-excellent)',
    info: 'var(--color-info)',
    unknown: 'var(--color-info)',
  }
  return colors[level] || colors.info
}

/** Color de texto para un nivel (más oscuro que el del aro, para que se lea). */
export function getLevelTextColor(level: string): string {
  return ['critical', 'warning', 'good', 'excellent'].includes(level)
    ? `var(--color-${level}-text)`
    : 'var(--color-info-text)'
}

/**
 * Obtiene la clase Tailwind para un nivel de semáforo
 */
export function getLevelClassName(level: string): string {
  const classes: Record<string, string> = {
    critical: 'text-red-700',
    warning: 'text-amber-800',
    good: 'text-emerald-700',
    excellent: 'text-emerald-800',
    info: 'text-gray-600',
    unknown: 'text-gray-600',
  }
  return classes[level] || classes.info
}

/**
 * Obtiene la etiqueta legible para un nivel de semáforo.
 * Usa i18next para localizar — se importa dinámicamente para evitar
 * dependencia circular con el store de config.
 */
export function getLevelLabel(level: string, t: (key: string) => string = i18n.t): string {
  const keys: Record<string, string> = {
    critical:  'common.level_critical',
    warning:   'common.level_warning',
    good:      'common.level_good',
    excellent: 'common.level_excellent',
    info:      'common.level_info',
    unknown:   'common.level_unknown',
  }
  return t(keys[level] || keys.unknown)
}

/** Número con decimales fijos y el separador del idioma activo ("2,3" / "2.3"). */
export function localNumber(value: number, digits = 0): string {
  const lang = (typeof document !== 'undefined' && document.documentElement.lang) || 'en'
  return value.toLocaleString(lang, { minimumFractionDigits: digits, maximumFractionDigits: digits })
}
