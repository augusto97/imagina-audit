import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { useLocation, useNavigate, Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2, LogIn, Mail } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { PasswordInput } from '@/components/ui/password-input'
import { useUser } from '@/hooks/useUser'
import AuthShell from '@/components/layout/AuthShell'

/**
 * Pantalla de login del usuario (cuentas creadas por el admin).
 * Flujo separado de /admin/login — mismo browser puede tener sesiones admin
 * y user en paralelo.
 */
export default function UserLoginPage() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { login, isAuthenticated, isLoading } = useUser()
  const [submitting, setSubmitting] = useState(false)
  // Tras cambiar una contraseña olvidada se llega con el correo ya escrito.
  const knownEmail = (useLocation().state as { email?: string } | null)?.email ?? ''
  const { register, handleSubmit } = useForm<{ email: string; password: string; website?: string }>({ defaultValues: { email: knownEmail } })

  // Si ya estaba logged-in, mandarlo a /account
  useEffect(() => {
    if (!isLoading && isAuthenticated) navigate('/account', { replace: true })
  }, [isLoading, isAuthenticated, navigate])

  const onSubmit = async (data: { email: string; password: string; website?: string }) => {
    if (data.website) return // honeypot
    setSubmitting(true)
    try {
      const ok = await login(data.email, data.password)
      if (ok) navigate('/account', { replace: true })
      else toast.error(t('login.user_invalid'))
    } catch (err: unknown) {
      const axiosErr = err as { response?: { data?: { error?: string } } }
      toast.error(axiosErr.response?.data?.error || t('login.user_invalid'))
    } finally {
      setSubmitting(false)
    }
  }

  if (isLoading) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[var(--canvas)]">
        <Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" />
      </div>
    )
  }

  return (
    <AuthShell title={t('login.user_title')} subtitle={t('login.user_subtitle')} footer={
      <>
        {t('login.user_no_account_hint')}
        <Link to="/" className="mt-3 block font-medium text-[var(--accent-strong)] hover:underline">← {t('common.back')}</Link>
      </>
    }>
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
          {/* Honeypot (invisible para humanos) */}
          <input type="text" aria-hidden="true" {...register('website')} className="absolute left-[-9999px]" tabIndex={-1} autoComplete="off" />

          <div className="space-y-1.5">
            <label htmlFor="email" className="block text-sm font-medium text-[var(--text-primary)]">{t('login.user_email_label')}</label>
            <div className="relative">
              <Mail className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-[var(--text-tertiary)]" />
              <Input
                id="email"
                type="email"
                autoComplete="username"
                required
                placeholder={t('login.user_email_placeholder')}
                className="h-11 pl-10"
                {...register('email', { required: true })}
              />
            </div>
          </div>

          <div className="space-y-1.5">
            <label htmlFor="password" className="block text-sm font-medium text-[var(--text-primary)]">{t('login.user_password_label')}</label>
            <PasswordInput
              id="password"
              autoComplete="current-password"
              required
              placeholder={t('login.user_password_placeholder')}
              {...register('password', { required: true })}
            />
          </div>

          <Button type="submit" disabled={submitting} className="h-11 w-full">
            {submitting
              ? <Loader2 className="h-4 w-4 animate-spin" />
              : <LogIn className="h-4 w-4" />}
            {t('login.user_submit')}
          </Button>
          <p className="text-center text-sm">
            <Link to="/forgot-password" className="font-medium text-[var(--accent-strong)] hover:underline">{t('password.forgot_link')}</Link>
          </p>
        </form>
    </AuthShell>
  )
}
