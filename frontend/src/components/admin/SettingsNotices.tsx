import { useCallback, useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Bell, Copy, Loader2, RefreshCw, Save, Send } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { useAdmin } from '@/hooks/useAdmin'
import { apiError, copyText } from '@/lib/share'
import { formatDateTime } from './perflab/metrics'
import api from '@/lib/api'

const ENDPOINT = '/admin/notifications.php'

const EMPTY = {
  leadNotificationEmail: '', appUrl: '', prospectEmailEnabled: true, prospectEmailNote: '', leadWebhookUrl: '',
  smtpHost: '', smtpPort: '', smtpUsername: '', smtpPassword: '', smtpEncryption: 'tls', smtpFromEmail: '', smtpFromName: '',
}
type Form = typeof EMPTY

interface Problem {
  id: number
  kind: 'email' | 'webhook'
  target: string
  subject: string | null
  status: 'pending' | 'failed'
  attempts: number
  error: string | null
  nextAttemptAt: string | null
  createdAt: string
}

/** Todo lo que sale de la app: avisos al equipo, correo al prospecto y webhook. */
export default function SettingsNotices() {
  const { t, i18n } = useTranslation()
  const { fetchSettings, updateSettings } = useAdmin()
  const [form, setForm] = useState<Form | null>(null)
  const [secret, setSecret] = useState('')
  const [problems, setProblems] = useState<Problem[]>([])
  const [busy, setBusy] = useState('')

  const loadProblems = useCallback(() => api.get<{ data: { problems: Problem[] } }>(ENDPOINT)
    .then((r) => setProblems(r.data.data.problems)).catch(() => { /* la lista es informativa */ }), [])

  useEffect(() => {
    fetchSettings().then((data: Record<string, unknown>) => {
      const next: Record<string, unknown> = { ...EMPTY }
      for (const k of Object.keys(EMPTY)) if (data[k] !== undefined && data[k] !== null) next[k] = typeof EMPTY[k as keyof Form] === 'boolean' ? !!data[k] : String(data[k])
      setForm(next as Form)
      setSecret(String(data.leadWebhookSecret ?? ''))
    })
    loadProblems()
  }, [fetchSettings, loadProblems])

  if (!form) return <div className="space-y-4">{[...Array(4)].map((_, i) => <Skeleton key={i} className="h-32 rounded-2xl" />)}</div>

  const text = (k: Exclude<keyof Form, 'prospectEmailEnabled'>) => ({
    value: form[k], onChange: (e: React.ChangeEvent<HTMLInputElement>) => setForm({ ...form, [k]: e.target.value }),
  })
  const run = async (name: string, fn: () => Promise<void>, fallback: string) => {
    setBusy(name)
    try { await fn() } catch (err) { toast.error(apiError(err, fallback), { duration: 8000 }) }
    setBusy('')
  }
  const save = (e: React.FormEvent) => {
    e.preventDefault()
    return run('save', async () => { await updateSettings(form); toast.success(t('common.saved')) }, t('settings.save_error'))
  }
  const testEmail = () => {
    if (!form.leadNotificationEmail) { toast.error(t('settings.general_smtp_test_need_email')); return }
    void run('email', async () => {
      // La prueba usa lo guardado: primero se guarda lo que hay en pantalla.
      await updateSettings(form)
      await api.post('/admin/test-email.php', { to: form.leadNotificationEmail })
      toast.success(t('settings.general_smtp_test_sent', { email: form.leadNotificationEmail }))
    }, t('settings.general_smtp_test_error'))
  }
  const testWebhook = () => run('webhook', async () => {
    await api.post(ENDPOINT, { action: 'test-webhook', url: form.leadWebhookUrl })
    toast.success(t('settings.notices_webhook_ok'))
  }, t('settings.notices_webhook_error'))
  const retry = (id: number) => run(`retry-${id}`, async () => {
    const r = await api.post<{ data: { problems: Problem[] } }>(ENDPOINT, { action: 'retry', id })
    setProblems(r.data.data.problems)
    toast.success(t('settings.notices_sent'))
  }, t('settings.notices_retry_error')).then(loadProblems)
  const spin = (name: string, Icon: React.ElementType) => (busy === name ? <Loader2 className="h-4 w-4 animate-spin" /> : <Icon className="h-4 w-4" strokeWidth={1.5} />)

  return (
    <div className="space-y-6">
      <div>
        <h1 className="flex items-center gap-2 text-2xl font-bold text-[var(--text-primary)]">
          <Bell className="h-5 w-5 text-[var(--accent-strong)]" strokeWidth={1.5} aria-hidden="true" /> {t('settings.notices_title')}
        </h1>
        <p className="mt-0.5 text-sm text-[var(--text-secondary)]">{t('settings.notices_subtitle')}</p>
      </div>

      {problems.length > 0 && (
        <Card className="border-amber-300">
          <CardHeader>
            <CardTitle>{t('settings.notices_problems')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.notices_problems_hint')}</p>
          </CardHeader>
          <CardContent>
            <ul className="divide-y divide-[var(--border-default)]">
              {problems.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center gap-3 py-3 text-sm">
                  <div className="min-w-0 flex-1 basis-60">
                    <p className="break-words font-medium text-[var(--text-primary)]">{p.subject || p.target} <Badge variant={p.status === 'failed' ? 'destructive' : 'warning'}>{t(`settings.notices_${p.status}`)}</Badge></p>
                    <p className="break-words text-[var(--text-secondary)]">{p.target} · {formatDateTime(p.createdAt, i18n.language)}</p>
                    {p.error && <p className="break-words text-red-700">{p.error}</p>}
                    {p.nextAttemptAt && <p className="text-[var(--text-secondary)]">{t('settings.notices_next', { date: formatDateTime(p.nextAttemptAt, i18n.language), count: p.attempts })}</p>}
                  </div>
                  <Button size="sm" variant="outline" onClick={() => retry(p.id)} disabled={busy !== ''}>{spin(`retry-${p.id}`, RefreshCw)} {t('settings.notices_retry')}</Button>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      )}

      <form onSubmit={save} className="space-y-6" noValidate>
        <Card>
          <CardHeader><CardTitle>{t('settings.notices_team')}</CardTitle></CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <Field label={t('settings.general_notifications_email_label')} type="email" hint={t('settings.general_notifications_email_hint')} placeholder={t('settings.general_notifications_email_placeholder')} {...text('leadNotificationEmail')} />
            <Field label={t('settings.notices_app_url')} type="url" hint={t('settings.notices_app_url_hint')} placeholder={window.location.origin} {...text('appUrl')} />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t('settings.notices_prospect')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.notices_prospect_hint')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="flex items-center gap-3 text-sm">
              <Switch checked={form.prospectEmailEnabled} onCheckedChange={(v) => setForm({ ...form, prospectEmailEnabled: v })} aria-labelledby="nt-prospect" />
              <span id="nt-prospect">{t('settings.notices_prospect_on')}</span>
            </div>
            {form.prospectEmailEnabled && (
              <div className="space-y-1.5">
                <label htmlFor="nt-note" className="block text-sm font-medium">{t('settings.notices_prospect_note')}</label>
                <Textarea id="nt-note" rows={3} value={form.prospectEmailNote} onChange={(e) => setForm({ ...form, prospectEmailNote: e.target.value })} maxLength={2000} aria-describedby="nt-note-h" />
                <p id="nt-note-h" className="text-xs text-[var(--text-secondary)]">{t('settings.notices_prospect_note_hint')}</p>
              </div>
            )}
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t('settings.notices_webhook')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.notices_webhook_hint')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <Field label={t('settings.notices_webhook_url')} type="url" placeholder="https://" {...text('leadWebhookUrl')} />
            {secret && (
              <div className="space-y-1.5 text-sm">
                <p className="font-medium">{t('settings.notices_webhook_secret')}</p>
                <div className="flex items-center gap-2">
                  <code className="min-w-0 flex-1 truncate rounded-lg bg-[var(--bg-tertiary)] px-3 py-2 text-xs">{secret}</code>
                  <Button type="button" variant="outline" size="icon" onClick={() => copyText(secret, t('common.copied'))} aria-label={`${t('common.copy')}: ${t('settings.notices_webhook_secret')}`}><Copy className="h-4 w-4" strokeWidth={1.5} /></Button>
                </div>
                <p className="text-xs text-[var(--text-secondary)]">{t('settings.notices_webhook_secret_hint')}</p>
              </div>
            )}
            <Button type="button" size="sm" variant="outline" onClick={testWebhook} disabled={busy !== '' || !form.leadWebhookUrl}>{spin('webhook', Send)} {t('settings.notices_webhook_test')}</Button>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t('settings.general_smtp_card')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.general_smtp_subtitle')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label={t('settings.general_smtp_host')} placeholder="smtp.gmail.com" {...text('smtpHost')} />
              <Field label={t('settings.general_smtp_port')} type="number" placeholder="587" {...text('smtpPort')} />
              <Field label={t('settings.general_smtp_username')} autoComplete="off" {...text('smtpUsername')} />
              <Field label={t('settings.general_smtp_password')} type="password" autoComplete="new-password" placeholder={t('settings.general_smtp_password_placeholder')} {...text('smtpPassword')} />
              <div className="space-y-1.5">
                <label htmlFor="nt-enc" className="block text-sm font-medium">{t('settings.general_smtp_encryption')}</label>
                <select id="nt-enc" value={form.smtpEncryption} onChange={(e) => setForm({ ...form, smtpEncryption: e.target.value })} className="h-9 w-full rounded-lg border border-[var(--border-default)] bg-white px-3 text-sm">
                  <option value="tls">{t('settings.general_smtp_encryption_tls')}</option>
                  <option value="ssl">{t('settings.general_smtp_encryption_ssl')}</option>
                  <option value="">{t('settings.general_smtp_encryption_none')}</option>
                </select>
              </div>
              <Field label={t('settings.general_smtp_from_email')} type="email" {...text('smtpFromEmail')} />
              <Field label={t('settings.general_smtp_from_name')} wrapperClassName="sm:col-span-2" {...text('smtpFromName')} />
            </div>
            <div className="space-y-1 rounded-xl bg-[var(--bg-tertiary)] p-3 text-xs text-[var(--text-secondary)]">
              <p className="font-medium">{t('settings.general_smtp_examples')}</p>
              {['gmail', 'cpanel', 'brevo'].map((x) => <p key={x} dangerouslySetInnerHTML={{ __html: t(`settings.general_smtp_example_${x}`) }} />)}
            </div>
            <Button type="button" variant="outline" size="sm" onClick={testEmail} disabled={busy !== ''}>{spin('email', Send)} {t('settings.general_smtp_send_test')}</Button>
          </CardContent>
        </Card>

        <Button type="submit" disabled={busy !== ''}>{spin('save', Save)} {t('settings.general_save')}</Button>
      </form>
    </div>
  )
}
