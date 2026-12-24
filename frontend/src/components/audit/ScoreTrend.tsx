/**
 * Evolución de la nota en SVG propio. La librería de gráficos pesa ~100 KB y
 * en el informe público solo hacía falta para esta línea.
 */
export default function ScoreTrend({ points, color, label }: {
  points: { date: string; score: number }[]
  color: string
  label: string
}) {
  const W = 640
  const H = 180
  const left = 30
  const right = 24
  const top = 22
  const bottom = 24
  const x = (i: number) => left + (points.length < 2 ? 0 : (i * (W - left - right)) / (points.length - 1))
  const y = (v: number) => top + ((100 - v) * (H - top - bottom)) / 100
  // Con muchas fechas solo se rotulan las que caben, siempre la última.
  const step = Math.ceil(points.length / 7)
  const labelled = (i: number) => (points.length - 1 - i) % step === 0

  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="h-auto w-full" role="img"
      aria-label={`${label}: ${points.map((p) => `${p.date} ${p.score}`).join(', ')}`}>
      {[0, 50, 100].map((v) => (
        <g key={v}>
          <line x1={left} x2={W - right} y1={y(v)} y2={y(v)} stroke="var(--border-default)" />
          <text x={left - 8} y={y(v) + 4} textAnchor="end" fontSize="11" fill="var(--text-tertiary)">{v}</text>
        </g>
      ))}
      <defs>
        <linearGradient id="relleno-historial" x1="0" x2="0" y1="0" y2="1">
          <stop offset="0" stopColor={color} stopOpacity="0.2" /><stop offset="1" stopColor={color} stopOpacity="0" />
        </linearGradient>
      </defs>
      <polygon fill="url(#relleno-historial)"
        points={`${x(0)},${y(0)} ${points.map((p, i) => `${x(i)},${y(p.score)}`).join(' ')} ${x(points.length - 1)},${y(0)}`} />
      <polyline fill="none" stroke={color} strokeWidth="2.5" strokeLinejoin="round" strokeLinecap="round"
        points={points.map((p, i) => `${x(i)},${y(p.score)}`).join(' ')} />
      {points.map((p, i) => (
        <g key={i}>
          <circle cx={x(i)} cy={y(p.score)} r="4" fill="white" stroke={color} strokeWidth="2"><title>{`${p.date}: ${p.score}`}</title></circle>
          {labelled(i) && (
            <>
              <text x={x(i)} y={y(p.score) - 10} textAnchor="middle" fontSize="12" fontWeight="600" fill="var(--text-primary)">{p.score}</text>
              <text x={x(i)} y={H - 6} textAnchor="middle" fontSize="11" fill="var(--text-secondary)">{p.date}</text>
            </>
          )}
        </g>
      ))}
    </svg>
  )
}
