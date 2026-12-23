import { useEffect, useState, useCallback } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { Loader2, Save, Send, Code, X, Plus } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { useAdmin } from '@/hooks/useAdmin'
import api from '@/lib/api'

export default function SettingsGeneral() {
  const { t } = useTranslation()
  const { fetchSettings, updateSettings } = useAdmin()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [testingEmail, setTestingEmail] = useState(false)
  const [origins, setOrigins] = useState<string[]>([])
  const [originInput, setOriginInput] = useState('')
  const { register, handleSubmit, reset, watch, setValue } = useForm()

  useEffect(() => {
    fetchSettings().then((data: Record<string, unknown>) => {
      reset(data)
      const raw = (data.allowedOrigins as string) || '*'
      if (raw !== '*') {
        setOrigins(raw.split(',').map(s => s.trim()).filter(Boolean))
      } else {
        setOrigins([])
      }
      setLoading(false)
    })
  }, [fetchSettings, reset])

  const addOrigin = useCallback(() => {
    let val = originInput.trim()
    if (!val) return
    if (!val.startsWith('http://') && !val.startsWith('https://')) val = 'https://' + val
    val = val.replace(/\/+$/, '')
    if (!origins.includes(val)) setOrigins(prev => [...prev, val])
    setOriginInput('')
  }, [originInput, origins])

  const removeOrigin = useCallback((idx: number) => {
    setOrigins(prev => prev.filter((_, i) => i !== idx))
  }, [])

  const onSubmit = async (data: Record<string, unknown>) => {
    setSaving(true)
    try {
      const newPass = data.newPassword as string
      const confirmPass = data.confirmPassword as string
      const payload: Record<string, unknown> = { ...data }
      delete payload.newPassword
      delete payload.confirmPassword
      payload.allowedOrigins = origins.length > 0 ? origins.join(',') : '*'

      if (newPass && newPass.length >= 8) {
        if (newPass !== confirmPass) {
          toast.error(t('settings.general_password_mismatch'))
          setSaving(false)
          return
        }
        payload.adminPassword = newPass
      } else if (newPass && newPass.length < 8) {
        toast.error(t('settings.general_password_too_short'))
        setSaving(false)
        return
      }

      await updateSettings(payload)
      toast.success(t('settings.general_saved'))
    } catch {
      toast.error(t('settings.save_error'))
    }
    setSaving(false)
  }

  const sendTestEmail = async () => {
    const email = watch('leadNotificationEmail') as string
    if (!email) {
      toast.error(t('settings.general_smtp_test_need_email'))
      return
    }
    setTestingEmail(true)
    try {
      await api.post('/admin/test-email.php', { to: email })
      toast.success(t('settings.general_smtp_test_sent', { email }))
    } catch {
      toast.error(t('settings.general_smtp_test_error'))
    }
    setTestingEmail(false)
  }

  if (loading) return <div className="space-y-4">{[...Array(4)].map((_, i) => <Skeleton key={i} className="h-16 rounded-2xl" />)}</div>

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.general_title')}</h1>
      </div>

      <form onSubmit={handleSubmit(onSubmit)} className="space-y-6">
        {/* Datos de empresa */}
        <Card>
          <CardHeader><CardTitle>{t('settings.general_company_card')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div><label htmlFor="f-general-company-name" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_name')}</label><Input id="f-general-company-name" {...register('companyName')} /></div>
              <div><label htmlFor="f-general-company-url" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_url')}</label><Input id="f-general-company-url" {...register('companyUrl')} type="url" /></div>
              <div><label htmlFor="f-general-company-whatsapp" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_whatsapp')}</label><Input id="f-general-company-whatsapp" {...register('companyWhatsapp')} placeholder="+573001234567" /></div>
              <div><label htmlFor="f-general-company-email" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_email')}</label><Input id="f-general-company-email" {...register('companyEmail')} type="email" /></div>
              <div><label htmlFor="f-general-company-plans-url" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_plans_url')}</label><Input id="f-general-company-plans-url" {...register('companyPlansUrl')} type="url" /></div>
              {/* logoUrl acepta tanto URLs absolutas como paths relativos
                  (/uploads/logo-xxx.png que genera el upload del branding).
                  type="url" HTML5 rechazaba el path relativo con "Ingresa
                  una URL". type="text" porque ambos formatos son válidos
                  como atributo src de <img>. */}
              <div><label htmlFor="f-general-company-logo-url" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_company_logo_url')}</label><Input id="f-general-company-logo-url" {...register('logoUrl')} type="text" /></div>
            </div>
            {watch('logoUrl') && (
              <div className="mt-2"><img src={watch('logoUrl') as string} alt="Logo preview" className="h-10 object-contain" onError={(e) => (e.currentTarget.style.display = 'none')} /></div>
            )}
          </CardContent>
        </Card>

        {/* Límites y Cache */}
        <Card>
          <CardHeader><CardTitle>{t('settings.general_limits_card')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="f-general-rate-limit-label" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_rate_limit_label')}</label>
                <Input id="f-general-rate-limit-label" {...register('rateLimitMaxPerHour')} type="number" min={1} max={1000} placeholder="100" />
                <p className="mt-1 text-xs text-[var(--text-tertiary)]">{t('settings.general_rate_limit_hint')}</p>
              </div>
              <div>
                <label htmlFor="f-general-cache-label" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_cache_label')}</label>
                <Input id="f-general-cache-label" {...register('cacheTtlHours')} type="number" min={0} max={168} placeholder="24" />
                <p className="mt-1 text-xs text-[var(--text-tertiary)]">{t('settings.general_cache_hint')}</p>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Dominios permitidos (CORS) */}
        <Card>
          <CardHeader>
            <CardTitle>{t('settings.general_origins_card')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">
              {t('settings.general_origins_subtitle')}
            </p>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex gap-2">
              <Input
                aria-label={t('settings.general_origins_card')}
                value={originInput}
                onChange={e => setOriginInput(e.target.value)}
                onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); addOrigin() } }}
                placeholder={t('settings.general_origins_placeholder')}
                className="flex-1"
              />
              <Button type="button" variant="outline" size="sm" onClick={addOrigin} disabled={!originInput.trim()}>
                <Plus className="h-4 w-4" strokeWidth={1.5} />
                {t('settings.general_origins_add')}
              </Button>
            </div>
            {origins.length > 0 ? (
              <div className="flex flex-wrap gap-2">
                {origins.map((o, i) => (
                  <span key={i} className="inline-flex items-center gap-1.5 rounded-full bg-blue-50 border border-blue-200 px-3 py-1 text-sm text-blue-700">
                    {o}
                    <button type="button" aria-label={`${t('common.delete')}: ${o}`} onClick={() => removeOrigin(i)} className="text-blue-700 hover:text-blue-700 transition-colors">
                      <X className="h-3.5 w-3.5" strokeWidth={2} />
                    </button>
                  </span>
                ))}
              </div>
            ) : (
              <p className="text-xs text-amber-800 bg-amber-50 rounded-lg px-3 py-2">
                {t('settings.general_origins_empty')}
              </p>
            )}
          </CardContent>
        </Card>

        {/* Captura de leads */}
        <Card>
          <CardHeader>
            <CardTitle>{t('settings.leadcap_card')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.leadcap_subtitle')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            {/* Selector de modo: upfront vs gated */}
            <div className="grid gap-3 sm:grid-cols-2">
              {(['upfront', 'gated'] as const).map((mode) => {
                const active = (watch('leadCaptureMode') || 'upfront') === mode
                return (
                  <button
                    key={mode}
                    type="button"
                    onClick={() => setValue('leadCaptureMode', mode, { shouldDirty: true })}
                    className={`rounded-xl border p-4 text-left transition-colors ${
                      active
                        ? 'border-[var(--accent-primary)] bg-[var(--accent-primary)]/5 ring-1 ring-[var(--accent-primary)]'
                        : 'border-[var(--border-default)] hover:border-[var(--border-hover)]'
                    }`}
                  >
                    <div className="flex items-center gap-2">
                      <div className={`h-3 w-3 rounded-full border ${active ? 'border-[var(--accent-primary)] bg-[var(--accent-primary)]' : 'border-[var(--text-tertiary)]'}`} />
                      <span className="text-sm font-semibold text-[var(--text-primary)]">{t(`settings.leadcap_mode_${mode}`)}</span>
                    </div>
                    <p className="mt-1.5 text-xs text-[var(--text-secondary)]">{t(`settings.leadcap_mode_${mode}_desc`)}</p>
                  </button>
                )
              })}
            </div>

            {/* Campos obligatorios del gate — solo relevante en modo gated */}
            {(watch('leadCaptureMode') || 'upfront') === 'gated' && (
              <div className="rounded-xl border border-[var(--border-default)] p-4">
                <p className="mb-3 text-xs font-medium text-[var(--text-secondary)]">{t('settings.leadcap_required_fields')}</p>
                <div className="space-y-2.5">
                  {([
                    ['leadGateRequireEmail', 'leadcap_field_email'],
                    ['leadGateRequireName', 'leadcap_field_name'],
                    ['leadGateRequireWhatsapp', 'leadcap_field_whatsapp'],
                  ] as const).map(([field, labelKey]) => (
                    <label key={field} className="flex cursor-pointer items-center gap-2.5 text-sm text-[var(--text-primary)]">
                      <input
                        type="checkbox"
                        checked={!!watch(field)}
                        onChange={(e) => setValue(field, e.target.checked, { shouldDirty: true })}
                        className="h-4 w-4 rounded border-[var(--border-default)] accent-[var(--accent-primary)]"
                      />
                      {t(`settings.${labelKey}`)}
                    </label>
                  ))}
                </div>
                <p className="mt-3 text-xs text-[var(--text-tertiary)]">{t('settings.leadcap_required_hint')}</p>
              </div>
            )}
          </CardContent>
        </Card>

        {/* Notificaciones email */}
        <Card>
          <CardHeader><CardTitle>{t('settings.general_notifications_card')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div>
              <label htmlFor="f-general-notifications-email-label" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_notifications_email_label')}</label>
              <Input id="f-general-notifications-email-label" {...register('leadNotificationEmail')} type="email" placeholder={t('settings.general_notifications_email_placeholder')} />
              <p className="mt-1 text-xs text-[var(--text-tertiary)]">{t('settings.general_notifications_email_hint')}</p>
            </div>
          </CardContent>
        </Card>

        {/* Configuración SMTP */}
        <Card>
          <CardHeader>
            <CardTitle>{t('settings.general_smtp_card')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.general_smtp_subtitle')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="f-general-smtp-host" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_host')}</label>
                <Input id="f-general-smtp-host" {...register('smtpHost')} placeholder="smtp.gmail.com" />
              </div>
              <div>
                <label htmlFor="f-general-smtp-port" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_port')}</label>
                <Input id="f-general-smtp-port" {...register('smtpPort')} type="number" placeholder="587" />
              </div>
              <div>
                <label htmlFor="f-general-smtp-username" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_username')}</label>
                <Input id="f-general-smtp-username" {...register('smtpUsername')} placeholder="tu@gmail.com" />
              </div>
              <div>
                <label htmlFor="f-general-smtp-password" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_password')}</label>
                <Input id="f-general-smtp-password" {...register('smtpPassword')} type="password" placeholder={t('settings.general_smtp_password_placeholder')} />
              </div>
              <div>
                <label htmlFor="f-general-smtp-encryption" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_encryption')}</label>
                <select id="f-general-smtp-encryption" {...register('smtpEncryption')} className="h-10 w-full rounded-xl border border-[var(--border-default)] bg-white px-3 text-sm">
                  <option value="tls">{t('settings.general_smtp_encryption_tls')}</option>
                  <option value="ssl">{t('settings.general_smtp_encryption_ssl')}</option>
                  <option value="">{t('settings.general_smtp_encryption_none')}</option>
                </select>
              </div>
              <div>
                <label htmlFor="f-general-smtp-from-email" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_from_email')}</label>
                <Input id="f-general-smtp-from-email" {...register('smtpFromEmail')} type="email" placeholder="noreply@tudominio.com" />
              </div>
              <div className="sm:col-span-2">
                <label htmlFor="f-general-smtp-from-name" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_smtp_from_name')}</label>
                <Input id="f-general-smtp-from-name" {...register('smtpFromName')} placeholder="Imagina Audit" />
              </div>
            </div>

            <div className="rounded-xl bg-[var(--bg-tertiary)] p-3 text-xs text-[var(--text-secondary)] space-y-1">
              <p className="font-medium">{t('settings.general_smtp_examples')}</p>
              <p dangerouslySetInnerHTML={{ __html: t('settings.general_smtp_example_gmail') }} />
              <p dangerouslySetInnerHTML={{ __html: t('settings.general_smtp_example_cpanel') }} />
              <p dangerouslySetInnerHTML={{ __html: t('settings.general_smtp_example_brevo') }} />
            </div>

            <Button type="button" variant="outline" size="sm" onClick={sendTestEmail} disabled={testingEmail}>
              {testingEmail ? <Loader2 className="h-4 w-4 animate-spin" /> : <Send className="h-4 w-4" strokeWidth={1.5} />}
              {t('settings.general_smtp_send_test')}
            </Button>
          </CardContent>
        </Card>

        {/* API Keys */}
        <Card>
          <CardHeader><CardTitle>{t('settings.general_apikeys_card')}</CardTitle></CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor="f-general-pagespeed-label" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_pagespeed_label')}</label>
              <Input id="f-general-pagespeed-label" {...register('googlePagespeedApiKey')} placeholder="AIza..." />
              <p className="text-xs text-[var(--text-tertiary)]">{t('settings.general_pagespeed_hint')}</p>
            </div>
          </CardContent>
        </Card>

        {/* AI providers for translations */}
        <Card>
          <CardHeader>
            <CardTitle>{t('settings.ai_card_title')}</CardTitle>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.ai_card_subtitle')}</p>
          </CardHeader>
          <CardContent className="space-y-4">
            <div className="space-y-1.5">
              <label htmlFor="f-ai-provider-default" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_provider_default')}</label>
              <select id="f-ai-provider-default" {...register('defaultAiProvider')} className="h-10 w-full rounded-xl border border-[var(--border-default)] bg-white px-3 text-sm">
                <option value="claude">Claude (Anthropic)</option>
                <option value="chatgpt">ChatGPT (OpenAI)</option>
                <option value="google">Google Translate</option>
              </select>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div className="space-y-1.5">
                <label htmlFor="f-ai-openai-key" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_openai_key')}</label>
                <Input id="f-ai-openai-key" {...register('openaiApiKey')} type="password" placeholder="sk-..." />
                <p className="text-xs text-[var(--text-tertiary)]">{t('settings.ai_openai_key_hint')}</p>
              </div>
              <div className="space-y-1.5">
                <label htmlFor="f-ai-openai-model" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_openai_model')}</label>
                <Input id="f-ai-openai-model" {...register('openaiModel')} placeholder="gpt-4o-mini" />
              </div>
              <div className="space-y-1.5">
                <label htmlFor="f-ai-anthropic-key" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_anthropic_key')}</label>
                <Input id="f-ai-anthropic-key" {...register('anthropicApiKey')} type="password" placeholder="sk-ant-..." />
                <p className="text-xs text-[var(--text-tertiary)]">{t('settings.ai_anthropic_key_hint')}</p>
              </div>
              <div className="space-y-1.5">
                <label htmlFor="f-ai-anthropic-model" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_anthropic_model')}</label>
                <Input id="f-ai-anthropic-model" {...register('anthropicModel')} placeholder="claude-sonnet-4-5" />
              </div>
              <div className="space-y-1.5 sm:col-span-2">
                <label htmlFor="f-ai-google-key" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.ai_google_key')}</label>
                <Input id="f-ai-google-key" {...register('googleTranslateApiKey')} type="password" placeholder="AIza..." />
                <p className="text-xs text-[var(--text-tertiary)]">{t('settings.ai_google_key_hint')}</p>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* Cambiar contraseña */}
        <Card>
          <CardHeader><CardTitle>{t('settings.general_password_card')}</CardTitle></CardHeader>
          <CardContent className="space-y-3">
            <div className="space-y-1.5">
              <label htmlFor="f-general-password-new" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_password_new')}</label>
              <Input id="f-general-password-new" {...register('newPassword')} type="password" placeholder={t('settings.general_password_new_placeholder')} />
            </div>
            <div className="space-y-1.5">
              <label htmlFor="f-general-password-confirm" className="text-xs font-medium text-[var(--text-secondary)]">{t('settings.general_password_confirm')}</label>
              <Input id="f-general-password-confirm" {...register('confirmPassword')} type="password" />
            </div>
          </CardContent>
        </Card>

        <Button type="submit" disabled={saving} className="w-full sm:w-auto">
          {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />}
          {t('settings.general_save')}
        </Button>
      </form>

      <Card>
        <CardContent className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 className="font-semibold text-[var(--text-primary)]">{t('settings.widget_card')}</h2>
            <p className="text-sm text-[var(--text-secondary)]">{t('settings.widget_subtitle')}</p>
          </div>
          <Button asChild variant="outline"><Link to="/admin/embed"><Code className="h-4 w-4" strokeWidth={1.5} /> {t('settings.widget_open')}</Link></Button>
        </CardContent>
      </Card>
    </div>
  )
}
