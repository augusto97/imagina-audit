import { useTranslation } from 'react-i18next'
import type { CruxData } from './helpers'

const CRUX_COLORS: Record<string, string> = { FAST: '#047857', AVERAGE: '#92400E', SLOW: '#B91C1C' }

/**
 * Core Web Vitals reales vía Chrome User Experience Report (ventana de 28 días).
 */
export function CruxSection({ data }: { data: CruxData }) {
  const { t } = useTranslation()
  const catLabel = data.overallCategory === 'FAST' ? t('settings.wf_crux_passed') : data.overallCategory === 'AVERAGE' ? t('settings.wf_crux_needs_improvement') : t('settings.wf_crux_poor')
  const catColor = CRUX_COLORS[data.overallCategory || ''] || '#4B5563'

  return (
    <div className="mt-8 space-y-4">
      <div className="flex items-center justify-between">
        <h2 className="text-lg font-bold text-gray-900">{t('settings.wf_crux_title')}</h2>
        <span className="text-sm font-bold px-3 py-1 rounded-full" style={{ color: catColor, backgroundColor: catColor + '15' }}>
          {catLabel}
        </span>
      </div>
      <p className="text-xs text-gray-600">{t('settings.wf_crux_hint')}</p>
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {data.metrics.map(m => {
          const val = m.percentile
          const color = CRUX_COLORS[m.category || ''] || '#4B5563'
          const fmtVal = m.label === 'CLS' ? (val !== null ? (val / 100).toFixed(2) : '—') : (val !== null ? (val < 1000 ? `${val}ms` : `${(val / 1000).toFixed(1)}s`) : '—')
          const catText = m.category === 'FAST' ? t('settings.wf_crux_good') : m.category === 'AVERAGE' ? t('settings.wf_crux_needs_improvement') : t('settings.wf_crux_poor')

          return (
            <div key={m.id} className="border border-gray-200 rounded-lg p-4">
              <div className="text-xs text-gray-600 mb-1">{m.label}</div>
              <div className="text-2xl font-bold tabular-nums" style={{ color }}>{fmtVal}</div>
              <div className="text-xs font-medium mt-1 px-2 py-0.5 rounded inline-block" style={{ color, backgroundColor: color + '15' }}>{catText}</div>
              {m.distributions.length === 3 && (
                <div className="flex h-2 rounded-full overflow-hidden mt-3">
                  <div style={{ width: `${m.distributions[0].proportion * 100}%` }} className="bg-[#0CCE6B]" title={`${t('settings.wf_crux_good')}: ${(m.distributions[0].proportion * 100).toFixed(0)}%`} />
                  <div style={{ width: `${m.distributions[1].proportion * 100}%` }} className="bg-[#FFA400]" title={`${t('settings.wf_crux_needs_improvement')}: ${(m.distributions[1].proportion * 100).toFixed(0)}%`} />
                  <div style={{ width: `${m.distributions[2].proportion * 100}%` }} className="bg-[#FF4E42]" title={`${t('settings.wf_crux_poor')}: ${(m.distributions[2].proportion * 100).toFixed(0)}%`} />
                </div>
              )}
            </div>
          )
        })}
      </div>
    </div>
  )
}
