import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Menu, X, PanelLeftClose, PanelLeft, ExternalLink, LogOut, Settings, Download, ShieldAlert } from 'lucide-react'
import { useLocation, useNavigate, Link } from 'react-router-dom'
import api from '@/lib/api'
import { Button } from '@/components/ui/button'
import { usePageTitle } from '@/hooks/usePageTitle'
import { useAuth } from '@/hooks/useAuth'
import { useAuthStore } from '@/store/authStore'
import { LanguageSwitcher } from '@/components/LanguageSwitcher'
import AdminSidebar from './AdminSidebar'
import CommandPalette from './CommandPalette'
import { NAV_SECTIONS } from './nav'

interface AdminLayoutProps {
  children: React.ReactNode
}

export default function AdminLayout({ children }: AdminLayoutProps) {
  const [mobileOpen, setMobileOpen] = useState(false)
  const [collapsed, setCollapsed] = useState(false)
  const { logout } = useAuth()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const page = NAV_SECTIONS.flatMap((s) => [...s.items]).find((i) => pathname === i.to || pathname.startsWith(`${i.to}/`))
  usePageTitle(page ? t(page.labelKey) : t('nav.admin_panel'))
  // Aviso de versión nueva: el backend consulta GitHub como mucho 1 vez/hora.
  const [newVersion, setNewVersion] = useState<string | null>(null)
  const { publishedPassword, setPublishedPassword } = useAuthStore()
  useEffect(() => {
    api.get('/admin/update.php', { params: { light: 1 } })
      .then((r) => {
        const d = r.data?.data
        setPublishedPassword(!!d?.publishedPassword)
        setNewVersion(d?.updateAvailable ? (d.latest?.release?.version ?? null) : null)
      })
      .catch(() => { /* sin aviso si falla */ })
  }, [setPublishedPassword])

  // Menú móvil: el foco entra al abrir y Escape lo cierra.
  const closeRef = useRef<HTMLButtonElement>(null)
  useEffect(() => {
    if (!mobileOpen) return
    closeRef.current?.focus()
    const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') setMobileOpen(false) }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [mobileOpen])

  return (
    <div className="flex h-screen bg-[var(--canvas)]">
      <a href="#contenido" className="skip-link">{t('nav.skip_to_content')}</a>
      {/* Sidebar desktop */}
      <aside
        className={`hidden md:flex flex-col shrink-0 border-r border-[var(--border-card)] bg-white transition-[width] duration-200 ${collapsed ? 'w-[60px]' : 'w-[232px]'}`}
      >
        <div className="flex-1 overflow-y-auto overflow-x-hidden">
          <AdminSidebar collapsed={collapsed} />
        </div>
        <div className="border-t border-[var(--border-card)] p-2">
          <button
            onClick={() => setCollapsed(!collapsed)}
            aria-label={t(collapsed ? 'nav.sidebar_expand' : 'nav.sidebar_collapse')}
            className={`flex items-center rounded-lg text-xs text-[var(--text-tertiary)] hover:bg-[var(--bg-tertiary)] hover:text-[var(--text-primary)] transition-colors w-full cursor-pointer ${collapsed ? 'justify-center p-2' : 'gap-2 px-3 py-1.5'}`}
          >
            {collapsed ? <PanelLeft className="h-4 w-4" /> : <PanelLeftClose className="h-4 w-4" />}
            {!collapsed && <span>{t('nav.sidebar_collapse')}</span>}
          </button>
        </div>
      </aside>

      {/* Sidebar mobile */}
      {mobileOpen && (
          <div className="fixed inset-0 z-50 md:hidden" role="dialog" aria-modal="true" aria-label={t('nav.menu')}>
            <div className="animate-reveal absolute inset-0 bg-[#0B1220]/40" onClick={() => setMobileOpen(false)} />
            <aside className="animate-slide-in-left relative z-10 h-full w-[260px] bg-white shadow-[var(--shadow-float)]">
              <button ref={closeRef} onClick={() => setMobileOpen(false)} aria-label={t('nav.close_menu')} className="absolute right-2 top-2.5 rounded-lg p-2 text-[var(--text-secondary)] hover:bg-[var(--bg-tertiary)] cursor-pointer">
                <X className="h-4 w-4" />
              </button>
              <AdminSidebar onNavigate={() => setMobileOpen(false)} />
            </aside>
          </div>
      )}

      {/* Main */}
      <div className="flex flex-1 flex-col overflow-hidden">
        {/* Top bar */}
        <header className="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-[var(--border-card)] bg-white px-3 sm:px-6">
          <div className="flex min-w-0 flex-1 items-center gap-2">
            <button onClick={() => setMobileOpen(true)} aria-label={t('nav.open_menu')} className="rounded-lg p-2 text-[var(--text-secondary)] hover:bg-[var(--bg-tertiary)] md:hidden cursor-pointer">
              <Menu className="h-5 w-5" />
            </button>
            <CommandPalette />
          </div>
          <div className="flex items-center gap-1">
            {newVersion && (
              <Link to="/admin/updates" className="mr-1 flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-medium text-emerald-700 hover:bg-emerald-200">
                <Download className="h-3 w-3" />
                <span>{t('updates.badge', { v: newVersion })}</span>
              </Link>
            )}
            <LanguageSwitcher variant="compact" align="right" />
            <Button asChild variant="ghost" size="sm" className="text-[var(--text-secondary)]">
              <a href="/" target="_blank" rel="noreferrer" aria-label={t('nav.view_app')}>
                <ExternalLink className="h-4 w-4" />
                <span className="hidden sm:inline">{t('nav.view_app')}</span>
              </a>
            </Button>
            <Button variant="ghost" size="sm" className="text-[var(--text-secondary)]" onClick={() => navigate('/admin/settings')} aria-label={t('nav.general_settings')} title={t('nav.general_settings')}>
              <Settings className="h-4 w-4" />
            </Button>
            <Button variant="ghost" size="sm" className="text-[var(--text-secondary)] hover:bg-red-50 hover:text-red-700" onClick={logout} aria-label={t('nav.logout')} title={t('nav.logout')}>
              <LogOut className="h-4 w-4" />
            </Button>
          </div>
        </header>

        <main id="contenido" tabIndex={-1} className="flex-1 overflow-y-auto outline-none">
          <div className="mx-auto max-w-[1400px] p-4 sm:p-7">
            {publishedPassword && (
              <div role="alert" className="mb-5 flex flex-wrap items-center gap-3 rounded-xl bg-red-50 p-4 text-red-800">
                <ShieldAlert className="h-5 w-5 shrink-0" />
                <p className="min-w-0 flex-1 text-sm"><strong>{t('nav.published_password_title')}</strong> {t('nav.published_password_body')}</p>
                {pathname !== '/admin/settings' && <Button size="sm" onClick={() => navigate('/admin/settings')}>{t('nav.published_password_action')}</Button>}
              </div>
            )}
            {children}
          </div>
        </main>
      </div>
    </div>
  )
}
