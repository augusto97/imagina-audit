import { ExternalLink, Mail, MessageCircle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { useConfigStore } from '@/store/configStore'
import { useContactLinks } from '@/lib/contact'
import type { AuditResult } from '@/types/audit'

interface ContactButtonsProps {
  result: Pick<AuditResult, 'domain' | 'globalScore'> | null
  size?: 'default' | 'xl'
  /** Solo el botón principal (barra fija del móvil). */
  primaryOnly?: boolean
  className?: string
}

/** Botones de contacto del informe. Sin WhatsApp configurado usa el correo. */
export default function ContactButtons({ result, size = 'default', primaryOnly, className = '' }: ContactButtonsProps) {
  const { t } = useTranslation()
  const config = useConfigStore((s) => s.config)
  const links = useContactLinks(result)
  const primary = links.whatsapp
    ? { href: links.whatsapp, label: config.ctaButtonWhatsappText, Icon: MessageCircle }
    : links.email
      ? { href: links.email, label: t('public.cta_email'), Icon: Mail }
      : null

  return (
    <div className={`flex flex-col gap-3 sm:flex-row ${className}`}>
      {primary && (
        <Button asChild size={size} variant="success" className="w-full whitespace-normal sm:w-auto">
          <a href={primary.href} target="_blank" rel="noopener noreferrer">
            <primary.Icon className="h-5 w-5" strokeWidth={1.5} />
            {primary.label}
          </a>
        </Button>
      )}
      {links.plans && !(primaryOnly && primary) && (
        <Button asChild size={size} variant="outline" className="w-full whitespace-normal sm:w-auto">
          <a href={links.plans} target="_blank" rel="noopener noreferrer">
            <ExternalLink className="h-4 w-4" strokeWidth={1.5} />
            {config.ctaButtonPlansText}
          </a>
        </Button>
      )}
    </div>
  )
}
