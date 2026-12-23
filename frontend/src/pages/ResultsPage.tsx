import { startTransition, useCallback, useEffect, useMemo, useState } from 'react'
import { useParams, Link, useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, LinkIcon, Plus, RefreshCw, Share2 } from 'lucide-react'
import Layout from '@/components/layout/Layout'
import ScoreOverview from '@/components/audit/ScoreOverview'
import PriorityList from '@/components/audit/PriorityList'
import ModuleCard from '@/components/audit/ModuleCard'
import EconomicImpact from '@/components/audit/EconomicImpact'
import SolutionMapping from '@/components/audit/SolutionMapping'
import CtaSection from '@/components/audit/CtaSection'
import ContactButtons from '@/components/audit/ContactButtons'
import PdfReport from '@/components/audit/PdfReport'
import TechStackSection from '@/components/audit/TechStackSection'
import HistorySection from '@/components/audit/HistorySection'
import LeadGate from '@/components/audit/LeadGate'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { useAuditStore } from '@/store/auditStore'
import { useConfigStore } from '@/store/configStore'
import { useAudit } from '@/hooks/useAudit'
import { getAuditResult } from '@/lib/api'
import { isCurrentLanguage, restoreLanguage, showInLanguage } from '@/i18n'
import { copyText, useReportShareUrl } from '@/lib/share'
import type { AuditResult } from '@/types/audit'

/** Genera mensaje de WhatsApp con resumen del informe */
function buildWhatsAppMessage(
  result: AuditResult,
  link: string,
  t: (key: string, opts?: Record<string, unknown>) => string,
  lang: string,
  company: string,
): string {
  const emojis: Record<string, string> = {
    security: '🛡️', performance: '⚡', seo: '🔍', wordpress: '🧩',
    mobile: '📱', infrastructure: '🖥️', conversion: '📊', page_health: '🩺',
  }
  const moduleLines = result.modules
    .filter((m) => m.score !== null)
    .map((m) => `${emojis[m.id] || '📋'} ${m.name}: ${m.score}/100`)
    .join('\n')
  const date = new Date(result.timestamp).toLocaleDateString(lang, { day: 'numeric', month: 'short', year: 'numeric' })

  return [
    t('public.share_wa_title', { domain: result.domain }),
    `📅 ${date}`,
    '',
    t('public.share_wa_score', { score: result.globalScore }),
    '',
    moduleLines,
    '',
    t('public.share_wa_issues', { critical: result.totalIssues.critical, warning: result.totalIssues.warning }),
    '',
    t('public.share_wa_report'),
    link,
    '',
    t('public.share_wa_footer', { company }),
  ].join('\n')
}

