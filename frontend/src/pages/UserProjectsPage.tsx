import { useEffect, useState, useCallback } from 'react'
import { useForm } from 'react-hook-form'
import { useNavigate, Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2, Plus, Folder, Share2, Pencil, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import AccountShell from '@/components/account/AccountShell'
import { ScoreChip } from '@/components/account/ProjectParts'
import { formatDay } from '@/lib/dates'
import { apiError } from '@/lib/share'
import { useUser, type ProjectSummary } from '@/hooks/useUser'

interface FormValues {
  id?: number
  name: string
  url: string
  notes: string
}

export default function UserProjectsPage() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const { isLoading, isAuthenticated, user, fetchProjects, createProject, updateProject, deleteProject } = useUser()

  const [loading, setLoading] = useState(true)
  const [projects, setProjects] = useState<ProjectSummary[]>([])
  const [quota, setQuota] = useState<{ used: number; maxProjects: number; unlimited: boolean; remaining: number | null } | null>(null)
  const [creating, setCreating] = useState(false)
  const [editing, setEditing] = useState<ProjectSummary | null>(null)
  const [confirmDelete, setConfirmDelete] = useState<ProjectSummary | null>(null)

  useEffect(() => {
    if (!isLoading && !isAuthenticated) navigate('/login', { replace: true })
  }, [isLoading, isAuthenticated, navigate])

  const reload = useCallback(async () => {
    setLoading(true)
    const data = await fetchProjects()
    if (data) {
      setProjects(data.projects)
      setQuota(data.quota)
    }
    setLoading(false)
  }, [fetchProjects])

  useEffect(() => {
    if (isAuthenticated) reload()
  }, [isAuthenticated, reload])

  const onSaved = async () => {
    setCreating(false)
    setEditing(null)
    await reload()
  }

  const onDelete = async (p: ProjectSummary) => {
    try {
      await deleteProject(p.id)
      toast.success(t('projects.toast_deleted'))
      setConfirmDelete(null)
      await reload()
    } catch (err) {
      toast.error(apiError(err, t('projects.error')))
      setConfirmDelete(null)
    }
  }

  if (isLoading || !isAuthenticated || !user) return <AccountShell loading />

  const atQuotaLimit = quota !== null && !quota.unlimited && (quota.remaining ?? 0) <= 0

  return (
    <AccountShell title={t('projects.title')}>
        <div className="flex flex-wrap items-end justify-between gap-4">
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-[var(--text-primary)]">{t('projects.title')}</h1>
            <p className="mt-1 text-sm text-[var(--text-secondary)]">
              {t('projects.subtitle')}{quota && <> {quota.unlimited ? t('projects.quota_unlimited', { count: quota.used }) : t('projects.quota_label', { used: quota.used, limit: quota.maxProjects })}</>}
            </p>
          </div>
          <Button onClick={() => setCreating(true)} disabled={atQuotaLimit}><Plus className="h-4 w-4" strokeWidth={2} />{t('projects.new_button')}</Button>
        </div>

        {loading ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Skeleton className="h-44 rounded-2xl" />
            <Skeleton className="h-44 rounded-2xl" />
            <Skeleton className="h-44 rounded-2xl" />
          </div>
        ) : projects.length === 0 ? (
          <Card>
            <CardContent className="py-16 text-center">
              <Folder className="mx-auto h-10 w-10 text-[var(--text-tertiary)]" />
              <p className="mt-3 text-base font-semibold text-[var(--text-primary)]">{t('projects.empty_title')}</p>
              <p className="mt-1 text-sm text-[var(--text-tertiary)]">{t('projects.empty_body')}</p>
              <Button className="mt-4" onClick={() => setCreating(true)}>
                <Plus className="h-4 w-4" />
                {t('projects.new_button')}
              </Button>
            </CardContent>
          </Card>
        ) : (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {projects.map((p) => (
              <article key={p.id} className="surface animate-reveal group relative flex flex-col p-5 transition-shadow hover:shadow-[var(--shadow-raised)]">
                <div className="flex items-start justify-between gap-3">
                  <div className="min-w-0">
                    <h2 className="flex items-center gap-2 font-semibold text-[var(--text-primary)]">
                      {p.color && <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: p.color }} aria-hidden="true" />}
                      <Link to={`/account/projects/${p.id}`} className="truncate after:absolute after:inset-0">{p.name}</Link>
                    </h2>
                    <p className="mt-0.5 truncate text-sm text-[var(--text-secondary)]">{p.domain}</p>
                  </div>
                  <ScoreChip score={p.latestAudit?.globalScore ?? null} level={p.latestAudit?.globalLevel ?? 'unknown'} />
                </div>
                <p className="mt-4 text-sm text-[var(--text-secondary)]">
                  {p.openChecklistCount > 0 ? t('projects.card_open_tasks', { count: p.openChecklistCount }) : t('projects.card_audits', { count: p.auditCount })}
                  {p.sharingEnabled && <span className="ml-2 inline-flex items-center gap-1 text-emerald-800"><Share2 className="h-3.5 w-3.5" aria-hidden="true" />{t('projects.card_sharing_on')}</span>}
                </p>
                <div className="mt-4 flex items-center gap-1 border-t border-[var(--border-card)] pt-3">
                  <span className="mr-auto text-sm text-[var(--text-secondary)]">
                    {p.latestAudit ? formatDay(p.latestAudit.createdAt, i18n.language) : t('projects.card_never_run')}
                  </span>
                  <Button size="icon" variant="ghost" className="relative z-10 -my-1.5 text-[var(--text-secondary)]" onClick={() => setEditing(p)} aria-label={`${t('projects.action_edit')}: ${p.name}`}><Pencil className="h-4 w-4" strokeWidth={1.5} /></Button>
                  <Button size="icon" variant="ghost" className="relative z-10 -my-1.5 text-[var(--text-secondary)] hover:text-red-700" onClick={() => setConfirmDelete(p)} aria-label={`${t('projects.action_delete')}: ${p.name}`}><Trash2 className="h-4 w-4" strokeWidth={1.5} /></Button>
                </div>
              </article>
            ))}
          </div>
        )}

      {creating && (
        <ProjectModal onSaved={onSaved} onClose={() => setCreating(false)} createFn={createProject} updateFn={updateProject} />
      )}
      {editing && (
        <ProjectModal initial={editing} onSaved={onSaved} onClose={() => setEditing(null)} createFn={createProject} updateFn={updateProject} />
      )}

      <Dialog open={confirmDelete !== null} onOpenChange={(open) => !open && setConfirmDelete(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t('projects.confirm_delete_title')}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('projects.confirm_delete_body')}</p>
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmDelete(null)}>{t('projects.cancel')}</Button>
            <Button variant="destructive" onClick={() => confirmDelete && onDelete(confirmDelete)}>
              {t('projects.confirm_delete_confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </AccountShell>
  )
}

