import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Eye, Loader2, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { getLevelColor, getLevelTextColor } from '@/lib/utils'
import { formatDateTime } from './perflab/metrics'
import MonitorForm from './MonitorForm'
import type { MonitorRow } from '@/components/monitor/types'
import api from '@/lib/api'

/** Sitios que se revisan solos cada semana o cada mes. */
export default function Monitoring() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const [list, setList] = useState<MonitorRow[] | null>(null)
  const [adding, setAdding] = useState(false)

  const load = useCallback(() => api.get<{ data: { monitors: MonitorRow[] } }>('/admin/monitors.php')
    .then((r) => setList(r.data.data.monitors))
    .catch(() => { setList((l) => l ?? []); toast.error(t('monitor.load_error')) }), [t])
  useEffect(() => { load() }, [load])

  // Con revisiones en marcha se actualiza sola.
  const running = !!list?.some((m) => m.lastRun?.status === 'queued')
  useEffect(() => {
    if (!running) return
    const iv = setInterval(load, 10000)
    return () => clearInterval(iv)
  }, [running, load])

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-2xl font-bold text-[var(--text-primary)]">
            <Eye className="h-5 w-5 text-[var(--accent-strong)]" strokeWidth={1.5} aria-hidden="true" /> {t('monitor.title')}
          </h1>
          <p className="mt-0.5 max-w-2xl text-sm text-[var(--text-secondary)]">{t('monitor.subtitle')}</p>
        </div>
        {!adding && <Button onClick={() => setAdding(true)}><Plus className="h-4 w-4" strokeWidth={1.5} /> {t('monitor.add_button')}</Button>}
      </div>

      {adding && <MonitorForm onCancel={() => setAdding(false)} onSaved={(m) => { toast.success(t('monitor.added')); navigate(`/admin/monitoring/${m.id}`) }} />}

      {!list ? <Skeleton className="h-40 rounded-2xl" /> : list.length === 0 && !adding ? (
        <Card><CardContent className="py-12 text-center">
          <p className="font-medium text-[var(--text-primary)]">{t('monitor.empty_title')}</p>
          <p className="mx-auto mt-1 max-w-md text-sm text-[var(--text-secondary)]">{t('monitor.empty_body')}</p>
        </CardContent></Card>
      ) : (
        <ul className="space-y-3">
          {list.map((m) => (
            <li key={m.id}>
              <Card className="relative transition-colors focus-within:border-[var(--accent-primary)] hover:border-[var(--border-hover)]">
                <CardContent className="flex flex-wrap items-center gap-x-5 gap-y-2 p-4">
                  <span className="w-12 text-center text-2xl font-bold tabular-nums" style={{ color: getLevelTextColor(m.lastRun?.level ?? 'unknown') }}>
                    {m.scores.length ? m.scores[m.scores.length - 1] : '—'}
                  </span>
                  <div className="min-w-0 flex-1 basis-48">
                    <Link to={`/admin/monitoring/${m.id}`} className="font-semibold text-[var(--text-primary)] after:absolute after:inset-0">{m.name}</Link>
                    <p className="truncate text-sm text-[var(--text-secondary)]">{m.domain}</p>
                  </div>
                  <Spark scores={m.scores} level={m.lastRun?.level ?? 'unknown'} />
                  <div className="text-sm text-[var(--text-secondary)] sm:w-56 sm:text-right">
                    {m.lastRun?.status === 'queued' ? (
                      <span className="inline-flex items-center gap-1.5"><Loader2 className="h-3.5 w-3.5 animate-spin" /> {t('monitor.checking')}</span>
                    ) : !m.isActive ? <Badge variant="secondary">{t('monitor.paused')}</Badge> : (
                      <>
                        {m.lastRun?.status === 'failed' && <p className="text-red-700">{t('monitor.last_failed')}</p>}
                        <p>{t('monitor.next_check', { date: formatDateTime(m.nextRunAt, i18n.language) })}</p>
                      </>
                    )}
                  </div>
                </CardContent>
              </Card>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/** Línea pequeña con las últimas notas. El dato exacto está en el detalle. */
function Spark({ scores, level }: { scores: number[]; level: string }) {
  if (scores.length < 2) return null
  const pts = scores.map((s, i) => `${(i * 96) / (scores.length - 1) + 2},${30 - (s * 28) / 100}`).join(' ')
  return (
    <svg viewBox="0 0 100 32" className="hidden h-8 w-24 sm:block" aria-hidden="true">
      <polyline points={pts} fill="none" stroke={getLevelColor(level)} strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />
    </svg>
  )
}
