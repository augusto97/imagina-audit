import { useEffect, useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { BookOpen, ChevronDown } from 'lucide-react'
import api from '@/lib/api'
import { Markdown } from '@/lib/markdown'
import { cn } from '@/lib/utils'

interface Guides {
  guides: Record<string, string>
  /** Comprobación → guía que le corresponde. */
  metrics: Record<string, string>
}

// Una sola descarga por idioma, compartida por todas las tarjetas del informe.
const cache = new Map<string, Promise<Guides>>()

function loadGuides(lang: string): Promise<Guides> {
  let p = cache.get(lang)
  if (!p) {
    p = api.get<{ data: Guides }>('/guides.php').then((r) => r.data.data)
    p.catch(() => cache.delete(lang))
    cache.set(lang, p)
  }
  return p
}

/** Al editar una guía, el próximo informe vuelve a pedirlas. */
export const forgetGuides = () => cache.clear()

/** Guía paso a paso de una comprobación, plegada. Sin guía no muestra nada. */
export function StepGuide({ metricId }: { metricId: string }) {
  const { t, i18n } = useTranslation()
  const [body, setBody] = useState<string | null>(null)
  const [open, setOpen] = useState(false)
  const panel = useId()

  useEffect(() => {
    let active = true
    loadGuides(i18n.language)
      .then((g) => { if (active) setBody(g.guides[g.metrics[metricId]] ?? null) })
      .catch(() => { /* el informe se entiende sin la guía */ })
    return () => { active = false }
  }, [metricId, i18n.language])

  if (!body) return null
  return (
    <div className="mt-3 rounded-lg border border-[var(--border-default)] bg-white">
      <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} aria-controls={panel}
        className="flex min-h-10 w-full cursor-pointer items-center gap-2 px-3 py-2 text-left text-sm font-medium text-[var(--accent-strong)]">
        <BookOpen className="h-4 w-4 shrink-0" strokeWidth={1.5} />
        <span className="flex-1">{t('report.guide_open')}</span>
        <ChevronDown className={cn('h-4 w-4 shrink-0 transition-transform', open && 'rotate-180')} strokeWidth={1.5} />
      </button>
      {open && <div id={panel} className="border-t border-[var(--border-default)] p-4"><Markdown source={body} /></div>}
    </div>
  )
}
