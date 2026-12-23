import { AlertTriangle, CheckCircle2, CircleSlash, Info, XCircle } from 'lucide-react'
import { cn, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import type { SemaphoreLevel } from '@/types/audit'

interface SemaphoreIconProps {
  level: SemaphoreLevel
  size?: 'sm' | 'md'
  /** Ocultar a lectores de pantalla cuando el nivel ya está escrito al lado. */
  decorative?: boolean
}

// Forma además de color: rojo y verde no se distinguen con daltonismo.
const ICONS: Record<SemaphoreLevel, React.ElementType> = {
  critical: XCircle,
  warning: AlertTriangle,
  good: CheckCircle2,
  excellent: CheckCircle2,
  info: Info,
  unknown: CircleSlash,
}

export default function SemaphoreIcon({ level, size = 'md', decorative }: SemaphoreIconProps) {
  const Icon = ICONS[level] ?? Info
  const cls = cn('shrink-0', size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4')
  return decorative
    ? <Icon className={cls} style={{ color: getLevelTextColor(level) }} strokeWidth={2} aria-hidden="true" />
    : <Icon className={cls} style={{ color: getLevelTextColor(level) }} strokeWidth={2} role="img" aria-label={getLevelLabel(level)} />
}
