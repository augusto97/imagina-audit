import { useTranslation } from 'react-i18next'
import { useConfigStore } from '@/store/configStore'
import { renderStyledText } from '@/lib/styled-text'
import ContactButtons from './ContactButtons'
import type { AuditResult } from '@/types/audit'

export default function CtaSection({ result }: { result: AuditResult }) {
  const { t } = useTranslation()
  const { ctaTitle, ctaDescription, footer } = useConfigStore((s) => s.config)

  return (
    <section aria-label={ctaTitle || t('public.cta_label')} className="ink-panel px-6 py-10 text-center sm:px-10 sm:py-14">
      <h2 className="text-2xl font-bold sm:text-[2rem]">{renderStyledText(ctaTitle)}</h2>
      <p className="mx-auto mt-3 max-w-2xl leading-relaxed text-slate-300">{renderStyledText(ctaDescription)}</p>
      <ContactButtons result={result} size="xl" className="mt-8 items-center sm:justify-center" />
      {footer.experienceText && <p className="mt-6 text-sm text-slate-300">{footer.experienceText}</p>}
    </section>
  )
}
