import { formatPrice, getLevelLabel } from '@/lib/utils'
import { formatDay, type ProposalData } from '@/components/proposal/types'
import type { PublicConfig } from '@/store/configStore'
import { pdfContact, pdfHeader } from './auditReport'
import { INK, LINE, MUTED, PdfDoc, SOFT, levelColors } from './doc'

type T = (key: string, opts?: Record<string, unknown>) => string

/** Propuesta comercial en PDF: hallazgos, trabajo y precio. */
export async function buildProposalPdf(p: ProposalData, domain: string, cfg: PublicConfig, t: T): Promise<PdfDoc> {
  const d = new PdfDoc(cfg.brandPrimaryColor)
  const today = new Date().toLocaleDateString(p.lang, { day: 'numeric', month: 'long', year: 'numeric' })
  await pdfHeader(d, cfg, t('proposal.label'), today)

  d.text(p.title, { size: 20, bold: true, color: INK, gap: 1.5 })
  if (p.client) d.text(t('proposal.prepared_for', { client: p.client }), { size: 11, color: MUTED, gap: 0.5 })
  if (p.validUntil) d.text(t('proposal.valid_until', { date: formatDay(p.validUntil, p.lang) }), { size: 9.5, color: MUTED })
  d.y += 5
  p.intro.split(/\n+/).forEach((par) => d.text(par, { size: 10.5, gap: 2.5 }))

  // --- Situación actual
  if (p.modules.length > 0) {
    d.heading(t('proposal.current_state'), 40)
    const top = d.y
    d.gauge(p.score, p.level, d.M + 18, top + 18, 16)
    d.put(getLevelLabel(p.level, t), d.M + 18, top + 36, { size: 10, bold: true, color: levelColors(p.level).text, align: 'center', width: 40, maxLines: 1 })
    const x = d.M + 46
    const w = d.CW - 46
    let y = top
    p.modules.forEach((m) => {
      d.put(m.name, x, y, { size: 9.5, color: INK, width: 40, maxLines: 1 })
      d.box(x + 42, y + 1.3, w - 54, 1.8, LINE, 0.9)
      if (m.score) d.box(x + 42, y + 1.3, Math.max(1.8, ((w - 54) * m.score) / 100), 1.8, levelColors(m.level).fill, 0.9)
      d.put(String(m.score), x + w, y, { size: 9.5, bold: true, color: levelColors(m.level).text, align: 'right', width: 10 })
      y += 6
    })
    d.y = Math.max(y, top + 41)
  }

  // --- Qué se resuelve
  if (p.items.length > 0) {
    d.heading(t('proposal.items_title'), 20)
    p.items.forEach((i) => {
      const w = d.CW - 7
      const h = d.measure(i.name, { size: 10, bold: true, width: w }) + d.measure(i.solution, { size: 9.5, width: w }) + 3
      d.need(h)
      d.marker(i.level, d.M, d.y + 0.3)
      d.y += d.put(i.name, d.M + 7, d.y, { size: 10, bold: true, color: INK, width: w })
      d.y += d.put(i.solution, d.M + 7, d.y, { size: 9.5, width: w }) + 3
    })
  }

  // --- Inversión
  if (p.lines.length > 0) {
    const priceW = 48
    d.heading(t('proposal.investment'), 25)
    p.lines.forEach((l) => {
      const w = d.CW - priceW - 4
      const h = Math.max(
        d.measure(l.concept, { size: 10.5, bold: true, width: w }) + (l.detail ? d.measure(l.detail, { size: 9, width: w }) : 0), 10) + 5
      d.need(h)
      let y = d.put(l.concept, d.M, d.y, { size: 10.5, bold: true, color: INK, width: w })
      if (l.detail) y += d.put(l.detail, d.M, d.y + y, { size: 9, color: MUTED, width: w })
      d.put(l.price === null ? t('proposal.to_agree') : formatPrice(l.price, p.currency, p.lang), d.M + d.CW, d.y, { size: 10.5, bold: true, color: INK, align: 'right', width: priceW, maxLines: 1 })
      d.put(t(`proposal.period_${l.period}`), d.M + d.CW, d.y + 5, { size: 8.5, color: MUTED, align: 'right', width: priceW, maxLines: 1 })
      d.y += h - 2.5
      d.rule(2.5)
    })
    const totals = p.totals ?? []
    const h = totals.length * 8 + 5
    d.need(h)
    d.box(d.M, d.y, d.CW, h, SOFT)
    totals.forEach((x, i) => {
      const y = d.y + 4 + i * 8
      d.put(t(`proposal.total_${x.period}`), d.M + 5, y, { size: 11, bold: true, color: INK, width: 90, maxLines: 1 })
      d.put(`${formatPrice(x.total, p.currency, p.lang)}${x.open ? ` + ${t('proposal.to_agree').toLowerCase()}` : ''}`, d.M + d.CW - 5, y, { size: 12, bold: true, color: d.accentText, align: 'right', width: 85, maxLines: 1 })
    })
    d.y += h
  }

  if (p.terms) {
    d.heading(t('proposal.terms'), 15)
    p.terms.split(/\n+/).forEach((par) => d.text(par, { size: 9, gap: 1.5 }))
  }

  pdfContact(d, cfg, t)
  d.footers(`${cfg.companyName} · ${domain} · ${today}`, (page, total) => t('proposal.pdf_page', { page, total }))
  d.pdf.setProperties({ title: `${p.title} — ${domain}`, author: cfg.companyName })
  d.pdf.setLanguage(p.lang === 'es' ? 'es' : 'en-US')
  return d
}
