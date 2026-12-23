import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { CheckCircle, Loader2, Clock, AlertCircle, Users } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useAuditStore } from '@/store/auditStore'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Progress } from '@/components/ui/progress'

/** IDs de steps que muestra la UI (coincide con backend/lib/AuditProgress.php). */
const DISPLAY_STEP_IDS = ['fetch', 'wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health', 'techstack', 'compile'] as const

type StepState = 'pending' | 'scanning' | 'done'

function stepStateFor(stepId: string, currentStep: string | undefined, allSteps: string[]): StepState {
  if (!currentStep) return 'pending'
  const currentIdx = allSteps.indexOf(currentStep)
  const thisIdx = allSteps.indexOf(stepId)
  if (currentIdx === -1 || thisIdx === -1) return 'pending'
  if (thisIdx < currentIdx) return 'done'
  if (thisIdx === currentIdx) return 'scanning'
  return 'pending'
}

export default function ScanningAnimation() {
  const { t } = useTranslation()
  const { status, error, request, progress, reset } = useAuditStore()
  const navigate = useNavigate()
  const [elapsedSec, setElapsedSec] = useState(0)

  const DISPLAY_STEPS = DISPLAY_STEP_IDS.map(id => ({ id, label: t(`public.scan_step_${id}`) }))

  useEffect(() => {
    if (status !== 'scanning') return
    const startedAt = progress?.startedAt ? progress.startedAt * 1000 : Date.now()
    const timer = setInterval(() => {
      setElapsedSec(Math.max(0, Math.floor((Date.now() - startedAt) / 1000)))
    }, 1000)
    return () => clearInterval(timer)
  }, [status, progress?.startedAt])

  if (status === 'error') {
    return (
      <main className="relative flex min-h-screen flex-col items-center justify-center bg-[var(--bg-secondary)] px-4 py-8">
        <div className="animate-reveal">
          <Card className="w-full max-w-md text-center">
            <CardContent className="pt-8 pb-8">
              <AlertCircle className="mx-auto h-12 w-12 text-[var(--color-critical)]" strokeWidth={1.5} />
              <h1 className="mt-4 text-lg font-semibold text-[var(--text-primary)]">{t('public.scan_error_title')}</h1>
              <p role="alert" className="mt-2 text-sm text-[var(--text-secondary)]">{error}</p>
              <p className="mt-4 text-xs text-[var(--text-tertiary)] whitespace-pre-line">
                {t('public.scan_error_hint')}
              </p>
              <Button onClick={() => { reset(); navigate('/') }} className="mt-6">{t('public.scan_error_back')}</Button>
            </CardContent>
          </Card>
        </div>
      </main>
    )
  }

  const domain = (request?.url ?? '').replace(/^https?:\/\//i, '').split(/[/?#]/)[0]

  // Pantalla de cola: el audit aún no arrancó
  if (progress?.status === 'queued') {
    const position = progress.position ?? 0
    const total = progress.totalInQueue ?? 0
    // Estimación heurística: 45s por audit que falta procesar, dividido por
    // slots concurrentes (asumimos 3 como default del backend)
    const estimatedWaitSec = Math.max(0, Math.ceil((position - 1) * 45 / 3))
    const waitLabel = estimatedWaitSec < 60
      ? t('public.scan_queue_wait_seconds', { count: estimatedWaitSec })
      : t('public.scan_queue_wait_minutes', { count: Math.ceil(estimatedWaitSec / 60) })

    return (
      <main className="relative flex min-h-screen flex-col items-center justify-center bg-[var(--bg-secondary)] px-4 py-8">
        <div className="animate-reveal relative z-10 w-full max-w-md">
          <div className="mb-8 text-center">
            <p className="text-sm text-[var(--text-tertiary)]">{t('public.scan_queue_waiting')}</p>
            <h1 className="mt-1 break-words text-2xl font-bold text-[var(--text-primary)]">{domain}</h1>
          </div>

          <Card>
            <CardContent className="py-8 px-6 text-center">
              <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-[var(--accent-primary)]/10">
                <Users className="h-8 w-8 text-[var(--accent-strong)]" strokeWidth={1.5} />
              </div>
              <h2 className="text-xl font-bold text-[var(--text-primary)]">
                {t('public.scan_queue_title')}
              </h2>
              <p className="mt-3 text-sm text-[var(--text-secondary)]" dangerouslySetInnerHTML={{ __html: t('public.scan_queue_position', { total, position }) }} />
              <p className="mt-2 text-sm text-[var(--text-secondary)]" dangerouslySetInnerHTML={{ __html: t('public.scan_queue_wait', { label: waitLabel }) }} />
              <div className="mt-6">
                <Loader2 className="mx-auto h-5 w-5 animate-spin text-[var(--text-tertiary)]" strokeWidth={1.5} />
                <p className="mt-2 text-xs text-[var(--text-tertiary)]">
                  {t('public.scan_queue_auto_start')}
                </p>
              </div>
            </CardContent>
          </Card>

          <p className="mt-4 text-center text-xs text-[var(--text-tertiary)]">
            {t('public.scan_queue_keep_open')}
          </p>
        </div>
      </main>
    )
  }

  // Pantalla de ejecución: audit corriendo con progreso real
  const displayProgress = progress?.progress ?? 5
  const currentLabel = progress?.currentLabel ?? t('public.scan_starting')
  const allStepIds = DISPLAY_STEPS.map(s => s.id)

  return (
    <main className="relative flex min-h-screen flex-col items-center justify-center bg-[var(--bg-secondary)] px-4 py-8">
      {/* Grid animado de fondo */}
      <div className="absolute inset-0 overflow-hidden opacity-[0.03]">
        <div
          className="animate-grid-move absolute inset-0"
          style={{
            backgroundImage: 'linear-gradient(var(--accent-primary) 1px, transparent 1px), linear-gradient(90deg, var(--accent-primary) 1px, transparent 1px)',
            backgroundSize: '40px 40px',
          }}
        />
      </div>

      <div className="animate-reveal relative z-10 w-full max-w-md">
        <div className="mb-8 text-center">
          <p className="text-sm text-[var(--text-tertiary)]">{t('public.scan_label')}</p>
          <h1 className="mt-1 break-words text-2xl font-bold text-[var(--text-primary)]">{domain}</h1>
          {elapsedSec > 0 && (
            <p className="mt-1 text-xs text-[var(--text-tertiary)] tabular-nums">
              {t('public.scan_elapsed', { sec: elapsedSec })}
            </p>
          )}
        </div>

        <div className="mb-8">
          <div className="mb-2 flex items-center justify-between text-xs text-[var(--text-tertiary)]">
            <span>{t('public.scan_progress')}</span>
            <span className="font-medium tabular-nums">{displayProgress}%</span>
          </div>
          <Progress value={displayProgress} className="h-2" aria-label={t('public.scan_progress')} />
        </div>

        <Card>
          <CardContent className="py-4 px-4">
            <div className="space-y-0">
              {DISPLAY_STEPS.map((step) => {
                const state = stepStateFor(step.id, progress?.currentStep, allStepIds)
                return (
                  <div key={step.id} className="flex items-center gap-3 py-2">
                    {state === 'done' && <CheckCircle className="h-4 w-4 shrink-0 text-emerald-700" strokeWidth={2} />}
                    {state === 'scanning' && <Loader2 className="h-4 w-4 shrink-0 animate-spin text-[var(--accent-strong)]" strokeWidth={2} />}
                    {state === 'pending' && <Clock className="h-4 w-4 shrink-0 text-[var(--text-tertiary)]" strokeWidth={1.5} />}
                    <span className={`text-sm ${state === 'done' ? 'text-[var(--text-secondary)]' : state === 'scanning' ? 'text-[var(--text-primary)] font-medium' : 'text-[var(--text-tertiary)]'}`}>
                      {step.label}
                    </span>
                  </div>
                )
              })}
            </div>
          </CardContent>
        </Card>

        <p className="mt-4 text-center text-sm text-[var(--text-secondary)]" aria-live="polite">
          {currentLabel}
        </p>
      </div>
    </main>
  )
}
