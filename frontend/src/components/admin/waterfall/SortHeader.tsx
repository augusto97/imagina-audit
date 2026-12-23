import type { SortField } from './helpers'

/**
 * Encabezado de columna que ordena al pulsarlo, con indicador de sentido.
 * Tercer clic: vuelve al orden de carga.
 */
export function SortHeader({ label, field, current, dir, onSort, className = '' }: {
  label: string
  field: Exclude<SortField, 'default'>
  current: SortField
  dir: 'asc' | 'desc'
  onSort: (f: Exclude<SortField, 'default'>) => void
  className?: string
}) {
  const active = current === field
  return (
    <button type="button" onClick={() => onSort(field)} aria-pressed={active}
      className={`flex cursor-pointer items-center gap-1 text-left hover:text-gray-900 ${active ? 'text-gray-900' : ''} ${className}`}>
      {label}
      {active && <span aria-hidden="true" className="text-[10px]">{dir === 'asc' ? '▲' : '▼'}</span>}
    </button>
  )
}
