import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { PasswordInput } from '@/components/ui/password-input'
import { PASSWORD_MIN } from '@/lib/constants'
import { apiError } from '@/lib/share'
import api from '@/lib/api'

/** El cliente cambia su contraseña desde su cuenta. */
export default function ChangePasswordDialog({ email, onClose }: { email: string; onClose: () => void }) {
  const { t } = useTranslation()
  const [current, setCurrent] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true)
    try {
      await api.post('/user/password.php', { current, password })
      toast.success(t('password.changed_toast'))
      onClose()
    } catch (err) {
      toast.error(apiError(err, t('password.reset_error')))
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>{t('password.change_button')}</DialogTitle>
          <DialogDescription>{t('password.change_note')}</DialogDescription>
        </DialogHeader>
        <form onSubmit={submit} className="space-y-4">
          <input type="text" name="username" value={email} readOnly hidden autoComplete="username" />
          <div className="space-y-1.5">
            <label htmlFor="current-password" className="block text-sm font-medium text-[var(--text-primary)]">{t('password.current_label')}</label>
            <PasswordInput id="current-password" autoComplete="current-password" required value={current} onChange={(e) => setCurrent(e.target.value)} />
          </div>
          <div className="space-y-1.5">
            <label htmlFor="new-password" className="block text-sm font-medium text-[var(--text-primary)]">{t('password.new_label')}</label>
            <PasswordInput id="new-password" autoComplete="new-password" required minLength={PASSWORD_MIN} aria-describedby="new-hint" value={password} onChange={(e) => setPassword(e.target.value)} />
            <p id="new-hint" className="text-xs text-[var(--text-secondary)]">{t('password.new_hint', { min: PASSWORD_MIN })}</p>
          </div>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={onClose}>{t('common.cancel')}</Button>
            <Button type="submit" disabled={busy || !current || password.length < PASSWORD_MIN}>
              {busy && <Loader2 className="h-4 w-4 animate-spin" />}{t('password.reset_submit')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
