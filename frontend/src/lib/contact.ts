import { useTranslation } from 'react-i18next'
import { useConfigStore } from '@/store/configStore'
import type { AuditResult } from '@/types/audit'

/** Número de ejemplo de los valores de fábrica: no es de nadie, no se enlaza. */
const PLACEHOLDER_WHATSAPP = '573001234567'

/**
 * Enlaces de contacto del informe. El de WhatsApp lleva el mensaje con el
 * sitio y la nota para que quien responde sepa de qué informe viene.
 */
export function useContactLinks(result: Pick<AuditResult, 'domain' | 'globalScore'> | null, customMessage?: string) {
  const { t } = useTranslation()
  const { companyWhatsapp, companyEmail, companyPlansUrl } = useConfigStore((s) => s.config)

  const message = customMessage ?? (result
    ? t('public.cta_whatsapp_message_audit', { domain: result.domain, score: result.globalScore })
    : t('public.cta_whatsapp_message'))
  const phone = (companyWhatsapp || '').replace(/\D/g, '')

  return {
    whatsapp: phone && phone !== PLACEHOLDER_WHATSAPP ? `https://wa.me/${phone}?text=${encodeURIComponent(message)}` : null,
    email: companyEmail ? `mailto:${companyEmail}?subject=${encodeURIComponent(result?.domain ?? '')}&body=${encodeURIComponent(message)}` : null,
    plans: companyPlansUrl || null,
  }
}
