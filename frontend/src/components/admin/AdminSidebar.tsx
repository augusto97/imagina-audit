import { useEffect, useState } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import {
  LayoutDashboard, Users, Settings, MessageSquare,
  CreditCard, SlidersHorizontal, ShieldAlert, Shield, ShieldCheck, Server, Archive, Activity, Palette, Home, Package, Languages, UserCog, Gauge, Folder, Globe2, Database, Stethoscope, Code2, FlaskConical, ChartGantt, Download, HardDriveDownload, ChevronDown, Eye, Files, Bell, BookOpen,
} from 'lucide-react'
import { cn } from '@/lib/utils'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import { useConfigStore } from '@/store/configStore'

// El menú se agrupa por lo que el admin quiere hacer. El primer grupo es el del
// día a día y siempre está abierto; los demás se pliegan y se abren solos
// cuando la página actual está dentro.
const NAV_SECTIONS = [
  {
    titleKey: 'nav.sales_section',
    pinned: true,
    items: [
      { to: '/admin/dashboard',   icon: LayoutDashboard, labelKey: 'nav.dashboard' },
      { to: '/admin/leads',       icon: Users,           labelKey: 'nav.leads' },
      { to: '/admin/monitoring',  icon: Eye,             labelKey: 'nav.monitoring' },
      { to: '/admin/site-audit',  icon: Files,           labelKey: 'nav.site_audit' },
      { to: '/admin/performance-lab', icon: FlaskConical,  labelKey: 'nav.perf_lab' },
      { to: '/admin/waterfall',       icon: ChartGantt,    labelKey: 'nav.waterfall' },
    ],
  },
  {
    titleKey: 'nav.report_section',
    items: [
      { to: '/admin/scoring',   icon: SlidersHorizontal,  labelKey: 'nav.scoring' },
      { to: '/admin/plans',     icon: CreditCard,         labelKey: 'nav.plans' },
      { to: '/admin/messages',  icon: MessageSquare,      labelKey: 'nav.messages' },
      { to: '/admin/guides',    icon: BookOpen,           labelKey: 'nav.guides' },
      { to: '/admin/vulnerabilities', icon: ShieldAlert, labelKey: 'nav.vulnerabilities' },
      { to: '/admin/plugin-vault',    icon: Package,     labelKey: 'nav.plugin_vault' },
    ],
  },
  {
    titleKey: 'nav.site_section',
    items: [
      { to: '/admin/home',      icon: Home,               labelKey: 'nav.home_cms' },
      { to: '/admin/branding',  icon: Palette,            labelKey: 'nav.branding' },
      { to: '/admin/embed',     icon: Code2,              labelKey: 'nav.embed' },
      { to: '/admin/languages',    icon: Globe2,             labelKey: 'nav.languages' },
      { to: '/admin/translations', icon: Languages,          labelKey: 'nav.translations' },
    ],
  },
  {
    titleKey: 'nav.accounts_section',
    items: [
      { to: '/admin/users',       icon: UserCog,         labelKey: 'nav.users' },
      { to: '/admin/user-plans',  icon: Gauge,           labelKey: 'nav.user_plans' },
      { to: '/admin/projects',    icon: Folder,          labelKey: 'nav.admin_projects' },
    ],
  },
  {
    titleKey: 'nav.system_section',
    items: [
      { to: '/admin/settings',  icon: Settings,           labelKey: 'nav.general_settings' },
      { to: '/admin/notifications', icon: Bell,           labelKey: 'nav.notices' },
      { to: '/admin/security',  icon: ShieldCheck,        labelKey: 'nav.twofa' },
      { to: '/admin/updates',      icon: Download,           labelKey: 'nav.updates' },
      { to: '/admin/backups',      icon: HardDriveDownload,  labelKey: 'nav.backups' },
      { to: '/admin/database',     icon: Database,           labelKey: 'nav.database' },
      { to: '/admin/retention',    icon: Archive,            labelKey: 'nav.retention' },
      { to: '/admin/queue',     icon: Server,             labelKey: 'nav.queue' },
      { to: '/admin/health',       icon: Activity,           labelKey: 'nav.health' },
      { to: '/admin/diagnostics',  icon: Stethoscope,        labelKey: 'nav.diagnostics' },
    ],
  },
] as const satisfies ReadonlyArray<{
  titleKey: string
  pinned?: boolean
  items: ReadonlyArray<{ to: string; icon: React.ElementType; labelKey: string }>
}>

const OPEN_KEY = 'imagina_admin_nav_open'

function readOpen(): string[] {
  try {
    const v = JSON.parse(localStorage.getItem(OPEN_KEY) || '[]')
    return Array.isArray(v) ? v : []
  } catch { return [] }
}

