import { useEffect, useState, useCallback } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2, Download, RotateCcw, Trash2, Plus, AlertTriangle, CalendarClock } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import api from '@/lib/api'
import { API_BASE_URL } from '@/lib/constants'
import { formatSize } from '@/lib/utils'

interface BackupEntry {
  filename: string
  sizeBytes: number
  createdAt: string
  kind: 'manual' | 'auto' | 'pre-update' | 'pre-restore'
}

/**
 * /admin/backups — gestión de backups de la base de datos.
 *
 * Lista backups existentes en backend/storage/backups/, permite crear
 * uno nuevo bajo demanda, descargar, restaurar (con confirmación) o
 * eliminar, y elegir cada cuánto se copia sola (lo hace el cron de la cola).
 */
export default function AdminBackups() {
  const { t, i18n } = useTranslation()
  const [driver, setDriver] = useState('sqlite')
  const [backups, setBackups] = useState<BackupEntry[]>([])
  const [retention, setRetention] = useState(10)
  const [auto, setAuto] = useState({ days: 7, keep: 4, cronOk: true })
  const [loading, setLoading] = useState(true)
  const [creating, setCreating] = useState(false)
  const [restoring, setRestoring] = useState<string | null>(null)
  const [confirmRestore, setConfirmRestore] = useState<BackupEntry | null>(null)
  const [confirmDelete, setConfirmDelete] = useState<BackupEntry | null>(null)

  const reload = useCallback(async () => {
    setLoading(true)
    try {
      const res = await api.get('/admin/backup.php')
      const data = res.data?.data
      setDriver(data?.driver ?? 'sqlite')
      setBackups(data?.backups ?? [])
      setRetention(data?.retention ?? 10)
      setAuto({ days: data?.autoDays ?? 7, keep: data?.autoKeep ?? 4, cronOk: data?.cronOk !== false })
    } catch { /* ignore */ }
    setLoading(false)
  }, [])

  useEffect(() => { reload() }, [reload])

  const handleCreate = async () => {
    setCreating(true)
    try {
      const res = await api.post('/admin/backup.php', { action: 'create' })
      toast.success(t('admin_backups.toast_created', { name: res.data?.data?.filename ?? '' }))
      await reload()
    } catch (err: unknown) {
      const e = err as { response?: { data?: { error?: string } } }
      toast.error(e.response?.data?.error ?? t('admin_backups.toast_create_error'))
    }
    setCreating(false)
  }

  const handleSchedule = async (days: number) => {
    const before = auto
    setAuto({ ...auto, days })
    try {
      await api.post('/admin/backup.php', { action: 'schedule', days })
      toast.success(t(days === 0 ? 'admin_backups.toast_auto_off' : 'admin_backups.toast_auto_on'))
    } catch {
      setAuto(before)
      toast.error(t('admin_backups.toast_auto_error'))
    }
  }

  const handleRestore = async () => {
    if (!confirmRestore) return
    const filename = confirmRestore.filename
    setRestoring(filename)
    setConfirmRestore(null)
    try {
      await api.post('/admin/backup.php', { action: 'restore', filename })
      toast.success(t('admin_backups.toast_restored', { name: filename }))
      await reload()
    } catch (err: unknown) {
      const e = err as { response?: { data?: { error?: string } } }
      toast.error(e.response?.data?.error ?? t('admin_backups.toast_restore_error'), { duration: 10000 })
    }
    setRestoring(null)
  }

  const handleDelete = async () => {
    if (!confirmDelete) return
    const filename = confirmDelete.filename
    setConfirmDelete(null)
    try {
      await api.post('/admin/backup.php', { action: 'delete', filename })
      toast.success(t('admin_backups.toast_deleted'))
      await reload()
    } catch (err: unknown) {
      const e = err as { response?: { data?: { error?: string } } }
      toast.error(e.response?.data?.error ?? t('admin_backups.toast_delete_error'))
    }
  }

  return (
    <div className="space-y-5">
      <div className="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h1 className="text-2xl font-bold">
            {t('admin_backups.title')}
          </h1>
          <p className="text-sm text-[var(--text-secondary)] mt-1">{t('admin_backups.subtitle')}</p>
        </div>
        <Button onClick={handleCreate} disabled={creating}>
          {creating ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
          {t('admin_backups.create')}
        </Button>
      </div>

      <Card>
        <CardContent className="flex flex-wrap items-center gap-x-6 gap-y-4 p-5">
          <span className="icon-tile h-10 w-10 shrink-0 rounded-xl"><CalendarClock className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" /></span>
          <div className="min-w-0 flex-1 basis-64">
            <label htmlFor="backup-auto" className="font-semibold">{t('admin_backups.auto_title')}</label>
            <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{t('admin_backups.auto_hint', { count: auto.keep })}</p>
          </div>
          <select
            id="backup-auto"
            value={auto.days}
            onChange={(e) => handleSchedule(Number(e.target.value))}
            disabled={loading}
            className="h-10 rounded-lg border border-[var(--border-input)] bg-white px-3 text-sm"
          >
            <option value={1}>{t('admin_backups.auto_daily')}</option>
            <option value={7}>{t('admin_backups.auto_weekly')}</option>
            <option value={0}>{t('admin_backups.auto_never')}</option>
          </select>
          {!auto.cronOk && auto.days > 0 && (
            <p className="flex w-full items-start gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
              <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />{t('admin_backups.auto_no_cron')}
            </p>
          )}
          <p className="w-full border-t border-[var(--border-default)] pt-3 text-xs text-[var(--text-secondary)]">
            {t('admin_backups.driver')}: {driver === 'mysql' ? 'MySQL/MariaDB' : 'SQLite'} · {t('admin_backups.retention_hint', { count: retention })}
          </p>
        </CardContent>
      </Card>

      {loading ? (
        <Skeleton className="h-64 rounded-2xl" />
      ) : backups.length === 0 ? (
        <Card>
          <CardContent className="py-12 text-center text-sm text-[var(--text-tertiary)]">
            {t('admin_backups.empty')}
          </CardContent>
        </Card>
      ) : (
        <ul className="surface divide-y divide-[var(--border-default)]">
          {backups.map(b => (
            <li key={b.filename} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 sm:px-5">
              <div className="min-w-0 flex-1 basis-56">
                <p className="flex flex-wrap items-center gap-2 text-sm font-medium">
                  {new Date(b.createdAt).toLocaleString(i18n.language || 'en', { dateStyle: 'medium', timeStyle: 'short' })}
                  {b.kind !== 'manual' && <Badge variant="secondary">{t(`admin_backups.kind_${b.kind}`)}</Badge>}
                </p>
                <p className="mt-0.5 truncate font-mono text-xs text-[var(--text-tertiary)]" title={b.filename}>{b.filename}</p>
              </div>
              <span className="text-sm tabular-nums text-[var(--text-secondary)]">{formatSize(b.sizeBytes)}</span>
              <div className="flex items-center gap-1">
                <Button asChild variant="ghost" size="sm">
                  <a href={`${API_BASE_URL}/admin/backup.php?download=${encodeURIComponent(b.filename)}`} aria-label={`${t('admin_backups.download')} ${b.filename}`}>
                    <Download className="h-4 w-4" />{t('admin_backups.download')}
                  </a>
                </Button>
                <Button variant="ghost" size="sm" onClick={() => setConfirmRestore(b)} disabled={restoring !== null} aria-label={`${t('admin_backups.restore')} ${b.filename}`}>
                  {restoring === b.filename ? <Loader2 className="h-4 w-4 animate-spin" /> : <RotateCcw className="h-4 w-4" />}{t('admin_backups.restore')}
                </Button>
                <Button variant="ghost" size="sm" onClick={() => setConfirmDelete(b)} aria-label={`${t('admin_backups.delete')} ${b.filename}`} className="text-red-700 hover:bg-red-50 hover:text-red-800">
                  <Trash2 className="h-4 w-4" />
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}

      {/* Restore confirm */}
      <Dialog open={!!confirmRestore} onOpenChange={(o) => !o && setConfirmRestore(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <AlertTriangle className="h-5 w-5 text-amber-800" />
              {t('admin_backups.restore_title')}
            </DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('admin_backups.restore_warning')}</p>
          {confirmRestore && (
            <p className="text-xs font-mono bg-[var(--bg-secondary)] rounded p-2">
              {confirmRestore.filename}
            </p>
          )}
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmRestore(null)}>{t('common.cancel')}</Button>
            <Button variant="destructive" onClick={handleRestore}>
              <RotateCcw className="h-4 w-4" />
              {t('admin_backups.restore')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Delete confirm */}
      <Dialog open={!!confirmDelete} onOpenChange={(o) => !o && setConfirmDelete(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>{t('admin_backups.delete_title')}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('admin_backups.delete_body')}</p>
          {confirmDelete && (
            <p className="text-xs font-mono bg-[var(--bg-secondary)] rounded p-2">
              {confirmDelete.filename}
            </p>
          )}
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmDelete(null)}>{t('common.cancel')}</Button>
            <Button variant="destructive" onClick={handleDelete}>
              <Trash2 className="h-4 w-4" />
              {t('common.delete')}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  )
}
