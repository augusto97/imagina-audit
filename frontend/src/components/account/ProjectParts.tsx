import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { AlertCircle, AlertTriangle, ArrowRight, Check, Minus, Package, RotateCcw, Trash2, TrendingDown, TrendingUp, X } from 'lucide-react'
import ScoreGauge from '@/components/audit/ScoreGauge'
import ScoreTrend from '@/components/audit/ScoreTrend'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import { Button } from '@/components/ui/button'
import { formatDateTime, formatDay } from '@/lib/dates'
import { getLevelColor } from '@/lib/utils'
import type { ProjectChecklistItem, ProjectDetail } from '@/hooks/useUser'
import type { SemaphoreLevel } from '@/types/audit'

type Evolution = NonNullable<ProjectDetail['evolution']>
interface AuditRow { id: string; domain?: string; globalScore: number; globalLevel: string; createdAt: string }
type Status = ProjectChecklistItem['status']

/** Nota en un recuadro: el color acompaña al número, que va en tinta. */
export function ScoreChip({ score, level }: { score: number | null; level: string }) {
  return (
    <span className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-[var(--border-card)] bg-white px-2 py-0.5 text-sm font-semibold tabular-nums text-[var(--text-primary)]">
      <span className="h-2 w-2 rounded-full" style={{ background: getLevelColor(level) }} aria-hidden="true" />{score ?? '—'}
    </span>
  )
}

/** Nota actual, cuánto cambió y su recorrido. */
export function ProjectScore({ audits, evolution }: { audits: AuditRow[]; evolution: Evolution | null }) {
  const { t, i18n } = useTranslation()
  const latest = audits[0]
  if (!latest) return <p className="surface p-8 text-center text-sm text-[var(--text-secondary)]">{t('projects.detail_timeline_empty')}</p>
  const delta = evolution?.scoreDelta ?? 0
  return (
    <section className="surface grid items-center gap-6 p-5 sm:p-6 md:grid-cols-[13rem_1fr]">
      <div className="flex flex-col items-center gap-3">
        <h2 className="text-sm font-medium text-[var(--text-secondary)]">{t('projects.detail_current_score')}</h2>
        <ScoreGauge score={latest.globalScore} level={latest.globalLevel as SemaphoreLevel} />
        {evolution && (
          <p className={`inline-flex items-center gap-1 text-sm font-medium ${delta > 0 ? 'text-emerald-800' : delta < 0 ? 'text-red-700' : 'text-[var(--text-secondary)]'}`}>
            {delta > 0 ? <TrendingUp className="h-4 w-4" aria-hidden="true" /> : delta < 0 ? <TrendingDown className="h-4 w-4" aria-hidden="true" /> : <Minus className="h-4 w-4" aria-hidden="true" />}
            {t(delta > 0 ? 'projects.detail_score_change_up' : delta < 0 ? 'projects.detail_score_change_down' : 'projects.detail_score_change_flat', { value: delta })}
          </p>
        )}
      </div>
      <div className="min-w-0">
        <h2 className="mb-2 text-sm font-medium text-[var(--text-secondary)]">{t('projects.detail_timeline_title')}</h2>
        {audits.length > 1
          ? <ScoreTrend label={t('projects.detail_timeline_title')} color={getLevelColor(latest.globalLevel)}
              points={[...audits].reverse().map((a) => ({ date: formatDay(a.createdAt, i18n.language), score: a.globalScore }))} />
          : <p className="rounded-xl bg-[var(--bg-secondary)] px-4 py-10 text-center text-sm text-[var(--text-secondary)]">{t('projects.detail_evolution_empty')}</p>}
      </div>
    </section>
  )
}

