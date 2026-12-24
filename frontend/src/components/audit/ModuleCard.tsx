import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ChevronDown } from 'lucide-react'
import { ModuleIcon } from '@/components/ModuleIcon'
import SemaphoreIcon from './SemaphoreIcon'
import ScoreGauge from './ScoreGauge'
import { useConfigStore } from '@/store/configStore'
import type { MetricResult, ModuleResult } from '@/types/audit'

const isProblem = (m: MetricResult) => m.score !== null && (m.level === 'critical' || m.level === 'warning')
const isGood = (m: MetricResult) => m.score !== null && !isProblem(m)

function MetricList({ metrics }: { metrics: MetricResult[] }) {
  const { t } = useTranslation()
  const company = useConfigStore((s) => s.config.companyName)
  return (
    <div className="divide-y divide-[var(--border-card)]">
      {metrics.map((m) => (
        // <details> nativo: son decenas por informe y no hace falta más.
        <details key={m.id} className="group">
          <summary className="flex cursor-pointer list-none items-center justify-between gap-2 py-3 text-left text-sm hover:text-[var(--accent-strong)] [&::-webkit-details-marker]:hidden">
            <span className="flex min-w-0 flex-1 flex-col gap-x-3 gap-y-0.5 pr-2 sm:flex-row sm:items-center">
              <span className="flex min-w-0 flex-1 items-start gap-2.5 font-medium">
                <span className="mt-0.5"><SemaphoreIcon level={m.level} /></span>
                <span className="min-w-0 break-words">{m.name}</span>
              </span>
              <span className="line-clamp-2 min-w-0 break-words pl-[1.625rem] text-left font-normal text-[var(--text-secondary)] sm:max-w-[45%] sm:pl-0 sm:text-right">
                {m.displayValue}
              </span>
            </span>
            <ChevronDown className="h-4 w-4 shrink-0 text-[var(--text-tertiary)] transition-transform group-open:rotate-180" strokeWidth={1.75} aria-hidden="true" />
          </summary>
          <div className="pb-4">
            <div className="space-y-3 pl-[1.625rem] text-sm leading-relaxed text-[var(--text-secondary)]">
              <p className="break-words">{m.description}</p>
              {m.recommendation && (
                <div>
                  <h4 className="font-semibold text-[var(--text-primary)]">{t('public.module_recommendation')}</h4>
                  <p className="break-words">{m.recommendation}</p>
                </div>
              )}
              {m.imaginaSolution && !isGood(m) && (
                <div>
                  <h4 className="font-semibold text-[var(--accent-strong)]">{t('public.module_solution', { company })}</h4>
                  <p className="break-words">{m.imaginaSolution}</p>
                </div>
              )}
            </div>
          </div>
        </details>
      ))}
    </div>
  )
}

/** Grupo plegado: lo que está bien o es opcional no compite con los problemas. */
function Folded({ label, metrics }: { label: string; metrics: MetricResult[] }) {
  const [open, setOpen] = useState(false)
  if (metrics.length === 0) return null
  return (
    <details open={open} onToggle={(e) => setOpen(e.currentTarget.open)} className="border-t border-[var(--border-card)]">
      <summary className="flex cursor-pointer list-none items-center justify-between py-3 text-sm font-medium text-[var(--text-secondary)] hover:text-[var(--text-primary)] [&::-webkit-details-marker]:hidden">
        {label}
        <ChevronDown className={`h-4 w-4 transition-transform ${open ? 'rotate-180' : ''}`} strokeWidth={1.75} aria-hidden="true" />
      </summary>
      {open && <div className="pb-2 pl-1"><MetricList metrics={metrics} /></div>}
    </details>
  )
}

/** Un área sin nada que corregir: ocupa media fila en vez de una tarjeta entera. */
export const isHealthy = (m: ModuleResult) => m.score !== null && !m.metrics.some(isProblem)

export default function ModuleCard({ module }: { module: ModuleResult }) {
  const { t } = useTranslation()
  const problems = module.metrics.filter(isProblem).sort((a, b) => (a.score ?? 0) - (b.score ?? 0))
  const good = module.metrics.filter(isGood)
  // Sin nota: datos informativos y mejoras opcionales que no restan puntos.
  const optional = module.metrics.filter((m) => m.score === null)

  return (
    <section
      id={`module-${module.id}`}
      tabIndex={-1}
      aria-labelledby={`module-${module.id}-t`}
      className="surface scroll-mt-32 p-5 outline-none sm:p-6"
    >
      <div className="flex items-center justify-between gap-4">
        <div className="flex min-w-0 items-center gap-3.5">
          <span className="icon-tile h-11 w-11 rounded-xl max-[359px]:hidden"><ModuleIcon id={module.id} className="h-5 w-5" /></span>
          <div className="min-w-0">
            <h2 id={`module-${module.id}-t`} className="text-lg font-bold leading-tight text-[var(--text-primary)]">{module.name}</h2>
            <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{module.summary}</p>
          </div>
        </div>
        <ScoreGauge score={module.score} level={module.level} size="sm" showLabel={false} />
      </div>

      <div className="mt-4 border-t border-[var(--border-card)]">
        {module.metrics.length === 0 && <p className="py-4 text-sm text-[var(--text-secondary)]">{t('public.module_no_metrics')}</p>}
        {problems.length > 0
          ? <MetricList metrics={problems} />
          : module.score !== null && good.length > 0 && <p className="py-3 text-sm font-medium text-emerald-800">{t('public.module_all_good')}</p>}
        <Folded label={t('public.module_good', { count: good.length })} metrics={good} />
        <Folded label={t('public.module_optional', { count: optional.length })} metrics={optional} />
      </div>

      {module.salesMessage && problems.length > 0 && (
        <p className="mt-3 rounded-xl bg-[var(--accent-primary)]/7 p-4 text-sm leading-relaxed text-[var(--text-secondary)]">{module.salesMessage}</p>
      )}
    </section>
  )
}
