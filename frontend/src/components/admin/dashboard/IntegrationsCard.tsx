import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Database, ShieldAlert, Pin } from 'lucide-react'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { DashboardData } from '@/types/dashboard'

/**
 * Resumen de integraciones y datos derivados — cosas que no son KPIs de
 * volumen pero que son interesantes de un vistazo:
 *  - % de auditorías WordPress con snapshot conectado
 *  - Base local de CVEs (cuándo se actualizó por última vez)
 *  - Informes protegidos de la retención (pinned)
 */
export function IntegrationsCard({
  snapshots, vulnerabilities, pinned,
}: {
  snapshots: DashboardData['snapshots']
  vulnerabilities: DashboardData['vulnerabilities']
  pinned: number
}) {
  const { t, i18n } = useTranslation()
  return (
    <Card className="h-full">
      <CardHeader>
        <CardTitle className="text-base">{t('dashboard.section_integrations')}</CardTitle>
      </CardHeader>
      <CardContent className="px-3">
        <MetricRow
          to="/admin/leads"
          icon={<Database className="h-4 w-4" strokeWidth={1.5} />}
          label={t('dashboard.integrations_snapshots_label')}
          value={String(snapshots.connected)}
          hint={snapshots.connected > 0
            ? t('dashboard.integrations_snapshots_pct', { pct: snapshots.percentageOfWp })
            : t('dashboard.integrations_snapshots_empty')}
        />
        <MetricRow
          to="/admin/vulnerabilities"
          icon={<ShieldAlert className="h-4 w-4" strokeWidth={1.5} />}
          label={t('dashboard.integrations_cves_label')}
          value={String(vulnerabilities.total)}
          hint={vulnerabilities.lastUpdate
            ? t('dashboard.integrations_cves_last_sync', { date: formatDate(vulnerabilities.lastUpdate, i18n.language) })
            : t('dashboard.integrations_cves_no_sync')}
        />
        <MetricRow
          to="/admin/retention"
          icon={<Pin className="h-4 w-4" strokeWidth={1.5} />}
          label={t('dashboard.integrations_pinned_label')}
          value={String(pinned)}
          hint={pinned > 0
            ? t('dashboard.integrations_pinned_desc')
            : t('dashboard.integrations_pinned_empty')}
        />
      </CardContent>
    </Card>
  )
}

function MetricRow({
  to, icon, label, value, hint,
}: {
  to: string
  icon: React.ReactNode
  label: string
  value: string
  hint: string
}) {
  return (
    <Link
      to={to}
      className="flex items-center gap-3.5 rounded-xl px-3 py-3.5 transition-colors hover:bg-[var(--bg-secondary)]"
    >
      <span className="icon-tile h-9 w-9 rounded-[10px]">{icon}</span>
      <div className="min-w-0 flex-1">
        <div className="text-sm font-medium text-[var(--text-primary)]">{label}</div>
        <div className="mt-0.5 text-xs text-[var(--text-secondary)]">{hint}</div>
      </div>
      <div className="shrink-0 text-xl font-semibold text-[var(--text-primary)] tabular-nums">{value}</div>
    </Link>
  )
}

function formatDate(iso: string, lang: string): string {
  try {
    return new Date(iso).toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' })
  } catch {
    return iso
  }
}
