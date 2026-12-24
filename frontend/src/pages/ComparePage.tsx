import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { GitCompareArrows, Loader2, Trophy, Minus, ArrowLeft } from 'lucide-react'
import { usePageTitle } from '@/hooks/usePageTitle'
import Layout from '@/components/layout/Layout'
import ScoreGauge from '@/components/audit/ScoreGauge'
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge } from '@/components/ui/badge'
import { ModuleIcon } from '@/components/ModuleIcon'
import api from '@/lib/api'
import type { AuditResult } from '@/types/audit'

interface CompareData {
  // Sin sesión de admin llegan sin id: el informe completo es de quien lo pidió.
  audit1: Omit<AuditResult, 'id'> & { id?: string }
  audit2: Omit<AuditResult, 'id'> & { id?: string }
  comparison: {
    winner: 'url1' | 'url2' | 'tie'
    scoreDifference: number
    moduleComparison: Array<{
      moduleId: string; moduleName: string; score1: number | null; score2: number | null; winner: string
    }>
  }
}

export default function ComparePage() {
  const { t, i18n } = useTranslation()
  const [data, setData] = useState<CompareData | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const { register, handleSubmit, formState: { errors } } = useForm<{ url1: string; url2: string }>()

  const onSubmit = async (form: { url1: string; url2: string }) => {
    setLoading(true)
    setError(null)
    setData(null)
    try {
      const url1 = form.url1.startsWith('http') ? form.url1 : `https://${form.url1}`
      const url2 = form.url2.startsWith('http') ? form.url2 : `https://${form.url2}`
      const res = await api.post('/compare.php', { url1, url2, lang: i18n.language })
      setData(res.data.data)
    } catch (err: unknown) {
      const msg = (err as { response?: { data?: { error?: string } } })?.response?.data?.error || t('public.compare_error')
      setError(msg)
    }
    setLoading(false)
  }

  usePageTitle([t('public.compare_title_prefix'), t('public.compare_title_highlight'), t('public.compare_title_suffix')].join(' ').trim())

  return (
    <Layout>
      <div className={data ? undefined : 'hero-gradient'}>
      <div className="mx-auto max-w-5xl px-4 py-12 sm:px-6 sm:py-20">
        {!data ? (
          <div className="animate-reveal text-center">
            <span className="icon-tile h-14 w-14 rounded-2xl"><GitCompareArrows className="h-7 w-7" strokeWidth={1.5} aria-hidden="true" /></span>
            <h1 className="mt-5 text-3xl font-bold sm:text-5xl text-[var(--text-primary)]">
              {t('public.compare_title_prefix')} <span className="highlight-yellow">{t('public.compare_title_highlight')}</span> {t('public.compare_title_suffix')}
            </h1>
            <p className="mt-2 text-[var(--text-secondary)]">{t('public.compare_subtitle')}</p>

            <Card className="mx-auto mt-8 max-w-2xl shadow-[var(--shadow-raised)]">
              <CardContent className="p-6 sm:p-8">
                <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
                  <div className="grid gap-4 sm:grid-cols-2">
                    {(['url1', 'url2'] as const).map((name, i) => (
                      <Field key={name} {...register(name, { required: t('public.audit_form_url_required') })}
                        label={t(`public.compare_site_${i + 1}`)} error={errors[name]?.message}
                        placeholder={t(`public.compare_placeholder_site${i + 1}`)}
                        inputMode="url" autoCapitalize="none" spellCheck={false} disabled={loading} />
                    ))}
                  </div>
                  <Button type="submit" size="xl" className="w-full" disabled={loading}>
                    {loading ? <Loader2 className="h-5 w-5 animate-spin" /> : <GitCompareArrows className="h-5 w-5" strokeWidth={1.5} />}
                    {loading ? t('public.compare_submitting') : t('public.compare_submit')}
                  </Button>
                  {error && <p role="alert" className="text-sm text-red-700">{error}</p>}
                  <p className="text-xs text-[var(--text-tertiary)]">{t('public.compare_duration_hint')}</p>
                </form>
              </CardContent>
            </Card>
          </div>
        ) : (
          <CompareResults data={data} onReset={() => setData(null)} />
        )}
      </div>
      </div>
    </Layout>
  )
}

