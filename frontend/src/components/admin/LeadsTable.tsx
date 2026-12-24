import { useEffect, useState, useCallback } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Search, ChevronLeft, ChevronRight, SearchX, Download, Copy } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableHeader, TableBody, TableRow, TableHead, TableCell } from '@/components/ui/table'
import { Select, SelectTrigger, SelectValue, SelectContent, SelectItem } from '@/components/ui/select'
import { useAdmin } from '@/hooks/useAdmin'
import api from '@/lib/api'
import { LeadsSummaryTiles } from './leads/LeadsSummaryTiles'
import { LeadsBulkBar } from './leads/LeadsBulkBar'
import { ActiveFiltersBar, type FilterChip } from './leads/ActiveFiltersBar'
import { MoreFiltersPopover } from './leads/MoreFiltersPopover'
import { DomainCell } from './leads/DomainCell'
import { LeadActionsCell } from './leads/LeadActionsCell'
import { ScorePill } from './leads/ScorePill'
import type { Lead, LeadsSummary } from '@/types/lead'

type MainFilter = 'all' | 'with_contact' | 'critical' | 'warning' | 'this_week' | 'this_month'
type Sort = 'date_desc' | 'date_asc' | 'score_asc' | 'score_desc' | 'domain_asc'
type Dimensional = 'any' | 'yes' | 'no'

/**
 * Tabla de leads completa. Composición:
 *   - SummaryTiles (7 contadores globales, clickeables para filtrar)
 *   - Controls row (search + sort + CSV)
 *   - Tabla con DomainCell + ScorePill + LeadActionsCell
 *   - Paginación
 *
 * El click en una fila abre el detalle del lead (los action icons hacen
 * stopPropagation). El filtro activo se sincroniza con los tiles
 * (un solo filtro activo a la vez, para que sea fácil entender el estado).
 */
