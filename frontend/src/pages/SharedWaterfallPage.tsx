import { useMemo } from 'react'
import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import ClientPage from '@/components/layout/ClientPage'
import RunResult from '@/components/admin/perflab/RunResult'
import type { PerfRunDetail } from '@/components/admin/perflab/metrics'
import { useShared } from '@/hooks/useShared'

type SharedRun = Omit<PerfRunDetail, 'id' | 'note' | 'previous' | 'shareToken'>

/** Waterfall compartido por enlace: pública, de solo lectura y con tu marca. */
export default function SharedWaterfallPage() {
  const { t } = useTranslation()
  const { token } = useParams<{ token: string }>()
  const { data, failed } = useShared<SharedRun>('/shared-waterfall.php', token)
  const run = useMemo<PerfRunDetail | null>(() => data && { ...data, id: 0, note: null, previous: null, shareToken: null, kind: 'waterfall' }, [data])
  const host = run ? run.url.replace(/^https?:\/\//, '').replace(/\/$/, '') : ''

  return (
    <ClientPage title={host && `Waterfall · ${host}`} loading={!run} notFound={failed ? t('perflab.shared_not_found') : null}>
      {run && (
        <>
          <h1 className="break-all text-xl font-bold text-[var(--text-primary)]">{t('perflab.shared_title', { host })}</h1>
          <RunResult run={run} />
        </>
      )}
    </ClientPage>
  )
}
