import { useTranslation } from 'react-i18next'
import { ChevronRight } from 'lucide-react'
import ScoreGauge from './ScoreGauge'
import { Badge } from '@/components/ui/badge'
import { getLevelColor, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import type { AuditResult } from '@/types/audit'

interface ScoreOverviewProps {
  result: AuditResult
}

/** Nota global con su lectura en una frase, y una barra por área. */
export default function ScoreOverview({ result }: ScoreOverviewProps) {
  const { t } = useTranslation()
  const { critical, warning, good } = result.totalIssues

  const goTo = (moduleId: string) => {
    const el = document.getElementById(`module-${moduleId}`)
    if (!el) return
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    el.focus({ preventScroll: true })
  }

  return (
    <section className="hero-gradient py-8 sm:py-12" aria-labelledby="titulo-informe">
      <div className="mx-auto grid max-w-5xl items-center gap-8 px-4 sm:px-6 md:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] md:gap-12 lg:px-8">
        <div className="flex flex-col items-center gap-4 text-center">
          <div className="min-w-0 max-w-full">
            <p className="text-sm text-[var(--text-secondary)]">{t('public.score_global_prefix')}</p>
            <h1 id="titulo-informe" className="break-words text-2xl font-bold text-[var(--text-primary)]">{result.domain}</h1>
          </div>

          <ScoreGauge score={result.globalScore} level={result.globalLevel} size="lg" />

          <p className="max-w-sm text-base text-[var(--text-secondary)]">{t(`public.verdict_${result.globalLevel}`, { defaultValue: '' })}</p>

          <ul className="flex flex-wrap justify-center gap-2" aria-label={t('public.score_counts')}>
            {critical > 0 && <li><Badge variant="destructive">{t('public.count_critical', { count: critical })}</Badge></li>}
            {warning > 0 && <li><Badge variant="warning">{t('public.count_warning', { count: warning })}</Badge></li>}
            {good > 0 && <li><Badge variant="success">{t('public.count_good', { count: good })}</Badge></li>}
          </ul>
        </div>

        <nav aria-label={t('public.score_by_area')} className="overflow-hidden rounded-xl border border-[var(--border-default)] bg-white">
          <ul>
            {result.modules.map((m) => (
              <li key={m.id} className="border-b border-[var(--border-default)] last:border-0">
                <button
                  type="button"
                  onClick={() => goTo(m.id)}
                  className="group flex w-full cursor-pointer items-center gap-3 px-4 py-2.5 text-left hover:bg-[var(--bg-secondary)]"
                >
                  <span className="w-28 shrink-0 text-sm font-medium text-[var(--text-primary)] sm:w-36">{m.name}</span>
                  <span className="hidden h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--bg-tertiary)] min-[380px]:block" aria-hidden="true">
                    <span className="block h-full rounded-full" style={{ width: `${m.score ?? 0}%`, background: getLevelColor(m.level) }} />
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
