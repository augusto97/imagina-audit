import { useTranslation } from 'react-i18next'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import { getLevelColor } from '@/lib/utils'
import type { DashboardData } from '@/types/dashboard'

/**
 * Cuántas auditorías hay en cada nivel, con los mismos umbrales, iconos y
 * colores que los semáforos del informe.
 */
export function ScoreDistribution({ data, thresholds }: { data: DashboardData['scoreDistribution']; thresholds: DashboardData['scoreThresholds'] }) {
  const { t } = useTranslation()
  const rows = [
    { level: 'excellent', label: t('dashboard.score_level_excellent'), range: `${thresholds.excellent}–100`, value: data.excellent },
    { level: 'good', label: t('dashboard.score_level_good'), range: `${thresholds.good}–${thresholds.excellent - 1}`, value: data.good },
    { level: 'warning', label: t('dashboard.score_level_warning'), range: `${thresholds.warning}–${thresholds.good - 1}`, value: data.warning },
    { level: 'critical', label: t('dashboard.score_level_critical'), range: `0–${thresholds.warning - 1}`, value: data.critical },
  ] as const
  const total = rows.reduce((sum, r) => sum + r.value, 0)
  const max = Math.max(...rows.map((r) => r.value), 1)

  return (
    <Card className="h-full">
      <CardHeader className="flex-row items-center justify-between">
        <CardTitle className="text-base">{t('dashboard.section_score_distribution')}</CardTitle>
        <span className="text-xs text-[var(--text-secondary)]">{t('public.history_total_audits', { count: total })}</span>
      </CardHeader>
      <CardContent>
        {total === 0 ? (
          <p className="py-10 text-center text-sm text-[var(--text-secondary)]">{t('dashboard.section_score_distribution_empty')}</p>
        ) : (
          <ul className="space-y-5 pt-1">
            {rows.map((r) => (
              <li key={r.level}>
                <div className="flex items-center gap-2 text-sm">
                  <SemaphoreIcon level={r.level} decorative />
                  <span className="font-medium text-[var(--text-primary)]">{r.label}</span>
                  <span className="text-xs tabular-nums text-[var(--text-tertiary)]">{r.range}</span>
                  <span className="ml-auto font-semibold tabular-nums text-[var(--text-primary)]">{r.value}</span>
                  <span className="w-10 text-right text-xs tabular-nums text-[var(--text-secondary)]">{Math.round((r.value / total) * 100)} %</span>
                </div>
                <div className="mt-2 h-2 rounded-full bg-[var(--bg-tertiary)]" aria-hidden="true">
                  <div className="animate-grow-x h-full rounded-full" style={{ width: `${(r.value / max) * 100}%`, background: getLevelColor(r.level) }} />
                </div>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}
