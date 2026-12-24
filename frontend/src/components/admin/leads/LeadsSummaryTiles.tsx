import { useTranslation } from 'react-i18next'
import { FileSearch, UserCheck, AlertCircle, Blocks, Pin, Database, CalendarDays, type LucideIcon } from 'lucide-react'
import { cn } from '@/lib/utils'
import type { LeadsSummary } from '@/types/lead'

/** Contadores que además filtran la lista al pulsarlos. */

interface TileDef {
  key: string
  filterKey: string
  label: string
  value: number
  icon: LucideIcon
  /** Se pinta en rojo si hay alguno. */
  alert?: boolean
}

export function LeadsSummaryTiles({
  summary,
  activeFilter,
  onFilter,
}: {
  summary: LeadsSummary
  activeFilter: string
  onFilter: (filter: string) => void
}) {
  const { t } = useTranslation()
  const tiles: TileDef[] = [
    { key: 'total',       filterKey: 'all',          label: t('leads.tile_total'),           value: summary.total,        icon: FileSearch },
    { key: 'withContact', filterKey: 'with_contact', label: t('leads.tile_with_contact'),    value: summary.withContact,  icon: UserCheck },
    { key: 'critical',    filterKey: 'critical',     label: t('leads.tile_critical_score'),  value: summary.critical,     icon: AlertCircle, alert: true },
    { key: 'wordpress',   filterKey: 'wp_yes',       label: t('leads.tile_wordpress'),       value: summary.wordpress,    icon: Blocks },
    { key: 'snapshot',    filterKey: 'snap_yes',     label: t('leads.tile_with_snapshot'),   value: summary.withSnapshot, icon: Database },
    { key: 'pinned',      filterKey: 'pin_yes',      label: t('leads.tile_protected'),       value: summary.pinned,       icon: Pin },
    { key: 'thisWeek',    filterKey: 'this_week',    label: t('leads.tile_last_7_days'),     value: summary.thisWeek,     icon: CalendarDays },
  ]

  return (
    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-7">
      {tiles.map((t) => (
        <Tile
          key={t.key}
          def={t}
          active={t.filterKey === activeFilter}
          onClick={() => onFilter(t.filterKey)}
        />
      ))}
    </div>
  )
}

function Tile({ def, active, onClick }: { def: TileDef; active: boolean; onClick: () => void }) {
  const Icon = def.icon
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      className={cn('flex cursor-pointer flex-col max-sm:last:col-span-2 justify-between gap-3 rounded-2xl border bg-white p-4 text-left shadow-[var(--shadow-card)] transition-[border-color,box-shadow] duration-150',
        active ? 'border-[var(--accent-strong)] ring-1 ring-[var(--accent-strong)]' : 'border-[var(--border-card)] hover:border-[var(--border-hover)]')}
    >
      <span className="flex items-start justify-between gap-2 text-xs leading-snug text-[var(--text-secondary)]">
        {def.label}
        <Icon className={cn('h-4 w-4 shrink-0', active ? 'text-[var(--accent-strong)]' : 'text-[var(--text-tertiary)]')} strokeWidth={1.75} aria-hidden="true" />
      </span>
      <span className={cn('text-2xl font-semibold leading-none tracking-tight tabular-nums', def.alert && def.value > 0 ? 'text-red-700' : 'text-[var(--text-primary)]')}>
        {def.value}
      </span>
    </button>
  )
}
