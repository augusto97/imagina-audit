import { useEffect, useState, useCallback } from 'react'
import { useNavigate, Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { KeyRound, Loader2, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog'
import AccountShell from '@/components/account/AccountShell'
import ChangePasswordDialog from '@/components/account/ChangePasswordDialog'
import { AuditRows } from '@/components/account/ProjectParts'
import { useUser } from '@/hooks/useUser'

interface UserAudit {
  id: string
  url: string
  domain: string
  globalScore: number
  globalLevel: string
  isWordPress: boolean
  createdAt: string
}

export default function UserAccountPage() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const { isLoading, isAuthenticated, user, quota, fetchAudits, deleteAudit } = useUser()
  const [confirmDelete, setConfirmDelete] = useState<UserAudit | null>(null)
  const [changingPassword, setChangingPassword] = useState(false)

  const [audits, setAudits] = useState<UserAudit[]>([])
  const [page, setPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [totalPages, setTotalPages] = useState(1)
  const [loadingHistory, setLoadingHistory] = useState(true)

  useEffect(() => {
    if (!isLoading && !isAuthenticated) navigate('/login', { replace: true })
  }, [isLoading, isAuthenticated, navigate])

  const loadPage = useCallback(async (p: number) => {
    setLoadingHistory(true)
    const res = await fetchAudits(p, 10)
    if (res) {
      setAudits((prev) => (p === 1 ? res.audits : [...prev, ...res.audits]))
      setTotal(res.total)
      setTotalPages(res.totalPages)
      setPage(res.page)
    }
    setLoadingHistory(false)
  }, [fetchAudits])

  useEffect(() => {
    if (isAuthenticated) loadPage(1)
  }, [isAuthenticated, loadPage])

  if (isLoading || !isAuthenticated || !user) return <AccountShell loading />

  const limited = quota && !quota.unlimited ? quota : null
  const pct = limited && limited.limit > 0 ? Math.min(100, (limited.used / limited.limit) * 100) : 0
  const remaining = limited?.remaining ?? null
  const low = limited !== null && remaining !== null && remaining > 0 && remaining <= Math.max(1, Math.floor(limited.limit * 0.2))

  // Primer día del mes que viene. Se fija el día antes que el mes: el 31 de
  // enero más un mes es el 3 de marzo.
  const now = new Date()
  const resetDate = new Date(now.getFullYear(), now.getMonth() + 1, 1).toLocaleDateString(i18n.language, { day: 'numeric', month: 'long' })

  return (
    <AccountShell title={t('account.history_title')}>
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1 className="text-2xl font-bold tracking-tight text-[var(--text-primary)]">
            {user.name ? t('account.welcome', { name: user.name.split(' ')[0] }) : t('account.welcome_no_name')}
          </h1>
          <p className="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-[var(--text-secondary)]">
            <span className="min-w-0 truncate">{user.email}</span>
            <button type="button" onClick={() => setChangingPassword(true)} className="inline-flex items-center gap-1.5 font-medium text-[var(--accent-strong)] hover:underline">
              <KeyRound className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />{t('password.change_button')}
            </button>
          </p>
        </div>
        <Button asChild><Link to="/"><Plus className="h-4 w-4" strokeWidth={2} />{t('account.new_audit')}</Link></Button>
      </div>

      {remaining === 0 && <p className="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900">{t('account.quota_exceeded_banner')}</p>}
      {low && limited && <p className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{t('account.quota_low_banner', { count: remaining })}</p>}

      <section className="surface grid gap-6 p-5 sm:grid-cols-2 sm:gap-10 sm:p-6">
        <div>
          <h2 className="text-sm font-medium text-[var(--text-secondary)]">{t('account.plan_card_title')}</h2>
          <p className="mt-1 text-xl font-bold text-[var(--text-primary)]">{user.plan ? user.plan.name : t('account.plan_no_plan')}</p>
          <p className="mt-1 text-sm text-[var(--text-secondary)]">
            {!user.plan ? t('account.plan_no_plan_hint') : user.plan.monthlyLimit > 0 ? t('account.plan_limit', { count: user.plan.monthlyLimit }) : t('account.plan_unlimited')}
          </p>
          {user.plan?.description && <p className="mt-1 text-sm text-[var(--text-secondary)]">{user.plan.description}</p>}
        </div>
        <div>
          <h2 className="text-sm font-medium text-[var(--text-secondary)]">{t('account.quota_card_title')}</h2>
          <p className="mt-1 text-xl font-bold tabular-nums text-[var(--text-primary)]">
            {!quota ? '—' : limited ? t('account.quota_used_of', { used: limited.used, limit: limited.limit }) : t('account.quota_unlimited_used', { count: quota.used })}
          </p>
          {limited && (
            <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-[var(--border-default)]">
              <div className="h-full rounded-full transition-all" style={{ width: `${pct}%`, background: remaining === 0 ? 'var(--color-critical)' : pct >= 80 ? 'var(--color-warning)' : 'var(--accent-primary)' }} />
            </div>
          )}
          <p className="mt-2 text-sm text-[var(--text-secondary)]">{t('account.quota_resets_on', { date: resetDate })}</p>
        </div>
      </section>

      <section className="surface p-5 sm:p-6">
        <h2 className="text-lg font-bold text-[var(--text-primary)]">{t('account.history_title')}</h2>
        {audits.length === 0 && loadingHistory && <div className="flex justify-center py-10"><Loader2 className="h-5 w-5 animate-spin text-[var(--accent-strong)]" /></div>}
        {audits.length === 0 && !loadingHistory && (
          <div className="py-10 text-center">
            <p className="mb-4 text-sm text-[var(--text-secondary)]">{t('account.history_empty')}</p>
            <Button asChild size="sm"><Link to="/">{t('account.history_run_first')}</Link></Button>
          </div>
        )}
        {audits.length > 0 && (
          <div className="mt-4">
            <AuditRows audits={audits} base="/account/audits" onDelete={(a) => setConfirmDelete(audits.find((x) => x.id === a.id) ?? null)} />
            {page < totalPages && (
              <div className="mt-3 flex items-center justify-between text-sm text-[var(--text-secondary)]">
                <span>{t('account.history_showing', { shown: audits.length, total })}</span>
                <Button size="sm" variant="outline" onClick={() => loadPage(page + 1)} disabled={loadingHistory}>
                  {loadingHistory && <Loader2 className="h-3.5 w-3.5 animate-spin" />}{t('account.history_load_more')}
                </Button>
              </div>
            )}
          </div>
        )}
      </section>

      {changingPassword && <ChangePasswordDialog email={user.email} onClose={() => setChangingPassword(false)} />}

      {/* Confirm delete audit */}
      <Dialog open={confirmDelete !== null} onOpenChange={(open) => !open && setConfirmDelete(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t('account.history_delete_title')}</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-[var(--text-secondary)]">{t('account.history_delete_body')}</p>
          <DialogFooter>
            <Button variant="ghost" onClick={() => setConfirmDelete(null)}>{t('projects.cancel')}</Button>
            <Button
              variant="destructive"
              onClick={async () => {
                if (!confirmDelete) return
                try {
                  await deleteAudit(confirmDelete.id)
                  toast.success(t('account.history_delete_toast'))
                  setConfirmDelete(null)
                  await loadPage(1)
                } catch (err) {
                  const e = err as { response?: { data?: { error?: string } } }
                  toast.error(e?.response?.data?.error ?? t('account.history_delete_error'))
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