export default function ResultsPage() {
  const { t, i18n } = useTranslation()
  const { auditId } = useParams<{ auditId: string }>()
  const navigate = useNavigate()
  const storeResult = useAuditStore((s) => (s.result?.id === auditId ? s.result : null))
  const setStoreResult = useAuditStore((s) => s.setResult)
  const { companyName, companyUrl, leadCapture } = useConfigStore((s) => s.config)
  const { startAudit } = useAudit()

  const [result, setResult] = useState<AuditResult | null>(storeResult)
  const [error, setError] = useState<string | null>(null)

  // La nota se pinta primero; el detalle, en una tarea aparte que no bloquea.
  const [showDetail, setShowDetail] = useState(false)
  useEffect(() => { if (result) startTransition(() => setShowDetail(true)) }, [result])

  const load = useCallback(async () => {
    if (!auditId) return
    const data = await getAuditResult(auditId)
    // El informe se enseña en el idioma en que se escribió, para no mezclar dos.
    if (data.lang) await showInLanguage(data.lang)
    setResult(data)
    setStoreResult(data)
  }, [auditId, setStoreResult])

  useEffect(() => {
    if (storeResult) {
      if (storeResult.lang) void showInLanguage(storeResult.lang)
      setResult(storeResult)
      setError(null)
      return
    }
    setResult(null)
    setError(null)
    load().catch(() => setError(t('public.results_load_error')))
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `t` no debe volver a pedir el informe
  }, [auditId, storeResult, load])

  useEffect(() => () => { void restoreLanguage() }, [])

  // Primero las áreas que más nota quitan; las no medidas, al final.
  const modules = useMemo(() => [...(result?.modules ?? [])].sort((a, b) =>
    (b.score === null ? -1 : (100 - b.score) * b.weight) - (a.score === null ? -1 : (100 - a.score) * a.weight)), [result])

  useEffect(() => {
    if (result) document.title = `${t('public.results_page_title', { domain: result.domain })} · ${companyName}`
  }, [result, companyName, t])

  const rescan = async () => {
    if (!result) return
    await restoreLanguage()
    navigate('/')
    // Espera a que monte la portada, que es la que muestra el avance.
    setTimeout(() => startAudit({ url: result.url, forceRefresh: true }), 50)
  }

  // El informe bloqueado no se comparte: no hace falta comprobar el enlace.
  const shareUrl = useReportShareUrl(showDetail && !result?.locked ? result?.id : undefined)

  if (error || (!result && !auditId)) {
    return (
      <Layout>
        <div className="flex min-h-[60vh] flex-col items-center justify-center px-4 text-center">
          <h1 className="text-xl font-semibold text-[var(--text-primary)]">{t('public.results_error_title')}</h1>
          <p className="mt-2 text-[var(--text-secondary)]">{error || t('public.results_error_body')}</p>
          <Button asChild className="mt-6">
            <Link to="/"><ArrowLeft className="h-4 w-4" strokeWidth={1.5} /> {t('public.results_new_audit')}</Link>
          </Button>
        </div>
      </Layout>
    )
  }

  if (!result) {
    return (
      <Layout>
        <div className="mx-auto max-w-5xl px-4 py-16" role="status" aria-label={t('common.loading')}>
          <Skeleton className="mx-auto h-44 w-44 rounded-full" />
          <div className="mt-8 space-y-4">
            {[...Array(4)].map((_, i) => <Skeleton key={i} className="h-32 w-full rounded-xl" />)}
          </div>
        </div>
      </Layout>
    )
  }

  const locked = result.locked === true
  const lang = result.lang ?? i18n.language
  const waShare = `https://wa.me/?text=${encodeURIComponent(buildWhatsAppMessage(result, shareUrl, i18n.getFixedT(lang), lang, companyName))}`

  return (
    <Layout showFooter={false}>
      <div className="sticky top-14 z-40 border-b border-[var(--border-default)] bg-white/95 backdrop-blur print:hidden">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-2 px-4 py-2 sm:px-6 lg:px-8">
          <p className="min-w-0 truncate text-sm font-semibold text-[var(--text-primary)]">
            {result.domain}
            <span className="ml-2 hidden text-xs font-normal text-[var(--text-secondary)] sm:inline">
              {new Date(result.timestamp).toLocaleDateString(i18n.language)}
            </span>
          </p>
          <div className="flex shrink-0 items-center gap-1">
            {!locked && (
              <>
                <PdfReport result={result} />
                <Button asChild variant="ghost" size="icon">
                  <a href={waShare} target="_blank" rel="noopener noreferrer" aria-label={t('public.results_share_whatsapp')} title={t('public.results_share_whatsapp')}>
                    <Share2 className="h-4 w-4" strokeWidth={1.5} />
                  </a>
                </Button>
                <Button variant="ghost" size="icon" onClick={() => copyText(shareUrl, t('public.results_link_copied'))} aria-label={t('public.results_copy_link')} title={t('public.results_copy_link')}>
                  <LinkIcon className="h-4 w-4" strokeWidth={1.5} />
                </Button>
              </>
            )}
            <Button variant="ghost" size="icon" onClick={rescan} aria-label={t('public.results_rescan')} title={t('public.results_rescan')}>
              <RefreshCw className="h-4 w-4" strokeWidth={1.5} />
            </Button>
            <Button asChild variant="ghost" size="icon">
              <Link to="/" aria-label={t('public.results_new_audit')} title={t('public.results_new_audit')}>
                <Plus className="h-4 w-4" strokeWidth={1.5} />
              </Link>
            </Button>
          </div>
        </div>
      </div>

      {/* Quien cambia de idioma con el informe abierto lo tiene a un clic. */}
      {!isCurrentLanguage(result.lang) && (
        <div className="mx-auto max-w-5xl px-4 py-4 sm:px-6 lg:px-8 print:hidden">
          <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[var(--border-default)] bg-[var(--accent-primary)]/5 px-4 py-3 text-sm text-[var(--text-primary)]">
            <p>{t('public.report_other_language', { lang: new Intl.DisplayNames([i18n.language], { type: 'language' }).of(lang) })}</p>
            <Button size="sm" variant="outline" onClick={rescan}>{t('public.results_rescan')}</Button>
          </div>
        </div>
      )}

      <ScoreOverview result={{ ...result, modules }} />

      <div className="mx-auto max-w-5xl space-y-6 px-4 pb-28 pt-8 sm:px-6 sm:pb-12 lg:px-8">
        {locked ? (
          <div className="relative">
            <LockedPreview names={modules.map((m) => m.name)} />
            <div className="absolute inset-x-0 top-0 px-2 pt-6">
              <LeadGate
                auditId={result.id}
                requireEmail={leadCapture?.requireEmail ?? true}
                requireName={leadCapture?.requireName ?? false}
                requireWhatsapp={leadCapture?.requireWhatsapp ?? false}
                score={result.globalScore}
                onUnlock={load}
              />
            </div>
          </div>
        ) : showDetail && (
          <>
            <PriorityList result={result} />
            <EconomicImpact impact={result.economicImpact} />
            {modules.map((module) => <ModuleCard key={module.id} module={module} />)}
            <SolutionMapping solutions={result.solutionMap} />
            <CtaSection result={result} />
            <HistorySection domain={result.domain} />
            {result.techStack && <TechStackSection techStack={result.techStack} />}
          </>
        )}

        <p className="pt-2 text-center text-xs text-[var(--text-secondary)]">
          {t('public.results_footer_generated')}{' '}
          <a href={companyUrl} target="_blank" rel="noopener noreferrer" className="font-medium text-[var(--accent-strong)] hover:underline">{companyName}</a>
          {' · '}{t('public.results_footer_duration', { sec: Math.round(result.scanDurationMs / 1000) })}
        </p>
      </div>

      {/* En el móvil el contacto siempre queda a un toque. */}
      {!locked && (
        <div className="fixed inset-x-0 bottom-0 z-40 border-t border-[var(--border-default)] bg-white/95 p-3 backdrop-blur sm:hidden print:hidden">
          <ContactButtons result={result} primaryOnly />
        </div>
      )}
    </Layout>
  )
}

/** Silueta del informe bajo la tarjeta de contacto: no contiene ningún dato. */
function LockedPreview({ names }: { names: string[] }) {
  return (
    <div className="min-h-[44rem] select-none space-y-6 overflow-hidden opacity-60" aria-hidden="true">
      {names.slice(0, 4).map((name) => (
        <div key={name} className="rounded-xl border border-[var(--border-default)] bg-white p-6">
          <p className="text-lg font-bold text-[var(--text-primary)]">{name}</p>
          <div className="mt-4 space-y-3">
            {[82, 64, 73].map((w) => <div key={w} className="h-3 rounded bg-[var(--bg-tertiary)]" style={{ width: `${w}%` }} />)}
          </div>
        </div>
      ))}
    </div>
  )
}
