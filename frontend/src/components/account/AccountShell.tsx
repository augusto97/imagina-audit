import type { ReactNode } from 'react'
import { NavLink, Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { FileText, Folder, Loader2, LogOut } from 'lucide-react'
import { BrandMark } from '@/components/BrandMark'
import { LanguageSwitcher } from '@/components/LanguageSwitcher'
import { Button } from '@/components/ui/button'
import { usePageTitle } from '@/hooks/usePageTitle'
import { useUser } from '@/hooks/useUser'
import { useConfigStore } from '@/store/configStore'

/** Marco de la cuenta de un cliente: marca, sus dos secciones y salir. */
export default function AccountShell({ title, loading, children }: { title?: string; loading?: boolean; children?: ReactNode }) {
  const { t } = useTranslation()
  const { logout } = useUser()
  usePageTitle(title)
  const { logoUrl, companyName } = useConfigStore((s) => s.config)
  const tabs = [
    { to: '/account', label: t('account.history_title'), icon: FileText },
    { to: '/account/projects', label: t('projects.title'), icon: Folder },
  ]

  return (
    <div className="min-h-screen bg-[var(--canvas)]">
      <header className="sticky top-0 z-40 border-b border-[var(--border-card)] bg-white/85 backdrop-blur-xl">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 px-4 sm:h-14 sm:flex-nowrap sm:px-6">
          <Link to="/" className="flex h-14 min-w-0 items-center gap-2.5 text-[var(--text-primary)] sm:h-auto">
            {logoUrl
              ? <img src={logoUrl} alt={companyName} className="h-8 max-w-[180px] object-contain" />
              : <><BrandMark /><span className="truncate text-base font-bold tracking-tight">{companyName}</span></>}
          </Link>
          <nav className="order-3 -mx-1 flex w-full gap-1 pb-2 sm:order-none sm:mx-0 sm:w-auto sm:pb-0" aria-label={t('account.title')}>
            {tabs.map(({ to, label, icon: Icon }) => (
              <NavLink key={to} to={to} end={to === '/account'}
                className={({ isActive }) => `inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-[13px] font-medium transition-colors ${
                  isActive ? 'bg-[var(--accent-primary)]/10 text-[var(--accent-strong)]' : 'text-[var(--text-secondary)] hover:text-[var(--text-primary)]'}`}>
                <Icon className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />{label}
              </NavLink>
            ))}
          </nav>
          <div className="ml-auto flex items-center gap-1">
            <LanguageSwitcher variant="compact" align="right" />
            <Button variant="ghost" size="sm" onClick={logout} aria-label={t('account.logout')}>
              <LogOut className="h-4 w-4" strokeWidth={1.75} /><span className="hidden sm:inline">{t('account.logout')}</span>
            </Button>
          </div>
        </div>
      </header>
      <main className="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6 sm:py-8">
        {loading
          ? <div className="flex justify-center py-24" role="status" aria-label={t('common.loading')}><Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" /></div>
          : children}
      </main>
    </div>
  )
}
