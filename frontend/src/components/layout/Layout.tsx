import { useTranslation } from 'react-i18next'
import Header from './Header'
import Footer from './Footer'

interface LayoutProps {
  children: React.ReactNode
  showFooter?: boolean
}

export default function Layout({ children, showFooter = true }: LayoutProps) {
  const { t } = useTranslation()
  return (
    <div className="flex min-h-screen flex-col bg-[var(--bg-primary)]">
      <a href="#contenido" className="skip-link">{t('nav.skip_to_content')}</a>
      <Header />
      <main id="contenido" tabIndex={-1} className="flex-1 outline-none">{children}</main>
      {showFooter && <Footer />}
    </div>
  )
}
