import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, Loader2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import SiteResultView from '@/components/site/SiteResultView'
import type { SiteScan } from '@/components/site/types'
import { apiError } from '@/lib/share'
import { formatDateTime } from './perflab/metrics'
import ShareLink from './ShareLink'
import api from '@/lib/api'

const ENDPOINT = '/admin/site-audit.php'
const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms))

/** Una revisión: la hace avanzar mientras está abierta y enseña el resultado. */
export default function SiteAuditDetail() {
  const { t, i18n } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const [scan, setScan] = useState<SiteScan | null>(null)
  const [failed, setFailed] = useState('')
  const loop = useRef(0)

  useEffect(() => {
    const token = ++loop.current
    const alive = () => loop.current === token
    ;(async () => {
      let errors = 0
      let current: SiteScan
      try {
        current = (await api.get<{ data: SiteScan }>(ENDPOINT, { params: { id } })).data.data
        if (!alive()) return
        setScan(current)
      } catch { if (alive()) setFailed(t('siteaudit.not_found')); return }
      while (alive() && (current.status === 'pending' || current.status === 'running')) {
        try {
          current = (await api.post<{ data: SiteScan }>(ENDPOINT, { action: 'step', id: current.id }, { timeout: 120000 })).data.data
          if (!alive()) return
          setScan(current)
          errors = 0
          if (current.status === 'running') await sleep(2500)
        } catch (err) {
          if (!alive()) return
          if (++errors > 8) { setFailed(apiError(err, t('siteaudit.step_error'))); return }
          await sleep(4000)
        }
      }
    })()
    // Al salir se detiene; al volver a abrirla sigue donde iba.
    return () => { loop.current++ }
  }, [id, t])

  const total = scan ? Math.max(1, scan.pagesTotal || scan.maxPages) : 1
  const pct = scan ? Math.min(98, Math.round((scan.pagesDone / total) * 90) + (scan.pagesTotal ? 4 : 0)) : 0
  const working = scan && (scan.status === 'pending' || scan.status === 'running')

  return (
    <div className="space-y-4">
      <Button asChild variant="ghost" size="sm"><Link to="/admin/site-audit"><ArrowLeft className="h-4 w-4" strokeWidth={1.5} /> {t('siteaudit.title')}</Link></Button>
      {!scan && !failed && <Skeleton className="h-64 rounded-2xl" />}
      {failed && <p className="py-12 text-center text-[var(--text-secondary)]">{failed}</p>}
      {scan && (
        <>
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div className="min-w-0">
              <h1 className="break-all text-2xl font-bold text-[var(--text-primary)]">{scan.domain}</h1>
              <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{formatDateTime(scan.createdAt, i18n.language)}</p>
            </div>
            {scan.status === 'completed' && (
              <ShareLink path="/site" token={scan.shareToken} onChange={async (enable) => {
                const r = await api.post<{ data: SiteScan }>(ENDPOINT, { action: 'share', id: scan.id, enable })
                setScan(r.data.data)
                return r.data.data.shareToken
              }} />
            )}
          </div>
          {working && !failed && (
            <Card><CardContent className="space-y-3 p-5">
              <p className="flex items-center gap-2 text-sm font-medium" role="status">
                <Loader2 className="h-4 w-4 animate-spin text-[var(--accent-strong)]" />
                {scan.pagesTotal === 0 ? t('siteaudit.discovering') : scan.pagesDone < scan.pagesTotal
                  ? t('siteaudit.visiting', { done: scan.pagesDone, total: scan.pagesTotal }) : t('siteaudit.checking_links')}
              </p>
              <div className="h-2 overflow-hidden rounded-full bg-[var(--bg-tertiary)]" role="progressbar" aria-valuenow={pct} aria-valuemin={0} aria-valuemax={100} aria-label={t('siteaudit.progress')}>
                <div className="h-full rounded-full bg-[var(--accent-solid)] transition-[width] duration-500" style={{ width: `${pct}%` }} />
              </div>
              <p className="text-xs text-[var(--text-secondary)]">{t('siteaudit.keep_open')}</p>
            </CardContent></Card>
          )}
          {scan.status === 'failed' && <Card><CardContent className="p-5 text-sm text-red-700" role="alert">{scan.error}</CardContent></Card>}
          {scan.result && <SiteResultView result={scan.result} domain={scan.domain} />}
        </>
      )}
    </div>
  )
}
