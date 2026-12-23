import { describe, expect, it } from 'vitest'
import { brandPalette, contrast, parseHex } from './brandColor'

const white = parseHex('#fff')!
const gray = parseHex('#F1F5F9')!

describe('brandPalette', () => {
  it.each(['#0CC0DF', '#3B82F6', '#FFD166', '#EF4444', '#000000', '#FFFFFF', '#22C55E', '#7C3AED'])(
    'el texto y los botones de %s se leen (4,5:1)',
    (hex) => {
      const p = brandPalette(hex)!
      expect(contrast(parseHex(p.strong)!, white)).toBeGreaterThanOrEqual(4.5)
      expect(contrast(parseHex(p.strong)!, gray)).toBeGreaterThanOrEqual(4.5)
      expect(contrast(parseHex(p.solid)!, parseHex(p.on)!)).toBeGreaterThanOrEqual(4.5)
      expect(contrast(parseHex(p.solidHover)!, parseHex(p.on)!)).toBeGreaterThanOrEqual(4.5)
    },
  )

  it('conserva el color cuando es claro', () => {
    expect(brandPalette('#0CC0DF')!.solid).toBe('#0cc0df')
  })

  it('ignora colores inválidos', () => {
    expect(brandPalette('azul')).toBeNull()
  })
})
