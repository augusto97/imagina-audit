import type { SemaphoreLevel } from '@/types/audit'

export type Period = 'month' | 'year' | 'once'
export const PERIODS: Period[] = ['month', 'year', 'once']

export interface ProposalLine { concept: string; detail: string; price: number | null; period: Period }
export interface ProposalItem { name: string; solution: string; level: SemaphoreLevel }

export interface ProposalData {
  lang: string
  client: string
  title: string
  intro: string
  url: string
  score: number
  level: SemaphoreLevel
  issues: { critical: number; warning: number }
  modules: { id: string; name: string; score: number; level: SemaphoreLevel }[]
  items: ProposalItem[]
  lines: ProposalLine[]
  currency: string
  validUntil: string | null
  terms: string
  /** Suma por periodo; `open` si alguna línea no tiene precio. */
  totals?: { period: Period; total: number; open: boolean }[]
}

export interface Proposal {
  auditId: string
  domain: string
  token: string | null
  updatedAt: string
  data: ProposalData
}

/** Fecha "2026-12-31" escrita en el idioma dado, sin desfase de zona horaria. */
export function formatDay(day: string, lang: string): string {
  const [y, m, d] = day.split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString(lang, { day: 'numeric', month: 'long', year: 'numeric' })
}

/** true si la fecha de validez ya pasó. */
export function isExpired(day: string | null): boolean {
  if (!day) return false
  const [y, m, d] = day.split('-').map(Number)
  return new Date(y, m - 1, d + 1).getTime() < Date.now()
}
