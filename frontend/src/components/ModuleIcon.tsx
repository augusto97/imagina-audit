import { BarChart3, Blocks, Database, Gauge, HeartPulse, HelpCircle, Search, Server, Shield, Smartphone, type LucideIcon } from 'lucide-react'

const ICONS: Record<string, LucideIcon> = {
  wordpress: Blocks, security: Shield, performance: Gauge, seo: Search, mobile: Smartphone,
  infrastructure: Server, conversion: BarChart3, page_health: HeartPulse, wp_internal: Database,
}

/** Icono de cada área: el mismo en la portada, el informe, el panel y la propuesta. */
export function ModuleIcon({ id, className = 'h-4 w-4', strokeWidth = 1.75 }: { id: string; className?: string; strokeWidth?: number }) {
  const Icon = ICONS[id] ?? HelpCircle
  return <Icon className={className} strokeWidth={strokeWidth} aria-hidden="true" />
}
