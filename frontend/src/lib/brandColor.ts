/**
 * Colores derivados del color de marca que elige el admin.
 *
 * El color se respeta tal cual en adornos; para texto y botones se ajusta lo
 * justo hasta el contraste mínimo de 4,5:1 (WCAG AA), porque el admin puede
 * elegir cualquier color y un botón cian con letra blanca no se lee.
 */
type Rgb = [number, number, number]

const DARK: Rgb = [15, 23, 42] // --text-primary
const WHITE: Rgb = [255, 255, 255]
const MIN = 4.5

export function parseHex(hex: string): Rgb | null {
  const m = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(hex.trim())
  if (!m) return null
  const h = m[1].length === 3 ? m[1].replace(/./g, '$&$&') : m[1]
  return [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16)) as Rgb
}

const toHex = (c: Rgb) => '#' + c.map(v => Math.round(v).toString(16).padStart(2, '0')).join('')

function luminance(c: Rgb): number {
  const [r, g, b] = c.map(v => {
    const s = v / 255
    return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4
  })
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function contrast(a: Rgb, b: Rgb): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x)
  return (hi + 0.05) / (lo + 0.05)
}

/** Oscurece hasta alcanzar el contraste pedido contra el fondo. */
function darkenUntil(c: Rgb, against: Rgb, target: number): Rgb {
  let out = c
  for (let i = 0; i < 60 && contrast(out, against) < target; i++) {
    out = out.map(v => v * 0.96) as Rgb
  }
  return out
}

export interface BrandPalette {
  /** Texto e iconos de marca sobre fondo claro. */
  strong: string
  /** Fondo de botones. */
  solid: string
  solidHover: string
  /** Texto sobre `solid`. */
  on: string
}

export function brandPalette(hex: string): BrandPalette | null {
  const base = parseHex(hex)
  if (!base) return null
  // Margen extra: el texto también va sobre grises muy claros (#F1F5F9).
  const strong = darkenUntil(base, WHITE, 5.2)
  // Colores medios (azul, rojo): un toque más oscuros y letra blanca.
  // Colores claros (cian, amarillo): el color intacto y letra oscura.
  const whiteText = contrast(base, WHITE) >= 3
  const solid = whiteText ? darkenUntil(base, WHITE, MIN + 0.1) : base
  const solidHover = whiteText
    ? darkenUntil(solid, WHITE, contrast(solid, WHITE) + 0.9)
    : (base.map(v => v + (255 - v) * 0.18) as Rgb)
  return { strong: toHex(strong), solid: toHex(solid), solidHover: toHex(solidHover), on: toHex(whiteText ? WHITE : DARK) }
}

export function applyBrandColor(hex: string, root: HTMLElement = document.documentElement): void {
  const p = brandPalette(hex)
  if (!p) return
  root.style.setProperty('--accent-primary', hex)
  root.style.setProperty('--accent-hover', p.strong)
  root.style.setProperty('--accent-strong', p.strong)
  root.style.setProperty('--accent-solid', p.solid)
  root.style.setProperty('--accent-solid-hover', p.solidHover)
  root.style.setProperty('--accent-on', p.on)
}
