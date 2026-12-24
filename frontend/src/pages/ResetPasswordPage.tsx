import { useCallback, useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { CheckCircle2, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import AuthShell from '@/components/layout/AuthShell'
import { Button } from '@/components/ui/button'
import { PasswordInput } from '@/components/ui/password-input'
import { PASSWORD_MIN } from '@/lib/constants'
import { apiError } from '@/lib/share'
import api from '@/lib/api'

type State = 'checking' | 'ready' | 'invalid' | 'failed' | 'done'

/**
 * Llega desde el correo: `/reset-password#clave`. La clave va detrás de «#»
 * para que no quede en los registros del servidor.
 */
export default function ResetPasswordPage({ admin = false }: { admin?: boolean }) {
  const { t } = useTranslation()
  const token = useLocation().hash.slice(1)
  const [state, setState] = useState<State>('checking')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [busy, setBusy] = useState(false)
  const login = admin ? '/admin' : '/login'

  const fail = (err: unknown) => (err as { response?: { status?: number } }).response?.status === 410

  const check = useCallback(async () => {
    setState('checking')
    try {
      const res = await api.post<{ data: { email: string } }>('/password-reset.php', { token })
      setEmail(res.data.data.email)
      setState('ready')
    } catch (err) {
      setState(fail(err) ? 'invalid' : 'failed')
    }
  }, [token])

  useEffect(() => { void check() }, [check])

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true)
    try {
      await api.post('/password-reset.php', { token, password })
      setState('done')
    } catch (err) {
      if (fail(err)) setState('invalid')
      else toast.error(apiError(err, t('password.reset_error')), { duration: 8000 })
    } finally {
      setBusy(false)
    }
  }

  const back = <Link to={login} className="inline-block font-medium text-[var(--accent-strong)] hover:underline">← {t('password.back_login')}</Link>

  if (state === 'checking') {
    return (
      <AuthShell title={t('password.reset_title')} subtitle={t('password.checking')}>
        <div className="flex justify-center py-6" role="status" aria-label={t('password.checking')}><Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" /></div>
      </AuthShell>
    )
  }
  if (state === 'invalid') {
    return (
      <AuthShell title={t('password.invalid_title')} subtitle={t('password.invalid_subtitle')} footer={back}>
        <Button asChild className="h-11 w-full"><Link to={admin ? '/admin/forgot-password' : '/forgot-password'}>{t('password.invalid_button')}</Link></Button>
      </AuthShell>
    )
  }
  if (state === 'failed') {
    return (
      <AuthShell title={t('password.check_failed_title')} subtitle={t('password.check_failed_subtitle')} footer={back}>
        <Button className="h-11 w-full" onClick={() => void check()}>{t('common.retry')}</Button>
      </AuthShell>
    )
  }
  if (state === 'done') {
    return (
      <AuthShell title={t('password.done_title')} subtitle={t('password.done_subtitle')}>
        <div className="space-y-5 text-center" role="status">
          <CheckCircle2 className="mx-auto h-10 w-10 text-emerald-600" strokeWidth={1.5} aria-hidden="true" />
          <Button asChild className="h-11 w-full"><Link to={login} state={admin ? undefined : { email }}>{t('password.done_button')}</Link></Button>
        </div>
      </AuthShell>
    )
  }
  return (
    <AuthShell title={t('password.reset_title')} subtitle={admin ? t('password.reset_subtitle_admin') : t('password.reset_subtitle', { email })} footer={back}>
      <form onSubmit={submit} className="space-y-4">
        {/* Para que el gestor de contraseñas sepa de qué cuenta es. */}
        <input type="text" name="username" value={email} readOnly hidden autoComplete="username" />
        <div className="space-y-1.5">
          <label htmlFor="reset-password" className="block text-sm font-medium text-[var(--text-primary)]">{t('password.new_label')}</label>
          <PasswordInput id="reset-password" autoComplete="new-password" required minLength={PASSWORD_MIN} autoFocus aria-describedby="reset-hint" value={password} onChange={(e) => setPassword(e.target.value)} />
          <p id="reset-hint" className="text-xs text-[var(--text-secondary)]">{t('password.new_hint', { min: PASSWORD_MIN })}</p>
        </div>
        <Button type="submit" disabled={busy || password.length < PASSWORD_MIN} className="h-11 w-full">
          {busy && <Loader2 className="h-4 w-4 animate-spin" />}{t('password.reset_submit')}
        </Button>
      </form>
    </AuthShell>
  )
}
