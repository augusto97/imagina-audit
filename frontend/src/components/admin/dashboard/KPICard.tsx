import type { ReactNode } from 'react'
import { Link } from 'react-router-dom'

/** Dato principal del resumen: etiqueta, cifra y su comparativa. */
export function KPICard({ label, value, suffix, icon: Icon, subtext, to }: {
  label: string
  value: string
  suffix?: string
  icon: React.ElementType
  subtext?: ReactNode
  to: string
}) {
  return (
    <Link to={to} className="surface group block p-4 sm:p-5 transition-shadow duration-200 hover:shadow-[var(--shadow-raised)]">
      <span className="flex items-center justify-between gap-3">
        <span className="text-sm font-medium text-[var(--text-secondary)]">{label}</span>
        <Icon className="h-[18px] w-[18px] text-[var(--text-tertiary)] transition-colors group-hover:text-[var(--accent-strong)]" strokeWidth={1.75} aria-hidden="true" />
      </span>
      <span className="mt-3 block text-[1.6rem] sm:text-[2rem] font-semibold leading-none tracking-tight text-[var(--text-primary)]">
        {value}{suffix && <span className="ml-0.5 text-lg font-medium text-[var(--text-tertiary)]">{suffix}</span>}
      </span>
      {subtext && <span className="mt-3 block text-xs text-[var(--text-secondary)]">{subtext}</span>}
    </Link>
  )
}
