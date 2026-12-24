import { useEffect, useState, useCallback } from 'react'
import { useNavigate, useParams, Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Copy, Loader2, ArrowLeft, Play, Share2 } from 'lucide-react'
import { toast } from 'sonner'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import AccountShell from '@/components/account/AccountShell'
import { AuditRows, EvolutionCard, ProjectScore, TaskList } from '@/components/account/ProjectParts'
import { apiError } from '@/lib/share'
import { useUser, type ProjectDetail, type ProjectChecklistItem } from '@/hooks/useUser'
import { useAudit } from '@/hooks/useAudit'

export default function UserProjectDetailPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { id } = useParams<{ id: string }>()
  const { isLoading, isAuthenticated, fetchProject, fetchProjectChecklist, updateChecklistItem, enableProjectShare, disableProjectShare, deleteAudit } = useUser()
  const { startAudit: runAudit, status: auditStatus } = useAudit()

  const [detail, setDetail] = useState<ProjectDetail | null>(null)
  const [checklist, setChecklist] = useState<ProjectChecklistItem[]>([])
  const [loadingDetail, setLoadingDetail] = useState(true)
  const [shareBusy, setShareBusy] = useState(false)
  const [confirmDeleteAudit, setConfirmDeleteAudit] = useState<{ id: string; domain?: string } | null>(null)

  useEffect(() => {
    if (!isLoading && !isAuthenticated) navigate('/login', { replace: true })
  }, [isLoading, isAuthenticated, navigate])

  const load = useCallback(async () => {
    if (!id) return
    setLoadingDetail(true)
    const [data, items] = await Promise.all([
      fetchProject(Number(id)),
      fetchProjectChecklist(Number(id)),
    ])
    setDetail(data)
    setChecklist(items ?? [])
    setLoadingDetail(false)
  }, [id, fetchProject, fetchProjectChecklist])

  useEffect(() => {
    if (isAuthenticated && id) load()
  }, [isAuthenticated, id, load])

  const handleShareEnable = useCallback(async (rotate = false) => {
    if (!id) return
    if (rotate && !confirm(t('projects.share_confirm_rotate'))) return
    setShareBusy(true)
    try {
      const res = await enableProjectShare(Number(id), rotate)
      setDetail((prev) => prev ? { ...prev, project: { ...prev.project, sharing: { enabled: res.enabled, token: res.token } } } : prev)
      toast.success(t('projects.share_toggled_on'))
    } catch (err) {
      toast.error(apiError(err, t('projects.error')))
    } finally {
      setShareBusy(false)
    }
  }, [id, enableProjectShare, t])

  const handleShareDisable = useCallback(async () => {
    if (!id) return
    if (!confirm(t('projects.share_confirm_disable'))) return
    setShareBusy(true)
    try {
      await disableProjectShare(Number(id))
      setDetail((prev) => prev ? { ...prev, project: { ...prev.project, sharing: { enabled: false, token: null } } } : prev)
      toast.success(t('projects.share_toggled_off'))
    } catch (err) {
      toast.error(apiError(err, t('projects.error')))
    } finally {
      setShareBusy(false)
    }
  }, [id, disableProjectShare, t])

  const copyShareUrl = useCallback(async (token: string) => {
    const url = `${window.location.origin}/shared/${token}`
    try {
      await navigator.clipboard.writeText(url)
      toast.success(t('projects.share_copied'))
    } catch {
      toast.error(t('projects.share_copy_error'))
    }
  }, [t])

  const toggleItem = useCallback(async (item: ProjectChecklistItem, nextStatus: 'open' | 'done' | 'ignored') => {
    try {
      await updateChecklistItem(Number(id), item.metricId, { status: nextStatus })
      setChecklist((prev) => prev.map(i => i.metricId === item.metricId ? { ...i, status: nextStatus, userModified: true } : i))
    } catch (err) {
      toast.error(apiError(err, t('projects.error')))
    }
  }, [id, updateChecklistItem])

  if (isLoading || loadingDetail || !isAuthenticated) return <AccountShell loading />

  if (!detail) {
    return (
      <AccountShell>
        <div className="surface p-10 text-center">
          <p className="text-sm text-[var(--text-secondary)]">{t('projects.not_found')}</p>
          <Button asChild variant="outline" size="sm" className="mt-4"><Link to="/account/projects"><ArrowLeft className="h-4 w-4" />{t('projects.detail_back')}</Link></Button>
        </div>
      </AccountShell>
    )
  }

  const { project, audits, evolution } = detail
  const isScanning = auditStatus === 'scanning'

  // Dispara el scan con la URL del proyecto directamente — sin form, sin
  // lead fields. useAudit pone status='scanning', el ScanningAnimation se
  // muestra en / y al terminar navega a /account/audits/:id (la redirect
  // path vive en useAudit y detecta la sesión de user).
  const runProjectScan = () => {
    if (isScanning) return
    runAudit({ url: project.url })
    navigate('/')
  }

  return (
    <AccountShell title={project.name}>
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <Link to="/account/projects" className="inline-flex items-center gap-1 text-sm text-[var(--text-secondary)] hover:text-[var(--text-primary)]"><ArrowLeft className="h-3.5 w-3.5" aria-hidden="true" />{t('projects.title')}</Link>
          <h1 className="mt-1 flex flex-wrap items-center gap-2 text-2xl font-bold tracking-tight text-[var(--text-primary)]">
            {project.color && <span className="h-3 w-3 rounded-full" style={{ backgroundColor: project.color }} aria-hidden="true" />}{project.name}
            {project.sharing.enabled && <Badge variant="success"><Share2 className="h-3 w-3" />{t('projects.card_sharing_on')}</Badge>}
          </h1>
          <a href={project.url} target="_blank" rel="noreferrer" className="mt-0.5 block truncate text-sm text-[var(--text-secondary)] hover:underline">{project.url}</a>
          {project.notes && <p className="mt-2 max-w-2xl text-sm text-[var(--text-secondary)]">{project.notes}</p>}
        </div>
        <Button onClick={runProjectScan} disabled={isScanning}>
          {isScanning ? <Loader2 className="h-4 w-4 animate-spin" /> : <Play className="h-4 w-4" strokeWidth={2} />}{t('projects.detail_new_scan')}
        </Button>
      </div>

      <ProjectScore audits={audits} evolution={evolution} />
      <EvolutionCard evolution={evolution} />
      {checklist.length > 0 && <TaskList items={checklist} onToggle={toggleItem} />}

      <section className="surface p-5 sm:p-6">
        <h2 className="text-lg font-bold text-[var(--text-primary)]">{t('projects.share_title')}</h2>
        {project.sharing.enabled && project.sharing.token ? (
          <>
            <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('projects.share_enabled_body')}</p>
            <div className="mt-4 flex flex-col gap-2 sm:flex-row">
              <Input readOnly aria-label={t('projects.share_title')} value={`${window.location.origin}/shared/${project.sharing.token}`} onFocus={(e) => e.currentTarget.select()} className="flex-1 bg-[var(--bg-secondary)]" />
              <Button variant="outline" onClick={() => copyShareUrl(project.sharing.token!)}><Copy className="h-4 w-4" strokeWidth={1.75} />{t('projects.share_copy')}</Button>
            </div>
            <div className="-ml-3 mt-2 flex flex-wrap gap-1">
              <Button variant="ghost" size="sm" disabled={shareBusy} onClick={() => handleShareEnable(true)} title={t('projects.share_rotate_hint')}>{t('projects.share_rotate')}</Button>
              <Button variant="ghost" size="sm" disabled={shareBusy} onClick={handleShareDisable} className="text-red-700 hover:text-red-800">{t('projects.share_disable')}</Button>
            </div>
          </>
        ) : (
          <div className="mt-1 flex flex-wrap items-center justify-between gap-4">
            <p className="max-w-2xl text-sm text-[var(--text-secondary)]">{t('projects.share_off_body')}</p>
            <Button variant="outline" disabled={shareBusy} onClick={() => handleShareEnable(false)}>
              {shareBusy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Share2 className="h-4 w-4" strokeWidth={1.75} />}{t('projects.share_enable')}
            </Button>
          </div>
        )}
      </section>

      {audits.length > 0 && (
        <section className="surface p-5 sm:p-6">
          <h2 className="mb-4 text-lg font-bold text-[var(--text-primary)]">{t('projects.detail_history_title')}</h2>
          <AuditRows audits={audits.map((a) => ({ ...a, domain: undefined }))} base="/account/audits" onDelete={setConfirmDeleteAudit} />
        </section>
      )}

      <Dialog open={!!confirmDeleteAudit} onOpenChange={(open) => !open && setConfirmDeleteAudit(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('account.history_delete_title')}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('account.history_delete_body')}</p>
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmDeleteAudit(null)}>{t('common.cancel')}</Button>
            <Button
              variant="destructive"
              onClick={async () => {
                if (!confirmDeleteAudit) return
                const auditId = confirmDeleteAudit.id
                setConfirmDeleteAudit(null)
                try {
                  await deleteAudit(auditId)
                  toast.success(t('account.history_delete_toast'))
                  await load()
                } catch {
                  toast.error(t('account.history_delete_error'))
                }
              }}
            >
              {t('account.history_delete_confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AccountShell>
  )
}
