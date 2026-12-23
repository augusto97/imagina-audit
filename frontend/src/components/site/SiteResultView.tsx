import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ChevronDown, Download } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { formatMs } from '@/lib/utils'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import type { SitePage, SiteResult } from './types'

/** "/tienda/" en vez de la dirección completa: todas son del mismo sitio. */
export function pathOf(url: string): string {
  try {
    const u = new URL(url)
    return decodeURI(u.pathname) + u.search
  } catch { return url }
}

/** Dato que acompaña a un problema en una página concreta. */
function useIssueNote() {
  const { t } = useTranslation()
  return (code: string, value: unknown): string => {
    if (typeof value === 'number') {
      if (code === 'slow' || code === 'very_slow') return formatMs(value)
      if (code === 'unverified') return value === 0 ? t('siteaudit.no_response') : `HTTP ${value}`
      if (code === 'broken_page' || code === 'server_error') return `HTTP ${value}`
      return t(`siteaudit.note_${code}`, { count: value, defaultValue: '' })
    }
    if (typeof value === 'string') return `→ ${pathOf(value)}`
    if (Array.isArray(value)) return value.join(', ')
    return ''
  }
}

function toCsv(rows: (string | number)[][]): string {
  // Las celdas que empiezan por = + - @ se ejecutan como fórmula en Excel.
  const cell = (v: string | number) => `"${String(v).replace(/^([=+\-@])/, "'$1").replace(/"/g, '""')}"`
  return '\uFEFF' + rows.map((r) => r.map(cell).join(',')).join('\r\n')
}

