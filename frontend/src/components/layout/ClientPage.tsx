import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2 } from 'lucide-react'
import { BrandMark } from '@/components/BrandMark'
import { usePageTitle } from '@/hooks/usePageTitle'
import { useConfigStore } from '@/store/configStore'

/** Marco de las páginas que se comparten por enlace con un cliente. */
export default function ClientPage({ title, loading, notFound, narrow, children }: {
  title?: string
  loading: boolean
  /** Texto si el enlace no existe o se retiró. */
  notFound: string | null
  narrow?: boolean
  children?: ReactNode
}) {
  const { t } = useTranslation()
  const { logoUrl, companyName, companyUrl } = useConfigStore((s) => s.config)
  usePageTitle(notFound ?? title)
  const width = narrow ? 'max-w-3xl' : 'max-w-6xl'

  return (
    <div className="min-h-screen bg-[var(--bg-secondary)]">
      <header className="border-t-2 border-t-[var(--accent-primary)] border-b border-b-[var(--border-default)] bg-white">
        <div className={`mx-auto flex ${width} items-center px-4 py-3 sm:px-6`}>
          <a href={companyUrl || '/'} className="flex items-center gap-2 text-sm font-semibold text-[var(--text-primary)]">
            {logoUrl ? <img src={logoUrl} alt={companyName} className="h-8 w-auto" /> : <><BrandMark />{companyName}</>}
          </a>
        </div>
      </header>
      <main className={`mx-auto ${width} space-y-4 px-4 py-6 sm:px-6`}>
        {notFound ? (
          <p className="py-20 text-center text-sm text-[var(--text-secondary)]">{notFound}</p>
        ) : loading ? (
          <div className="flex justify-center py-20" role="status" aria-label={t('common.loading')}>
            <Loader2 className="h-6 w-6 animate-spin text-[var(--accent-strong)]" />
          </div>
        ) : children}
      </main>
    </div>
  )
}
