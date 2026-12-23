import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { useConfigStore } from '@/store/configStore'
import SemaphoreIcon from './SemaphoreIcon'
import type { SolutionItem } from '@/types/audit'

const FIRST = 8

export default function SolutionMapping({ solutions }: { solutions: SolutionItem[] }) {
  const { t } = useTranslation()
  const company = useConfigStore((s) => s.config.companyName)
  const [all, setAll] = useState(false)
  if (solutions.length === 0) return null
  const visible = all ? solutions : solutions.slice(0, FIRST)

  return (
    <section aria-labelledby="titulo-soluciones" className="rounded-xl border border-[var(--border-default)] bg-white p-5 sm:p-6">
      <h2 id="titulo-soluciones" className="text-xl font-bold text-[var(--text-primary)]">{t('public.solutions_title')}</h2>
      <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('public.solutions_subtitle', { company })}</p>
      <ul className="mt-4 divide-y divide-[var(--border-default)]">
        {visible.map((item, i) => (
          <li key={`${item.moduleId}-${item.metricId ?? i}`} className="flex gap-3 py-3">
            <span className="mt-0.5"><SemaphoreIcon level={item.level} /></span>
            <div className="min-w-0 flex-1">
              <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                <h3 className="text-sm font-semibold text-[var(--text-primary)]">{item.name || item.problem}</h3>
                {item.includedInPlan && <Badge variant="outline">{t('public.solutions_plan', { plan: item.includedInPlan })}</Badge>}
              </div>
              <p className="mt-0.5 break-words text-sm text-[var(--text-secondary)]">{item.solution}</p>
            </div>
          </li>
        ))}
      </ul>
      {!all && solutions.length > FIRST && (
        <Button variant="outline" className="mt-3 w-full" onClick={() => setAll(true)}>
          {t('public.solutions_show_all', { count: solutions.length })}
        </Button>
      )}
    </section>
  )
}
