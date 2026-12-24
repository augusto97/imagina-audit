import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2, ArrowRight } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { PasswordInput } from '@/components/ui/password-input'
import AuthShell from '@/components/layout/AuthShell'
import { useAuth } from '@/hooks/useAuth'
import { useConfigStore } from '@/store/configStore'

/**
 * Login admin. El "needs setup" check vive arriba en SetupGate (App.tsx):
 * si la app no está instalada, el SetupGate redirige a /setup ANTES de
 * que esta página se renderice. Por eso aquí solo manejamos login + 2FA.
 */
export default function AdminLogin() {
  const { login, verify2fa } = useAuth()
  const [loading, setLoading] = useState(false)
  const [needs2fa, setNeeds2fa] = useState(false)

  if (needs2fa) return <TwoFaStep verify={verify2fa} loading={loading} setLoading={setLoading} onCancel={() => setNeeds2fa(false)} />

  return <LoginForm login={login} loading={loading} setLoading={setLoading} onNeeds2fa={() => setNeeds2fa(true)} />
}

// ─── Login normal ──────────────────────────────────────────────────
function LoginForm({
  login,
  loading,
  setLoading,
  onNeeds2fa,
}: {
  login: (pass: string) => Promise<{ needs2fa: boolean }>
  loading: boolean
  setLoading: (v: boolean) => void
  onNeeds2fa: () => void
}) {
  const { register, handleSubmit } = useForm<{ password: string; website?: string }>()
  const { companyName } = useConfigStore((s) => s.config)
  const { t } = useTranslation()

  const onSubmit = async (data: { password: string; website?: string }) => {
    if (data.website) return   // honeypot
    setLoading(true)
    try {
      const res = await login(data.password)
      if (res.needs2fa) onNeeds2fa()
    } catch (err: unknown) {
      const axiosErr = err as { response?: { data?: { error?: string }; status?: number } }
      const msg = axiosErr.response?.data?.error || t('login.wrong_password')
      toast.error(msg)
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthShell title={t('login.welcome')} subtitle={t('login.admin_subtitle')} footer={<>{companyName || 'Imagina Audit'} &middot; {t('nav.admin_panel')}</>}>
          <form onSubmit={handleSubmit(onSubmit)} className="space-y-5" autoComplete="off">
            {/* Honeypot */}
            <div style={{ position: 'absolute', left: '-9999px', top: 0 }} aria-hidden="true">
              <label>
                Website (leave empty)
                <input
                  type="text"
                  tabIndex={-1}
                  autoComplete="off"
                  {...register('website')}
                />
              </label>
            </div>
            <div className="space-y-1.5">
              <label htmlFor="admin-password" className="block text-sm font-medium text-[var(--text-primary)]">{t('login.password_label')}</label>
              <PasswordInput
                {...register('password', { required: true })}
                id="admin-password"
                autoComplete="current-password"
                placeholder={t('login.password_placeholder')}
                autoFocus
                disabled={loading}
              />
            </div>
            <Button type="submit" className="w-full h-11" disabled={loading}>
              {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : (<>{t('login.submit')} <ArrowRight className="h-4 w-4 ml-1" strokeWidth={1.5} /></>)}
            </Button>
            <p className="text-center text-sm">
              <Link to="/admin/forgot-password" className="font-medium text-[var(--accent-strong)] hover:underline">{t('password.forgot_link')}</Link>
            </p>
          </form>
    </AuthShell>
  )
}

// ─── 2FA step (segundo factor tras password correcta) ──────────────

function TwoFaStep({
  verify, loading, setLoading, onCancel,
}: {
  verify: (code: string) => Promise<{ usedRecovery: boolean }>
  loading: boolean
  setLoading: (v: boolean) => void
  onCancel: () => void
}) {
  const { register, handleSubmit, setValue, watch } = useForm<{ code: string }>()
  const { t } = useTranslation()
  const code = watch('code', '')

  const onSubmit = async (data: { code: string }) => {
    setLoading(true)
    try {
      const res = await verify(data.code.trim())
      if (res.usedRecovery) {
        toast.warning(t('login.twofa_used_recovery'), { duration: 8000 })
      }
    } catch (err: unknown) {
      const res = (err as { response?: { status?: number; data?: { error?: string } } }).response
      toast.error(res?.data?.error || t('login.twofa_invalid'))
      setValue('code', '')
      // Bloqueado o con el tiempo agotado: hay que volver a poner la contraseña.
      if (res?.status === 429 || res?.status === 401) onCancel()
    } finally {
      setLoading(false)
    }
  }

  return (
    <AuthShell title={t('login.twofa_title')} subtitle={t('login.twofa_subtitle')} footer={t('login.twofa_recovery_hint')}>
          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" autoComplete="off">
            <Input
              {...register('code', { required: true })}
              placeholder={t('login.twofa_placeholder')}
              aria-label={t('login.twofa_title')}
              autoComplete="one-time-code"
              maxLength={10}
              inputMode="numeric"
              autoFocus
              disabled={loading}
              className="h-12 text-center font-mono text-xl tracking-[0.4em]"
            />
            <Button type="submit" className="w-full h-11" disabled={loading || code.trim().length < 6}>
              {loading ? <Loader2 className="h-4 w-4 animate-spin" /> : (<>{t('login.twofa_submit')} <ArrowRight className="h-4 w-4 ml-1" strokeWidth={1.5} /></>)}
            </Button>
            <Button type="button" variant="ghost" className="w-full h-9 text-xs" onClick={onCancel} disabled={loading}>
              {t('login.twofa_back')}
            </Button>
          </form>
    </AuthShell>
  )
}
