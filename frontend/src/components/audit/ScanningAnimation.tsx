import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Check, Loader2, AlertCircle, Users } from 'lucide-react'
import { useNavigate } from 'react-router-dom'
import { useAuditStore } from '@/store/auditStore'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

/** IDs de steps que muestra la UI (coincide con backend/lib/AuditProgress.php). */
const STEP_IDS = ['fetch', 'wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health', 'techstack', 'compile'] as const

const RING = { size: 148, stroke: 8 }
const RADIUS = (RING.size - RING.stroke) / 2
const LENGTH = 2 * Math.PI * RADIUS

function Screen({ children }: { children: React.ReactNode }) {
  return (
    <main className="hero-gradient flex min-h-screen flex-col items-center justify-center px-4 py-10">
      <div className="animate-reveal w-full max-w-lg">{children}</div>
    </main>
  )
}

export default function ScanningAnimation() {
  const { t } = useTranslation()
  const { status, error, request, progress, reset } = useAuditStore()
  const navigate = useNavigate()
  const [elapsedSec, setElapsedSec] = useState(0)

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
      <Screen>
        <div className="surface px-6 py-10 text-center">
          <span className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-red-50 text-red-700">
            <AlertCircle className="h-7 w-7" strokeWidth={1.75} aria-hidden="true" />
          </span>
          <h1 className="mt-5 text-xl font-bold text-[var(--text-primary)]">{t('public.scan_error_title')}</h1>
          <p role="alert" className="mt-2 text-sm text-[var(--text-secondary)]">{error}</p>
          <p className="mt-4 whitespace-pre-line text-xs text-[var(--text-tertiary)]">{t('public.scan_error_hint')}</p>
          <Button onClick={() => { reset(); navigate('/') }} className="mt-6">{t('public.scan_error_back')}</Button>
        </div>
      </Screen>
    )
  }

  const domain = (request?.url ?? '').replace(/^https?:\/\//i, '').split(/[/?#]/)[0]

  // En cola: el análisis aún no arrancó
  if (progress?.status === 'queued') {
    const position = progress.position ?? 0
    const total = progress.totalInQueue ?? 0
    // Estimación heurística: 45s por análisis pendiente, dividido por los que
    // corren a la vez (3 por defecto en el backend)
    const wait = Math.max(0, Math.ceil((position - 1) * 45 / 3))
    const waitLabel = wait < 60
      ? t('public.scan_queue_wait_seconds', { count: wait })
      : t('public.scan_queue_wait_minutes', { count: Math.ceil(wait / 60) })

    return (
      <Screen>
        <div className="mb-6 text-center">
          <p className="text-sm text-[var(--text-secondary)]">{t('public.scan_queue_waiting')}</p>
          <h1 className="mt-1 break-words text-3xl font-bold text-[var(--text-primary)]">{domain}</h1>
        </div>
        <div className="surface px-6 py-9 text-center">
          <span className="icon-tile mx-auto h-14 w-14 rounded-2xl"><Users className="h-7 w-7" strokeWidth={1.5} aria-hidden="true" /></span>
          <h2 className="mt-5 text-xl font-bold text-[var(--text-primary)]">{t('public.scan_queue_title')}</h2>
          <p className="mt-3 text-sm text-[var(--text-secondary)]" dangerouslySetInnerHTML={{ __html: t('public.scan_queue_position', { total, position }) }} />
          <p className="mt-2 text-sm text-[var(--text-secondary)]" dangerouslySetInnerHTML={{ __html: t('public.scan_queue_wait', { label: waitLabel }) }} />
          <p className="mt-6 flex items-center justify-center gap-2 text-xs text-[var(--text-secondary)]">
            <Loader2 className="h-4 w-4 animate-spin" strokeWidth={1.75} aria-hidden="true" />{t('public.scan_queue_auto_start')}
          </p>
        </div>
        <p className="mt-4 text-center text-xs text-[var(--text-secondary)]">{t('public.scan_queue_keep_open')}</p>
      </Screen>
    )
  }

  const percent = Math.min(100, Math.max(0, progress?.progress ?? 5))
  const current = progress?.currentStep ? STEP_IDS.indexOf(progress.currentStep as (typeof STEP_IDS)[number]) : -1

  return (
    <Screen>
      <div className="flex flex-col items-center text-center">
        <div className="relative" style={{ width: RING.size, height: RING.size }}
          role="progressbar" aria-label={t('public.scan_progress')} aria-valuemin={0} aria-valuemax={100} aria-valuenow={percent}>
          <svg width={RING.size} height={RING.size} className="-rotate-90" aria-hidden="true">
            <circle cx={RING.size / 2} cy={RING.size / 2} r={RADIUS} fill="#fff" stroke="rgb(15 23 42 / 0.08)" strokeWidth={RING.stroke} />
            <circle cx={RING.size / 2} cy={RING.size / 2} r={RADIUS} fill="none" stroke="var(--accent-primary)" strokeWidth={RING.stroke} strokeLinecap="round"
              strokeDasharray={LENGTH} strokeDashoffset={LENGTH * (1 - percent / 100)} className="transition-[stroke-dashoffset] duration-700 ease-out" />
          </svg>
          <span className="absolute inset-0 flex items-center justify-center text-4xl font-bold tracking-tight tabular-nums text-[var(--text-primary)]">
            {percent}<span className="ml-0.5 text-lg font-semibold text-[var(--text-tertiary)]">%</span>
          </span>
        </div>
        <p className="mt-6 text-sm text-[var(--text-secondary)]">{t('public.scan_label')}</p>
        <h1 className="mt-0.5 max-w-full break-words text-3xl font-bold text-[var(--text-primary)]">{domain}</h1>
        <p className="mt-2 min-h-5 text-sm text-[var(--text-secondary)]" aria-live="polite">{progress?.currentLabel ?? t('public.scan_starting')}</p>
      </div>

      <ol className="surface mt-8 grid gap-x-6 gap-y-0.5 p-4 sm:grid-cols-2 sm:p-5">
        {STEP_IDS.map((id, i) => {
          const state = current === -1 || i > current ? 'pending' : i < current ? 'done' : 'scanning'
          return (
            <li key={id} className="flex items-center gap-3 py-1.5">
              <span aria-hidden="true" className={cn('flex h-5 w-5 shrink-0 items-center justify-center rounded-full transition-colors duration-300',
                state === 'done' && 'bg-emerald-700 text-white', state === 'scanning' && 'text-[var(--accent-strong)]', state === 'pending' && 'ring-1 ring-inset ring-[var(--border-hover)]')}>
                {state === 'done' && <Check className="h-3 w-3" strokeWidth={3} />}
                {state === 'scanning' && <Loader2 className="h-5 w-5 animate-spin" strokeWidth={2} />}
              </span>
              <span className={cn('text-sm', state === 'scanning' ? 'font-semibold text-[var(--text-primary)]' : state === 'done' ? 'text-[var(--text-secondary)]' : 'text-[var(--text-tertiary)]')}>
                {t(`public.scan_step_${id}`)}
              </span>
            </li>
          )
        })}
      </ol>
      <p className="mt-4 text-center text-xs tabular-nums text-[var(--text-secondary)]">{elapsedSec > 0 ? t('public.scan_elapsed', { sec: elapsedSec }) : '\u00a0'}</p>
    </Screen>
  )
}
