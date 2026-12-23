/**
 * Tipos y utilidades compartidas por los componentes del waterfall.
 */

import { localNumber } from '@/lib/utils'

export interface NetworkRequest {
  url: string
  resourceType: string
  startTime: number
  endTime: number
  transferSize: number
  resourceSize: number
  statusCode: number
  mimeType: string
  protocol: string
  /** Momento en que empezó a usar la red (antes estuvo en cola). */
  networkStart?: number | null
  priority?: string
}

/** Momentos de la carga medidos en la misma escala que las peticiones (ms). */
export interface ObservedTimings {
  ttfb?: number | null
  fcp?: number | null
  lcp?: number | null
  dcl?: number | null
  load?: number | null
}

export interface CruxMetric {
  id: string
  label: string
  percentile: number | null
  category: string | null
  distributions: Array<{ min: number; max?: number; proportion: number }>
}

export interface CruxData {
  overallCategory: string | null
  metrics: CruxMetric[]
}

export interface ResourceBreakdownItem {
  resourceType: string
  label: string
  requestCount: number
  transferSize: number
}

export interface LighthouseAudit {
  id: string
  title: string
  description: string
  score: number | null
  impact: string
  displayValue: string
  group: string
  weight: number
}

/** Colores Pingdom-style por tipo de recurso. */
export const TYPE_COLORS: Record<string, string> = {
  Document: '#4CAF50',
  Stylesheet: '#2196F3',
  Script: '#FFC107',
  Image: '#9C27B0',
  Font: '#E91E63',
  XHR: '#00BCD4',
  Fetch: '#00BCD4',
  Media: '#FF5722',
  Other: '#9E9E9E',
}

/** Etiqueta visible para filtros de tipo de recurso. */
export const TYPE_LABELS: Record<string, string> = {
  Document: 'HTML',
  Stylesheet: 'CSS',
  Script: 'JS',
  Image: 'Images',
  Font: 'Fonts',
  XHR: 'XHR',
  Fetch: 'XHR',
  Media: 'Media',
  Other: 'Other',
}

/** Formatea bytes como B/KB/MB. */
export function formatSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${localNumber(bytes / 1024, 1)} KB`
  return `${localNumber(bytes / (1024 * 1024), 2)} MB`
}

/** Extrae el nombre de archivo del path de una URL (truncado a 45 chars). */
export function extractFilename(url: string): string {
  try {
    const u = new URL(url)
    const path = u.pathname
    const file = path.split('/').pop() || path
    return file.length > 45 ? file.substring(0, 42) + '...' : file
  } catch {
    return url.substring(0, 45)
  }
}

/**
 * Escala de tiempo del waterfall: hasta dónde llega el eje y sus marcas.
 *
 * El eje cubre toda la carga. Solo se recorta si unas pocas peticiones muy
 * tardías (chat, analítica) aplastarían el resto; esas barras se marcan como
 * cortadas en vez de fingir que terminan ahí.
 */
export function timeScale(requests: NetworkRequest[]): { max: number; end: number; ticks: number[] } {
  if (requests.length === 0) return { max: 1, end: 0, ticks: [] }
  const ends = requests.map(r => r.endTime).sort((a, b) => a - b)
  const end = ends[ends.length - 1]
  const p95 = ends[Math.floor((ends.length - 1) * 0.95)]
  const max = Math.max(1, ends.length >= 10 && end > p95 * 2 ? p95 * 1.25 : end * 1.02)
  const step = [50, 100, 200, 250, 500, 1000, 2000, 5000, 10000, 20000, 50000].find(s => max / s <= 7) ?? 100000
  const ticks: number[] = []
  for (let v = 0; v <= max; v += step) ticks.push(v)
  return { max, end, ticks }
}

/** 850 → "850 ms"; 2300 → "2,3 s" según el idioma. */
export function formatTime(ms: number, lang: string): string {
  if (ms < 1000) return `${Math.round(ms)} ms`
  return `${(ms / 1000).toLocaleString(lang, { minimumFractionDigits: 1, maximumFractionDigits: 2 })} s`
}

export type SortField = 'default' | 'url' | 'status' | 'size' | 'duration' | 'start'
