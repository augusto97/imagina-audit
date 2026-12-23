import { useState, useMemo, useId } from 'react'
import { useTranslation } from 'react-i18next'
import { ExternalLink, Search } from 'lucide-react'
import { Input } from '@/components/ui/input'
import {
  type NetworkRequest, type CruxData, type ResourceBreakdownItem, type LighthouseAudit,
  type ObservedTimings, type SortField,
  TYPE_COLORS, TYPE_LABELS, formatTime, extractFilename, timeScale,
} from './helpers'
import { SortHeader } from './SortHeader'
import { PageDetailsSection } from './PageDetailsSection'
import { CruxSection } from './CruxSection'
import { StructureAuditsSection } from './StructureAuditsSection'
import { PerformanceDetails } from './PerformanceDetails'
import { formatSize } from '@/lib/utils'

export interface WaterfallMilestone { label: string; time: number; color: string }

export interface WaterfallViewProps {
  url: string
  domain: string
  requests: NetworkRequest[]
  milestones: WaterfallMilestone[]
  cruxData?: CruxData | null
  resourceBreakdown?: ResourceBreakdownItem[]
  lighthouseAudits?: LighthouseAudit[]
  lcpElement?: Record<string, string> | null
  clsElements?: Array<Record<string, unknown>>
  mainThreadWork?: Array<{ group: string; duration: number }>
}

/**
 * Líneas verticales del waterfall. Prefiere los momentos observados, que
 * están en la misma escala que las peticiones; los valores de la nota pueden
 * venir simulados para una red más lenta.
 */
export function buildMilestones(v: ObservedTimings, observed?: ObservedTimings | null): WaterfallMilestone[] {
  const src = observed && Object.values(observed).some(x => typeof x === 'number') ? observed : v
  const defs: Array<[keyof ObservedTimings, string, string]> = [
    ['ttfb', 'TTFB', '#4F46E5'], ['fcp', 'FCP', '#047857'], ['lcp', 'LCP', '#B45309'], ['load', 'Load', '#B91C1C'],
  ]
  return defs
    .flatMap(([k, label, color]) => (typeof src[k] === 'number' && src[k]! > 0 ? [{ label, time: src[k]!, color }] : []))
    .sort((a, b) => a.time - b.time)
}

const COLS = 'grid grid-cols-[1fr_auto_auto] md:grid-cols-[minmax(150px,1fr)_52px_66px_minmax(0,3fr)]'

/**
 * Waterfall con filtros, orden y detalle por petición, más los datos de
 * apoyo (elemento LCP, usuarios reales, recursos, auditorías).
 */