interface AdminSidebarProps {
  onNavigate?: () => void
  collapsed?: boolean
}

export default function AdminSidebar({ onNavigate, collapsed = false }: AdminSidebarProps) {
  const { t } = useTranslation()
  const { logoUrl, logoCollapsedUrl, companyName } = useConfigStore((s) => s.config)
  const { pathname } = useLocation()
  const [open, setOpen] = useState<string[]>(readOpen)
  const activeSection = NAV_SECTIONS.find(sec => sec.items.some(i => pathname.startsWith(i.to)))?.titleKey

  // Llegar a una página (por enlace o buscador) abre su grupo.
  useEffect(() => {
    if (activeSection) setOpen(prev => (prev.includes(activeSection) ? prev : [...prev, activeSection]))
  }, [activeSection])

  const toggle = (key: string) => setOpen(prev => {
    const next = prev.includes(key) ? prev.filter(k => k !== key) : [...prev, key]
    try { localStorage.setItem(OPEN_KEY, JSON.stringify(next)) } catch { /* sin almacenamiento */ }
    return next
  })

  const displayLogo = collapsed ? (logoCollapsedUrl || logoUrl) : logoUrl

  return (
    <div className="flex h-full flex-col">
      {/* Logo */}
      <div className={cn("h-11 flex items-center border-b border-[#e5e5e5]", collapsed ? "px-2 justify-center" : "px-4")}>
        {displayLogo ? (
          <img
            src={displayLogo}
            alt={companyName || 'Logo'}
            className={collapsed ? "h-7 w-7 object-contain" : "h-7 max-w-[160px] object-contain"}
          />
        ) : (
          <div className="flex items-center gap-2">
            <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-[var(--accent-primary)] to-[#0a9db8]">
              <Shield className="h-4 w-4 text-white" strokeWidth={2} />
            </div>
            {!collapsed && (
              <span className="text-[13px] font-semibold text-[#333]">{companyName || 'Imagina Audit'}</span>
            )}
          </div>
        )}
      </div>

      {/* Nav */}
      <nav aria-label={t('nav.menu')} className={cn("flex-1 overflow-y-auto", collapsed ? "px-1.5 py-3" : "px-2 py-2")}>
        {NAV_SECTIONS.map((section, sectionIdx) => {
          const pinned = 'pinned' in section && section.pinned
          const expanded = pinned || collapsed || open.includes(section.titleKey)
          const listId = `nav-${section.titleKey.replace('nav.', '')}`
          return (
          <div key={section.titleKey} className={collapsed ? (sectionIdx > 0 ? "mt-3" : "") : "mb-1"}>
            {!collapsed && (pinned ? (
              <p className="mb-0.5 px-2 pt-2 text-[11px] font-medium text-[#595959] uppercase tracking-wide">
                {t(section.titleKey)}
              </p>
            ) : (
              <button
                type="button"
                onClick={() => toggle(section.titleKey)}
                aria-expanded={expanded}
                aria-controls={listId}
                className="flex w-full cursor-pointer items-center justify-between rounded px-2 py-1.5 text-[11px] font-medium uppercase tracking-wide text-[#595959] hover:bg-[#ebebeb] hover:text-[#111]"
              >
                {t(section.titleKey)}
                <ChevronDown className={cn('h-3.5 w-3.5 transition-transform', !expanded && '-rotate-90')} strokeWidth={1.75} />
              </button>
            ))}
            <div id={listId} hidden={!expanded} className={collapsed ? "space-y-0.5" : "space-y-px"}>
              {section.items.map(({ to, icon: Icon, labelKey }) => {
                const label = t(labelKey)
                const link = (
                  <NavLink
                    key={to}
                    to={to}
                    onClick={onNavigate}
                    aria-label={collapsed ? label : undefined}
                    className={({ isActive }) =>
                      cn(
                        'group flex items-center rounded text-[13px] transition-colors',
                        collapsed ? 'justify-center h-9 w-9 mx-auto' : 'gap-2 px-2 py-1.5',
                        isActive
                          ? 'bg-[#e8e8e8] text-[#111] font-medium'
                          : 'text-[#555] hover:bg-[#ebebeb] hover:text-[#111]'
                      )
                    }
                  >
                    <Icon className={cn("shrink-0", collapsed ? "h-[18px] w-[18px]" : "h-4 w-4")} strokeWidth={1.5} />
                    {!collapsed && label}
                  </NavLink>
                )

                if (collapsed) {
                  return (
                    <Tooltip key={to}>
                      <TooltipTrigger asChild>{link}</TooltipTrigger>
                      <TooltipContent side="right">{label}</TooltipContent>
                    </Tooltip>
                  )
                }
                return link
              })}
            </div>
          </div>
          )
        })}
      </nav>
    </div>
  )
}
