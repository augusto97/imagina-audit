import { useEffect, useState, useCallback } from 'react'
import { useTranslation } from 'react-i18next'
import { Trash2, Search, Share2, Globe, ExternalLink } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScoreChip } from '@/components/account/ProjectParts'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import { useAdmin } from '@/hooks/useAdmin'

interface AdminProjectRow {
  id: number
  userId: number
  userEmail: string | null
  userName: string | null
  name: string
  url: string
  domain: string
  icon: string | null
  color: string | null
  sharingEnabled: boolean
  auditCount: number
  createdAt: string
  latestAudit: { globalScore: number; globalLevel: string; createdAt: string } | null
}

export default function AdminProjects() {
  const { t, i18n } = useTranslation()
  const { fetchAdminProjects, deleteAdminProject } = useAdmin()
  const [rows, setRows] = useState<AdminProjectRow[]>([])
  const [loading, setLoading] = useState(true)
  const [search, setSearch] = useState('')
  const [confirmDelete, setConfirmDelete] = useState<AdminProjectRow | null>(null)

  const reload = useCallback(async () => {
    setLoading(true)
    const params: Record<string, string | number> = {}
    if (search) params.search = search
    const data = await fetchAdminProjects(params)
    setRows((data?.projects ?? []) as AdminProjectRow[])
    setLoading(false)
  }, [fetchAdminProjects, search])

  useEffect(() => { reload() }, [reload])

  const onDelete = async (p: AdminProjectRow) => {
    try {
      await deleteAdminProject(p.id)
      toast.success(t('admin_projects_page.toast_deleted'))
      setConfirmDelete(null)
      await reload()
    } catch (err: unknown) {
      const axiosErr = err as { response?: { data?: { error?: string } } }
      toast.error(axiosErr.response?.data?.error ?? t('projects.error'))
      setConfirmDelete(null)
    }
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">
          {t('admin_projects_page.title')}
        </h1>
        <p className="mt-1 text-sm text-[var(--text-secondary)]">{t('admin_projects_page.subtitle')}</p>
      </div>

      <Card>
        <CardContent className="pt-5 space-y-4">
          <div className="relative max-w-sm">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-[var(--text-tertiary)]" />
            <Input
              className="pl-9 h-9 text-xs"
              placeholder={t('admin_projects_page.search_placeholder')}
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>

          {loading ? (
            <Skeleton className="h-64" />
          ) : rows.length === 0 ? (
            <p className="py-8 text-center text-sm text-[var(--text-tertiary)]">{t('admin_projects_page.empty')}</p>
          ) : (
            <div className="relative overflow-x-auto rounded-xl border border-[var(--border-card)]">
              <table className="w-full text-sm">
                <thead className="table-head">
                  <tr>
                    <th className="px-4 py-3">{t('admin_projects_page.col_user')}</th>
                    <th className="px-4 py-3">{t('admin_projects_page.col_project')}</th>
                    <th className="px-4 py-3 text-right">{t('admin_projects_page.col_audits')}</th>
                    <th className="px-4 py-3 text-right">{t('admin_projects_page.col_latest_score')}</th>
                    <th className="px-4 py-3">{t('admin_projects_page.col_last_scan')}</th>
                    <th className="px-4 py-3"><span className="sr-only">{t('common.actions')}</span></th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[var(--border-default)]">
                  {rows.map((p) => (
                    <tr key={p.id} className="hover:bg-[var(--bg-secondary)]/60">
                      <td className="px-4 py-3">
                        <div className="text-xs font-medium text-[var(--text-primary)]">{p.userEmail ?? '—'}</div>
                        {p.userName && <div className="text-[11px] text-[var(--text-tertiary)]">{p.userName}</div>}
                      </td>
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-2">
                          {p.color && <span className="inline-block h-2 w-2 rounded-full" style={{ backgroundColor: p.color }} />}
                          <span className="font-medium text-[var(--text-primary)]">{p.name}</span>
                          {p.sharingEnabled && (
                            <Badge variant="success" className="text-[11px] px-1 py-0"><Share2 className="h-2.5 w-2.5" /> {t('admin_projects_page.sharing_on')}</Badge>
                          )}
                        </div>
                        <div className="mt-0.5 flex items-center gap-1 text-[11px] text-[var(--text-tertiary)]">
                          <Globe className="h-2.5 w-2.5" />
                          <a href={p.url} target="_blank" rel="noreferrer" className="font-mono hover:underline inline-flex items-center gap-0.5 truncate max-w-[280px]">
                            {p.url} <ExternalLink className="h-2.5 w-2.5" />
                          </a>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right tabular-nums">{p.auditCount}</td>
                      <td className="px-4 py-3 text-right">
                        {p.latestAudit ? <ScoreChip score={p.latestAudit.globalScore} level={p.latestAudit.globalLevel} /> : <span className="text-[var(--text-tertiary)]">—</span>}
                      </td>
                      <td className="px-4 py-3 text-[var(--text-secondary)]">
                        {p.latestAudit
                          ? new Date(p.latestAudit.createdAt).toLocaleDateString(i18n.language || 'en', { day: 'numeric', month: 'short', year: 'numeric' })
                          : '—'}
                      </td>
                      <td className="px-4 py-3 text-right">
                        <Button size="sm" variant="ghost" className="h-7 px-2 text-red-700 hover:text-red-700" aria-label={`${t('common.delete')}: ${p.name}`} onClick={() => setConfirmDelete(p)}>
                          <Trash2 className="h-3.5 w-3.5" />
                        </Button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>

      <Dialog open={confirmDelete !== null} onOpenChange={(open) => !open && setConfirmDelete(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t('admin_projects_page.confirm_delete_title')}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('admin_projects_page.confirm_delete_body')}</p>
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmDelete(null)}>{t('admin_users.cancel')}</Button>
            <Button variant="destructive" onClick={() => confirmDelete && onDelete(confirmDelete)}>
              {t('admin_projects_page.confirm_delete_confirm')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
