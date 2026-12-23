import { jsPDF } from 'jspdf'
import { brandPalette, parseHex } from '@/lib/brandColor'
import type { SemaphoreLevel } from '@/types/audit'

export type Rgb = [number, number, number]

export const INK: Rgb = [15, 23, 42]
export const TEXT: Rgb = [51, 65, 85]
export const MUTED: Rgb = [91, 107, 130]
export const LINE: Rgb = [226, 232, 240]
export const SOFT: Rgb = [246, 248, 251]

const LEVELS: Record<string, { fill: Rgb; text: Rgb }> = {
  critical: { fill: [220, 38, 38], text: [185, 28, 28] },
  warning: { fill: [217, 119, 6], text: [146, 64, 14] },
  good: { fill: [16, 185, 129], text: [4, 120, 87] },
  excellent: { fill: [5, 150, 105], text: [6, 95, 70] },
}
const NEUTRAL = { fill: [100, 116, 139] as Rgb, text: [71, 85, 105] as Rgb }
export const levelColors = (level: string) => LEVELS[level] ?? NEUTRAL

// Las fuentes estándar del PDF solo traen el juego de caracteres occidental.
const WIN_ANSI = /[\x20-\x7E\xA0-\xFF€‚ƒ„…†‡ˆ‰Š‹ŒŽ‘’“”•–—˜™š›œžŸ]/
const SUBS: Record<string, string> = { '→': '›', '←': '‹', '≥': '>=', '≤': '<=', '✓': '•', '✅': '•', '−': '-', '\u202f': ' ', '\u2009': ' ', '\t': ' ' }

export function clean(text: unknown): string {
  return [...String(text ?? '')].map(ch => {
    if (WIN_ANSI.test(ch)) return ch
    if (SUBS[ch] !== undefined) return SUBS[ch]
    if (/\s/.test(ch)) return ' '
    // "ł" → "l", "ş" → "s"; emojis y lo que no tenga equivalente se omite.
    const base = ch.normalize('NFD')[0]
    return base !== ch && WIN_ANSI.test(base) ? base : ''
  }).join('').replace(/ {2,}/g, ' ').trim()
}

/** false si el texto está en un alfabeto que el PDF no puede escribir. */
export function canEncode(sample: string): boolean {
  const letters = [...sample].filter(ch => /\p{L}/u.test(ch))
  return letters.length === 0 || letters.filter(ch => clean(ch) !== '').length / letters.length > 0.9
}

interface TextOpts {
  size?: number
  bold?: boolean
  color?: Rgb
  x?: number
  width?: number
  maxLines?: number
  align?: 'left' | 'right' | 'center'
}

/** Documento A4 con cursor vertical: nada se dibuja encima de otra cosa. */
export class PdfDoc {
  readonly pdf = new jsPDF({ unit: 'mm', format: 'a4', compress: true })
  readonly W = 210
  readonly H = 297
  readonly M = 16
  readonly CW = 210 - 32
  readonly accent: Rgb
  readonly accentText: Rgb
  readonly onAccent: Rgb
  y = 16

  constructor(brand: string) {
    const p = brandPalette(brand) ?? brandPalette('#3B82F6')!
    this.accent = parseHex(p.solid)!
    this.accentText = parseHex(p.strong)!
    this.onAccent = parseHex(p.on)!
  }

  /** Alto en mm que ocupa una línea del tamaño dado (en puntos). */
  lineHeight(size: number) { return size * 0.3528 * 1.35 }

  private font(size: number, bold = false, color: Rgb = TEXT) {
    this.pdf.setFont('helvetica', bold ? 'bold' : 'normal')
    this.pdf.setFontSize(size)
    this.pdf.setTextColor(...color)
  }

  lines(text: string, width: number, size: number, bold = false, maxLines = Infinity): string[] {
    this.font(size, bold)
    const all = this.pdf.splitTextToSize(clean(text), width) as string[]
    if (all.length <= maxLines) return all
    const cut = all.slice(0, maxLines)
    // Corta en palabra completa y lo indica.
    let last = cut[maxLines - 1].trimEnd()
    while (last && this.pdf.getTextWidth(last + '…') > width) last = last.replace(/\s*\S+$/, '')
    cut[maxLines - 1] = last.replace(/[.,;:]$/, '') + '…'
    return cut
  }

  /** Escribe en (x, y) sin mover el cursor. Devuelve el alto usado. */
  put(text: string, x: number, y: number, o: TextOpts = {}): number {
    const size = o.size ?? 9.5
    const ls = this.lines(text, o.width ?? this.CW, size, o.bold, o.maxLines)
    this.font(size, o.bold, o.color)
    const lh = this.lineHeight(size)
    ls.forEach((l, i) => this.pdf.text(l, x, y + size * 0.3528 * 0.95 + i * lh, { align: o.align ?? 'left' }))
    return ls.length * lh
  }

