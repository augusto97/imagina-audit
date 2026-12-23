import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Files, Loader2, Play, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Skeleton } from '@/components/ui/skeleton'
import type { SiteScan } from '@/components/site/types'
import { apiError } from '@/lib/share'
import { formatDateTime } from './perflab/metrics'
import api from '@/lib/api'

const ENDPOINT = '/admin/site-audit.php'
const LIMITS = [10, 25, 50, 100]

/** Lista de revisiones de sitio y formulario para empezar una. */
export default function SiteAudit() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const [scans, setScans] = useState<SiteScan[] | null>(null)
  const [url, setUrl] = useState('')
  const [maxPages, setMaxPages] = useState(25)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  const load = useCallback(() => api.get<{ data: { scans: SiteScan[] } }>(ENDPOINT)
    .then((r) => setScans(r.data.data.scans)).catch(() => { setScans((s) => s ?? []); toast.error(t('siteaudit.load_error')) }), [t])
  useEffect(() => { load() }, [load])

  const start = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!url.trim()) { setError(t('monitor.url_required')); return }
    setBusy(true)
    try {
      const r = await api.post<{ data: SiteScan }>(ENDPOINT, { action: 'create', url, maxPages })
      navigate(`/admin/site-audit/${r.data.data.id}`)
    } catch (err) { setError(apiError(err, t('siteaudit.start_error'))) }
    setBusy(false)
  }

  const remove = async (s: SiteScan) => {
    if (!confirm(t('siteaudit.delete_confirm', { domain: s.domain }))) return
    try { await api.delete(ENDPOINT, { params: { id: s.id } }); load() } catch (err) { toast.error(apiError(err, t('siteaudit.load_error'))) }
  }

  return (
    <div className="space-y-4">
      <div>
        <h1 className="flex items-center gap-2 text-2xl font-bold text-[var(--text-primary)]">
          <Files className="h-5 w-5 text-[var(--accent-strong)]" strokeWidth={1.5} aria-hidden="true" /> {t('siteaudit.title')}
        </h1>
        <p className="mt-0.5 max-w-2xl text-sm text-[var(--text-secondary)]">{t('siteaudit.subtitle')}</p>
      </div>

      <Card><CardContent className="p-5">
        <form onSubmit={start} noValidate className="flex flex-col gap-3 sm:flex-row sm:items-start">
          <Field label={t('siteaudit.f_url')} value={url} onChange={(e) => { setUrl(e.target.value); setError('') }} error={error} placeholder="https://" inputMode="url" wrapperClassName="flex-1" />
          <div className="space-y-1.5">
            <label htmlFor="sa-max" className="block text-sm font-medium">{t('siteaudit.f_max')}</label>
            <select id="sa-max" value={maxPages} onChange={(e) => setMaxPages(Number(e.target.value))} className="h-9 w-full rounded-lg border border-[var(--border-default)] bg-white px-3 text-sm sm:w-36">
              {LIMITS.map((x) => <option key={x} value={x}>{t('siteaudit.n_pages', { count: x })}</option>)}
            </select>
          </div>
          <Button type="submit" disabled={busy} className="sm:mt-[26px]">{busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Play className="h-4 w-4" strokeWidth={1.5} />} {t('siteaudit.start')}</Button>
        </form>
      </CardContent></Card>

      {!scans ? <Skeleton className="h-40 rounded-2xl" /> : scans.length > 0 && (
        <Card>
          <CardHeader><CardTitle>{t('siteaudit.previous')}</CardTitle></CardHeader>
          <CardContent>
            <ul className="divide-y divide-[var(--border-default)]">
              {scans.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-sm">
                  <Link to={`/admin/site-audit/${s.id}`} className="min-w-0 flex-1 basis-40 break-all font-medium text-[var(--accent-strong)] hover:underline">{s.domain}</Link>
                  <span className="text-[var(--text-secondary)]">
                    {s.summary ? t('siteaudit.row_summary', { count: s.summary.pages, clean: s.summary.clean })
                      : s.status === 'failed' ? <span className="text-red-700">{s.error}</span>
                        : t('siteaudit.paused_at', { done: s.pagesDone, total: s.pagesTotal || s.maxPages })}
                  </span>
                  <span className="text-[var(--text-secondary)]">{formatDateTime(s.createdAt, i18n.language)}</span>
                  <Button size="icon" variant="ghost" onClick={() => remove(s)} aria-label={`${t('common.delete')}: ${s.domain}`}><Trash2 className="h-4 w-4" strokeWidth={1.5} /></Button>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}
    </div>
  )
}
