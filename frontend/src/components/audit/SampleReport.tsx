import { useTranslation } from 'react-i18next'
import { AlertTriangle, ArrowUp, XCircle } from 'lucide-react'
import ScoreGauge from './ScoreGauge'
import { ModuleIcon } from '@/components/ModuleIcon'
import { getLevelColor, getLevelTextColor } from '@/lib/utils'
import type { SemaphoreLevel } from '@/types/audit'

const AREAS: { id: string; score: number; level: SemaphoreLevel }[] = [
  { id: 'security', score: 41, level: 'critical' },
  { id: 'performance', score: 58, level: 'warning' },
  { id: 'seo', score: 76, level: 'good' },
  { id: 'mobile', score: 83, level: 'good' },
  { id: 'wordpress', score: 94, level: 'excellent' },
]

/** Muestra del informe en la portada: enseña lo que se recibe antes de pedirlo. */
export default function SampleReport() {
  const { t } = useTranslation()
  return (
    <figure className="animate-float-in relative mx-auto w-full max-w-md" aria-label={t('public.sample_label')}>
      <div className="overflow-hidden rounded-[20px] border border-[var(--border-card)] bg-white shadow-[var(--shadow-float)]" aria-hidden="true">
        <div className="flex items-center gap-1.5 border-b border-[var(--border-card)] bg-[var(--bg-secondary)] px-4 py-3">
          {[0, 1, 2].map((i) => <span key={i} className="h-2.5 w-2.5 rounded-full bg-[var(--border-hover)]" />)}
          <span className="ml-3 flex-1 truncate rounded-md bg-white px-3 py-1 text-xs text-[var(--text-tertiary)] ring-1 ring-[var(--border-card)]">{t('public.sample_domain')}</span>
        </div>

        <div className="flex items-center gap-5 px-6 pb-4 pt-6">
          <ScoreGauge score={64} level="warning" size="md" showLabel={false} />
          <div className="min-w-0">
            <p className="text-xs font-medium text-[var(--text-tertiary)]">{t('public.sample_label')}</p>
            <p className="mt-0.5 text-lg font-semibold leading-snug tracking-tight text-[var(--text-primary)]">{t('public.sample_verdict')}</p>
          </div>
        </div>

        <ul className="space-y-3 px-6 pb-5">
          {AREAS.map((a, i) => (
            <li key={a.id} className="flex items-center gap-3 text-sm">
              <ModuleIcon id={a.id} className="h-4 w-4 shrink-0 text-[var(--text-tertiary)]" />
              <span className="w-24 shrink-0 truncate font-medium text-[var(--text-primary)]">{t(`public.module_name_${a.id}`)}</span>
              <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-[var(--bg-tertiary)]">
                <span className="animate-grow-x block h-full rounded-full" style={{ width: `${a.score}%`, background: getLevelColor(a.level), animationDelay: `${0.25 + i * 0.08}s` }} />
              </span>
              <span className="w-6 text-right font-semibold tabular-nums" style={{ color: getLevelTextColor(a.level) }}>{a.score}</span>
            </li>
          ))}
        </ul>

        <div className="space-y-2.5 border-t border-[var(--border-card)] bg-[var(--bg-secondary)] px-6 pb-9 pt-4 text-sm text-[var(--text-secondary)]">
          <p className="flex items-center gap-2.5"><XCircle className="h-4 w-4 shrink-0 text-[var(--color-critical-text)]" />{t('public.sample_issue_1')}</p>
          <p className="flex items-center gap-2.5"><AlertTriangle className="h-4 w-4 shrink-0 text-[var(--color-warning-text)]" />{t('public.sample_issue_2')}</p>
        </div>
      </div>

      <div className="absolute -bottom-5 right-3 flex items-center gap-2.5 rounded-xl border border-[var(--border-card)] bg-white px-3.5 py-2.5 shadow-[var(--shadow-raised)] sm:-right-5" aria-hidden="true">
        <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700"><ArrowUp className="h-4 w-4" strokeWidth={2.25} /></span>
        <span className="text-xs font-medium leading-tight text-[var(--text-primary)]">{t('public.sample_tip')}</span>
      </div>
    </figure>
  )
}
