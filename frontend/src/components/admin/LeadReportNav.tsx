import { usePageTitle } from '@/hooks/usePageTitle'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, FileText, BarChart3, Database, FileText as DetailIcon, Handshake } from 'lucide-react'
import { Button } from '@/components/ui/button'

/** Cabecera y pestañas de un informe, en el panel y en la cuenta de un cliente. */

interface Props {
  auditId: string
  domain?: string
  /** Ruta raíz del detalle sin slash final. Default: /admin/leads */
  basePath?: string
  /** Ruta del botón "volver". Null oculta el botón. */
  backTo?: string | null
}

export default function LeadReportNav({
  auditId,
  domain,
  basePath = '/admin/leads',
  backTo = '/admin/leads',
}: Props) {
  const { t } = useTranslation()
  const location = useLocation()
  const navigate = useNavigate()
  const path = location.pathname
  usePageTitle(domain)

  const base = `${basePath}/${auditId}`
  // Quien entra con su cuenta mira su informe, no un lead.
  const own = basePath !== '/admin/leads'
  const tabs = [
    { to: base,                label: t(own ? 'settings.leadnav_summary' : 'settings.leadnav_lead'),      icon: DetailIcon, exact: true },
    { to: `${base}/report`,    label: t('settings.leadnav_report'),    icon: FileText },
    { to: `${base}/waterfall`, label: t('settings.leadnav_waterfall'), icon: BarChart3 },
    { to: `${base}/internal`,  label: t('settings.leadnav_internal'),  icon: Database },
    // La propuesta comercial es de la agencia, no del usuario dueño del informe.
    ...(!own ? [{ to: `${base}/proposal`, label: t('settings.leadnav_proposal'), icon: Handshake }] : []),
  ]

  return (
    <div className="flex flex-wrap items-center gap-x-2 gap-y-3">
      {backTo !== null && (
        <Button variant="ghost" size="sm" onClick={() => navigate(backTo)}>
          <ArrowLeft className="h-4 w-4" strokeWidth={1.5} /> {t(own ? 'account.history_title' : 'settings.leadnav_back')}
        </Button>
      )}
      {domain && (
        <h1 className="truncate text-xl font-bold text-[var(--text-primary)]">{domain}</h1>
      )}
      <nav className="flex max-w-full gap-0.5 overflow-x-auto rounded-xl bg-[var(--ink)]/[0.06] p-1 lg:ml-auto">
        {tabs.map((tab) => {
          const isActive = tab.exact ? path === tab.to : path.startsWith(tab.to)
          const Icon = tab.icon
          return (
            <Link
              key={tab.to}
              to={tab.to}
              aria-current={isActive ? 'page' : undefined}
              className={`inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-1.5 text-[13px] font-medium transition-colors ${
                isActive
                  ? 'bg-white text-[var(--text-primary)] shadow-[var(--shadow-card)]'
                  : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'
              }`}
            >
              <Icon className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
              {tab.label}
            </Link>
          )
        })}
      </nav>
    </div>
  )
}
