import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Shield, GitCompareArrows, ExternalLink, LogIn, UserCircle } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { useConfigStore } from '@/store/configStore'
import { LanguageSwitcher } from '@/components/LanguageSwitcher'
import { useUser } from '@/hooks/useUser'

export default function Header() {
  const { t } = useTranslation()
  const { logoUrl, companyName, header } = useConfigStore((s) => s.config)
  // useUser hace un checkSession al montar. Lo pagamos una vez por página
  // porque es necesario para decidir si mostrar "Sign in" o el avatar del
  // user — y una vez hidratado el store, los otros componentes leen de ahí.
  const { isAuthenticated, user } = useUser()

  return (
    <header className="sticky top-0 z-50 w-full border-b border-[var(--border-default)] bg-white/90 backdrop-blur-lg">
      <div className="mx-auto flex h-14 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
        <Link to="/" className="flex items-center gap-2 text-[var(--text-primary)] hover:opacity-90 transition-opacity">
          {logoUrl ? (
            <img src={logoUrl} alt={companyName} className="h-8 max-w-[200px] object-contain" />
          ) : (
            <>
              <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br from-[var(--accent-primary)] to-[#0a9db8]">
                <Shield className="h-4.5 w-4.5 text-white" strokeWidth={2} />
              </div>
              <span className="text-base font-bold tracking-tight">
                {companyName.split(' ')[0] || 'Imagina'}{' '}
                <span className="text-[var(--accent-strong)]">{companyName.split(' ').slice(1).join(' ') || 'Audit'}</span>
              </span>
            </>
          )}
        </Link>

        <nav className="flex items-center gap-1">
          <LanguageSwitcher variant="compact" align="right" />
          <Button asChild variant="ghost" size="sm" className="text-[var(--text-secondary)]"><Link to="/compare" aria-label={header?.compareText || t('public.header_compare')}>
              <GitCompareArrows className="h-4 w-4" strokeWidth={1.5} />
              <span className="hidden sm:inline">{header?.compareText || t('public.header_compare')}</span>
            </Link></Button>
          {header?.externalUrl && (
            <Button asChild variant="ghost" size="sm" className="text-[var(--text-secondary)]"><a href={header.externalUrl} aria-label={header.externalText || header.externalUrl} target="_blank" rel="noopener noreferrer">
                <ExternalLink className="h-3.5 w-3.5" strokeWidth={1.5} />
                <span className="hidden sm:inline">{header.externalText || header.externalUrl}</span>
              </a></Button>
          )}
          {isAuthenticated && user ? (
            <Button asChild variant="ghost" size="sm" className="text-[var(--text-secondary)]"><Link to="/account" aria-label={user.name || user.email}>
                <UserCircle className="h-4 w-4" strokeWidth={1.5} />
                <span className="hidden sm:inline max-w-[160px] truncate">
                  {user.name || user.email}
                </span>
              </Link></Button>
          ) : (
            <Button asChild variant="ghost" size="sm" className="text-[var(--text-secondary)]"><Link to="/login" aria-label={t('nav.sign_in')}>
                <LogIn className="h-4 w-4" strokeWidth={1.5} />
                <span className="hidden sm:inline">{t('nav.sign_in')}</span>
              </Link></Button>
          )}
        </nav>
      </div>
    </header>
  )
}
