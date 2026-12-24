import { Shield } from 'lucide-react'
import { cn } from '@/lib/utils'

/** Símbolo por defecto cuando la empresa no ha subido su logo. */
export function BrandMark({ className = 'h-8 w-8 rounded-[10px]', icon = 'h-4.5 w-4.5' }: { className?: string; icon?: string }) {
  return (
    <span
      className={cn('flex shrink-0 items-center justify-center text-white shadow-[inset_0_1px_0_rgb(255_255_255/0.35),0_1px_3px_rgb(15_23_42/0.25)]', className)}
      style={{ background: 'linear-gradient(145deg, color-mix(in srgb, var(--accent-primary) 88%, white), color-mix(in srgb, var(--accent-strong) 92%, black))' }}
      aria-hidden="true"
    >
      <Shield className={icon} strokeWidth={2.2} />
    </span>
  )
}
