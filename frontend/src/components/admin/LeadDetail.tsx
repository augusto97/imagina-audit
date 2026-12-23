import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Mail, MessageCircle, ExternalLink, Link2, Loader2, Send } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { apiError, copyText, useReportShareUrl } from '@/lib/share'
import api from '@/lib/api'
import { Card, CardContent } from '@/components/ui/card'
import LeadReportNav from './LeadReportNav'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import ScoreOverview from '@/components/audit/ScoreOverview'
import ModuleCard from '@/components/audit/ModuleCard'
import EconomicImpact from '@/components/audit/EconomicImpact'
import SolutionMapping from '@/components/audit/SolutionMapping'
import { useAdmin } from '@/hooks/useAdmin'
import type { AuditResult } from '@/types/audit'

interface Props {
  /** Override del fetcher. Default: useAdmin().fetchLeadDetail */
  fetcher?: (id: string) => Promise<AuditResult | null>
  /** Ruta base para LeadReportNav. Default: /admin/leads */
  basePath?: string
  /** Ruta del "volver". null = oculto. */
  backTo?: string | null
}

export default function LeadDetail({ fetcher, basePath, backTo }: Props = {}) {
  const { t } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const { fetchLeadDetail: adminFetch } = useAdmin()
  const fetchLeadDetail = fetcher ?? adminFetch
  const [result, setResult] = useState<(AuditResult & { leadName?: string; leadEmail?: string; leadWhatsapp?: string; leadCompany?: string }) | null>(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    if (!id) return
    Promise.resolve(fetchLeadDetail(id)).then((data) => {
      if (data) setResult(data as AuditResult)
      setLoading(false)
    }).catch(() => setLoading(false))
  }, [id, fetchLeadDetail])

  if (loading) {
    return <div className="space-y-4"><Skeleton className="h-8 w-48" /><Skeleton className="h-48 rounded-2xl" /><Skeleton className="h-64 rounded-2xl" /></div>
  }

  if (!result) {
    return <div className="text-center py-12 text-[var(--text-secondary)]">{t('settings.leaddetail_not_found')}</div>
  }

  return (
    <div className="space-y-6">
      {/* Header con navegación entre vistas del lead */}
      {id && <LeadReportNav auditId={id} domain={result.domain} basePath={basePath} backTo={backTo} />}

      {/* Datos del lead */}
      <Card>
        <CardContent className="p-5">
          <div className="flex flex-wrap items-center gap-4 text-sm">
            {result.leadName && <Badge variant="secondary">{result.leadName}</Badge>}
            {result.leadEmail && (
              <a href={`mailto:${result.leadEmail}`} className="flex items-center gap-1 text-[var(--accent-strong)] hover:underline">
                <Mail className="h-3.5 w-3.5" strokeWidth={1.5} /> {result.leadEmail}
              </a>
            )}
            {result.leadWhatsapp && (
              <a href={`https://wa.me/${result.leadWhatsapp.replace(/[^0-9]/g, '')}`} target="_blank" rel="noreferrer" className="flex items-center gap-1 text-emerald-700 hover:underline">
                <MessageCircle className="h-3.5 w-3.5" strokeWidth={1.5} /> {result.leadWhatsapp}
              </a>
            )}
            {result.leadCompany && <span className="text-[var(--text-secondary)]">{result.leadCompany}</span>}
            <a href={result.url} target="_blank" rel="noreferrer" className="flex items-center gap-1 text-[var(--text-tertiary)] hover:text-[var(--accent-strong)]">
              <ExternalLink className="h-3.5 w-3.5" strokeWidth={1.5} /> {t('settings.leaddetail_view_site')}
            </a>
          </div>
          {/* Solo la agencia envía el informe; el usuario dueño ya lo tiene. */}
          {id && !fetcher && <SendReport id={id} email={result.leadEmail} whatsapp={result.leadWhatsapp} domain={result.domain} />}
        </CardContent>
      </Card>

      {/* Reutilizar componentes de resultados */}
      <ScoreOverview result={result} />

      <div className="space-y-6">
        {result.modules.map((module) => (
          <ModuleCard key={module.id} module={module} />
        ))}

        <EconomicImpact impact={result.economicImpact} />

        <SolutionMapping solutions={result.solutionMap} />
      </div>
    </div>
  )
}

function SendReport({ id, email, whatsapp, domain }: { id: string; email?: string; whatsapp?: string; domain: string }) {
  const { t } = useTranslation()
  const [sending, setSending] = useState(false)
  const url = useReportShareUrl(id)

  const sendEmail = async () => {
    if (!confirm(t('settings.leaddetail_send_confirm', { email }))) return
    setSending(true)
    try {
      await api.post('/admin/notifications.php', { action: 'send-report', auditId: id })
      toast.success(t('settings.leaddetail_sent', { email }))
    } catch (err) { toast.error(apiError(err, t('settings.leaddetail_send_error')), { duration: 8000 }) }
    setSending(false)
  }

  return (
    <div className="mt-4 flex flex-wrap gap-2 border-t border-[var(--border-default)] pt-4">
      {email && (
        <Button size="sm" variant="outline" onClick={sendEmail} disabled={sending}>
          {sending ? <Loader2 className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" strokeWidth={1.5} />} {t('settings.leaddetail_send_email')}
        </Button>
      )}
      <Button asChild size="sm" variant="outline">
        <a href={`https://wa.me/${(whatsapp ?? '').replace(/\D/g, '')}?text=${encodeURIComponent(t('settings.leaddetail_wa_text', { domain, url }))}`} target="_blank" rel="noreferrer">
          <MessageCircle className="h-4 w-4" strokeWidth={1.5} /> {t('settings.leaddetail_send_wa')}
        </a>
      </Button>
      <Button size="sm" variant="outline" onClick={() => copyText(url, t('share.copied'))}><Link2 className="h-4 w-4" strokeWidth={1.5} /> {t('settings.leaddetail_copy_link')}</Button>
    </div>
  )
}
