import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2 } from 'lucide-react'
import RunResult from '@/components/admin/perflab/RunResult'
import type { PerfRunDetail } from '@/components/admin/perflab/metrics'
import { useConfigStore } from '@/store/configStore'
import api from '@/lib/api'

type SharedRun = Omit<PerfRunDetail, 'id' | 'note' | 'previous' | 'shareToken'>

/** Waterfall compartido por enlace: pública, de solo lectura y con tu marca. */
export default function SharedWaterfallPage() {
  const { t } = useTranslation()
  const { token } = useParams<{ token: string }>()
  const { logoUrl, companyName, companyUrl } = useConfigStore((s) => s.config)
  const [run, setRun] = useState<PerfRunDetail | null>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    let active = true
    api.get<{ data: SharedRun }>('/shared-waterfall.php', { params: { token } })
      .then((res) => { if (active) setRun({ ...res.data.data, id: 0, note: null, previous: null, shareToken: null }) })
      .catch(() => { if (active) setFailed(true) })
    return () => { active = false }
  }, [token])

  const host = run ? run.url.replace(/^https?:\/\//, '').replace(/\/$/, '') : ''
  useEffect(() => { if (host) document.title = `Waterfall · ${host}` }, [host])

  return (
    <div className="min-h-screen bg-[var(--bg-secondary)]">
      <header className="border-b border-[var(--border-default)] bg-white">
        <div className="mx-auto flex max-w-6xl items-center px-4 py-3 sm:px-6">
          <a href={companyUrl || '/'} className="flex items-center gap-2 text-sm font-semibold text-[var(--text-primary)]">
            {logoUrl ? <img src={logoUrl} alt={companyName} className="h-8 w-auto" /> : companyName}
          </a>
        </div>
      </header>
      <main className="mx-auto max-w-6xl space-y-4 px-4 py-6 sm:px-6">
        {failed ? (
          <p className="py-20 text-center text-sm text-[var(--text-secondary)]">{t('perflab.shared_not_found')}</p>
        ) : !run ? (
          <div className="flex justify-center py-20" role="status" aria-label={t('common.loading')}>
            <Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" />
          </div>
        ) : (
          <>
            <h1 className="break-all text-xl font-bold text-[var(--text-primary)]">{t('perflab.shared_title', { host })}</h1>
            <RunResult run={{ ...run, kind: 'waterfall' }} />
          </>
        )}
      </main>
    </div>
  )
}
