import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import ClientPage from '@/components/layout/ClientPage'
import SiteResultView from '@/components/site/SiteResultView'
import { formatDateTime } from '@/components/admin/perflab/metrics'
import type { SiteScan } from '@/components/site/types'
import { useShared } from '@/hooks/useShared'

/** Revisión de sitio completo compartida con un cliente. */
export default function SharedSitePage() {
  const { t, i18n } = useTranslation()
  const { token } = useParams<{ token: string }>()
  const { data: scan, failed } = useShared<SiteScan>('/shared-site.php', token)

  return (
    <ClientPage title={scan?.domain} loading={!scan} notFound={failed ? t('share.not_found') : null}>
      {scan?.result && (
        <>
          <div>
            <h1 className="break-words text-xl font-bold text-[var(--text-primary)]">{t('siteaudit.shared_title', { domain: scan.domain })}</h1>
            <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{formatDateTime(scan.createdAt, i18n.language)}</p>
          </div>
          <SiteResultView result={scan.result} domain={scan.domain} />
        </>
      )}
    </ClientPage>
  )
}
