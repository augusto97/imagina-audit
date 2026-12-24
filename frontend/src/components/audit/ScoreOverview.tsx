import { useTranslation } from 'react-i18next'
import { ChevronRight } from 'lucide-react'
import ScoreGauge from './ScoreGauge'
import { ModuleIcon } from '@/components/ModuleIcon'
import { Badge } from '@/components/ui/badge'
import { cn, getLevelColor, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import type { AuditResult } from '@/types/audit'

interface ScoreOverviewProps {
  result: AuditResult
  /** Dentro del panel: sin el fondo decorativo de la web pública. */
  embedded?: boolean
}

/** Nota global con su lectura en una frase, y una barra por área. */
export default function ScoreOverview({ result, embedded }: ScoreOverviewProps) {
  const { t } = useTranslation()
  const { critical, warning, good } = result.totalIssues

  const goTo = (moduleId: string) => {
    const el = document.getElementById(`module-${moduleId}`)
    if (!el) return
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    el.focus({ preventScroll: true })
  }

  return (
    <section className={embedded ? undefined : 'hero-gradient px-4 py-8 sm:px-6 sm:py-12 lg:px-8'} aria-labelledby={embedded ? undefined : 'titulo-informe'} aria-label={embedded ? result.domain : undefined}>
      <div className={cn('grid overflow-hidden rounded-[20px] border border-[var(--border-card)] bg-white md:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]',
        embedded ? 'shadow-[var(--shadow-card)]' : 'mx-auto max-w-5xl shadow-[var(--shadow-raised)]')}>
        <div className="flex flex-col items-center justify-center gap-4 px-5 py-8 text-center sm:px-8 sm:py-10">
          {/* En el panel, el dominio ya encabeza la página. */}
          {!embedded && (
            <div className="min-w-0 max-w-full">
              <p className="text-sm text-[var(--text-secondary)]">{t('public.score_global_prefix')}</p>
              <h1 id="titulo-informe" className="break-words text-2xl font-bold sm:text-[1.75rem] text-[var(--text-primary)]">{result.domain}</h1>
            </div>
          )}

          <ScoreGauge score={result.globalScore} level={result.globalLevel} size="lg" />

          <p className="max-w-sm text-base text-[var(--text-secondary)]">{t(`public.verdict_${result.globalLevel}`, { defaultValue: '' })}</p>

          <ul className="flex flex-wrap justify-center gap-2" aria-label={t('public.score_counts')}>
            {critical > 0 && <li><Badge variant="destructive">{t('public.count_critical', { count: critical })}</Badge></li>}
            {warning > 0 && <li><Badge variant="warning">{t('public.count_warning', { count: warning })}</Badge></li>}
            {good > 0 && <li><Badge variant="success">{t('public.count_good', { count: good })}</Badge></li>}
          </ul>
        </div>

        <nav aria-label={t('public.score_by_area')} className="flex flex-col justify-center border-t border-[var(--border-card)] bg-[var(--bg-secondary)] p-3 sm:p-4 md:border-l md:border-t-0">
          <ul className="space-y-0.5">
            {result.modules.map((m) => (
              <li key={m.id}>
                <button
                  type="button"
                  onClick={() => goTo(m.id)}
                  className="group flex w-full cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors hover:bg-white hover:shadow-[var(--shadow-card)]"
                >
                  <ModuleIcon id={m.id} className="h-4 w-4 shrink-0 text-[var(--text-tertiary)]" />
                  <span className="w-28 shrink-0 text-sm font-medium text-[var(--text-primary)] sm:w-32">{m.name}</span>
                  <span className="hidden h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--border-default)] min-[380px]:block" aria-hidden="true">
                    <span className="animate-grow-x block h-full rounded-full" style={{ width: `${m.score ?? 0}%`, background: getLevelColor(m.level) }} />
                  </span>
                  <span className="ml-auto flex shrink-0 items-baseline gap-2 min-[380px]:ml-0">
                    <span className="w-7 text-right text-sm font-bold tabular-nums" style={{ color: getLevelTextColor(m.level) }}>
                      {m.score ?? '—'}
                    </span>
                    <span className="hidden w-24 text-xs text-[var(--text-secondary)] sm:inline">
                      {m.score === null ? t('public.not_measured') : getLevelLabel(m.level)}
                    </span>
                  </span>
                  <ChevronRight className="h-4 w-4 shrink-0 text-[var(--text-tertiary)] transition-transform group-hover:translate-x-0.5" strokeWidth={1.5} aria-hidden="true" />
                </button>
              </li>
            ))}
          </ul>
        </nav>
      </div>
    </section>
  )
}
