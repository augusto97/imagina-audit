import { useTranslation } from 'react-i18next'
import { useConfigStore } from '@/store/configStore'
import { renderStyledText } from '@/lib/styled-text'
import ContactButtons from './ContactButtons'
import type { AuditResult } from '@/types/audit'

export default function CtaSection({ result }: { result: AuditResult }) {
  const { t } = useTranslation()
  const { ctaTitle, ctaDescription, footer } = useConfigStore((s) => s.config)

  return (
    <section aria-label={ctaTitle || t('public.cta_label')} className="rounded-xl border border-[var(--accent-primary)]/40 bg-[var(--accent-primary)]/5 p-6 text-center sm:p-10">
      <h2 className="text-2xl font-bold text-[var(--text-primary)] sm:text-3xl">{renderStyledText(ctaTitle)}</h2>
      <p className="mx-auto mt-3 max-w-2xl text-[var(--text-secondary)]">{renderStyledText(ctaDescription)}</p>
      <ContactButtons result={result} size="xl" className="mt-6 items-center sm:justify-center" />
      {footer.experienceText && <p className="mt-5 text-sm text-[var(--text-secondary)]">{footer.experienceText}</p>}
    </section>
  )
}
