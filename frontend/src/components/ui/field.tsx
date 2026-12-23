import * as React from 'react'
import { cn } from '@/lib/utils'
import { Input } from './input'

interface FieldProps extends React.ComponentProps<'input'> {
  label: React.ReactNode
  error?: string
  hint?: React.ReactNode
  icon?: React.ElementType
  /** Clases del contenedor (las del input van en className). */
  wrapperClassName?: string
}

/** Campo con etiqueta visible, ayuda y error enlazados para lectores de pantalla. */
export function Field({ label, error, hint, icon: Icon, wrapperClassName, className, id, required, ...props }: FieldProps) {
  const auto = React.useId()
  const fieldId = id ?? auto
  const describedBy = [error && `${fieldId}-e`, hint && `${fieldId}-h`].filter(Boolean).join(' ') || undefined
  return (
    <div className={cn('space-y-1.5 text-left', wrapperClassName)}>
      <label htmlFor={fieldId} className="block text-sm font-medium text-[var(--text-primary)]">
        {label}{required && <span className="text-red-700" aria-hidden="true"> *</span>}
      </label>
      <div className="relative">
        {Icon && <Icon className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-tertiary)]" strokeWidth={1.5} aria-hidden="true" />}
        <Input id={fieldId} className={cn(Icon && 'pl-9', className)} aria-invalid={error ? true : undefined}
          aria-describedby={describedBy} aria-required={required || undefined} {...props} />
      </div>
      {hint && <p id={`${fieldId}-h`} className="text-xs text-[var(--text-secondary)]">{hint}</p>}
      {error && <p id={`${fieldId}-e`} role="alert" className="text-sm text-red-700">{error}</p>}
    </div>
  )
}