  /** Escribe en el cursor y lo baja. */
  text(text: string, o: TextOpts & { gap?: number } = {}) {
    if (!clean(text)) return
    const size = o.size ?? 9.5
    const h = this.lines(text, o.width ?? this.CW, size, o.bold, o.maxLines).length * this.lineHeight(size)
    this.need(h)
    this.put(text, o.x ?? this.M, this.y, o)
    this.y += h + (o.gap ?? 0)
  }

  measure(text: string, o: TextOpts = {}): number {
    if (!clean(text)) return 0
    const size = o.size ?? 9.5
    return this.lines(text, o.width ?? this.CW, size, o.bold, o.maxLines).length * this.lineHeight(size)
  }

  width(text: string, size: number, bold = false): number {
    this.font(size, bold)
    return this.pdf.getTextWidth(clean(text))
  }

  /** Salta de página si no caben `mm`. */
  need(mm: number): boolean {
    if (this.y + mm <= this.H - 18) return false
    this.pdf.addPage()
    this.y = this.M
    return true
  }

  heading(text: string, keepWith = 20) {
    this.y += 5
    this.need(9 + keepWith)
    this.text(text, { size: 14, bold: true, color: INK, gap: 3 })
  }

  rule(gap = 0) {
    this.pdf.setDrawColor(...LINE)
    this.pdf.setLineWidth(0.2)
    this.pdf.line(this.M, this.y, this.M + this.CW, this.y)
    this.y += gap
  }

  box(x: number, y: number, w: number, h: number, fill: Rgb, r = 2) {
    this.pdf.setFillColor(...fill)
    this.pdf.roundedRect(x, y, w, h, r, r, 'F')
  }

  /** Marca de gravedad: forma y color, para que se entienda en blanco y negro. */
  marker(level: SemaphoreLevel, x: number, y: number) {
    this.pdf.setFillColor(...levelColors(level).fill)
    if (level === 'warning') this.pdf.triangle(x, y + 3.4, x + 1.9, y, x + 3.8, y + 3.4, 'F')
    else this.pdf.circle(x + 1.9, y + 1.8, 1.8, 'F')
    if (level === 'critical' || level === 'warning') {
      this.font(6.5, true, [255, 255, 255])
      this.pdf.text('!', x + 1.9, y + (level === 'warning' ? 3 : 2.65), { align: 'center' })
    }
  }

  /** Aro con la nota al centro. */
  gauge(score: number, level: string, cx: number, cy: number, r: number) {
    const { fill, text } = levelColors(level)
    const arc = (from: number, to: number, color: Rgb) => {
      this.pdf.setDrawColor(...color)
      this.pdf.setLineWidth(r * 0.14)
      this.pdf.setLineCap('round')
      const steps = Math.max(2, Math.ceil(Math.abs(to - from) / 4))
      const pt = (i: number): [number, number] => {
        const a = ((from + ((to - from) * i) / steps - 90) * Math.PI) / 180
        return [cx + r * Math.cos(a), cy + r * Math.sin(a)]
      }
      for (let i = 0; i < steps; i++) this.pdf.line(...pt(i), ...pt(i + 1))
      this.pdf.setLineCap('butt')
    }
    arc(0, 360, LINE)
    if (score > 0) arc(0, score * 3.6, fill)
    this.font(r * 1.7, true, text)
    this.pdf.text(String(score), cx, cy + r * 0.18, { align: 'center' })
    this.font(r * 0.5, false, MUTED)
    this.pdf.text('/100', cx, cy + r * 0.48, { align: 'center' })
  }

  /** Pie de todas las páginas, cuando ya se sabe cuántas hay. */
  footers(left: string, pageLabel: (page: number, total: number) => string) {
    const total = this.pdf.getNumberOfPages()
    for (let i = 1; i <= total; i++) {
      this.pdf.setPage(i)
      this.pdf.setDrawColor(...LINE)
      this.pdf.setLineWidth(0.2)
      this.pdf.line(this.M, this.H - 13, this.M + this.CW, this.H - 13)
      this.put(left, this.M, this.H - 11, { size: 7.5, color: MUTED, width: this.CW - 35, maxLines: 1 })
      this.put(pageLabel(i, total), this.M + this.CW, this.H - 11, { size: 7.5, color: MUTED, align: 'right', width: 35 })
    }
  }
}

/** Carga el logo como PNG (jsPDF no lee SVG). null si no se puede: va el nombre. */
export async function loadLogo(url: string): Promise<{ data: string; ratio: number } | null> {
  if (!url) return null
  try {
    const blob = await (await fetch(url)).blob()
    const src = URL.createObjectURL(blob)
    try {
      const img = new Image()
      img.src = src
      await img.decode()
      const ratio = (img.naturalWidth || 3) / (img.naturalHeight || 1)
      const canvas = document.createElement('canvas')
      canvas.height = 160
      canvas.width = Math.round(160 * ratio)
      const ctx = canvas.getContext('2d')
      if (!ctx) return null
      ctx.drawImage(img, 0, 0, canvas.width, canvas.height)
      return { data: canvas.toDataURL('image/png'), ratio }
    } finally { URL.revokeObjectURL(src) }
  } catch { return null }
}
