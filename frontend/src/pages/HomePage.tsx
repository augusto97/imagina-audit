import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import Layout from '@/components/layout/Layout'
import AuditForm from '@/components/audit/AuditForm'
import SampleReport from '@/components/audit/SampleReport'
import ScanningAnimation from '@/components/audit/ScanningAnimation'
import { ModuleIcon } from '@/components/ModuleIcon'
import { useAuditStore } from '@/store/auditStore'
import { useConfigStore } from '@/store/configStore'
import { MODULE_NAMES } from '@/lib/constants'
import { renderStyledText } from '@/lib/styled-text'

const moduleIds = ['security', 'performance', 'seo', 'wordpress', 'mobile', 'infrastructure', 'conversion', 'page_health']
const TOOLS = ['Elementor', 'WP Rocket', 'Rank Math', 'Gravity Forms', 'Cloudflare', 'WooCommerce']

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
      {/* Portada: a la izquierda se pide la dirección, a la derecha se ve lo que se recibe */}
      <section className="hero-gradient overflow-hidden">
        <div className="mx-auto grid max-w-6xl items-center gap-x-16 gap-y-14 px-4 pb-20 pt-10 sm:px-6 sm:pt-16 lg:grid-cols-[minmax(0,1fr)_minmax(0,27rem)] lg:px-8 lg:pb-24 lg:pt-20">
          <div className="mx-auto w-full max-w-xl text-center lg:mx-0 lg:text-left">
            <h1 className="text-[2.1rem] font-bold leading-[1.1] text-[var(--text-primary)] sm:text-5xl lg:text-[3.4rem]">
              {renderStyledText(home.heroHeadline)}
            </h1>
            <p className="mt-4 text-base leading-relaxed text-[var(--text-secondary)] sm:text-lg">
              {renderStyledText(home.heroSubheadline)}
            </p>
            <div className="mt-8"><AuditForm /></div>
          </div>
          <SampleReport />
        </div>
      </section>

      {/* Qué se revisa */}
      <section className="py-16 sm:py-20">
        <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
          <h2 className="mb-10 text-center text-2xl font-bold text-[var(--text-primary)] sm:text-3xl">
            {renderStyledText(home.featuresTitle)}
          </h2>
          <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {moduleIds.map((id) => (
              <li key={id} className="surface flex gap-4 p-5 transition-shadow duration-200 hover:shadow-[var(--shadow-raised)] sm:flex-col">
                <span className="icon-tile h-10 w-10 rounded-xl"><ModuleIcon id={id} className="h-5 w-5" /></span>
                <div>
                  <h3 className="font-semibold text-[var(--text-primary)]">{t(`public.module_name_${id}`, { defaultValue: MODULE_NAMES[id] })}</h3>
                  <p className="mt-1 text-sm leading-relaxed text-[var(--text-secondary)]">{t(`public.area_${id}`)}</p>
                </div>
              </li>
            ))}
          </ul>
        </div>
      </section>

      {/* Confianza */}
      <section className="border-t border-[var(--border-card)] bg-[var(--bg-secondary)] py-14">
        <div className="mx-auto max-w-5xl px-4 text-center sm:px-6 lg:px-8">
          <p className="text-lg font-semibold tracking-tight text-[var(--text-primary)]">{renderStyledText(home.trustText)}</p>
          <ul className="mt-7 flex flex-wrap items-center justify-center gap-x-10 gap-y-4">
            {TOOLS.map((tool) => (
              <li key={tool} className="text-[17px] font-semibold tracking-tight text-[var(--text-tertiary)]">{tool}</li>
            ))}
          </ul>
        </div>
      </section>
    </Layout>
  )
}
