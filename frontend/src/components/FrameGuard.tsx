import { ExternalLink } from 'lucide-react'
import { useTranslation } from 'react-i18next'

/** ¿Está la app dentro de un marco de otra página? */
const framed = (() => {
  try { return window.self !== window.top } catch { return true }
})()

/**
 * Las pantallas con sesión no se usan dentro de otra página: podría estar
 * tapándolas para que pulses un botón del panel sin saberlo. Se hace aquí y no
 * solo con una cabecera porque Nginx no lee el .htaccess.
 */
export default function FrameGuard({ children }: { children: React.ReactNode }) {
  const { t } = useTranslation()
  if (!framed) return <>{children}</>
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-4 bg-[var(--canvas)] p-6 text-center">
      <p className="max-w-sm text-sm text-[var(--text-secondary)]">{t('common.framed')}</p>
      <a href={window.location.href} target="_blank" rel="noreferrer" className="inline-flex items-center gap-2 font-medium text-[var(--accent-strong)] hover:underline">
        <ExternalLink className="h-4 w-4" /> {t('common.framed_open')}
      </a>
    </main>
  )
}
