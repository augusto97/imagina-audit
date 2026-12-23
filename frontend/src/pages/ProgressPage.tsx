import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import ClientPage from '@/components/layout/ClientPage'
import ProgressView from '@/components/monitor/ProgressView'
import { formatDateTime } from '@/components/admin/perflab/metrics'
import type { SharedProgress } from '@/components/monitor/types'
import { useShared } from '@/hooks/useShared'

/** Evolución de un sitio vigilado, para enseñarla al cliente. */
export default function ProgressPage() {
  const { t, i18n } = useTranslation()
  const { token } = useParams<{ token: string }>()
  const { data, failed } = useShared<SharedProgress>('/progress.php', token, (d) => d.lang)

  return (
    <ClientPage title={data?.name} loading={!data} notFound={failed ? t('share.not_found') : null}>
      {data && (
        <>
          <div>
            <h1 className="break-words text-xl font-bold text-[var(--text-primary)]">{data.name}</h1>
            <p className="mt-0.5 break-words text-sm text-[var(--text-secondary)]">
              {data.domain}{data.nextRunAt && ` · ${t('monitor.next_check', { date: formatDateTime(data.nextRunAt, i18n.language) })}`}
            </p>
          </div>
          {data.progress
            ? <ProgressView progress={data.progress} runs={data.runs} />
            : <p className="py-16 text-center text-sm text-[var(--text-secondary)]">{t('monitor.shared_empty')}</p>}
        </>
      )}
    </ClientPage>
  )
}