export default function LeadsTable() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const { fetchLeads, deleteLead, pinAudit, bulkLeads } = useAdmin()
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const [bulkBusy, setBulkBusy] = useState(false)
  const [leads, setLeads] = useState<Lead[]>([])
  const [summary, setSummary] = useState<LeadsSummary | null>(null)
  const [total, setTotal] = useState(0)
  const [totalPages, setTotalPages] = useState(0)
  const [page, setPage] = useState(1)
  const [pageSize, setPageSize] = useState(20)
  const [loading, setLoading] = useState(true)

  const [mainFilter, setMainFilter] = useState<MainFilter>(() => (searchParams.get('filter') === 'with_contact' ? 'with_contact' : 'all'))
  const [filterWp, setFilterWp] = useState<Dimensional>('any')
  const [filterSnap, setFilterSnap] = useState<Dimensional>('any')
  const [filterPinned, setFilterPinned] = useState<Dimensional>('any')
  const [sort, setSort] = useState<Sort>('date_desc')

  const [searchInput, setSearchInput] = useState('')
  const [search, setSearch] = useState('')
  useEffect(() => {
    const t = setTimeout(() => { setSearch(searchInput); setPage(1) }, 500)
    return () => clearTimeout(t)
  }, [searchInput])

  const loadLeads = useCallback(async () => {
    setLoading(true)
    try {
      const data = await fetchLeads({
        page, limit: pageSize,
        filter: mainFilter,
        sort, search,
        wp: filterWp, snapshot: filterSnap, pinned: filterPinned,
      })
      setLeads(data.leads)
      setTotal(data.total)
      setTotalPages(data.totalPages)
      setSummary(data.summary || null)
    } catch { /* handled */ }
    setLoading(false)
  }, [fetchLeads, page, pageSize, mainFilter, sort, search, filterWp, filterSnap, filterPinned])

  useEffect(() => { loadLeads() }, [loadLeads])

  // ─── Handlers de acciones de fila ────────────────────────────────
  const handleOpen = useCallback((lead: Lead) => navigate(`/admin/leads/${lead.id}`), [navigate])

  const handleTogglePin = useCallback(async (lead: Lead) => {
    try {
      await pinAudit(lead.id, !lead.isPinned)
      toast.success(lead.isPinned ? t('leads.toast_unprotected') : t('leads.toast_protected'))
      loadLeads()
    } catch { toast.error(t('leads.toast_protect_failed')) }
  }, [pinAudit, loadLeads, t])

  const handleDelete = useCallback(async (lead: Lead) => {
    try {
      await deleteLead(lead.id)
      toast.success(t('common.success'))
      loadLeads()
    } catch (err: unknown) {
      const axiosErr = err as { response?: { status?: number; data?: { error?: string } } }
      toast.error(axiosErr.response?.data?.error || t('common.error'))
    }
  }, [deleteLead, loadLeads, t])

  const copyEmail = (email: string, e: React.MouseEvent) => {
    e.stopPropagation()
    navigator.clipboard.writeText(email)
    toast.success(t('leads.toast_email_copied'))
  }

  // ─── Selección múltiple (C.1) ──────────────────────────────────
  const allOnPageIds = leads.map(l => l.id)
  const allOnPageSelected = allOnPageIds.length > 0 && allOnPageIds.every(id => selected.has(id))
  const someOnPageSelected = allOnPageIds.some(id => selected.has(id))

  const toggleRow = (id: string) => {
    setSelected(prev => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id); else next.add(id)
      return next
    })
  }

  const toggleAllOnPage = () => {
    setSelected(prev => {
      const next = new Set(prev)
      if (allOnPageSelected) {
        allOnPageIds.forEach(id => next.delete(id))
      } else {
        allOnPageIds.forEach(id => next.add(id))
      }
      return next
    })
  }

  const clearSelection = () => setSelected(new Set())

  const runBulk = async (action: 'delete' | 'pin' | 'unpin') => {
    const ids = Array.from(selected)
    if (ids.length === 0) return
    if (action === 'delete' && !window.confirm(t('leads.bulk_confirm_delete', { count: ids.length }))) return

    setBulkBusy(true)
    try {
      const res = await bulkLeads(ids, action)
      if (res) {
        if (action === 'delete') {
          const msg = res.skipped > 0
            ? t('leads.bulk_result_delete_with_skipped', { processed: res.processed, skipped: res.skipped })
            : t('leads.bulk_result_delete', { processed: res.processed })
          toast.success(msg)
        } else {
          toast.success(action === 'pin'
            ? t('leads.bulk_result_protected', { count: res.processed })
            : t('leads.bulk_result_unprotected', { count: res.processed }))
        }
      }
      clearSelection()
      loadLeads()
    } catch { toast.error(t('leads.toast_bulk_failed')) }
    setBulkBusy(false)
  }

  // ─── Filter derivado (qué tile está activo) ─────────────────────
  const activeFilter = filterWp === 'yes' ? 'wp_yes'
    : filterSnap === 'yes' ? 'snap_yes'
    : filterPinned === 'yes' ? 'pin_yes'
    : mainFilter

  // ─── Chips de filtros activos (labels amigables) ────────────────
  const resetAll = () => {
    setMainFilter('all'); setFilterWp('any'); setFilterSnap('any'); setFilterPinned('any')
    setSearchInput(''); setSearch(''); setPage(1)
  }

  const mainFilterLabels: Record<MainFilter, string> = {
    all:          t('common.all'),
    with_contact: t('leads.filter_label_with_contact'),
    critical:     t('leads.filter_label_critical'),
    warning:      t('leads.filter_label_warning'),
    this_week:    t('leads.filter_label_this_week'),
    this_month:   t('leads.filter_label_this_month'),
  }

  const chips: FilterChip[] = []
  if (mainFilter !== 'all') {
    chips.push({ key: 'main', label: mainFilterLabels[mainFilter], onRemove: () => { setMainFilter('all'); setPage(1) } })
  }
  if (filterWp !== 'any') {
    chips.push({ key: 'wp', label: filterWp === 'yes' ? t('leads.filter_chip_wp_yes') : t('leads.filter_chip_wp_no'), onRemove: () => { setFilterWp('any'); setPage(1) } })
  }
  if (filterSnap !== 'any') {
    chips.push({ key: 'snap', label: filterSnap === 'yes' ? t('leads.filter_chip_snapshot_yes') : t('leads.filter_chip_snapshot_no'), onRemove: () => { setFilterSnap('any'); setPage(1) } })
  }
  if (filterPinned !== 'any') {
    chips.push({ key: 'pin', label: filterPinned === 'yes' ? t('leads.filter_chip_pinned_yes') : t('leads.filter_chip_pinned_no'), onRemove: () => { setFilterPinned('any'); setPage(1) } })
  }
  if (search) {
    chips.push({ key: 'search', label: `"${search}"`, onRemove: () => { setSearchInput(''); setSearch(''); setPage(1) } })
  }

  const applyTileFilter = (key: string) => {
    // Reset todos los filtros al cambiar — un solo tile activo a la vez
    setFilterWp('any'); setFilterSnap('any'); setFilterPinned('any')
    setPage(1)
    if (key === 'wp_yes') { setMainFilter('all'); setFilterWp('yes') }
    else if (key === 'snap_yes') { setMainFilter('all'); setFilterSnap('yes') }
    else if (key === 'pin_yes') { setMainFilter('all'); setFilterPinned('yes') }
    else setMainFilter(key as MainFilter)
  }

  // ─── CSV Export ─────────────────────────────────────────────────
  const [exporting, setExporting] = useState(false)
  const exportCsv = async () => {
    setExporting(true)
    try {
      const res = await api.get('/admin/export-leads.php', {
        params: { filter: mainFilter, search, wp: filterWp, snapshot: filterSnap, pinned: filterPinned },
        responseType: 'blob',
      })
      const url = URL.createObjectURL(res.data)
      const a = document.createElement('a')
      a.href = url
      a.download = `imagina-audit-leads-${new Date().toISOString().slice(0, 10)}.csv`
      a.click()
      URL.revokeObjectURL(url)
      toast.success(t('leads.toast_csv_ok'))
    } catch { toast.error(t('leads.toast_csv_failed')) }
    setExporting(false)
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('leads.title')}</h1>
        <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('leads.subtitle_click_row')}</p>
      </div>

      {/* Summary tiles (clickeables) */}
      {summary && (
        <LeadsSummaryTiles
          summary={summary}
          activeFilter={activeFilter}
          onFilter={applyTileFilter}
        />
      )}

      {/* Controls */}
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative min-w-[240px] flex-1">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-tertiary)]" strokeWidth={1.5} />
          <Input
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
            placeholder={t('leads.search_placeholder')}
            aria-label={t('leads.search_placeholder')}
            className="pl-9"
          />
        </div>
        <Select value={sort} onValueChange={(v) => { setSort(v as Sort); setPage(1) }}>
          <SelectTrigger className="w-[170px]" aria-label={t('leads.sort_label')}><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem value="date_desc">{t('leads.sort_date_desc')}</SelectItem>
            <SelectItem value="date_asc">{t('leads.sort_date_asc')}</SelectItem>
            <SelectItem value="score_asc">{t('leads.sort_score_asc')}</SelectItem>
            <SelectItem value="score_desc">{t('leads.sort_score_desc')}</SelectItem>
            <SelectItem value="domain_asc">{t('leads.sort_domain_asc')}</SelectItem>
          </SelectContent>
        </Select>
        <MoreFiltersPopover
          mainFilter={mainFilter}
          onMainFilterChange={(v) => { setMainFilter(v as MainFilter); setPage(1) }}
          filterWp={filterWp}
          onFilterWpChange={(v) => { setFilterWp(v); setPage(1) }}
          filterSnap={filterSnap}
          onFilterSnapChange={(v) => { setFilterSnap(v); setPage(1) }}
          filterPinned={filterPinned}
          onFilterPinnedChange={(v) => { setFilterPinned(v); setPage(1) }}
        />
        <Button variant="outline" size="sm" onClick={exportCsv} disabled={exporting}>
          <Download className="h-4 w-4" strokeWidth={1.5} />
          <span className="hidden sm:inline">{exporting ? t('leads.exporting') : t('leads.export_csv')}</span>
        </Button>
      </div>

      {/* Chips de filtros activos */}
      <ActiveFiltersBar chips={chips} onClearAll={resetAll} />

      {/* Bulk bar (sticky, solo visible con selección) */}
      <LeadsBulkBar
        count={selected.size}
        busy={bulkBusy}
        onClear={clearSelection}
        onPin={() => runBulk('pin')}
        onUnpin={() => runBulk('unpin')}
        onDelete={() => runBulk('delete')}
      />

      {/* Table */}
      <Card className="overflow-hidden py-0">
        <CardContent className="p-0">
          {loading ? (
            <div className="space-y-3 p-6">
              {[...Array(5)].map((_, i) => <Skeleton key={i} className="h-12 rounded-lg" />)}
            </div>
          ) : leads.length === 0 ? (
            <div className="flex flex-col items-center gap-3 py-16 text-[var(--text-tertiary)]">
              <SearchX className="h-10 w-10" strokeWidth={1} />
              <p className="text-sm">{t('leads.empty_no_results')}</p>
              {chips.length > 0 && (
                <Button variant="outline" size="sm" onClick={resetAll}>{t('leads.clear_filters')}</Button>
              )}
            </div>
          ) : (
            <Table>
              <TableHeader>
                <TableRow className="hover:bg-transparent">
                  <TableHead className="hidden w-[40px] sm:table-cell">
                    <input
                      type="checkbox"
                      checked={allOnPageSelected}
                      ref={(el) => { if (el) el.indeterminate = !allOnPageSelected && someOnPageSelected }}
                      onChange={toggleAllOnPage}
                      aria-label={t('leads.select_all')}
                      className="h-4 w-4 cursor-pointer accent-[var(--accent-primary)]"
                    />
                  </TableHead>
                  <TableHead className="hidden w-[110px] sm:table-cell">{t('leads.col_date')}</TableHead>
                  <TableHead>{t('leads.col_domain')}</TableHead>
                  <TableHead className="hidden lg:table-cell">{t('leads.col_email')}</TableHead>
                  <TableHead className="hidden lg:table-cell">{t('leads.col_whatsapp')}</TableHead>
                  <TableHead className="w-[80px]">{t('leads.col_score')}</TableHead>
                  <TableHead className="hidden text-right sm:table-cell">{t('common.actions')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {leads.map((lead) => (
                  <TableRow
                    key={lead.id}
                    onClick={() => handleOpen(lead)}
                    className={`cursor-pointer hover:bg-[var(--bg-tertiary)]/40 ${selected.has(lead.id) ? 'bg-[var(--accent-primary)]/5' : ''}`}
                  >
                    <TableCell className="hidden w-[40px] sm:table-cell" onClick={(e) => e.stopPropagation()}>
                      <input
                        type="checkbox"
                        checked={selected.has(lead.id)}
                        onChange={() => toggleRow(lead.id)}
                        aria-label={t('leads.select_one', { domain: lead.domain })}
                        className="h-4 w-4 cursor-pointer accent-[var(--accent-primary)]"
                      />
                    </TableCell>
                    <TableCell className="hidden whitespace-nowrap text-xs sm:table-cell text-[var(--text-tertiary)]">
                      <div>
                        <span>{new Date(lead.createdAt).toLocaleDateString(i18n.language, { day: '2-digit', month: '2-digit', year: '2-digit' })}</span>
                        <span className="block text-[11px] text-[var(--text-tertiary)]">
                          {new Date(lead.createdAt).toLocaleTimeString(i18n.language, { hour: '2-digit', minute: '2-digit' })}
                        </span>
                      </div>
                    </TableCell>
                    <TableCell>
                      <DomainCell lead={lead} />
                      <span className="ml-[46px] mt-1 block text-[11px] text-[var(--text-tertiary)] sm:hidden">
                        {new Date(lead.createdAt).toLocaleDateString(i18n.language, { day: 'numeric', month: 'short', year: 'numeric' })}
                      </span>
                    </TableCell>
                    <TableCell className="hidden lg:table-cell">
                      {lead.leadEmail ? (
                        <button
                          onClick={(e) => copyEmail(lead.leadEmail!, e)}
                          className="group inline-flex items-center gap-1 text-xs text-blue-700 hover:underline"
                          title={t('leads.copy_email')}
                        >
                          <span className="max-w-[180px] truncate">{lead.leadEmail}</span>
                          <Copy className="h-3 w-3 opacity-0 transition-opacity group-hover:opacity-100" />
                        </button>
                      ) : <span className="text-[var(--text-tertiary)]">—</span>}
                    </TableCell>
                    <TableCell className="hidden lg:table-cell">
                      {lead.leadWhatsapp ? (
                        <a
                          href={`https://wa.me/${lead.leadWhatsapp.replace(/[^0-9]/g, '')}`}
                          target="_blank"
                          rel="noreferrer"
                          onClick={(e) => e.stopPropagation()}
                          className="text-xs text-emerald-700 hover:underline"
                        >
                          {lead.leadWhatsapp}
                        </a>
                      ) : <span className="text-[var(--text-tertiary)]">—</span>}
                    </TableCell>
                    <TableCell>
                      <ScorePill score={lead.globalScore} level={lead.globalLevel} />
                    </TableCell>
                    <TableCell className="hidden text-right sm:table-cell">
                      <LeadActionsCell
                        lead={lead}
                        onOpen={handleOpen}
                        onTogglePin={handleTogglePin}
                        onDelete={handleDelete}
                      />
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      {/* Paginación + page size */}
      {total > 0 && (
        <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
          <div className="flex items-center gap-3 text-[var(--text-tertiary)]">
            <span>{(page - 1) * pageSize + 1}–{Math.min(page * pageSize, total)} de {total}</span>
            <div className="flex items-center gap-2">
              <label htmlFor="page-size" className="text-xs">{t('common.rows_per_page')}</label>
              <Select
                value={String(pageSize)}
                onValueChange={(v) => { setPageSize(Number(v)); setPage(1) }}
              >
                <SelectTrigger id="page-size" className="h-8 w-[70px]"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="10">10</SelectItem>
                  <SelectItem value="20">20</SelectItem>
                  <SelectItem value="50">50</SelectItem>
                  <SelectItem value="100">100</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
          {totalPages > 1 && (
            <div className="flex gap-2">
              <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                <ChevronLeft className="h-4 w-4" /> {t('common.previous')}
              </Button>
              <span className="self-center text-xs text-[var(--text-tertiary)]">{page} / {totalPages}</span>
              <Button variant="outline" size="sm" disabled={page >= totalPages} onClick={() => setPage(page + 1)}>
                {t('common.next')} <ChevronRight className="h-4 w-4" />
              </Button>
            </div>
          )}
        </div>
      )}
    </div>
  )
}
