import { describe, expect, it } from 'vitest'
import { formatTime, timeScale, type NetworkRequest } from './helpers'
import { buildMilestones } from './WaterfallView'

const req = (startTime: number, endTime: number) => ({ url: 'https://a.co/x.js', startTime, endTime }) as NetworkRequest

describe('timeScale', () => {
  it('cubre toda la carga', () => {
    const s = timeScale([req(0, 100), req(50, 900)])
    expect(s.end).toBe(900)
    expect(s.max).toBeGreaterThan(900)
    expect(s.ticks[0]).toBe(0)
    expect(s.ticks.length).toBeLessThanOrEqual(8)
  })
  it('una petición muy tardía no aplasta al resto', () => {
    const s = timeScale([...Array.from({ length: 30 }, (_, i) => req(i * 10, 500 + i * 10)), req(29000, 30000)])
    expect(s.end).toBe(30000)
    expect(s.max).toBeLessThan(1500)
  })
  it('sin peticiones no falla', () => expect(timeScale([]).ticks).toEqual([]))
})

describe('buildMilestones', () => {
  it('prefiere los tiempos observados a los simulados', () => {
    expect(buildMilestones({ lcp: 6000 }, { lcp: 1200, fcp: null }).map(m => [m.label, m.time])).toEqual([['LCP', 1200]])
  })
  it('sin observados usa los de la nota, en orden', () => {
    expect(buildMilestones({ lcp: 6000, fcp: 2000 }, null).map(m => m.label)).toEqual(['FCP', 'LCP'])
  })
})

it('formatTime usa el separador del idioma', () => {
  expect(formatTime(850, 'es')).toBe('850 ms')
  expect(formatTime(2300, 'es')).toBe('2,3 s')
  expect(formatTime(2300, 'en')).toBe('2.3 s')
})
