import { useTranslation } from 'react-i18next'
import { getLevelColor, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import type { SemaphoreLevel } from '@/types/audit'

interface ScoreGaugeProps {
  /** null = no se pudo medir */
  score: number | null
  level: SemaphoreLevel
  size?: 'sm' | 'md' | 'lg'
  showLabel?: boolean
}

const DIMENSIONS = {
  sm: { size: 64, stroke: 5, font: 'text-lg', label: 'text-xs' },
  md: { size: 132, stroke: 8, font: 'text-3xl', label: 'text-sm' },
  lg: { size: 188, stroke: 12, font: 'text-[3.4rem]', label: 'text-base' },
}

/** Aro con la nota. El arco se dibuja con una animación CSS (index.css). */
export default function ScoreGauge({ score, level, size = 'md', showLabel = true }: ScoreGaugeProps) {
  const { t } = useTranslation()
  const d = DIMENSIONS[size]
  const radius = (d.size - d.stroke) / 2
  const circumference = 2 * Math.PI * radius
  const label = score === null ? t('public.not_measured') : getLevelLabel(level)
  const color = score === null ? 'var(--color-info)' : getLevelColor(level)
  const textColor = score === null ? 'var(--color-info-text)' : getLevelTextColor(level)

  return (
    <div
      className="flex flex-col items-center gap-1"
      role="img"
      aria-label={score === null ? label : t('public.gauge_label', { score, level: label })}
    >
      <div className="relative" style={{ width: d.size, height: d.size }} aria-hidden="true">
        <svg width={d.size} height={d.size} className="-rotate-90">
          <circle cx={d.size / 2} cy={d.size / 2} r={radius} fill="none" stroke="color-mix(in srgb, var(--text-primary) 7%, transparent)" strokeWidth={d.stroke} />
          {score !== null && score > 0 && (
            <circle
              className="gauge-arc"
              cx={d.size / 2} cy={d.size / 2} r={radius} fill="none"
              stroke={color} strokeWidth={d.stroke} strokeLinecap="round"
              strokeDasharray={circumference}
              strokeDashoffset={circumference * (1 - score / 100)}
              style={{ '--gauge-length': circumference } as React.CSSProperties}
            />
          )}
        </svg>
        <div className="absolute inset-0 flex flex-col items-center justify-center leading-none">
          <span className={`font-bold tracking-tight tabular-nums ${d.font}`} style={{ color: textColor }}>{score ?? '—'}</span>
          {size !== 'sm' && score !== null && <span className="mt-1 text-xs text-[var(--text-tertiary)]">/100</span>}
        </div>
      </div>
      {showLabel && (
        <span className={`font-semibold ${d.label}`} style={{ color: textColor }} aria-hidden="true">{label}</span>
      )}
    </div>
  )
}
