import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { TrendingUp, TrendingDown, Minus } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { getLevelClassName } from '@/lib/utils'
import type { DashboardData } from '@/types/dashboard'

/**
 * Dominios auditados más de una vez, ordenados por nº de auditorías.
 * Cada fila muestra la tendencia (flecha verde/roja/gris) comparando la
 * última auditoría con la penúltima — útil para identificar clientes cuya
 * situación está empeorando y requieren seguimiento.
 */
export function RecurringDomains({ domains }: { domains: DashboardData['recurringDomains'] }) {
  const { t } = useTranslation()
  return (
    <Card className="h-full">
      <CardHeader>
        <CardTitle className="text-base">{t('dashboard.section_recurring')}</CardTitle>
      </CardHeader>
      <CardContent className="px-3">
        {domains.length === 0 ? (
          <div className="py-8 text-center text-sm text-[var(--text-tertiary)]">
            {t('dashboard.section_recurring_empty')}
          </div>
        ) : (
          <ul>
            {domains.map((d) => {
              return (
                <li key={d.domain}>
                <Link to={`/admin/leads/${d.lastAuditId}`} className="flex items-center gap-3 rounded-xl px-3 py-2.5 transition-colors hover:bg-[var(--bg-secondary)]">
                  <TrendIcon trend={d.trend} />
                  <div className="min-w-0 flex-1">
                    <div className="truncate text-sm font-medium text-[var(--text-primary)]">{d.domain}</div>
                    <div className="mt-0.5 text-xs text-[var(--text-secondary)]">
                      {t('dashboard.recurring_summary', { total: d.totalAudits, worst: d.worstScore, best: d.bestScore })}
                    </div>
                  </div>
                  <span className={`text-sm font-bold tabular-nums ${getLevelClassName(d.lastLevel)}`}>{d.lastScore}</span>
                </Link>
                </li>
              )
            })}
          </ul>
        )}
      </CardContent>
    </Card>
  )
}

function TrendIcon({ trend }: { trend: 'improving' | 'stable' | 'declining' }) {
  if (trend === 'improving')  return <TrendingUp className="h-4 w-4 shrink-0 text-emerald-700" strokeWidth={2} />
  if (trend === 'declining')  return <TrendingDown className="h-4 w-4 shrink-0 text-red-700" strokeWidth={2} />
  return <Minus className="h-4 w-4 shrink-0 text-[var(--text-tertiary)]" strokeWidth={2} />
}
