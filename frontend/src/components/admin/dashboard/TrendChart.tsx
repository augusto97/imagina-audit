import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { DashboardData } from '@/types/dashboard'
import { localNumber } from '@/lib/utils'

const LEFT = 34
const RIGHT = 8
const BARS = 170
const LINE = 74

/** Ancho real del contenedor: el SVG se dibuja a tamaño natural y el texto no se deforma. */
function useWidth<T extends HTMLElement>() {
  const ref = useRef<T>(null)
  const [width, setWidth] = useState(0)
  useEffect(() => {
    if (!ref.current) return
    const ro = new ResizeObserver(([e]) => setWidth(Math.floor(e.contentRect.width)))
    ro.observe(ref.current)
    return () => ro.disconnect()
  }, [])
  return [ref, width] as const
}

/** Tope "redondo" del eje: 1, 2, 5, 10, 20, 50… */
function niceMax(v: number): number {
  const base = 10 ** Math.floor(Math.log10(Math.max(1, v)))
  return [1, 2, 4, 5, 10].map((m) => m * base).find((m) => m >= v) ?? v
}

/**
 * Los últimos 30 días en dos gráficas con el mismo calendario: cuántas
 * auditorías hubo y qué nota media sacaron. Separadas porque dos medidas con
 * escalas distintas en un solo plano se leen mal.
 */
export function TrendChart({ data }: { data: DashboardData['trend30d'] }) {
  const { t, i18n } = useTranslation()
  const [ref, width] = useWidth<HTMLDivElement>()
  const [hover, setHover] = useState<number | null>(null)

  const day = (iso: string) => new Date(`${iso}T00:00:00`).toLocaleDateString(i18n.language, { day: 'numeric', month: 'short' })
  const total = data.reduce((sum, d) => sum + d.count, 0)
  const max = niceMax(Math.max(...data.map((d) => d.count), 1))
  const slot = Math.max(1, (width - LEFT - RIGHT) / data.length)
  const bar = Math.min(18, slot * 0.62)
  const x = (i: number) => LEFT + slot * (i + 0.5)
  const y = (v: number) => 8 + (1 - v / max) * (BARS - 8)
  const s = (v: number) => 8 + (1 - v / 100) * (LINE - 16)
  const every = Math.max(1, Math.ceil(56 / slot))
  const scored = data.map((d, i) => ({ i, v: d.avgScore })).filter((p): p is { i: number; v: number } => p.v !== null)
  const path = scored.map((p) => `${x(p.i)},${s(p.v)}`).join(' ')
  const h = hover === null ? null : data[hover]

  return (
    <Card className="h-full">
      <CardHeader>
        <CardTitle className="text-base">{t('dashboard.section_trend')}</CardTitle>
      </CardHeader>
      <CardContent>
        {total === 0 ? (
          <p className="py-16 text-center text-sm text-[var(--text-secondary)]">{t('dashboard.section_trend_empty')}</p>
        ) : (
          <div ref={ref} className="relative" onMouseLeave={() => setHover(null)}
            onMouseMove={(e) => {
              const i = Math.floor((e.clientX - e.currentTarget.getBoundingClientRect().left - LEFT) / slot)
              setHover(i >= 0 && i < data.length ? i : null)
            }}>
            {width > 0 && (
              <>
                <p className="mb-1 text-xs text-[var(--text-secondary)]">{t('dashboard.trend_legend_count')}</p>
                <svg width={width} height={BARS + 22} role="img" aria-label={`${t('dashboard.trend_legend_count')}: ${data.filter((d) => d.count).map((d) => `${day(d.date)} ${d.count}`).join(', ')}`}>
                  {[0, max / 2, max].filter(Number.isInteger).map((v) => (
                    <g key={v}>
                      <line x1={LEFT} x2={width - RIGHT} y1={y(v)} y2={y(v)} stroke="var(--border-default)" />
                      <text x={LEFT - 8} y={y(v) + 4} textAnchor="end" fontSize="11" fill="var(--text-tertiary)">{v}</text>
                    </g>
                  ))}
                  {hover !== null && <rect x={x(hover) - slot / 2} y={0} width={slot} height={BARS} rx={4} fill="var(--bg-tertiary)" />}
                  {data.map((d, i) => {
                    if (!d.count) return null
                    const top = y(d.count)
                    const r = Math.min(4, bar / 2, BARS - top)
                    return <path key={d.date} fill="var(--accent-primary)"
                      d={`M${x(i) - bar / 2},${BARS} V${top + r} q0,${-r} ${r},${-r} h${bar - 2 * r} q${r},0 ${r},${r} V${BARS} Z`} />
                  })}
                  {data.map((d, i) => (data.length - 1 - i) % every === 0 && (
                    <text key={d.date} x={x(i)} y={BARS + 17} textAnchor={i === data.length - 1 ? 'end' : 'middle'} dx={i === data.length - 1 ? slot / 2 : 0} fontSize="11" fill="var(--text-tertiary)">{day(d.date)}</text>
                  ))}
                </svg>

                <p className="mb-1 mt-4 text-xs text-[var(--text-secondary)]">{t('dashboard.trend_legend_score')}</p>
                <svg width={width} height={LINE} role="img" aria-label={`${t('dashboard.trend_legend_score')}: ${scored.map((p) => `${day(data[p.i].date)} ${localNumber(p.v, 1)}`).join(', ')}`}>
                  {[0, 100].map((v) => (
                    <g key={v}>
                      <line x1={LEFT} x2={width - RIGHT} y1={s(v)} y2={s(v)} stroke="var(--border-default)" />
                      <text x={LEFT - 8} y={s(v) + 4} textAnchor="end" fontSize="11" fill="var(--text-tertiary)">{v}</text>
                    </g>
                  ))}
                  {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={0} y2={LINE} stroke="var(--border-hover)" />}
                  {scored.length > 1 && <polyline points={path} fill="none" stroke="var(--text-secondary)" strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" />}
                  {scored.filter((p, k) => p.i === hover || k === scored.length - 1).map((p) => (
                    <circle key={p.i} cx={x(p.i)} cy={s(p.v)} r="4.5" fill="var(--text-secondary)" stroke="#fff" strokeWidth="2" />
                  ))}
                </svg>
              </>
            )}
            {h && hover !== null && (
              <div className="pointer-events-none absolute top-6 z-10 w-40 rounded-xl border border-[var(--border-card)] bg-white px-3 py-2.5 text-xs shadow-[var(--shadow-raised)]"
                style={{ left: Math.min(Math.max(0, x(hover) - 80), width - 160) }}>
                <p className="font-semibold text-[var(--text-primary)]">{day(h.date)}</p>
                <p className="mt-1.5 flex justify-between text-[var(--text-secondary)]">{t('dashboard.trend_audits_label')}<b className="tabular-nums text-[var(--text-primary)]">{h.count}</b></p>
                <p className="mt-1 flex justify-between text-[var(--text-secondary)]">{t('dashboard.trend_avg_score_label')}<b className="tabular-nums text-[var(--text-primary)]">{h.avgScore === null ? '—' : localNumber(h.avgScore, 1)}</b></p>
              </div>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  )
}
