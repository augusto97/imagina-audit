import { useEffect, useState, useCallback, useMemo } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2, Save, ChevronDown, ChevronRight, TrendingDown, TrendingUp, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Badge } from '@/components/ui/badge'
import { Switch } from '@/components/ui/switch'
import { Skeleton } from '@/components/ui/skeleton'
import { useAdmin } from '@/hooks/useAdmin'
import { getLevelLabel, localNumber } from '@/lib/utils'
import { ModuleIcon } from '@/components/ModuleIcon'

type Config = Record<string, unknown>

interface CatalogModule {
  name: string
  metrics: Array<{ id: string; name: string }>
}
interface Catalog {
  modules: Record<string, CatalogModule>
}
interface PreviewAudit {
  id: string; url: string; domain: string
  currentScore: number; currentLevel: string
}
interface PreviewResult {
  previousGlobal: number; previousLevel: string
  newGlobal: number; newLevel: string
  moduleScores: Array<{ id: string; name: string; score: number | null; level: string }>
}

const STRICTNESS = ['soft', 'normal', 'strict'] as const

/**
 * /admin/scoring — control de la nota de las auditorías.
 *
 *  1. Exigencia: cuánto resta cada problema (suave / normal / estricta)
 *  2. Umbrales del semáforo
 *  3. Peso de cada módulo + si cuenta en la nota global
 *  4. Por módulo: qué métricas cuentan y su peso
 *  5. Vista previa con la última auditoría
 *
 * Al guardar se recalculan las notas ya guardadas, por tandas, para que los
 * listados y los informes muestren siempre el mismo número.
 */
