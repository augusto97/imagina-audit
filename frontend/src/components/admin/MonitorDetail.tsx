import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, FileText, Loader2, Pencil, RefreshCw, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { apiError } from '@/lib/share'
import { getLevelTextColor } from '@/lib/utils'
import ProgressView from '@/components/monitor/ProgressView'
import type { MonitorDetailData } from '@/components/monitor/types'
import { formatDateTime } from './perflab/metrics'
import MonitorForm from './MonitorForm'
import ShareLink from './ShareLink'
import api from '@/lib/api'

const ENDPOINT = '/admin/monitors.php'

export default function MonitorDetail() {
  const { t, i18n } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const [m, setM] = useState<MonitorDetailData | null>(null)
  const [missing, setMissing] = useState(false)
  const [editing, setEditing] = useState(false)

  const load = useCallback(() => api.get<{ data: MonitorDetailData }>(ENDPOINT, { params: { id } })
    .then((r) => setM(r.data.data)).catch(() => setMissing(true)), [id])
  useEffect(() => { load() }, [load])

  const running = m?.runs[0]?.status === 'queued'
  useEffect(() => {
    if (!running) return
    const iv = setInterval(load, 8000)
    return () => clearInterval(iv)
  }, [running, load])

  const post = async (body: Record<string, unknown>) => {
    const r = await api.post<{ data: MonitorDetailData }>(ENDPOINT, { id: m?.id, ...body })
    setM(r.data.data)
    return r.data.data
  }
  const act = (body: Record<string, unknown>) => post(body).catch((err) => { toast.error(apiError(err, t('monitor.save_error'))) })

  const remove = async () => {
    if (!m || !confirm(t('monitor.delete_confirm', { name: m.name }))) return
    try {
      await api.delete(ENDPOINT, { params: { id: m.id } })
      navigate('/admin/monitoring')
    } catch (err) { toast.error(apiError(err, t('monitor.save_error'))) }
  }

  const back = (
    <Button asChild variant="ghost" size="sm"><Link to="/admin/monitoring"><ArrowLeft className="h-4 w-4" strokeWidth={1.5} /> {t('monitor.title')}</Link></Button>
  )
  if (missing) return <div className="space-y-4">{back}<p className="py-12 text-center text-[var(--text-secondary)]">{t('monitor.not_found')}</p></div>
  if (!m) return <div className="space-y-4"><Skeleton className="h-8 w-48" /><Skeleton className="h-64 rounded-2xl" /></div>

  return (
    <div className="space-y-4">
      {back}
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h1 className="break-words text-2xl font-bold text-[var(--text-primary)]">{m.name}</h1>
          <p className="mt-0.5 break-all text-sm text-[var(--text-secondary)]">
            <a href={m.url} target="_blank" rel="noreferrer" className="hover:underline">{m.url}</a>
            {' · '}{t(m.frequency === 'weekly' ? 'monitor.weekly' : 'monitor.monthly')}
            {m.isActive ? ` · ${t('monitor.next_check', { date: formatDateTime(m.nextRunAt, i18n.language) })}` : ` · ${t('monitor.paused')}`}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button size="sm" onClick={() => act({ action: 'run' })} disabled={running}>
            {running ? <Loader2 className="h-4 w-4 animate-spin" /> : <RefreshCw className="h-4 w-4" strokeWidth={1.5} />} {t(running ? 'monitor.checking' : 'monitor.check_now')}
          </Button>
          <Button size="sm" variant="outline" onClick={() => setEditing((e) => !e)}><Pencil className="h-4 w-4" strokeWidth={1.5} /> {t('common.edit')}</Button>
          <Button size="sm" variant="ghost" onClick={remove}><Trash2 className="h-4 w-4" strokeWidth={1.5} /> {t('common.delete')}</Button>
        </div>
      </div>

      {editing && <MonitorForm key={m.id} monitor={m} onCancel={() => setEditing(false)} onSaved={(x) => { setM(x); setEditing(false); toast.success(t('common.saved')) }} />}

      <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
        <p className="text-sm text-[var(--text-secondary)]">{t(m.shareToken ? 'monitor.share_on' : 'monitor.share_off')}</p>
        <ShareLink path="/progress" token={m.shareToken} onChange={async (enable) => (await post({ action: 'share', enable })).shareToken} />
      </CardContent></Card>

      {m.progress ? <ProgressView progress={m.progress} runs={m.runs} /> : (
        <Card><CardContent className="py-12 text-center text-sm text-[var(--text-secondary)]">
          {running ? t('monitor.first_running') : t('monitor.shared_empty')}
        </CardContent></Card>
      )}

      <Card>
        <CardHeader><CardTitle>{t('monitor.history')}</CardTitle></CardHeader>
        <CardContent>
          <ul className="divide-y divide-[var(--border-default)]">
            {m.runs.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
                <span className="w-32 text-[var(--text-secondary)]">{formatDateTime(r.at, i18n.language)}</span>
                <span className="w-8 font-semibold tabular-nums" style={{ color: getLevelTextColor(r.level ?? 'unknown') }}>{r.score ?? '—'}</span>
                <span className="min-w-0 flex-1 basis-40 break-words text-[var(--text-secondary)]">
                  {r.status === 'queued' ? t('monitor.checking') : r.status === 'failed' ? <span className="text-red-700">{r.error}</span> : (
                    [
                      r.resolved.length > 0 && t('monitor.n_resolved', { count: r.resolved.length }),
                      r.appeared.length > 0 && t('monitor.n_appeared', { count: r.appeared.length }),
                    ].filter(Boolean).join(' · ') || t('monitor.no_changes')
                  )}
                </span>
                {r.id === m.baselineRunId ? <Badge variant="secondary">{t('monitor.baseline')}</Badge> : r.status === 'done' && (
                  <Button size="sm" variant="ghost" onClick={() => act({ action: 'baseline', runId: r.id })}>{t('monitor.set_baseline')}</Button>
                )}
                {r.auditId && r.status === 'done' && (
                  <Button asChild size="sm" variant="ghost"><Link to={`/admin/leads/${r.auditId}`}><FileText className="h-4 w-4" strokeWidth={1.5} /> {t('monitor.open_report')}</Link></Button>
                )}
              </li>
            ))}
          </ul>
        </CardContent>
      </Card>
    </div>
  )
}