/** Qué cambió entre los dos últimos análisis. */
export function EvolutionCard({ evolution: e }: { evolution: Evolution | null }) {
  const { t } = useTranslation()
  if (!e) return null
  const lines: { icon: React.ElementType; cls: string; text: string }[] = []
  const good = 'text-emerald-700', bad = 'text-red-700', plain = 'text-[var(--text-secondary)]'
  if (e.scoreDelta > 0) lines.push({ icon: TrendingUp, cls: good, text: t('projects.detail_evolution_score_up', { value: e.scoreDelta }) })
  if (e.scoreDelta < 0) lines.push({ icon: TrendingDown, cls: bad, text: t('projects.detail_evolution_score_down', { value: -e.scoreDelta }) })
  for (const [kind, icon] of [['critical', AlertCircle], ['warning', AlertTriangle]] as const) {
    const n = e.issuesDelta[kind]
    if (n !== 0) lines.push({ icon: n > 0 ? icon : Check, cls: n > 0 ? bad : good, text: t(`projects.detail_evolution_${kind}_${n > 0 ? 'up' : 'down'}`, { count: Math.abs(n) }) })
  }
  if (e.wordpress?.changed && e.wordpress.latestVersion) {
    lines.push({ icon: Package, cls: plain, text: t('projects.detail_evolution_wp_changed', { from: e.wordpress.previousVersion ?? '—', to: e.wordpress.latestVersion }) })
  }
  if (e.plugins.added.length) lines.push({ icon: Package, cls: plain, text: t('projects.detail_evolution_plugins_added', { count: e.plugins.added.length }) })
  if (e.plugins.removed.length) lines.push({ icon: Package, cls: plain, text: t('projects.detail_evolution_plugins_removed', { count: e.plugins.removed.length }) })
  if (!lines.length) return null // ya lo dice la nota
  return (
    <section className="surface p-5 sm:p-6">
      <h2 className="text-lg font-bold text-[var(--text-primary)]">{t('projects.detail_evolution_title')}</h2>
      <ul className="mt-3 divide-y divide-[var(--border-card)] border-t border-[var(--border-card)]">
        {lines.map(({ icon: Icon, cls, text }) => (
          <li key={text} className="flex items-center gap-2.5 py-2.5 text-sm text-[var(--text-primary)]"><Icon className={`h-4 w-4 shrink-0 ${cls}`} strokeWidth={2} aria-hidden="true" />{text}</li>
        ))}
      </ul>
    </section>
  )
}

/** Tareas del proyecto: las abiertas a la vista, el resto plegado. */
export function TaskList({ items, onToggle }: { items: ProjectChecklistItem[]; onToggle: (item: ProjectChecklistItem, next: Status) => void }) {
  const { t } = useTranslation()
  const open = items.filter((i) => i.status === 'open')
  const done = items.filter((i) => i.status === 'done')
  const ignored = items.filter((i) => i.status === 'ignored')
  return (
    <section className="surface p-5 sm:p-6">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="text-lg font-bold text-[var(--text-primary)]">{t('projects.detail_tasks_title')}</h2>
        {items.length > 0 && <p className="text-sm tabular-nums text-[var(--text-secondary)]">{t('projects.tasks_progress', { done: done.length, total: items.length - ignored.length })}</p>}
      </div>
      {open.length === 0
        ? <p className="mt-3 border-t border-[var(--border-card)] pt-4 text-sm font-medium text-emerald-800">{t('projects.detail_tasks_empty')}</p>
        : <ul className="mt-3 divide-y divide-[var(--border-card)] border-t border-[var(--border-card)]">{open.map((i) => <TaskRow key={i.metricId} item={i} onToggle={onToggle} />)}</ul>}
      {[['tasks_done', done], ['tasks_ignored', ignored]].map(([key, list]) => (list as ProjectChecklistItem[]).length > 0 && (
        <details key={key as string} className="border-t border-[var(--border-card)] py-3 last:pb-0">
          <summary className="cursor-pointer text-sm font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)]">{t(`projects.${key as string}`, { count: (list as ProjectChecklistItem[]).length })}</summary>
          <ul className="mt-2 divide-y divide-[var(--border-card)]">{(list as ProjectChecklistItem[]).map((i) => <TaskRow key={i.metricId} item={i} onToggle={onToggle} />)}</ul>
        </details>
      ))}
    </section>
  )
}

