/** Fechas del servidor: 'Y-m-d H:i:s' en UTC (env.php fuerza UTC). */
export function parseServerDate(s: string | null | undefined): Date | null {
  if (!s) return null
  const iso = s.includes('T') ? s : s.replace(' ', 'T') + 'Z'
  const d = new Date(iso)
  return isNaN(d.getTime()) ? null : d
}

/** El año solo se escribe si no es el actual. */
const year = (d: Date) => (d.getFullYear() === new Date().getFullYear() ? undefined : 'numeric' as const)

export function formatDateTime(s: string | null | undefined, lang: string): string {
  const d = parseServerDate(s)
  return d ? d.toLocaleString(lang, { day: '2-digit', month: 'short', year: year(d), hour: '2-digit', minute: '2-digit' }) : '—'
}

export function formatDay(s: string | null | undefined, lang: string): string {
  const d = parseServerDate(s)
  return d ? d.toLocaleDateString(lang, { day: 'numeric', month: 'short', year: year(d) }) : '—'
}
