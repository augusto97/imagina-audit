import { useTranslation } from 'react-i18next'
import SemaphoreIcon from './SemaphoreIcon'
import ContactButtons from './ContactButtons'
import { cn } from '@/lib/utils'
import { solutionText } from '@/lib/solutions'
import type { AuditResult } from '@/types/audit'

const TOP = 5

/** Lo primero que hay que arreglar: el servidor ya ordena por gravedad e impacto. */
export default function PriorityList({ result }: { result: AuditResult }) {
  const { t } = useTranslation()
  const top = result.solutionMap.slice(0, TOP)
  if (top.length === 0) return null

  return (
    <section aria-labelledby="titulo-prioridades" className="surface p-5 sm:p-6">
      <h2 id="titulo-prioridades" className="text-xl font-bold text-[var(--text-primary)]">
        {t('public.priorities_title', { count: top.length })}
      </h2>
      <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('public.priorities_subtitle')}</p>
      <ol className="mt-5 space-y-1">
        {top.map((item, i) => (
          <li key={item.metricId ?? i} className="flex gap-3.5 rounded-xl py-3 sm:px-3">
            <span aria-hidden="true" className={cn('flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold tabular-nums',
              item.level === 'critical' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-900')}>{i + 1}</span>
            <div className="min-w-0 pt-0.5">
              <h3 className="flex items-center gap-2 text-[15px] font-semibold text-[var(--text-primary)]">
                {item.name || item.problem}
                <SemaphoreIcon level={item.level} />
              </h3>
              {item.name && <p className="mt-1 break-words text-sm leading-relaxed text-[var(--text-secondary)]">{solutionText(item)}</p>}
            </div>
          </li>
        ))}
      </ol>
      <ContactButtons result={result} className="mt-4 border-t border-[var(--border-card)] pt-5" />
    </section>
  )
}
