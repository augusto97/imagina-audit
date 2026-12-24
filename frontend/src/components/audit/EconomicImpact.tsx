import { useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { TrendingDown } from 'lucide-react'
import { Input } from '@/components/ui/input'
import { formatCurrency } from '@/lib/utils'
import type { EconomicImpactData } from '@/types/audit'

/**
 * Pérdida estimada por lentitud. Solo aparece si la velocidad se midió de
 * verdad y es mejorable; el visitante pone sus visitas y su ticket porque un
 * número inventado no convence a nadie. Misma fórmula que
 * Scoring::calculateEconomicImpact().
 */
export default function EconomicImpact({ impact }: { impact: EconomicImpactData }) {
  const { t, i18n } = useTranslation()
  const uid = useId()
  const [visits, setVisits] = useState(String(impact.assumptions?.monthlyVisits ?? 0))
  const [ticket, setTicket] = useState(String(impact.assumptions?.avgTicket ?? 0))
  if (!impact.enabled || !impact.measured || !impact.lossPercent) return null

  const rate = impact.assumptions?.conversionRate ?? 2
  const num = (v: string) => Math.max(0, Number(v) || 0)
  const loss = Math.round(num(visits) * (rate / 100) * (impact.lossPercent / 100) * num(ticket))
  const n = (v: number) => v.toLocaleString(i18n.language, { maximumFractionDigits: 1 })

  return (
    <section aria-labelledby={`${uid}-t`} className="rounded-2xl border border-amber-300/70 bg-gradient-to-br from-amber-50 to-[#FFF9E8] p-5 shadow-[var(--shadow-card)] sm:p-7">
      <div className="grid gap-5 sm:grid-cols-[minmax(0,1fr)_minmax(0,16rem)] sm:gap-8">
        <div>
          <h2 id={`${uid}-t`} className="flex items-center gap-2 text-lg font-bold text-[var(--text-primary)]">
            <TrendingDown className="h-5 w-5 text-amber-800" strokeWidth={1.75} aria-hidden="true" />
            {t('public.economic_impact_title')}
          </h2>
          <p className="mt-3 text-4xl font-bold tracking-tight tabular-nums text-amber-900" aria-live="polite">
            {t('public.economic_impact_unit', { amount: formatCurrency(loss, impact.currency) })}
          </p>
          <p className="mt-2 text-sm text-[var(--text-secondary)]">
            {t('public.economic_impact_text', { seconds: n(impact.loadSeconds ?? 0), percent: n(impact.lossPercent) })}
          </p>
          <p className="mt-2 text-xs text-[var(--text-secondary)]">{t('public.economic_impact_disclaimer', { rate: n(rate) })}</p>
        </div>
        <fieldset className="space-y-3">
          <legend className="mb-2 text-sm font-semibold text-[var(--text-primary)]">{t('public.economic_impact_adjust')}</legend>
          {([['v', 'economic_impact_visits', visits, setVisits], ['k', 'economic_impact_ticket', ticket, setTicket]] as const).map(([k, label, value, set]) => (
            <div key={k}>
              <label htmlFor={`${uid}-${k}`} className="mb-1 block text-xs text-[var(--text-secondary)]">
                {t(`public.${label}`, { currency: impact.currency })}
              </label>
              <Input id={`${uid}-${k}`} type="number" inputMode="numeric" min={0} value={value}
                onChange={(e) => set(e.target.value)} className="bg-white tabular-nums" />
            </div>
          ))}
        </fieldset>
      </div>
    </section>
  )
}
