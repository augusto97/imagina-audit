import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useConfigStore } from '@/store/configStore'

export default function Footer() {
  const { t } = useTranslation()
  const { companyName, companyUrl, footer } = useConfigStore((s) => s.config)
  const link = 'transition-colors hover:text-[var(--accent-strong)]'

  return (
    <footer className="border-t border-[var(--border-card)] bg-white">
      <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-x-8 gap-y-3 px-4 py-8 text-center text-sm text-[var(--text-secondary)] sm:px-6 md:flex-row md:text-left">
        <p>
          &copy; {new Date().getFullYear()}{' '}
          <a href={companyUrl || 'https://imaginawp.com'} target="_blank" rel="noopener noreferrer" className={`font-semibold text-[var(--text-primary)] ${link}`}>
            {companyName || 'Imagina WP'}
          </a>
          {footer?.tagline ? <> &middot; {footer.tagline}</> : null}
        </p>
        <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
          {footer?.experienceText && <span>{footer.experienceText}</span>}
          {footer?.privacyUrl && footer?.privacyText && (
            <a href={footer.privacyUrl} target="_blank" rel="noopener noreferrer" className={link}>{footer.privacyText}</a>
          )}
          <Link to="/admin" className={link}>{t('public.footer_admin')}</Link>
        </div>
      </div>
    </footer>
  )
}
