import { Routes, Route, Navigate } from 'react-router-dom'
import { Loader2 } from 'lucide-react'
import { Component, lazy, Suspense, type ReactNode } from 'react'
import i18n from '@/i18n'
import { useAuth } from '@/hooks/useAuth'
import AdminLogin from '@/components/admin/AdminLogin'
import AdminLayout from '@/components/admin/AdminLayout'

// Cada pantalla del panel se descarga al abrirla.
const DashboardPage = lazy(() => import('@/components/admin/DashboardPage'))
const LeadsTable = lazy(() => import('@/components/admin/LeadsTable'))
const LeadDetail = lazy(() => import('@/components/admin/LeadDetail'))
const SettingsGeneral = lazy(() => import('@/components/admin/SettingsGeneral'))
const SettingsNotices = lazy(() => import('@/components/admin/SettingsNotices'))
const SettingsBranding = lazy(() => import('@/components/admin/SettingsBranding'))
const SettingsPluginVault = lazy(() => import('@/components/admin/SettingsPluginVault'))
const Settings2FA = lazy(() => import('@/components/admin/Settings2FA'))
const SettingsHomeCMS = lazy(() => import('@/components/admin/SettingsHomeCMS'))
const SettingsMessages = lazy(() => import('@/components/admin/SettingsMessages'))
const SettingsPlans = lazy(() => import('@/components/admin/SettingsPlans'))
const AdminUsers = lazy(() => import('@/components/admin/AdminUsers'))
const AdminUserPlans = lazy(() => import('@/components/admin/AdminUserPlans'))
const AdminProjects = lazy(() => import('@/components/admin/AdminProjects'))
const SettingsScoring = lazy(() => import('@/components/admin/SettingsScoring'))
const SettingsQueue = lazy(() => import('@/components/admin/SettingsQueue'))
const SettingsRetention = lazy(() => import('@/components/admin/SettingsRetention'))
const SettingsTranslations = lazy(() => import('@/components/admin/SettingsTranslations'))
const AdminLanguages = lazy(() => import('@/components/admin/AdminLanguages'))
const AdminDatabaseMigration = lazy(() => import('@/components/admin/AdminDatabaseMigration'))
const AdminBackups = lazy(() => import('@/components/admin/AdminBackups'))
const SystemHealth = lazy(() => import('@/components/admin/SystemHealth'))
const Diagnostics = lazy(() => import('@/components/admin/Diagnostics'))
const SettingsEmbed = lazy(() => import('@/components/admin/SettingsEmbed'))
const VulnerabilityManager = lazy(() => import('@/components/admin/VulnerabilityManager'))
const SettingsGuides = lazy(() => import('@/components/admin/SettingsGuides'))
const TechnicalReport = lazy(() => import('@/components/admin/TechnicalReport'))
const SnapshotReport = lazy(() => import('@/components/admin/SnapshotReport'))
const WaterfallPage = lazy(() => import('@/components/admin/WaterfallPage'))
const PerfLab = lazy(() => import('@/components/admin/PerfLab'))
const Monitoring = lazy(() => import('@/components/admin/Monitoring'))
const MonitorDetail = lazy(() => import('@/components/admin/MonitorDetail'))
const SiteAudit = lazy(() => import('@/components/admin/SiteAudit'))
const SiteAuditDetail = lazy(() => import('@/components/admin/SiteAuditDetail'))
const ProposalEditor = lazy(() => import('@/components/admin/ProposalEditor'))
const AdminUpdates = lazy(() => import('@/components/admin/AdminUpdates'))

class ErrorBoundary extends Component<{ children: ReactNode }, { error: string | null }> {
  state = { error: null as string | null }
  static getDerivedStateFromError(error: Error) { return { error: error.message } }
  render() {
    if (this.state.error) return (
      <div className="p-8 text-center">
        <p className="text-red-700 font-bold">{i18n.t('dashboard.error_title')}</p>
        <pre className="mt-2 text-xs text-left bg-red-50 p-4 rounded overflow-auto max-h-64">{this.state.error}</pre>
        <button onClick={() => window.location.reload()} className="mt-4 text-blue-700 underline">{i18n.t('common.reload')}</button>
      </div>
    )
    return this.props.children
  }
}

export default function AdminPage() {
  const { isAuthenticated, isLoading } = useAuth()

  if (isLoading) {
    return (
      <div className="flex h-screen items-center justify-center bg-[var(--bg-secondary)]">
        <Loader2 className="h-8 w-8 animate-spin text-[var(--accent-strong)]" />
      </div>
    )
  }

  if (!isAuthenticated) {
    return <AdminLogin />
  }

  return (
    <AdminLayout>
      <ErrorBoundary>
      <Suspense fallback={<div className="flex justify-center py-24" role="status"><Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" /></div>}>
      <Routes>
        <Route path="dashboard" element={<DashboardPage />} />
        <Route path="leads" element={<LeadsTable />} />
        <Route path="leads/:id" element={<LeadDetail />} />
        <Route path="users" element={<AdminUsers />} />
        <Route path="user-plans" element={<AdminUserPlans />} />
        <Route path="projects" element={<AdminProjects />} />
        <Route path="leads/:id/report" element={<TechnicalReport />} />
        <Route path="leads/:id/internal" element={<SnapshotReport />} />
        <Route path="leads/:id/waterfall" element={<WaterfallPage />} />
        <Route path="leads/:id/proposal" element={<ProposalEditor />} />
        <Route path="monitoring" element={<Monitoring />} />
        <Route path="monitoring/:id" element={<MonitorDetail />} />
        <Route path="site-audit" element={<SiteAudit />} />
        <Route path="site-audit/:id" element={<SiteAuditDetail />} />
        <Route path="performance-lab" element={<PerfLab key="full" />} />
        <Route path="waterfall" element={<PerfLab key="waterfall" kind="waterfall" />} />
        <Route path="updates" element={<AdminUpdates />} />
        <Route path="settings" element={<SettingsGeneral />} />
        <Route path="notifications" element={<SettingsNotices />} />
        <Route path="branding" element={<SettingsBranding />} />
        <Route path="plugin-vault" element={<SettingsPluginVault />} />
        <Route path="security" element={<Settings2FA />} />
        <Route path="home" element={<SettingsHomeCMS />} />
        <Route path="messages" element={<SettingsMessages />} />
        <Route path="guides" element={<SettingsGuides />} />
        <Route path="plans" element={<SettingsPlans />} />
        <Route path="scoring" element={<SettingsScoring />} />
        <Route path="queue" element={<SettingsQueue />} />
        <Route path="retention" element={<SettingsRetention />} />
        <Route path="translations" element={<SettingsTranslations />} />
        <Route path="languages" element={<AdminLanguages />} />
        <Route path="database" element={<AdminDatabaseMigration />} />
        <Route path="backups" element={<AdminBackups />} />
        <Route path="health" element={<SystemHealth />} />
        <Route path="diagnostics" element={<Diagnostics />} />
        <Route path="embed" element={<SettingsEmbed />} />
        <Route path="vulnerabilities" element={<VulnerabilityManager />} />
        <Route path="*" element={<Navigate to="/admin/dashboard" replace />} />
      </Routes>
      </Suspense>
      </ErrorBoundary>
    </AdminLayout>
  )
}
