import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowLeft } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { usePageTitle } from '@/hooks/usePageTitle'
import Layout from '@/components/layout/Layout'

export default function NotFoundPage() {
  const { t } = useTranslation()
  usePageTitle(t('public.notfound_title'))
  return (
    <Layout>
      <div className="hero-gradient flex min-h-[70vh] flex-col items-center justify-center px-4 text-center">
        <p className="text-sm font-semibold text-[var(--accent-strong)]">404</p>
        <h1 className="mt-2 text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl">{t('public.notfound_title')}</h1>
        <p className="mt-3 max-w-md text-[var(--text-secondary)]">{t('public.notfound_message')}</p>
        <Button asChild className="mt-6"><Link to="/">
            <ArrowLeft className="h-4 w-4" strokeWidth={1.5} />
            {t('public.notfound_back')}
          </Link></Button>
      </div>
    </Layout>
  )
}