/** Resultado de la revisión de un sitio. Lo ven el admin y el cliente. */
export default function SiteResultView({ result, domain }: { result: SiteResult; domain: string }) {
  const { t, i18n } = useTranslation()
  const note = useIssueNote()
  const [query, setQuery] = useState('')
  const s = result.summary
  const n = (v: number) => v.toLocaleString(i18n.language)

  const pages = useMemo(() => {
    const q = query.trim().toLowerCase()
    const rank: Record<string, number> = { critical: 0, warning: 1, unknown: 2, good: 3 }
    return result.pages
      .filter((p) => !q || `${p.url} ${p.title}`.toLowerCase().includes(q))
      .sort((a, b) => (rank[a.level] ?? 4) - (rank[b.level] ?? 4) || Object.keys(b.issues).length - Object.keys(a.issues).length)
  }, [result.pages, query])

  const download = () => {
    const rows: (string | number)[][] = [[t('siteaudit.csv_url'), 'HTTP', t('siteaudit.csv_title'), t('siteaudit.csv_description'), t('siteaudit.csv_words'), t('siteaudit.csv_ttfb'), t('siteaudit.csv_issues')]]
    for (const p of result.pages) {
      rows.push([p.url, p.status, p.title, p.description, p.words, p.ttfb, Object.keys(p.issues).map((c) => t(`siteaudit.issue_${c}`)).join('; ')])
    }
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob([toCsv(rows)], { type: 'text/csv;charset=utf-8' }))
    a.download = `${domain}.csv`
    a.click()
    setTimeout(() => URL.revokeObjectURL(a.href), 1000)
  }

  const tiles = [
    { label: t('siteaudit.tile_pages'), value: n(s.pages), hint: s.found > s.pages ? t('siteaudit.tile_found', { count: s.found, total: n(s.found) }) : '' },
    { label: t('siteaudit.tile_clean'), value: `${n(s.clean)}/${n(s.pages - s.unverified)}`, hint: '' },
    { label: t('siteaudit.tile_broken'), value: n(s.brokenLinks), hint: t('siteaudit.tile_checked', { count: s.linksChecked }) },
    { label: t('siteaudit.tile_ttfb'), value: formatMs(s.medianTtfb), hint: '' },
  ]

  return (
    <div className="space-y-4">
      <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {tiles.map((x) => (
          <div key={x.label} className="rounded-xl border border-[var(--border-default)] bg-white p-4">
            <dt className="text-sm text-[var(--text-secondary)]">{x.label}</dt>
            <dd className="mt-1 text-2xl font-bold tabular-nums text-[var(--text-primary)]">{x.value}</dd>
            {x.hint && <dd className="text-xs text-[var(--text-secondary)]">{x.hint}</dd>}
          </div>
        ))}
      </dl>

      {(!s.hasSitemap || s.soft404) && (
        <Card><CardContent className="space-y-2 p-4 text-sm text-[var(--text-secondary)]">
          {!s.hasSitemap && <p>{t('siteaudit.no_sitemap')}</p>}
          {s.soft404 && <p>{t('siteaudit.soft404')}</p>}
        </CardContent></Card>
      )}

      <Card>
        <CardHeader><CardTitle>{t('siteaudit.issues_title')}</CardTitle></CardHeader>
        <CardContent>
          {result.issues.length === 0 ? <p className="text-sm text-[var(--text-secondary)]">{t('siteaudit.no_issues')}</p> : (
            <div className="divide-y divide-[var(--border-default)]">
              {result.issues.map((i) => (
                <details key={i.code} className="group py-1">
                  <summary className="flex cursor-pointer list-none items-center gap-3 py-2 [&::-webkit-details-marker]:hidden">
                    <SemaphoreIcon level={i.level} />
                    <span className="min-w-0 flex-1 text-sm font-medium text-[var(--text-primary)]">{t(`siteaudit.issue_${i.code}`)}</span>
                    <span className="text-sm tabular-nums text-[var(--text-secondary)]">{t('siteaudit.n_pages', { count: i.pages.length })}</span>
                    <ChevronDown className="h-4 w-4 shrink-0 text-[var(--text-tertiary)] transition-transform group-open:rotate-180" strokeWidth={1.5} aria-hidden="true" />
                  </summary>
                  <div className="pb-3 pl-7 text-sm">
                    <p className="max-w-2xl text-[var(--text-secondary)]">{t(`siteaudit.help_${i.code}`)}</p>
                    <ul className="mt-2 space-y-1">
                      {i.pages.map((p) => (
                        <li key={p} className="flex flex-wrap gap-x-3 break-all">
                          <a href={result.pages[p].url} target="_blank" rel="noreferrer" className="text-[var(--accent-strong)] hover:underline">{pathOf(result.pages[p].url)}</a>
                          <span className="text-[var(--text-secondary)]">{note(i.code, result.pages[p].issues[i.code])}</span>
                        </li>
                      ))}
                    </ul>
                  </div>
                </details>
              ))}
            </div>
          )}
        </CardContent>
      </Card>

      {result.broken.length > 0 && (
        <Card>
          <CardHeader><CardTitle>{t('siteaudit.broken_title')}</CardTitle></CardHeader>
          <CardContent>
            <ul className="divide-y divide-[var(--border-default)] text-sm">
              {result.broken.map((b) => (
                <li key={b.url} className="py-2.5">
                  <p className="break-all"><span className="mr-2 rounded bg-red-50 px-1.5 py-0.5 text-xs font-medium text-red-800">HTTP {b.status}</span>{pathOf(b.url)}</p>
                  <p className="mt-1 break-all text-[var(--text-secondary)]">
                    {t('siteaudit.linked_from')} {b.pages.slice(0, 3).map((p) => pathOf(result.pages[p].url)).join(', ')}
                    {b.pages.length > 3 && ` ${t('siteaudit.and_more', { count: b.pages.length - 3 })}`}
                  </p>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      <Card>
        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
          <CardTitle>{t('siteaudit.pages_title')}</CardTitle>
          <div className="flex flex-wrap items-center gap-2">
            {result.pages.length > 10 && <Input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('siteaudit.search')} aria-label={t('siteaudit.search')} className="w-52" />}
            <Button variant="outline" size="sm" onClick={download}><Download className="h-4 w-4" strokeWidth={1.5} /> CSV</Button>
          </div>
        </CardHeader>
        <CardContent>
          <ul className="divide-y divide-[var(--border-default)]">
            {pages.map((p) => <PageRow key={p.url} page={p} note={note} />)}
          </ul>
          {pages.length === 0 && <p className="py-6 text-center text-sm text-[var(--text-secondary)]">{t('siteaudit.no_match')}</p>}
        </CardContent>
      </Card>
    </div>
  )
}

function PageRow({ page: p, note }: { page: SitePage; note: (code: string, value: unknown) => string }) {
  const { t } = useTranslation()
  const codes = Object.keys(p.issues)
  return (
    <li className="flex gap-3 py-3 text-sm">
      <span className="mt-0.5"><SemaphoreIcon level={p.level} /></span>
      <div className="min-w-0 flex-1">
        <a href={p.url} target="_blank" rel="noreferrer" className="break-all font-medium text-[var(--text-primary)] hover:underline">{pathOf(p.url)}</a>
        {p.title && <p className="break-words text-[var(--text-secondary)]">{p.title}</p>}
        {codes.length > 0 && (
          <ul className="mt-1.5 flex flex-wrap gap-1.5">
            {codes.map((c) => (
              <li key={c} className="rounded-md bg-[var(--bg-tertiary)] px-2 py-0.5 text-xs text-[var(--text-secondary)]">
                {[t(`siteaudit.issue_${c}`), note(c, p.issues[c])].filter((x) => x && !x.startsWith('→') && x.length < 70).join(' · ')}
              </li>
            ))}
          </ul>
        )}
      </div>
      <span className="shrink-0 text-xs tabular-nums text-[var(--text-secondary)]">
        {p.status === 200 ? formatMs(p.ttfb) : p.status ? `HTTP ${p.status}` : '—'}
      </span>
    </li>
  )
}