function TaskRow({ item, onToggle }: { item: ProjectChecklistItem; onToggle: (item: ProjectChecklistItem, next: Status) => void }) {
  const { t } = useTranslation()
  const done = item.status === 'done'
  const ignored = item.status === 'ignored'
  return (
    <li className="flex items-start gap-3 py-3">
      <button type="button" role="checkbox" aria-checked={done} aria-label={`${t('projects.task_mark_done')}: ${item.name}`}
        onClick={() => onToggle(item, done ? 'open' : 'done')}
        className={`relative mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-md border transition-colors before:absolute before:-inset-2 ${done ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-[var(--border-input)] bg-white hover:border-[var(--accent-primary)]'}`}>
        {done && <Check className="h-3.5 w-3.5" strokeWidth={3} aria-hidden="true" />}
      </button>
      <div className="min-w-0 flex-1">
        <p className={`flex flex-wrap items-center gap-x-2 text-sm font-medium ${done ? 'text-[var(--text-secondary)] line-through' : 'text-[var(--text-primary)]'}`}>
          {item.name}{!done && item.severity && <SemaphoreIcon level={item.severity as SemaphoreLevel} size="sm" />}
          {item.moduleName && <span className="text-xs font-normal text-[var(--text-secondary)]">{item.moduleName}</span>}
        </p>
        {item.recommendation && !done && <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{item.recommendation}</p>}
      </div>
      {!done && (
        <Button variant="ghost" size="sm" className="-my-1 shrink-0 text-[var(--text-secondary)] max-sm:px-2" aria-label={`${t(ignored ? 'projects.task_reopen' : 'projects.task_ignore')}: ${item.name}`}
          onClick={() => onToggle(item, ignored ? 'open' : 'ignored')}>
          {ignored ? <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" /> : <X className="h-4 w-4 sm:hidden" aria-hidden="true" />}
          <span className="max-sm:hidden">{t(ignored ? 'projects.task_reopen' : 'projects.task_ignore')}</span>
        </Button>
      )}
    </li>
  )
}

/** Lista de informes: la fila entera abre el informe. */
export function AuditRows({ audits, base, onDelete }: { audits: AuditRow[]; base: string; onDelete?: (a: AuditRow) => void }) {
  const { t, i18n } = useTranslation()
  return (
    <ul className="divide-y divide-[var(--border-card)] border-t border-[var(--border-card)]">
      {audits.map((a) => (
        <li key={a.id} className="group relative -mx-2 flex items-center gap-3 rounded-lg px-2 py-3 hover:bg-[var(--bg-secondary)]">
          <ScoreChip score={a.globalScore} level={a.globalLevel} />
          <div className="min-w-0 flex-1 sm:flex sm:items-center sm:gap-4">
            <Link to={`${base}/${a.id}`} className="block truncate text-sm font-semibold text-[var(--text-primary)] after:absolute after:inset-0 sm:flex-1">
              {a.domain ?? formatDateTime(a.createdAt, i18n.language)}
            </Link>
            {a.domain && <span className="text-sm text-[var(--text-secondary)]">{formatDateTime(a.createdAt, i18n.language)}</span>}
          </div>
          {onDelete && (
            <Button size="icon" variant="ghost" className="relative z-10 text-[var(--text-secondary)] hover:text-red-700" onClick={() => onDelete(a)} aria-label={`${t('account.history_delete')}: ${a.domain ?? formatDateTime(a.createdAt, i18n.language)}`}>
              <Trash2 className="h-4 w-4" strokeWidth={1.5} />
            </Button>
          )}
          <ArrowRight className="h-4 w-4 shrink-0 text-[var(--text-tertiary)] transition-transform group-hover:translate-x-0.5" strokeWidth={1.75} aria-hidden="true" />
        </li>
      ))}
    </ul>
  )
}
