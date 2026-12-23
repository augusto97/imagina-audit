import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Lock, Mail, User, Phone, Loader2, Unlock } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { captureLead } from '@/lib/api'

interface LeadGateProps {
  auditId: string
  requireEmail: boolean
  requireName: boolean
  requireWhatsapp: boolean
  /** Nota global, para reforzar el enganche en el texto. */
  score: number
  /** El servidor ya guardó el contacto: hay que volver a pedir el informe. */
  onUnlock: () => Promise<void>
}

type Errors = Partial<Record<'email' | 'name' | 'whatsapp', string>>

/**
 * Tarjeta que pide el contacto en modo 'gated'. El visitante ya vio su nota;
 * aquí deja sus datos para ver el detalle y el plan de soluciones.
 */
export default function LeadGate({ auditId, requireEmail, requireName, requireWhatsapp, score, onUnlock }: LeadGateProps) {
  const { t } = useTranslation()
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  const [whatsapp, setWhatsapp] = useState('')
  const [errors, setErrors] = useState<Errors>({})
  const [submitting, setSubmitting] = useState(false)

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    const found: Errors = {}
    if (requireEmail && !email.trim()) found.email = t('public.gate_email_required')
    else if (email.trim() && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email.trim())) found.email = t('public.gate_email_invalid')
    if (requireName && !name.trim()) found.name = t('public.gate_name_required')
    if (requireWhatsapp && !whatsapp.trim()) found.whatsapp = t('public.gate_whatsapp_required')
    if (!email.trim() && !whatsapp.trim() && !found.email && !found.whatsapp) found.email = t('public.gate_contact_required')
    setErrors(found)
    if (Object.keys(found).length > 0) return

    setSubmitting(true)
    try {
      await captureLead({
        auditId,
        leadEmail: email.trim() || undefined,
        leadName: name.trim() || undefined,
        leadWhatsapp: whatsapp.trim() || undefined,
      })
      await onUnlock()
      toast.success(t('public.gate_unlocked'))
    } catch (err) {
      const e2 = err as { response?: { data?: { error?: string } } }
      toast.error(e2.response?.data?.error || t('public.gate_error'))
    } finally {
      setSubmitting(false)
    }
  }

  const optional = t('public.field_optional')
  return (
    <section aria-labelledby="titulo-desbloqueo" className="mx-auto w-full max-w-md rounded-2xl border border-[var(--accent-primary)]/50 bg-white p-6 shadow-xl sm:p-8">
      <Lock className="mx-auto h-8 w-8 text-[var(--accent-strong)]" strokeWidth={1.5} aria-hidden="true" />
      <h2 id="titulo-desbloqueo" className="mt-3 text-center text-xl font-bold text-[var(--text-primary)]">{t('public.gate_title')}</h2>
      <p className="mt-2 text-center text-sm text-[var(--text-secondary)]">{t('public.gate_subtitle', { score })}</p>

      <form onSubmit={submit} className="mt-6 space-y-4" noValidate>
        <Field label={requireEmail ? t('public.field_email') : `${t('public.field_email')} ${optional}`} icon={Mail} type="email"
          autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required={requireEmail} error={errors.email} disabled={submitting} />
        <Field label={requireName ? t('public.field_name') : `${t('public.field_name')} ${optional}`} icon={User}
          autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} required={requireName} error={errors.name} disabled={submitting} />
        <Field label={requireWhatsapp ? t('public.field_whatsapp') : `${t('public.field_whatsapp')} ${optional}`} icon={Phone} type="tel"
          autoComplete="tel" value={whatsapp} onChange={(e) => setWhatsapp(e.target.value)} required={requireWhatsapp} error={errors.whatsapp} disabled={submitting} />

        <Button type="submit" size="xl" className="w-full" disabled={submitting}>
          {submitting ? <Loader2 className="h-5 w-5 animate-spin" /> : <Unlock className="h-5 w-5" strokeWidth={1.5} />}
          {t('public.gate_button')}
        </Button>
      </form>
      <p className="mt-3 text-center text-xs text-[var(--text-secondary)]">{t('public.gate_privacy')}</p>
    </section>
  )
}
