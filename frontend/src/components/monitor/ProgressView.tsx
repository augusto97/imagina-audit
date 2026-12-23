import { useTranslation } from 'react-i18next'
import { ArrowRight, ChevronDown } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import ScoreGauge from '@/components/audit/ScoreGauge'
import ScoreTrend from '@/components/audit/ScoreTrend'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import { getLevelColor, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import { parseServerDate } from '@/components/admin/perflab/metrics'
import type { ChangeItem, MonitorRun, Progress } from './types'

/** Antes y después de un sitio vigilado. Lo ven el admin y el cliente. */
export default function ProgressView({ progress, runs }: { progress: Progress; runs: MonitorRun[] }) {
  const { t, i18n } = useTranslation()
  const day = (s: string) => parseServerDate(s)?.toLocaleDateString(i18n.language, { day: 'numeric', month: 'short' }) ?? ''
  const done = runs.filter((r) => r.status === 'done' && r.score !== null)
  const points = [...done].reverse().map((r) => ({ date: day(r.at), score: r.score as number }))
  const diff = progress.scoreAfter - progress.scoreBefore

  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="grid items-center gap-6 p-5 lg:grid-cols-[auto_1fr]">
          <div className="flex items-center justify-center gap-4 sm:gap-6">
            {!progress.first && (
              <>
                <figure className="text-center">
                  <ScoreGauge score={progress.scoreBefore} level={progress.levelBefore} size="md" />
                  <figcaption className="mt-1 text-xs text-[var(--text-secondary)]">{t('monitor.before')}</figcaption>
                </figure>
                <ArrowRight className="h-5 w-5 shrink-0 text-[var(--text-tertiary)]" aria-hidden="true" />
              </>
            )}
            <figure className="text-center">
              <ScoreGauge score={progress.scoreAfter} level={progress.levelAfter} size="md" />
              <figcaption className="mt-1 text-xs font-medium text-[var(--text-primary)]">{t('monitor.now')}</figcaption>
            </figure>
          </div>
          <div className="min-w-0">
            <p className="text-lg font-semibold text-[var(--text-primary)]">
              {progress.first ? t('monitor.first_check') : diff === 0 ? t('monitor.same_score') : t(diff > 0 ? 'monitor.went_up' : 'monitor.went_down', { points: Math.abs(diff) })}
            </p>
            <p className="mt-1 text-sm text-[var(--text-secondary)]">
              {progress.first ? t('monitor.first_check_hint') : t('monitor.issues_change', {
                before: progress.issuesBefore.critical + progress.issuesBefore.warning,
                after: progress.issuesAfter.critical + progress.issuesAfter.warning,
              })}
            </p>
            {!progress.first && !progress.comparable && <p className="mt-1 text-xs text-[var(--text-secondary)]">{t('monitor.version_note')}</p>}
            {points.length > 1 && <div className="mt-3"><ScoreTrend points={points} color={getLevelColor(progress.levelAfter)} label={t('monitor.trend')} /></div>}
          </div>
        </CardContent>
      </Card>

      {!progress.first && (
        <Card>
          <CardHeader><CardTitle>{t('monitor.by_area')}</CardTitle></CardHeader>
          <CardContent className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs text-[var(--text-secondary)]">
                  <th scope="col" className="pb-2 font-medium">{t('monitor.area')}</th>
                  <th scope="col" className="pb-2 pr-3 text-right font-medium">{t('monitor.before')}</th>
                  <th scope="col" className="pb-2 pr-3 text-right font-medium">{t('monitor.now')}</th>
                  <th scope="col" className="pb-2 text-right font-medium">{t('monitor.change')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[var(--border-default)]">
                {progress.modules.map((m) => {
                  const d = m.before === null || m.after === null ? null : m.after - m.before
                  return (
                    <tr key={m.id}>
                      <th scope="row" className="py-2 pr-3 text-left font-medium text-[var(--text-primary)]">{m.name}</th>
                      <td className="py-2 pr-3 text-right tabular-nums text-[var(--text-secondary)]">{m.before ?? '—'}</td>
                      <td className="py-2 pr-3 text-right font-semibold tabular-nums" style={{ color: getLevelTextColor(m.level) }}>{m.after ?? '—'}</td>
                      <td className={`py-2 text-right tabular-nums ${d === null || d === 0 ? 'text-[var(--text-secondary)]' : d > 0 ? 'text-emerald-700' : 'text-red-700'}`}>
                        {d === null ? '—' : d === 0 ? '=' : d > 0 ? `+${d}` : `−${Math.abs(d)}`}
                      </td>
                    </tr>
                  )
                })}
              </tbody>
            </table>
          </CardContent>
        </Card>
      )}

      <Changes title={t('monitor.resolved_title')} items={progress.resolved} />
      <Changes title={t('monitor.appeared_title')} items={[...progress.appeared, ...progress.worsened]} />
      <Changes title={t('monitor.improved_title')} items={progress.improved} />
      <Changes title={t('monitor.pending_title')} items={progress.pending} collapsed />
    </div>
  )
}

function Changes({ title, items, collapsed }: { title: string; items: ChangeItem[]; collapsed?: boolean }) {
  const { t } = useTranslation()
  if (items.length === 0) return null
  return (
    <Card className="py-0">
      <details open={!collapsed} className="group">
        <summary className="flex cursor-pointer list-none items-center gap-3 px-6 py-5 font-semibold text-[var(--text-primary)] [&::-webkit-details-marker]:hidden">
          <h2 className="text-base">{title}</h2>
          <span className="rounded-full bg-[var(--bg-tertiary)] px-2.5 py-0.5 text-xs tabular-nums">{items.length}</span>
          <ChevronDown className="ml-auto h-4 w-4 text-[var(--text-tertiary)] transition-transform group-open:rotate-180" strokeWidth={1.5} aria-hidden="true" />
        </summary>
        <ul className="divide-y divide-[var(--border-default)] px-6 pb-4">
          {items.map((i) => (
            <li key={i.id} className="flex gap-3 py-2.5">
              <span className="mt-0.5"><SemaphoreIcon level={i.level} /></span>
              <div className="min-w-0 text-sm">
                <p className="font-medium text-[var(--text-primary)]">{i.name}</p>
                {i.before && i.before.level !== i.level ? (
                  <p className="break-words text-[var(--text-secondary)]">
                    {t('monitor.from_to', {
                      before: i.before.value || getLevelLabel(i.before.level),
                      after: i.value || getLevelLabel(i.level),
                    })}
                  </p>
                ) : i.value && <p className="break-words text-[var(--text-secondary)]">{i.value}</p>}
              </div>
            </li>
          ))}
        </ul>
      </details>
    </Card>
  )
}
