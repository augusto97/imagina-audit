import { getLevelLabel, formatCurrency } from '@/lib/utils'
import { solutionText } from '@/lib/solutions'
import type { AuditResult, MetricResult } from '@/types/audit'
import type { PublicConfig } from '@/store/configStore'
import { INK, LINE, MUTED, PdfDoc, SOFT, TEXT, levelColors, loadLogo } from './doc'

type T = (key: string, opts?: Record<string, unknown>) => string

const isProblem = (m: MetricResult) => m.score !== null && (m.level === 'critical' || m.level === 'warning')

/** Cabecera común de los PDF de la app: logo o nombre, título y fecha. */
export async function pdfHeader(d: PdfDoc, cfg: PublicConfig, title: string, meta: string) {
  const logo = await loadLogo(cfg.logoUrl)
  if (logo) {
    const h = Math.min(12, 55 / logo.ratio)
    d.pdf.addImage(logo.data, 'PNG', d.M, d.y + (12 - h) / 2, h * logo.ratio, h)
  } else {
    d.put(cfg.companyName, d.M, d.y + 3, { size: 15, bold: true, color: d.accentText, width: 90, maxLines: 1 })
  }
  d.put(title, d.M + d.CW, d.y + 1, { size: 10.5, bold: true, color: INK, align: 'right', width: 85, maxLines: 1 })
  d.put(meta, d.M + d.CW, d.y + 6.5, { size: 8.5, color: MUTED, align: 'right', width: 85, maxLines: 1 })
  d.y += 15
  d.pdf.setFillColor(...d.accent)
  d.pdf.rect(d.M, d.y, d.CW, 0.8, 'F')
  d.y += 8
}

