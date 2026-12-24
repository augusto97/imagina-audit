import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { Check, Globe, User, Mail, Phone, Search } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { Card, CardContent } from '@/components/ui/card'
import { useAudit } from '@/hooks/useAudit'
import { useConfigStore } from '@/store/configStore'
import { useUserAuthStore } from '@/store/userAuthStore'

const EMPTY = { url: '', leadName: '', leadEmail: '', leadWhatsapp: '' }
type FormData = typeof EMPTY

/** "tusitio.com" → "https://tusitio.com"; null si no parece una dirección web. */
function normalizeUrl(raw: string): string | null {
  const value = raw.trim()
  try {
    const url = new URL(/^https?:\/\//i.test(value) ? value : `https://${value}`)
    return /^[^.\s]+(\.[^.\s]+)+$/.test(url.hostname) ? url.href : null
  } catch { return null }
}

export default function AuditForm() {
  const { t } = useTranslation()
  const { startAudit, status } = useAudit()
  const { home, form: formCfg, leadCapture } = useConfigStore((s) => s.config)
  const configLoaded = useConfigStore((s) => s.loaded)
  const [searchParams] = useSearchParams()
  // Si hay sesión de user, escondemos los campos de lead — ya tenemos su
  // identidad en el backend vía sesión. Para el público anónimo siguen ahí
  // como lead-capture del flujo CTA.
  const isAuthenticated = useUserAuthStore((s) => s.isAuthenticated)
  // Modo 'gated': el formulario pide SOLO la URL. Los datos de contacto se
  // capturan después, al desbloquear el informe completo en ResultsPage.
  //
  // IMPORTANTE: solo decidimos el modo cuando el config ya cargó desde el
  // backend (`configLoaded`). Antes mostrábamos los campos por defecto y al
  // llegar la respuesta de /api/config.php desaparecían en modo gated —
  // flicker feo. Mientras carga, ocultamos los campos opcionales (caso
  // seguro: el modo 'upfront' los reañade en el primer render real).
  const gated = leadCapture?.mode === 'gated'
  const showLeadFields = configLoaded && !isAuthenticated && !gated
  // Los mismos campos obligatorios que configuró el admin para el modo 'gated'.
  const need = {
    name: showLeadFields && !!leadCapture?.requireName,
    email: showLeadFields && !!leadCapture?.requireEmail,
    whatsapp: showLeadFields && !!leadCapture?.requireWhatsapp,
  }
  const isScanning = status === 'scanning'
  const microItems = (home.formMicrocopy || t('public.audit_form_microcopy_default'))
    .split(/\s*[·•|]\s*/).filter(Boolean)

  const [data, setData] = useState<FormData>({ ...EMPTY, url: searchParams.get('url') ?? '' })
  const [errors, setErrors] = useState<Partial<FormData>>({})
  const formRef = useRef<HTMLFormElement>(null)

  // Permite entrar a /?url=... con la dirección ya escrita ("Analizar ahora"
  // de un proyecto, o enlaces externos).
  const preUrl = searchParams.get('url')
  useEffect(() => { if (preUrl) setData(d => ({ ...d, url: preUrl })) }, [preUrl])

  const bind = (name: keyof FormData) => ({
    name,
    value: data[name],
    error: errors[name],
    disabled: isScanning,
    onChange: (e: React.ChangeEvent<HTMLInputElement>) => {
      const { value } = e.target
      setData(d => ({ ...d, [name]: value }))
      if (errors[name]) setErrors(prev => ({ ...prev, [name]: undefined }))
    },
  })

  const onSubmit = (e: React.FormEvent) => {
    e.preventDefault()
    const url = normalizeUrl(data.url)
    const email = data.leadEmail.trim()
    const found: Partial<FormData> = {}
    if (!data.url.trim()) found.url = t('public.audit_form_url_required')
    else if (!url) found.url = t('public.audit_form_url_invalid')
    if (need.name && !data.leadName.trim()) found.leadName = t('public.gate_name_required')
    if (need.email && !email) found.leadEmail = t('public.gate_email_required')
    else if (showLeadFields && email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) found.leadEmail = t('public.audit_form_email_invalid')
    if (need.whatsapp && !data.leadWhatsapp.trim()) found.leadWhatsapp = t('public.gate_whatsapp_required')
    setErrors(found)
    const first = Object.keys(found)[0]
    if (first || !url) {
      formRef.current?.querySelector<HTMLInputElement>(`[name="${first}"]`)?.focus()
      return
    }
    startAudit({
      url,
      leadName: data.leadName.trim() || undefined,
      leadEmail: email || undefined,
      leadWhatsapp: data.leadWhatsapp.trim() || undefined,
    })
  }

  return (
    <Card className="mx-auto w-full max-w-xl text-left shadow-[var(--shadow-raised)] lg:mx-0">
      <CardContent className="p-5 sm:p-7">
        <form ref={formRef} onSubmit={onSubmit} className="space-y-4" noValidate>
          <Field
            {...bind('url')}
            label={t('public.audit_form_url_label')}
            icon={Globe}
            placeholder={formCfg?.placeholderUrl || 'https://tusitio.com'}
            className="h-12 pl-10 text-base"
            inputMode="url"
            autoCapitalize="none"
            autoCorrect="off"
            spellCheck={false}
            autoComplete="url"
          />

          {/* Datos de contacto: solo para público anónimo en modo 'upfront'.
              En 'gated' se piden al desbloquear el informe y los usuarios con
              sesión ya están identificados. */}
          {showLeadFields && (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <Field {...bind('leadName')} label={t('public.field_name')} icon={User}
                placeholder={formCfg?.placeholderName} autoComplete="name" required={need.name} />
              <Field {...bind('leadEmail')} label={t('public.field_email')} icon={Mail}
                placeholder={formCfg?.placeholderEmail} type="email" autoComplete="email" required={need.email} />
              <Field {...bind('leadWhatsapp')} label={t('public.field_whatsapp')} icon={Phone}
                placeholder={formCfg?.placeholderWhatsapp} type="tel" autoComplete="tel" required={need.whatsapp}
                wrapperClassName="sm:col-span-2" />
            </div>
          )}

          {/* Botón submit */}
          <Button
            type="submit"
            size="xl"
            className="w-full"
            disabled={isScanning}
          >
            <Search className="h-5 w-5" strokeWidth={1.5} />
            {isScanning ? t('public.audit_form_analyzing') : home.formButtonText || t('public.audit_form_button')}
          </Button>

          {/* Micro-copy */}
          <ul className="flex flex-wrap justify-center gap-x-4 gap-y-1.5 text-xs text-[var(--text-secondary)]">
            {microItems.map((item) => (
              <li key={item} className="flex items-center gap-1.5"><Check className="h-3.5 w-3.5 shrink-0 text-emerald-700" strokeWidth={2.5} aria-hidden="true" />{item}</li>
            ))}
          </ul>
        </form>
      </CardContent>
    </Card>
  )
}
