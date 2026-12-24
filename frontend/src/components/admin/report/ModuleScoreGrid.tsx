import { memo } from 'react'
import { useTranslation } from 'react-i18next'
import { ModuleIcon } from '@/components/ModuleIcon'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { getLevelColor, getLevelLabel, getLevelTextColor } from '@/lib/utils'
import type { ModuleResult } from '@/types/audit'

/**
 * Grid de mini-gauges circulares — uno por módulo de la auditoría.
 * Reemplaza la lista vertical plana que había en ExecutiveSummary.
 *
 * Click en un gauge dispara `onModuleClick(moduleId)` — el padre
 * puede switchear al tab "Detalles" y scrollear al módulo.
 */
export const ModuleScoreGrid = memo(function ModuleScoreGrid({
  modules,
  onModuleClick,
}: {
  modules: ModuleResult[]
  onModuleClick?: (moduleId: string) => void
}) {
  const { t } = useTranslation()
  return (
    <Card>
      <CardHeader className="pb-2">
        <div className="flex items-center justify-between">
          <CardTitle className="text-base">{t('report.modules_grid_title')}</CardTitle>
          <span className="text-xs text-[var(--text-tertiary)]">
            {t('report.modules_grid_click_hint')}
          </span>
        </div>
      </CardHeader>
      <CardContent>
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
          {modules.map(m => (
            <ModuleGaugeTile key={m.id} module={m} onClick={onModuleClick} />
          ))}
        </div>
      </CardContent>
    </Card>
  )
})

function ModuleGaugeTile({
  module: m,
  onClick,
}: {
  module: ModuleResult
  onClick?: (moduleId: string) => void
}) {
  const color = getLevelColor(m.level)
  const score = m.score ?? 0
  const isClickable = Boolean(onClick)

  return (
    <button
      type="button"
      onClick={() => onClick?.(m.id)}
      disabled={!isClickable}
      className={`flex flex-col items-center gap-2 rounded-xl border border-[var(--border-default)] bg-white p-3 transition-all ${
        isClickable ? 'cursor-pointer hover:-translate-y-0.5 hover:border-[var(--border-hover)] hover:shadow-[var(--shadow-raised)]' : 'cursor-default'
      }`}
    >
      <CircularGauge score={score} color={color} label={m.score === null ? '—' : undefined} />

      <div className="flex w-full min-w-0 items-center justify-center gap-1.5">
        <ModuleIcon id={m.id} className="h-3.5 w-3.5 shrink-0 text-[var(--text-tertiary)]" />
        <span className="truncate text-[11px] font-semibold text-[var(--text-primary)]" title={m.name}>
          {m.name}
        </span>
      </div>

      <div className="text-xs font-medium" style={{ color: getLevelTextColor(m.level) }}>
        {getLevelLabel(m.level)}
      </div>
    </button>
  )
}

/**
 * Gauge circular de ~64px con progress ring coloreado por nivel.
 * Dibuja un círculo base gris + un arco progresivo (strokeDasharray)
 * que representa el porcentaje del score. El número va centrado.
 */
function CircularGauge({ score, color, label }: { score: number; color: string; label?: string }) {
  const size = 64
  const strokeWidth = 5
  const radius = (size - strokeWidth) / 2
  const circumference = 2 * Math.PI * radius
  const pct = Math.max(0, Math.min(100, score)) / 100
  const dash = circumference * pct

  return (
    <div className="relative" style={{ width: size, height: size }}>
      <svg width={size} height={size} className="-rotate-90">
        <circle
          cx={size / 2}
          cy={size / 2}
          r={radius}
          stroke="var(--border-default)"
          strokeWidth={strokeWidth}
          fill="none"
        />
        {score > 0 && <circle
          cx={size / 2}
          cy={size / 2}
          r={radius}
          stroke={color}
          strokeWidth={strokeWidth}
          strokeLinecap="round"
          strokeDasharray={`${dash} ${circumference}`}
          fill="none"
          className="transition-all duration-500 ease-out"
        />}
      </svg>
      <div className="absolute inset-0 flex items-center justify-center">
        <span className="text-base font-bold tabular-nums" style={{ color: label ? 'var(--text-tertiary)' : 'var(--text-primary)' }}>
          {label ?? score}
        </span>
      </div>
    </div>
  )
}