export default function WaterfallView({
  url, domain, requests, milestones,
  cruxData = null, resourceBreakdown = [], lighthouseAudits = [],
  lcpElement = null, clsElements = [], mainThreadWork = [],
}: WaterfallViewProps) {
  const { t, i18n } = useTranslation()
  const uid = useId()
  const [filterType, setFilterType] = useState('All')
  const [filterOrigin, setFilterOrigin] = useState<'all' | 'local' | 'external'>('all')
  const [search, setSearch] = useState('')
  const [expanded, setExpanded] = useState<NetworkRequest | null>(null)
  const [sortBy, setSortBy] = useState<SortField>('default')
  const [sortDir, setSortDir] = useState<'asc' | 'desc'>('asc')

  const time = (ms: number) => formatTime(ms, i18n.language)
  const siteDomain = useMemo(() => {
    try { return new URL(url).hostname.replace(/^www\./, '') } catch { return domain }
  }, [url, domain])

  const filtered = useMemo(() => {
    const isLocal = (u: string) => {
      try {
        const h = new URL(u).hostname
        return h === siteDomain || h.endsWith('.' + siteDomain)
      } catch { return false }
    }
    const q = search.trim().toLowerCase()
    const items = requests.filter(r =>
      (filterType === 'All' || (TYPE_LABELS[r.resourceType] || 'Other') === filterType) &&
      (filterOrigin === 'all' || isLocal(r.url) === (filterOrigin === 'local')) &&
      (!q || r.url.toLowerCase().includes(q)))
    if (sortBy === 'default') return items
    const value = (r: NetworkRequest): string | number => ({
      url: extractFilename(r.url).toLowerCase(), status: r.statusCode, size: r.transferSize,
      duration: r.endTime - r.startTime, start: r.startTime,
    })[sortBy]
    return [...items].sort((a, b) => {
      const va = value(a), vb = value(b)
      return (va < vb ? -1 : va > vb ? 1 : 0) * (sortDir === 'asc' ? 1 : -1)
    })
  }, [requests, filterType, filterOrigin, search, siteDomain, sortBy, sortDir])

  const scale = useMemo(() => timeScale(requests), [requests])
  const pct = (ms: number) => Math.min(100, Math.max(0, (ms / scale.max) * 100))
  const types = useMemo(() => ['All', ...new Set(requests.map(r => TYPE_LABELS[r.resourceType] || 'Other'))], [requests])
  const totalSize = useMemo(() => filtered.reduce((s, r) => s + r.transferSize, 0), [filtered])
  const lastEnd = useMemo(() => filtered.reduce((m, r) => Math.max(m, r.endTime), 0), [filtered])
  const visibleMarks = milestones.filter(m => m.time <= scale.max)
  // Etiquetas en dos filas; la que no quepa se lee en la leyenda.
  const rowEnd = [-10, -10]
  const markLabels = visibleMarks.flatMap(m => {
    const at = pct(m.time)
    const row = rowEnd.findIndex(end => at - end >= 0)
    if (row < 0) return []
    rowEnd[row] = at + 7
    return [{ ...m, at, row }]
  })

  const handleSort = (field: Exclude<SortField, 'default'>) => {
    if (field !== sortBy) {
      setSortBy(field)
      setSortDir(field === 'size' || field === 'duration' ? 'desc' : 'asc')
    } else if ((field === 'size') === (sortDir === 'desc')) {
      setSortDir(d => (d === 'asc' ? 'desc' : 'asc'))
    } else {
      setSortBy('default')
    }
    setExpanded(null)
  }

  const chip = (on: boolean) =>
    `rounded-md px-2.5 py-1.5 text-xs font-medium cursor-pointer ${on ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200'}`

  return (
    <div className="space-y-4">
      <div>
        <h2 className="text-lg font-semibold text-[var(--text-primary)]">{t('settings.waterfall_title')}</h2>
        <p className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[var(--text-secondary)]">
          <a href={url} target="_blank" rel="noreferrer" className="flex items-center gap-1 text-[var(--accent-strong)] hover:underline">
            {domain} <ExternalLink className="h-3 w-3" aria-hidden="true" />
          </a>
          <span className="tabular-nums">{t('settings.waterfall_requests', { count: requests.length })}</span>
          <span className="tabular-nums">{formatSize(requests.reduce((s, r) => s + r.transferSize, 0))}</span>
          <span className="tabular-nums">{time(scale.end)}</span>
        </p>
      </div>

      {/* Filtros */}
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative w-full sm:w-64">
          <Search className="absolute left-2.5 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-gray-600" aria-hidden="true" />
          <Input value={search} onChange={e => setSearch(e.target.value)} aria-label={t('settings.waterfall_search_placeholder')}
            placeholder={t('settings.waterfall_search_placeholder')} className="h-8 pl-8 text-xs" />
        </div>
        <div className="flex flex-wrap gap-1" role="group" aria-label={t('settings.waterfall_detail_type')}>
          {types.map(type => (
            <button key={type} type="button" aria-pressed={filterType === type} onClick={() => setFilterType(type)} className={chip(filterType === type)}>
              {type === 'All' ? t('settings.waterfall_origin_all') : t(`settings.wf_type_${type.toLowerCase()}`, type)}
            </button>
          ))}
        </div>
        <div className="flex flex-wrap gap-1 sm:border-l sm:border-gray-200 sm:pl-2" role="group" aria-label={t('settings.waterfall_origin_label')}>
          {(['all', 'local', 'external'] as const).map(v => (
            <button key={v} type="button" aria-pressed={filterOrigin === v} onClick={() => setFilterOrigin(v)} className={chip(filterOrigin === v)}>
              {t(`settings.waterfall_origin_${v}`)}
            </button>
          ))}
        </div>
      </div>

      <div className="overflow-hidden rounded-lg border border-gray-200">
        {/* Cabecera: columnas y eje de tiempo alineado con las barras */}
        <div className={`${COLS} items-end border-b border-gray-200 bg-gray-50 text-xs font-medium text-gray-600`}>
          <SortHeader label={t('settings.waterfall_col_file')} field="url" current={sortBy} dir={sortDir} onSort={handleSort} className="px-3 py-2" />
          <SortHeader label={t('settings.waterfall_col_status')} field="status" current={sortBy} dir={sortDir} onSort={handleSort} className="px-1 py-2" />
          <SortHeader label={t('settings.waterfall_col_size')} field="size" current={sortBy} dir={sortDir} onSort={handleSort} className="justify-end px-2 py-2" />
          <div className="relative col-span-3 mx-3 h-6 md:col-span-1 md:mx-4 md:h-11" aria-hidden="true">
            {scale.ticks.map(v => (
              <span key={v} className="absolute bottom-1 -translate-x-1/2 text-[11px] font-normal tabular-nums" style={{ left: `${pct(v)}%` }}>
                {v === 0 ? '0' : time(v)}
              </span>
            ))}
            {markLabels.map(m => (
              <span key={m.label} className="absolute hidden text-[11px] font-bold leading-none md:block"
                style={{ left: `${m.at}%`, top: m.row ? 16 : 4, color: m.color, transform: m.at > 90 ? 'translateX(-100%)' : 'translateX(3px)' }}>
                {m.label}
              </span>
            ))}
          </div>
        </div>

        {filtered.length === 0 && (
          <p className="px-3 py-8 text-center text-sm text-gray-600">{t('settings.waterfall_no_match')}</p>
        )}

        {filtered.map((req, i) => {
          const left = Math.min(pct(req.startTime), 99.5)
          const cut = req.endTime > scale.max
          const width = Math.max(0.4, Math.min(pct(req.endTime), 100) - left)
          const start = req.networkStart
          const queued = typeof start === 'number' && start > req.startTime ? Math.min(width, pct(start) - left) : 0
          const color = TYPE_COLORS[req.resourceType] || TYPE_COLORS.Other
          const duration = req.endTime - req.startTime
          const isOpen = expanded === req
          const labelLeft = left + width > 86
          return (
            <div key={`${req.url}-${req.startTime}-${i}`} className="border-b border-gray-100 last:border-0">
              <button type="button" aria-expanded={isOpen} aria-controls={`${uid}-${i}`} onClick={() => setExpanded(isOpen ? null : req)}
                className={`${COLS} w-full cursor-pointer items-center text-left text-xs ${isOpen ? 'bg-blue-50' : 'hover:bg-gray-50'}`}>
                <span className="flex min-w-0 items-center gap-1.5 px-3 pt-1.5 md:pb-1.5">
                  <span className="h-2.5 w-2.5 shrink-0 rounded-sm" style={{ backgroundColor: color }} />
                  <span className="truncate text-gray-800" title={req.url}>{extractFilename(req.url) || '/'}</span>
                </span>
                <span className={`px-1 pt-1.5 tabular-nums md:pb-1.5 ${req.statusCode >= 400 ? 'font-semibold text-red-700' : 'text-gray-600'}`}>{req.statusCode || '—'}</span>
                <span className="px-2 pt-1.5 text-right tabular-nums text-gray-600 md:pb-1.5">{formatSize(req.transferSize)}</span>
                <span className="relative col-span-3 mx-3 my-1 block h-4 md:col-span-1 md:mx-4 md:h-5">
                  {scale.ticks.map(v => <span key={v} className="absolute top-0 h-full w-px bg-gray-100" style={{ left: `${pct(v)}%` }} />)}
                  {visibleMarks.map(m => <span key={m.label} className="absolute -top-1 bottom-[-4px] w-px opacity-40" style={{ left: `${pct(m.time)}%`, backgroundColor: m.color }} />)}
                  <span className={`absolute z-[1] h-full overflow-hidden ${cut ? 'rounded-l-[3px]' : 'rounded-[3px]'}`} style={{ left: `${left}%`, width: `${width}%`, minWidth: 2, backgroundColor: color }}>
                    {queued > 0 && <span className="absolute inset-y-0 left-0 bg-white/60" style={{ width: `${(queued / width) * 100}%` }} />}
                  </span>
                  <span className="absolute top-0 z-[2] whitespace-nowrap px-1 text-[11px] leading-4 tabular-nums text-gray-700 md:leading-5"
                    style={labelLeft ? { right: `${100 - left}%` } : { left: `${left + width}%` }}>
                    {time(duration)}{cut && ' ›'}
                  </span>
                </span>
              </button>

              {isOpen && (
                <div id={`${uid}-${i}`} className="border-t border-gray-200 bg-gray-50 px-4 py-3 text-xs">
                  <a href={req.url} target="_blank" rel="noreferrer" className="break-all text-blue-700 hover:underline">{req.url}</a>
                  <dl className="mt-2 grid grid-cols-2 gap-x-6 gap-y-1.5 sm:grid-cols-4">
                    {([
                      ['type', t(`settings.wf_type_${(TYPE_LABELS[req.resourceType] || 'Other').toLowerCase()}`)],
                      ['protocol', req.protocol || '—'],
                      ['mime', req.mimeType || '—'],
                      ...(req.priority ? [['priority', req.priority]] : []),
                      ['size', formatSize(req.transferSize)],
                      ['uncompressed', formatSize(req.resourceSize)],
                      ['start', time(req.startTime)],
                      ...(typeof start === 'number' && start - req.startTime >= 1 ? [['queued', time(start - req.startTime)]] : []),
                      ['end', time(req.endTime)],
                      ['duration', time(duration)],
                    ] as Array<[string, string]>).map(([k, v]) => (
                      <div key={k} className="flex gap-1">
                        <dt className="text-gray-600">{t(`settings.waterfall_detail_${k}`)}:</dt>
                        <dd className="min-w-0 break-words font-medium tabular-nums text-gray-900">{v}</dd>
                      </div>
                    ))}
                  </dl>
                </div>
              )}
            </div>
          )
        })}

        <div className="flex flex-wrap gap-x-4 gap-y-1 border-t border-gray-200 bg-gray-50 px-3 py-2 text-xs font-medium tabular-nums text-gray-700" role="status">
          <span>{t('settings.waterfall_footer_requests', { count: filtered.length })}</span>
          <span>{formatSize(totalSize)}</span>
          <span>{time(lastEnd)}</span>
        </div>
      </div>

      {/* Leyenda: solo lo que aparece en esta página */}
      <div className="flex flex-wrap gap-x-4 gap-y-1.5 text-xs text-gray-700">
        {types.filter(x => x !== 'All').map(label => (
          <span key={label} className="flex items-center gap-1.5">
            <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: TYPE_COLORS[Object.keys(TYPE_LABELS).find(k => TYPE_LABELS[k] === label) || 'Other'] }} />
            {t(`settings.wf_type_${label.toLowerCase()}`, label)}
          </span>
        ))}
        {milestones.map(m => (
          <span key={m.label} className="flex items-center gap-1.5 tabular-nums">
            <span className="h-3 w-0.5" style={{ backgroundColor: m.color }} /> {m.label} {time(m.time)}
          </span>
        ))}
      </div>

      {resourceBreakdown.length > 0 && <PageDetailsSection data={resourceBreakdown} />}
      <PerformanceDetails lcpElement={lcpElement} clsElements={clsElements} mainThreadWork={mainThreadWork} />
      {cruxData && cruxData.metrics.length > 0 && <CruxSection data={cruxData} />}
      {lighthouseAudits.length > 0 && <StructureAuditsSection audits={lighthouseAudits} />}
    </div>
  )
}
