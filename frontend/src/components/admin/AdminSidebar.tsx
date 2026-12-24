import { useEffect, useState } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ChevronDown } from 'lucide-react'
import { cn } from '@/lib/utils'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import { BrandMark } from '@/components/BrandMark'
import { useConfigStore } from '@/store/configStore'
import { NAV_SECTIONS } from './nav'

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
      <div className={cn("flex h-14 shrink-0 items-center", collapsed ? "px-2 justify-center" : "px-4")}>
        {displayLogo ? (
          <img
            src={displayLogo}
            alt={companyName || 'Logo'}
            className={collapsed ? "h-7 w-7 object-contain" : "h-7 max-w-[160px] object-contain"}
          />
        ) : (
          <div className="flex items-center gap-2.5">
            <BrandMark className="h-7 w-7 rounded-lg" icon="h-4 w-4" />
            {!collapsed && (
              <span className="text-sm font-semibold tracking-tight text-[var(--text-primary)]">{companyName || 'Imagina Audit'}</span>
            )}
          </div>
        )}
      </div>

      {/* Nav */}
      <nav aria-label={t('nav.menu')} className={cn("flex-1 overflow-y-auto", collapsed ? "px-1.5 py-2" : "px-3 pb-4 pt-1")}>
        {NAV_SECTIONS.map((section, sectionIdx) => {
          const pinned = 'pinned' in section && section.pinned
          const expanded = pinned || collapsed || open.includes(section.titleKey)
          const listId = `nav-${section.titleKey.replace('nav.', '')}`
          return (
          <div key={section.titleKey} className={collapsed ? (sectionIdx > 0 ? "mt-3" : "") : "mb-1"}>
            {!collapsed && (pinned ? (
              <p className="mb-1 px-2.5 pt-2 text-xs font-medium text-[var(--text-tertiary)]">
                {t(section.titleKey)}
              </p>
            ) : (
              <button
                type="button"
                onClick={() => toggle(section.titleKey)}
                aria-expanded={expanded}
                aria-controls={listId}
                className="flex w-full cursor-pointer items-center justify-between rounded-lg px-2.5 py-2 text-xs font-medium text-[var(--text-tertiary)] transition-colors hover:text-[var(--text-primary)]"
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
                        'group flex items-center rounded-lg text-[13px] transition-colors',
                        collapsed ? 'justify-center h-9 w-9 mx-auto' : 'gap-2.5 px-2.5 py-[7px]',
                        isActive
                          ? 'bg-[var(--accent-primary)]/10 font-medium text-[var(--accent-strong)]'
                          : 'text-[var(--text-secondary)] hover:bg-[var(--bg-tertiary)] hover:text-[var(--text-primary)]'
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