function CompareResults({ data, onReset }: { data: CompareData; onReset: () => void }) {
  const { t } = useTranslation()
  const { audit1, audit2, comparison } = data
  const winnerLabel = comparison.winner === 'url1' ? audit1.domain : comparison.winner === 'url2' ? audit2.domain : t('public.compare_winner_tie')

  return (
    <div className="animate-reveal space-y-8">
      {/* Header */}
      <div className="flex items-center justify-between">
        <Button variant="ghost" size="sm" onClick={onReset}><ArrowLeft className="h-4 w-4" /> {t('public.compare_new')}</Button>
      </div>

      {/* Score cara a cara */}
      <Card className="overflow-hidden shadow-[var(--shadow-raised)]">
        <CardContent className="p-8">
          <div className="grid grid-cols-3 items-center gap-4">
            <div className="text-center">
              <ScoreGauge score={audit1.globalScore} level={audit1.globalLevel} size="md" />
              <p className="mt-2 text-sm font-semibold text-[var(--text-primary)]">{audit1.domain}</p>
            </div>
            <div className="text-center">
              {comparison.winner === 'tie' ? (
                <div className="flex flex-col items-center gap-1">
                  <Minus className="h-8 w-8 text-[var(--text-tertiary)]" />
                  <Badge variant="secondary">{t('public.compare_winner_tie')}</Badge>
                </div>
              ) : (
                <div className="flex flex-col items-center gap-1">
                  <Trophy className="h-8 w-8 text-amber-800" strokeWidth={1.5} />
                  <Badge variant="success">{t('public.compare_winner_wins', { winner: winnerLabel, diff: comparison.scoreDifference })}</Badge>
                </div>
              )}
              <p className="mt-1 text-[11px] text-[var(--text-tertiary)]">{t('public.compare_vs')}</p>
            </div>
            <div className="text-center">
              <ScoreGauge score={audit2.globalScore} level={audit2.globalLevel} size="md" />
              <p className="mt-2 text-sm font-semibold text-[var(--text-primary)]">{audit2.domain}</p>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Tabla por módulo */}
      <Card>
        <CardHeader><CardTitle>{t('public.compare_by_module')}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {comparison.moduleComparison.map((mod) => {
            return (
              <div key={mod.moduleId} className="rounded-xl border border-[var(--border-card)] p-4">
                <div className="mb-2 flex items-center justify-between text-sm">
                  <span className="flex items-center gap-2.5 font-medium"><ModuleIcon id={mod.moduleId} className="h-4 w-4 text-[var(--text-tertiary)]" />{mod.moduleName}</span>
                  <div className="flex items-center gap-3 text-xs">
                    <span className={mod.winner === 'url1' ? 'font-bold text-[var(--accent-strong)]' : 'text-[var(--text-tertiary)]'}>{mod.score1 ?? '—'}</span>
                    <span className="text-[var(--text-tertiary)]">{t('public.compare_vs')}</span>
                    <span className={mod.winner === 'url2' ? 'font-bold text-violet-700' : 'text-[var(--text-tertiary)]'}>{mod.score2 ?? '—'}</span>
                  </div>
                </div>
                {/* Cada barra sobre 100: comparar largos es comparar notas. */}
                <div className="space-y-1" aria-hidden="true">
                  <div className="h-2 rounded-full bg-[var(--bg-tertiary)]"><div className="h-full rounded-full bg-[var(--accent-primary)]" style={{ width: `${mod.score1 ?? 0}%` }} /></div>
                  <div className="h-2 rounded-full bg-[var(--bg-tertiary)]"><div className="h-full rounded-full bg-violet-500" style={{ width: `${mod.score2 ?? 0}%` }} /></div>
                </div>
              </div>
            )
          })}
        </CardContent>
      </Card>

      {/* Links a informes individuales */}
      {audit1.id && audit2.id && <div className="grid gap-4 sm:grid-cols-2">
        <Button asChild variant="outline" className="w-full"><a href={`/results/${audit1.id}`} target="_blank" rel="noreferrer">{t('public.compare_view_report', { domain: audit1.domain })}</a></Button>
        <Button asChild variant="outline" className="w-full"><a href={`/results/${audit2.id}`} target="_blank" rel="noreferrer">{t('public.compare_view_report', { domain: audit2.domain })}</a></Button>
      </div>}
    </div>
  )
}
