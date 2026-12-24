import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2, Mail, MailCheck, Send } from 'lucide-react'
import { toast } from 'sonner'
import AuthShell from '@/components/layout/AuthShell'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useContactLinks } from '@/lib/contact'
import { apiError } from '@/lib/share'
import api from '@/lib/api'

/** Pide el enlace para cambiar una contraseña olvidada: de un cliente o del panel. */
export default function ForgotPasswordPage({ admin = false }: { admin?: boolean }) {
  const { t } = useTranslation()
  const [email, setEmail] = useState('')
  const [website, setWebsite] = useState('') // campo trampa para bots
  const [busy, setBusy] = useState(false)
  const [sentHours, setSentHours] = useState<number | null>(null)
  const { whatsapp } = useContactLinks(null, t('password.help_message'))

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    setBusy(true)
    try {
      const res = await api.post<{ data: { hours: number } }>('/password-forgot.php', admin ? { admin: true, website } : { email: email.trim(), website })
      setSentHours(res.data.data.hours)
    } catch (err) {
      toast.error(apiError(err, t('password.forgot_error')), { duration: 8000 })
    } finally {
      setBusy(false)
    }
  }

  const footer = (
    <>
      {!admin && whatsapp && <a href={whatsapp} target="_blank" rel="noreferrer" className="block hover:underline">{t('password.help_whatsapp')}</a>}
      <Link to={admin ? '/admin' : '/login'} className="mt-3 inline-block font-medium text-[var(--accent-strong)] hover:underline">← {t('password.back_login')}</Link>
    </>
  )

  if (sentHours !== null) {
    return (
      <AuthShell title={t('password.sent_title')} subtitle={t('password.sent_subtitle', { hours: sentHours })} footer={footer}>
        <div className="space-y-4 text-center text-sm leading-relaxed text-[var(--text-secondary)]" role="status">
          <span className="icon-tile mx-auto h-12 w-12 rounded-2xl"><MailCheck className="h-6 w-6" strokeWidth={1.75} aria-hidden="true" /></span>
          <p className="break-words text-[var(--text-primary)]">{admin ? t('password.sent_body_admin') : t('password.sent_body', { email: email.trim() })}</p>
          <p>{t('password.sent_spam')}</p>
          <Button type="button" variant="outline" className="h-auto min-h-10 w-full whitespace-normal" onClick={() => setSentHours(null)}>
            {admin ? t('password.sent_again_admin') : t('password.sent_again')}
          </Button>
        </div>
      </AuthShell>
    )
  }

  return (
    <AuthShell title={t('password.forgot_title')} subtitle={admin ? t('password.forgot_subtitle_admin') : t('password.forgot_subtitle')} footer={footer}>
      <form onSubmit={submit} className="space-y-4">
        <input type="text" name="website" value={website} onChange={(e) => setWebsite(e.target.value)} aria-hidden="true" tabIndex={-1} autoComplete="off" className="absolute left-[-9999px]" />
        {!admin && (
          <div className="space-y-1.5">
            <label htmlFor="forgot-email" className="block text-sm font-medium text-[var(--text-primary)]">{t('login.user_email_label')}</label>
            <div className="relative">
              <Mail className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-tertiary)]" aria-hidden="true" />
              <Input id="forgot-email" type="email" autoComplete="username" required autoFocus value={email} onChange={(e) => setEmail(e.target.value)}
                placeholder={t('login.user_email_placeholder')} className="h-11 pl-10" />
            </div>
          </div>
        )}
        <Button type="submit" disabled={busy} className="h-11 w-full">
          {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" strokeWidth={1.75} />}
          {t('password.forgot_submit')}
        </Button>
      </form>
    </AuthShell>
  )
}