function ProjectModal({
  initial, onSaved, onClose, createFn, updateFn,
}: {
  initial?: ProjectSummary
  onSaved: () => void
  onClose: () => void
  createFn: (body: Record<string, unknown>) => Promise<unknown>
  updateFn: (body: Record<string, unknown>) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const isEdit = Boolean(initial)
  const { register, handleSubmit, formState: { isSubmitting } } = useForm<FormValues>({
    defaultValues: {
      id: initial?.id,
      name: initial?.name ?? '',
      url: initial?.url ?? '',
      notes: initial?.notes ?? '',
    },
  })

  const onSubmit = async (values: FormValues) => {
    try {
      if (isEdit) {
        await updateFn({ id: initial!.id, name: values.name, notes: values.notes })
        toast.success(t('projects.toast_updated'))
      } else {
        await createFn({ name: values.name, url: values.url, notes: values.notes })
        toast.success(t('projects.toast_created'))
      }
      onSaved()
    } catch (err) {
      toast.error(apiError(err, t('projects.error')))
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>{isEdit ? t('projects.modal_edit_title') : t('projects.modal_create_title')}</DialogTitle>
        </DialogHeader>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          <div className="space-y-1.5">
            <Label htmlFor="f-field-name">{t('projects.field_name')}</Label>
            <Input id="f-field-name" placeholder={t('projects.field_name_placeholder')} {...register('name', { required: true })} />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="f-field-url">{t('projects.field_url')}</Label>
            <Input id="f-field-url"
              type="url"
              placeholder={t('projects.field_url_placeholder')}
              disabled={isEdit}
              required={!isEdit}
              {...register('url', { required: !isEdit })}
            />
            <p className="text-[11px] text-[var(--text-tertiary)]">
              {isEdit ? t('projects.field_url_hint_edit') : t('projects.field_url_hint_create')}
            </p>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="f-field-notes">{t('projects.field_notes')}</Label>
            <Textarea id="f-field-notes" rows={2} placeholder={t('projects.field_notes_placeholder')} {...register('notes')} />
          </div>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={onClose}>{t('projects.cancel')}</Button>
            <Button type="submit" disabled={isSubmitting}>
              {isSubmitting && <Loader2 className="h-4 w-4 animate-spin" />}
              {t('projects.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
