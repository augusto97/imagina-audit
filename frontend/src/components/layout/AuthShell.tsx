import { usePageTitle } from '@/hooks/usePageTitle'
import type { ReactNode } from 'react'
import { BrandMark } from '@/components/BrandMark'
import { useConfigStore } from '@/store/configStore'

/** Marco común de las pantallas de acceso: panel, código de verificación y cuentas. */
export default function AuthShell({ title, subtitle, children, footer }: {
  title: string
  subtitle: string
  children: ReactNode
  footer?: ReactNode
}) {
  const { logoUrl, companyName } = useConfigStore((s) => s.config)
  usePageTitle(title)
  return (
    <main className="hero-gradient flex min-h-screen flex-col items-center justify-center px-4 py-12">
      <div className="animate-reveal w-full max-w-[400px]">
        <div className="mb-7 flex flex-col items-center text-center">
          {logoUrl
            ? <img src={logoUrl} alt={companyName || 'Logo'} className="h-12 max-w-[200px] object-contain" />
            : <BrandMark className="h-12 w-12 rounded-2xl" icon="h-6 w-6" />}
          <h1 className="mt-5 text-2xl font-bold text-[var(--text-primary)]">{title}</h1>
          <p className="mt-1.5 text-sm text-[var(--text-secondary)]">{subtitle}</p>
        </div>
        <div className="surface p-6 shadow-[var(--shadow-raised)] sm:p-7">{children}</div>
        {footer && <div className="mt-6 text-center text-xs leading-relaxed text-[var(--text-secondary)]">{footer}</div>}
      </div>
    </main>
  )
}