/** Bloque de contacto con el color de marca. Va entero en una página. */
export function pdfContact(d: PdfDoc, cfg: PublicConfig, t: T) {
  const strip = (s: string) => s.replace(/\*\*|==/g, '')
  const web = cfg.companyUrl.replace(/^https?:\/\//, '').replace(/\/$/, '')
  const rows = [
    cfg.companyWhatsapp && !/573001234567$/.test(cfg.companyWhatsapp.replace(/\D/g, '')) && { label: 'WhatsApp', value: cfg.companyWhatsapp, href: `https://wa.me/${cfg.companyWhatsapp.replace(/\D/g, '')}` },
    cfg.companyEmail && { label: t('public.field_email'), value: cfg.companyEmail, href: `mailto:${cfg.companyEmail}` },
    web && { label: 'Web', value: web, href: cfg.companyUrl },
  ].filter((r): r is { label: string; value: string; href: string } => !!r)

  const pad = 7
  const inner = d.CW - pad * 2
  const titleH = d.measure(strip(cfg.ctaTitle), { size: 15, bold: true, width: inner })
  const descH = d.measure(strip(cfg.ctaDescription), { size: 9.5, width: inner })
  const h = pad * 2 + titleH + 2 + descH + 5 + 11
  d.y += 8
  d.need(h)
  d.box(d.M, d.y, d.CW, h, d.accent, 3)
  let y = d.y + pad
  y += d.put(strip(cfg.ctaTitle), d.M + pad, y, { size: 15, bold: true, color: d.onAccent, width: inner }) + 2
  y += d.put(strip(cfg.ctaDescription), d.M + pad, y, { size: 9.5, color: d.onAccent, width: inner }) + 5
  const colW = inner / Math.max(1, rows.length)
  rows.forEach((r, i) => {
    const x = d.M + pad + i * colW
    d.put(r.label, x, y, { size: 8, color: d.onAccent, width: colW - 3, maxLines: 1 })
    d.put(r.value, x, y + 4, { size: 10.5, bold: true, color: d.onAccent, width: colW - 3, maxLines: 1 })
    d.pdf.link(x, y, colW - 3, 10, { url: r.href })
  })
  d.y += h
}

/** Informe de auditoría para el prospecto: resumen, problemas y contacto. */
export async function buildAuditPdf(result: AuditResult, cfg: PublicConfig, t: T, lang: string): Promise<PdfDoc> {
  const d = new PdfDoc(cfg.brandPrimaryColor)
  const date = new Date(result.timestamp).toLocaleDateString(lang, { day: 'numeric', month: 'long', year: 'numeric' })
  await pdfHeader(d, cfg, t('report.pdf_title'), date)

  // --- Nota y áreas
  const top = d.y
  d.put(result.domain, d.M, top, { size: 18, bold: true, color: INK, width: 74, maxLines: 2 })
  const domH = d.measure(result.domain, { size: 18, bold: true, width: 74, maxLines: 2 })
  const cy = top + domH + 24
  d.gauge(result.globalScore, result.globalLevel, d.M + 20, cy, 17)
  const tx = d.M + 43
  let ty = cy - 14
  ty += d.put(getLevelLabel(result.globalLevel, t), tx, ty, { size: 13, bold: true, color: levelColors(result.globalLevel).text, width: 34 }) + 1.5
  const counts = [['critical', result.totalIssues.critical], ['warning', result.totalIssues.warning], ['good', result.totalIssues.good]] as const
  counts.filter(([, n]) => n > 0).forEach(([level, count]) => {
    ty += d.put(t(`public.count_${level}`, { count }), tx, ty, { size: 9, color: levelColors(level).text, width: 34 }) + 0.8
  })

  const modules = [...result.modules].sort((a, b) =>
    (b.score === null ? -1 : (100 - b.score) * b.weight) - (a.score === null ? -1 : (100 - a.score) * a.weight))
  const bx = d.M + 88
  const bw = d.CW - 88
  let by = top + 1
  modules.forEach((m) => {
    d.put(m.name, bx, by, { size: 9, color: INK, width: 32, maxLines: 1 })
    d.box(bx + 34, by + 1.2, bw - 46, 1.8, LINE, 0.9)
    if (m.score) d.box(bx + 34, by + 1.2, Math.max(1.8, ((bw - 46) * m.score) / 100), 1.8, levelColors(m.level).fill, 0.9)
    d.put(m.score === null ? '—' : String(m.score), bx + bw, by, { size: 9, bold: true, color: levelColors(m.level).text, align: 'right', width: 10 })
    by += 6.6
  })
  d.y = Math.max(by, cy + 20) + 2
  const verdict = t(`public.verdict_${result.globalLevel}`, { defaultValue: '' })
  d.text(verdict, { size: 10.5, color: TEXT, gap: 2 })

  // --- Prioridades
  const first = result.solutionMap.slice(0, 5)
  if (first.length > 0) {
    d.heading(t('public.priorities_title', { count: first.length }), 25)
    first.forEach((s, i) => {
      const body = solutionText(s)
      const h = d.measure(s.name || '', { size: 10, bold: true, width: d.CW - 8 }) + d.measure(body, { size: 9, width: d.CW - 8, maxLines: 2 }) + 3
      d.need(h)
      d.put(`${i + 1}.`, d.M, d.y, { size: 10, bold: true, color: d.accentText })
      const nh = d.put(s.name || s.problem, d.M + 8, d.y, { size: 10, bold: true, color: INK, width: d.CW - 8 })
      d.put(body, d.M + 8, d.y + nh, { size: 9, color: TEXT, width: d.CW - 8, maxLines: 2 })
      d.y += h
    })
  }

  // --- Impacto económico (solo si se midió)
  const ei = result.economicImpact
  if (ei.enabled !== false && ei.measured && ei.estimatedMonthlyLoss > 0) {
    d.y += 3
    const n = (v: number) => v.toLocaleString(lang, { maximumFractionDigits: 1 })
    const text = t('public.economic_impact_text', { seconds: n(ei.loadSeconds ?? 0), percent: n(ei.lossPercent ?? 0) })
    const h = 10 + 7 + d.measure(text, { size: 9, width: d.CW - 12 }) + 5
    d.need(h)
    d.box(d.M, d.y, d.CW, h, [255, 251, 235])
    d.put(t('public.economic_impact_title'), d.M + 6, d.y + 4, { size: 9.5, bold: true, color: INK, width: d.CW - 12 })
    d.put(t('public.economic_impact_unit', { amount: formatCurrency(ei.estimatedMonthlyLoss, ei.currency, lang) }), d.M + 6, d.y + 9, { size: 14, bold: true, color: levelColors('warning').text })
    d.put(text, d.M + 6, d.y + 16.5, { size: 9, width: d.CW - 12 })
    d.y += h
  }

  // --- Problemas por área
  const plans = new Map(result.solutionMap.map((s) => [`${s.moduleId}/${s.metricId}`, s.includedInPlan]))
  const areas = modules.filter((m) => m.metrics.some(isProblem))
  if (areas.length > 0) {
    d.heading(t('report.pdf_problems_title'), 45)
    for (const mod of areas) {
      const problems = mod.metrics.filter(isProblem).sort((a, b) => (a.score ?? 0) - (b.score ?? 0))
      const passed = mod.metrics.filter((m) => m.score !== null && !isProblem(m))
      d.need(34)
      d.box(d.M, d.y, d.CW, 8, SOFT, 1.5)
      d.put(mod.name, d.M + 3, d.y + 2, { size: 11, bold: true, color: INK, width: d.CW - 40, maxLines: 1 })
      d.put(mod.score === null ? t('public.not_measured') : `${mod.score}/100`, d.M + d.CW - 3, d.y + 2.2, { size: 10, bold: true, color: levelColors(mod.level).text, align: 'right', width: 34 })
      d.y += 11
      for (const m of problems) {
        const w = d.CW - 7
        const value = m.displayValue || ''
        const fix = m.imaginaSolution || m.recommendation
        const plan = plans.get(`${mod.id}/${m.id}`)
        const fixText = fix ? `${t('report.pdf_fix')} ${fix}${plan ? ` (${t('public.solutions_plan', { plan })})` : ''}` : ''
        const nameW = Math.min(w * 0.62, d.width(m.name, 9.5, true) + 1)
        const nameH = d.measure(m.name, { size: 9.5, bold: true, width: nameW })
        const valueH = d.measure(value, { size: 9, width: w - nameW - 4, maxLines: 2 })
        const descH = d.measure(m.description, { size: 9, width: w, maxLines: 3 })
        const h = Math.max(nameH, valueH) + descH + d.measure(fixText, { size: 9, width: w, maxLines: 3 }) + 3.5
        d.need(h)
        d.marker(m.level, d.M, d.y + 0.2)
        d.put(m.name, d.M + 7, d.y, { size: 9.5, bold: true, color: INK, width: nameW })
        d.put(value, d.M + d.CW, d.y, { size: 9, color: MUTED, align: 'right', width: w - nameW - 4, maxLines: 2 })
        d.y += Math.max(nameH, valueH)
        d.y += d.put(m.description, d.M + 7, d.y, { size: 9, width: w, maxLines: 3 })
        if (fixText) d.y += d.put(fixText, d.M + 7, d.y, { size: 9, color: d.accentText, width: w, maxLines: 3 })
        d.y += 3.5
      }
      if (passed.length > 0) {
        d.text(`${t('report.pdf_passed')} ${passed.map((m) => m.name).join(', ')}.`, { size: 8.5, color: levelColors('excellent').text, maxLines: 3 })
      }
      d.y += 4
    }
  } else {
    d.heading(t('report.pdf_problems_title'), 10)
    d.text(t('public.module_all_good'), { size: 10 })
  }

  pdfContact(d, cfg, t)
  d.footers(`${cfg.companyName} · ${result.domain} · ${date}`, (page, total) => t('report.pdf_page', { page, total }))
  d.pdf.setProperties({ title: `${t('report.pdf_title')} — ${result.domain}`, author: cfg.companyName })
  d.pdf.setLanguage(lang === 'es' ? 'es' : 'en-US')
  return d
}
