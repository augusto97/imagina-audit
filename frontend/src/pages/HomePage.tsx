import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import Layout from '@/components/layout/Layout'
import AuditForm from '@/components/audit/AuditForm'
import ScanningAnimation from '@/components/audit/ScanningAnimation'
import { useAuditStore } from '@/store/auditStore'
import { useConfigStore } from '@/store/configStore'
import { MODULE_EMOJIS, MODULE_NAMES } from '@/lib/constants'
import { renderStyledText } from '@/lib/styled-text'

const moduleIds = ['security', 'performance', 'seo', 'wordpress', 'mobile', 'infrastructure', 'conversion', 'page_health']

export default function HomePage() {
  const { t } = useTranslation()
  const status = useAuditStore((s) => s.status)
  const home = useConfigStore((s) => s.config.home)

  useEffect(() => { document.title = home.seoTitle }, [home.seoTitle])

  if (status === 'scanning' || status === 'error') {
    return <ScanningAnimation />
  }

  return (
    <Layout>
      {/* Hero Section */}
      <section className="hero-gradient relative overflow-hidden">
        <div className="mx-auto max-w-4xl px-4 pb-12 pt-10 sm:px-6 sm:pb-16 sm:pt-20 lg:px-8">
          <div className="text-center">
            <h1 className="text-3xl font-bold tracking-tight text-[var(--text-primary)] sm:text-4xl lg:text-5xl">
              {renderStyledText(home.heroHeadline)}
            </h1>
            <p className="mx-auto mt-4 max-w-2xl text-base text-[var(--text-secondary)] sm:text-lg">
              {renderStyledText(home.heroSubheadline)}
            </p>
          </div>

          {/* Formulario */}
          <div className="mt-10">
            <AuditForm />
          </div>
        </div>
      </section>

      {/* Features Grid — 8 módulos */}
      <section className="py-16 bg-white">
        <div className="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">
          <h2 className="mb-8 text-center text-xl font-bold text-[var(--text-primary)] sm:text-2xl">
            {renderStyledText(home.featuresTitle)}
          </h2>

          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 sm:gap-4">
            {moduleIds.map((id) => (
              <div key={id} className="flex flex-col items-center gap-2 rounded-xl border border-[var(--border-default)] bg-white p-5 text-center">
                <span className="text-2xl" aria-hidden="true">{MODULE_EMOJIS[id]}</span>
                <span className="text-sm font-semibold text-[var(--text-primary)]">
                  {t(`public.module_name_${id}`, { defaultValue: MODULE_NAMES[id] })}
                </span>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* Trust Bar */}
      <section className="border-t border-[var(--border-default)] bg-[var(--bg-secondary)] py-12">
        <div className="mx-auto max-w-4xl px-4 text-center sm:px-6 lg:px-8">
          <p className="text-sm font-medium text-[var(--text-secondary)]">
            {renderStyledText(home.trustText)}
          </p>
          <div className="mt-4 flex flex-wrap items-center justify-center gap-4 text-xs text-[var(--text-secondary)]">
            {['Elementor', 'WP Rocket', 'Rank Math', 'Gravity Forms', 'Cloudflare', 'WooCommerce'].map((tool) => (
              <span key={tool} className="rounded-full border border-[var(--border-default)] bg-white px-4 py-1.5 font-medium shadow-sm">
                {tool}
              </span>
            ))}
          </div>
        </div>
      </section>
    </Layout>
  )
}