export default function SettingsScoring() {
  const { t } = useTranslation()
  const { fetchScoring, previewScoring, saveScoring, recalcScoring } = useAdmin()

  const [catalog, setCatalog] = useState<Catalog | null>(null)
  const [config, setConfig] = useState<Config>({})
  const [previewAudit, setPreviewAudit] = useState<PreviewAudit | null>(null)
  const [preview, setPreview] = useState<PreviewResult | null>(null)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [previewing, setPreviewing] = useState(false)
  const [pending, setPending] = useState(0)
  const [openModules, setOpenModules] = useState<Record<string, boolean>>({})

  const reload = useCallback(async () => {
    setLoading(true)
    const data = await fetchScoring()
    if (data) {
      setCatalog(data.catalog)
      setConfig(data.config)
      setPreviewAudit(data.previewAudit)
      setPending(data.pendingRecalc ?? 0)
    }
    setLoading(false)
  }, [fetchScoring])

  // Recalcula por tandas hasta terminar. Se detiene si una tanda no avanza.
  const recalcAll = useCallback(async (left: number) => {
    let remaining = left
    setPending(remaining)
    while (remaining > 0) {
      const r = await recalcScoring()
      if (r.updated === 0) break
      remaining = r.pending
      setPending(remaining)
    }
  }, [recalcScoring])

  useEffect(() => { reload() }, [reload])

  // Pesos de módulos
  const moduleWeights = useMemo(() => {
    const out: Record<string, number> = {}
    for (const [k, v] of Object.entries(config)) {
      if (k.startsWith('weight_')) out[k.replace('weight_', '')] = Number(v)
    }
    return out
  }, [config])
  const totalWeight = Object.values(moduleWeights).reduce((s, v) => s + v, 0)

  const disabledModules = (config.scoring_disabled_modules as string[]) || []
  const disabledMetrics = (config.scoring_disabled_metrics as string[]) || []
  const metricWeights = (config.scoring_metric_weights as Record<string, number>) || {}
  const strictness = (config.scoring_strictness as string) || 'normal'

  const setConfigKey = (k: string, v: unknown) => setConfig(prev => ({ ...prev, [k]: v }))

  const toggleModule = (id: string) => setOpenModules(prev => ({ ...prev, [id]: !prev[id] }))

  const toggleModuleEnabled = (id: string) => {
    const next = disabledModules.includes(id)
      ? disabledModules.filter(x => x !== id)
      : [...disabledModules, id]
    setConfigKey('scoring_disabled_modules', next)
  }

  const toggleMetricEnabled = (fullId: string) => {
    const next = disabledMetrics.includes(fullId)
      ? disabledMetrics.filter(x => x !== fullId)
      : [...disabledMetrics, fullId]
    setConfigKey('scoring_disabled_metrics', next)
  }

  const setMetricWeight = (fullId: string, w: number) => {
    const next = { ...metricWeights, [fullId]: w }
    setConfigKey('scoring_metric_weights', next)
  }

  const runPreview = useCallback(async () => {
    if (!previewAudit) return
    setPreviewing(true)
    try {
      const res = await previewScoring(previewAudit.id, config)
      setPreview(res)
    } catch (err: unknown) {
      const e = err as { response?: { data?: { error?: string } } }
      toast.error(e.response?.data?.error ?? t('settings.save_error'))
    }
    setPreviewing(false)
  }, [previewAudit, config, previewScoring])

  const save = async () => {
    setSaving(true)
    try {
      const res = await saveScoring(config)
      setPreview(null) // la vista previa ya no compara nada
      await recalcAll(res.pending)
      toast.success(t('settings.scoring_saved'))
    } catch (err: unknown) {
      const e = err as { response?: { data?: { error?: string } } }
      toast.error(e.response?.data?.error ?? t('settings.save_error'))
    }
    setSaving(false)
  }

  if (loading || !catalog) return <Skeleton className="h-96 rounded-2xl" />

  const moduleIds = Object.keys(catalog.modules)
  const isSumValid = Math.abs(totalWeight - 1.0) < 0.02

  return (
    <div className="space-y-6">
      <div className="flex items-start justify-between gap-4 flex-wrap">
        <div>
          <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.scoring_title')}</h1>
          <p className="text-sm text-[var(--text-secondary)] mt-1">{t('settings.scoring_subtitle')}</p>
        </div>
        <Button onClick={save} disabled={saving}>
          {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
          {t('settings.scoring_save')}
        </Button>
      </div>

      {pending > 0 && (
        <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900">
          <span>{t('settings.scoring_pending', { count: pending })}</span>
          {!saving && (
            <Button variant="outline" size="sm" onClick={() => recalcAll(pending)}>{t('settings.scoring_pending_run')}</Button>
          )}
        </div>
      )}

      {/* ── Exigencia ─────────────────────────────────────────────── */}
      <Card>
        <CardHeader><CardTitle className="text-base">{t('settings.scoring_strictness_card')}</CardTitle></CardHeader>
        <CardContent>
          <p className="mb-3 text-sm text-[var(--text-secondary)]">{t('settings.scoring_strictness_help')}</p>
          <div role="radiogroup" aria-label={t('settings.scoring_strictness_card')} className="grid gap-2 sm:grid-cols-3">
            {STRICTNESS.map(s => (
              <label
                key={s}
                className={`cursor-pointer rounded-lg border p-3 text-sm focus-within:ring-2 focus-within:ring-[var(--accent-primary)] ${strictness === s ? 'border-[var(--accent-primary)] bg-[var(--bg-secondary)]' : 'border-[var(--border-default)]'}`}
              >
                <span className="flex items-center gap-2 font-semibold">
                  <input
                    type="radio" name="strictness" value={s} checked={strictness === s}
                    onChange={() => setConfigKey('scoring_strictness', s)}
                    className="accent-[var(--accent-primary)]"
                  />
                  {t(`settings.scoring_strictness_${s}`)}
                </span>
                <span className="mt-1 block text-xs text-[var(--text-secondary)]">{t(`settings.scoring_strictness_${s}_hint`)}</span>
              </label>
            ))}
          </div>
        </CardContent>
      </Card>

      {/* ── Umbrales ───────────────────────────────────────────────── */}
      <Card>
        <CardHeader><CardTitle className="text-base">{t('settings.scoring_thresholds_card')}</CardTitle></CardHeader>
        <CardContent className="space-y-2">
          {(['excellent','good','warning'] as const).map(level => (
            <div key={level} className="flex items-center gap-3">
              <Badge variant={level === 'warning' ? 'warning' : 'success'} className="w-28 justify-center">
                {t(`settings.scoring_level_${level}`)}
              </Badge>
              <span className="text-xs text-[var(--text-secondary)]">≥</span>
              <Input
                type="number" min={0} max={100} className="w-20"
                aria-label={t('settings.scoring_threshold_aria', { level: t(`settings.scoring_level_${level}`) })}
                value={Number(config[`threshold_${level}`] ?? 0)}
                onChange={e => setConfigKey(`threshold_${level}`, parseInt(e.target.value) || 0)}
              />
            </div>
          ))}
          <div className="flex items-center gap-3 text-sm text-[var(--text-secondary)]">
            <Badge variant="destructive" className="w-28 justify-center">{t('settings.scoring_level_critical')}</Badge>
            <span>{t('settings.scoring_critical_below', { value: Number(config.threshold_warning ?? 0) })}</span>
          </div>
        </CardContent>
      </Card>

      {/* ── Pesos por módulo + include toggle ─────────────────────── */}
      <Card>
        <CardHeader><CardTitle className="text-base">{t('settings.scoring_weights_card')}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {moduleIds.map(id => {
            const weight = moduleWeights[id] ?? 0
            const enabled = !disabledModules.includes(id)
            return (
              <div key={id} className={`flex items-center gap-3 ${enabled ? '' : 'opacity-50'}`}>
                <Switch
                  checked={enabled}
                  onCheckedChange={() => toggleModuleEnabled(id)}
                  aria-label={t('settings.scoring_module_counts_aria', { name: catalog.modules[id]?.name ?? id })}
                />
                <Label htmlFor={`f-weight-${id}`} className="w-28 sm:w-40 flex items-center gap-2 text-sm">
                  <ModuleIcon id={id} className="h-4 w-4 text-[var(--text-secondary)]" />
                  {catalog.modules[id]?.name ?? id}
                </Label>
                <input id={`f-weight-${id}`}
                  type="range" min={0} max={0.5} step={0.01} disabled={!enabled}
                  aria-label={t('settings.scoring_module_weight_aria', { name: catalog.modules[id]?.name ?? id })}
                  value={weight}
                  onChange={e => setConfigKey(`weight_${id}`, parseFloat(e.target.value))}
                  className="min-w-0 flex-1 accent-[var(--accent-primary)]"
                />
                <span className="w-12 text-right text-xs font-mono text-[var(--text-secondary)]">{localNumber(weight, 2)}</span>
              </div>
            )
          })}
          <div className="pt-3 border-t border-[var(--border-default)]">
            <Badge variant={isSumValid ? 'success' : 'warning'}>
              {isSumValid
                ? t('settings.scoring_sum_ok', { total: localNumber(totalWeight, 2) })
                : t('settings.scoring_sum_bad', { total: localNumber(totalWeight, 2) })}
            </Badge>
          </div>
        </CardContent>
      </Card>

      {/* ── Por módulo: lista de métricas con toggle + peso ───────── */}
      <Card>
        <CardHeader><CardTitle className="text-base">{t('settings.scoring_metrics_card')}</CardTitle></CardHeader>
        <CardContent className="space-y-2">
          {moduleIds.map(id => {
            const mod = catalog.modules[id]
            const isOpen = openModules[id] ?? false
            const moduleDisabled = disabledMetrics.filter(x => x.startsWith(`${id}.`)).length
            return (
              <div key={id} className="border border-[var(--border-default)] rounded-lg">
                <button
                  type="button" onClick={() => toggleModule(id)} aria-expanded={isOpen}
                  className="w-full flex items-center gap-2 px-3 py-2 hover:bg-[var(--bg-secondary)] text-left"
                >
                  {isOpen ? <ChevronDown className="h-4 w-4" /> : <ChevronRight className="h-4 w-4" />}
                  <ModuleIcon id={id} className="h-4 w-4 text-[var(--text-secondary)]" />
                  <span className="font-semibold text-sm">{mod.name}</span>
                  <span className="text-xs text-[var(--text-tertiary)] ml-auto">
                    {mod.metrics.length} {t('settings.scoring_metrics_label')}
                    {moduleDisabled > 0 && (
                      <span className="ml-2 text-amber-800">· {moduleDisabled} {t('settings.scoring_metrics_disabled')}</span>
                    )}
                  </span>
                </button>
                {isOpen && (
                  <div className="border-t border-[var(--border-default)] divide-y divide-[var(--border-default)]">
                    {mod.metrics.map(m => {
                      const fullId = `${id}.${m.id}`
                      const enabled = !disabledMetrics.includes(fullId)
                      const weight = metricWeights[fullId] ?? 1.0
                      return (
                        <div key={m.id} className={`flex items-center gap-3 px-3 py-1.5 ${enabled ? '' : 'opacity-50'}`}>
                          <Switch
                            checked={enabled} onCheckedChange={() => toggleMetricEnabled(fullId)}
                            aria-label={t('settings.scoring_metric_counts_aria', { name: m.name })}
                          />
                          <div className="flex-1 min-w-0">
                            <p className="text-sm truncate">{m.name}</p>
                            <p className="text-[11px] font-mono text-[var(--text-tertiary)]">{fullId}</p>
                          </div>
                          <div className="flex items-center gap-1">
                            <span className="text-[11px] text-[var(--text-tertiary)]">{t('settings.scoring_weight_label')}</span>
                            <Input
                              type="number" min={0} max={5} step={0.1}
                              aria-label={t('settings.scoring_metric_weight_aria', { name: m.name })}
                              value={weight}
                              onChange={e => setMetricWeight(fullId, parseFloat(e.target.value) || 0)}
                              disabled={!enabled}
                              className="w-16 text-xs"
                            />
                          </div>
                        </div>
                      )
                    })}
                  </div>
                )}
              </div>
            )
          })}
        </CardContent>
      </Card>

      {/* ── Preview ───────────────────────────────────────────────── */}
      {previewAudit && (
        <Card className="border-blue-200 bg-blue-50/30">
          <CardHeader>
            <CardTitle className="text-base flex items-center gap-2">
              {t('settings.scoring_preview_card')}
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="text-xs text-[var(--text-secondary)]">
              <span className="font-semibold">{previewAudit.domain}</span>
              <span className="text-[var(--text-tertiary)] ml-2">{t('settings.scoring_preview_domain_hint')}</span>
            </div>
            <Button variant="outline" size="sm" onClick={runPreview} disabled={previewing}>
              {previewing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <RefreshCw className="h-3.5 w-3.5" />}
              {t('settings.scoring_preview_run')}
            </Button>
            {preview && (
              <div className="space-y-2">
                <div className="flex items-center gap-3 text-sm">
                  <Badge variant="secondary">{t('settings.scoring_preview_now')}: {preview.previousGlobal} ({getLevelLabel(preview.previousLevel)})</Badge>
                  {preview.newGlobal > preview.previousGlobal
                    ? <TrendingUp className="h-4 w-4 text-emerald-700" />
                    : preview.newGlobal < preview.previousGlobal
                    ? <TrendingDown className="h-4 w-4 text-red-700" />
                    : <span className="text-xs">=</span>}
                  <Badge variant={preview.newLevel === 'critical' ? 'destructive' : preview.newLevel === 'warning' ? 'warning' : 'success'}>
                    {t('settings.scoring_preview_after')}: {preview.newGlobal} ({getLevelLabel(preview.newLevel)})
                  </Badge>
                </div>
                <div className="grid grid-cols-2 lg:grid-cols-3 gap-1 text-xs">
                  {preview.moduleScores.map(m => (
                    <div key={m.id} className="flex items-center justify-between rounded border border-[var(--border-default)] px-2 py-1 bg-white">
                      <span className="text-[var(--text-secondary)]">{m.name}</span>
                      <span className={`font-mono ${m.level === 'critical' ? 'text-red-700' : m.level === 'warning' ? 'text-amber-800' : 'text-emerald-700'}`}>
                        {m.score ?? '—'}
                      </span>
                    </div>
                  ))}
                </div>
              </div>
            )}
          </CardContent>
        </Card>
      )}
    </div>
  )
}
