import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { TrendingUp, TrendingDown, Minus, History } from 'lucide-react'
import ScoreTrend from './ScoreTrend'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge } from '@/components/ui/badge'
import api from '@/lib/api'

interface HistoryEntry {
  id: string
  globalScore: number
  globalLevel: string
  createdAt: string
}

interface HistoryData {
  domain: string
  totalAudits: number
  history: HistoryEntry[]
  trend: 'improving' | 'declining' | 'stable' | 'insufficient_data'
}

interface HistorySectionProps {
  domain: string
  /** Informe que se está viendo: el historial termina en él. */
  auditId: string
}

export default function HistorySection({ domain, auditId }: HistorySectionProps) {
  const { t, i18n } = useTranslation()
  const [data, setData] = useState<HistoryData | null>(null)

  useEffect(() => {
    api.get('/history.php', { params: { domain, audit: auditId } })
      .then((res) => {
        if (res.data?.data?.totalAudits > 1) {
          setData(res.data.data)
        }
      })
      .catch(() => {})
  }, [domain, auditId])

  if (!data || data.totalAudits <= 1) return null

  const chartData = [...data.history].reverse().map((h) => ({
    date: new Date(h.createdAt).toLocaleDateString(i18n.language, { day: 'numeric', month: 'short' }),
    score: h.globalScore,
  }))

  const first = data.history[data.history.length - 1]
  const last = data.history[0]
  const diff = last.globalScore - first.globalScore

  const trendConfig = {
    improving: { icon: TrendingUp, label: t('public.history_trend_improving'), variant: 'success' as const, color: '#10B981' },
    declining: { icon: TrendingDown, label: t('public.history_trend_declining'), variant: 'destructive' as const, color: '#EF4444' },
    stable: { icon: Minus, label: t('public.history_trend_stable'), variant: 'secondary' as const, color: '#64748B' },
    insufficient_data: { icon: Minus, label: t('public.history_trend_insufficient'), variant: 'secondary' as const, color: '#64748B' },
  }

  const trend = trendConfig[data.trend]
  const TrendIcon = trend.icon

  return (
    <div className="animate-reveal">
      <Card>
        <CardHeader className="pb-2">
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2">
              <History className="h-4 w-4 text-[var(--accent-strong)]" strokeWidth={1.5} />
              <CardTitle className="text-base">{t('public.history_title', { domain })}</CardTitle>
            </div>
            <div className="flex items-center gap-2">
              <Badge variant="secondary" className="text-[11px]">{t('public.history_total_audits', { count: data.totalAudits })}</Badge>
              <Badge variant={trend.variant} className="text-[11px]">
                <TrendIcon className="h-3 w-3 mr-0.5" /> {trend.label}
              </Badge>
            </div>
          </div>
        </CardHeader>
        <CardContent>
          <ScoreTrend points={chartData} color={trend.color} label={t('public.history_title', { domain })} />

          {/* Resumen */}
          <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[var(--text-secondary)]">
            <span>{t('public.history_first', { date: new Date(first.createdAt).toLocaleDateString(i18n.language), score: first.globalScore })}</span>
            <span>{t('public.history_current', { date: new Date(last.createdAt).toLocaleDateString(i18n.language), score: last.globalScore })}</span>
            {diff > 0 && <span className="text-emerald-700 font-medium">{t('public.history_diff_up', { diff })}</span>}
            {diff < 0 && <span className="text-red-700 font-medium">{t('public.history_diff_down', { diff })}</span>}
          </div>
        </CardContent>
      </Card>
    </div>
  )
}
