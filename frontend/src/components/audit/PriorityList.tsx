import { useTranslation } from 'react-i18next'
import SemaphoreIcon from './SemaphoreIcon'
import ContactButtons from './ContactButtons'
import { solutionText } from '@/lib/solutions'
import type { AuditResult } from '@/types/audit'

const TOP = 5

/** Lo primero que hay que arreglar: el servidor ya ordena por gravedad e impacto. */
export default function PriorityList({ result }: { result: AuditResult }) {
  const { t } = useTranslation()
  const top = result.solutionMap.slice(0, TOP)
  if (top.length === 0) return null

  return (
    <section aria-labelledby="titulo-prioridades" className="rounded-xl border border-[var(--border-default)] bg-white p-5 sm:p-6">
      <h2 id="titulo-prioridades" className="text-xl font-bold text-[var(--text-primary)]">
        {t('public.priorities_title', { count: top.length })}
      </h2>
      <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('public.priorities_subtitle')}</p>
      <ol className="mt-4 divide-y divide-[var(--border-default)]">
        {top.map((item, i) => (
          <li key={item.metricId ?? i} className="flex gap-3 py-3 first:pt-0 last:pb-0">
            <span className="mt-0.5"><SemaphoreIcon level={item.level} /></span>
            <div className="min-w-0">
              <h3 className="text-sm font-semibold text-[var(--text-primary)]">{item.name || item.problem}</h3>
              {item.name && <p className="mt-0.5 break-words text-sm text-[var(--text-secondary)]">{solutionText(item)}</p>}
            </div>
          </li>
        ))}
      </ol>
      <ContactButtons result={result} className="mt-5 border-t border-[var(--border-default)] pt-5" />
    </section>
  )
}
