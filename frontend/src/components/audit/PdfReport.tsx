import { useState } from 'react'
import { Download, Loader2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { isCurrentLanguage, translatorFor } from '@/i18n'
import { getConfig } from '@/lib/api'
import { useConfigStore } from '@/store/configStore'
import type { AuditResult } from '@/types/audit'

export default function PdfReport({ result }: { result: AuditResult }) {
  const { t, i18n } = useTranslation()
  const cfg = useConfigStore((s) => s.config)
  const [generating, setGenerating] = useState(false)

  const generate = async () => {
    setGenerating(true)
    try {
      const [{ buildAuditPdf }, { canEncode }] = await Promise.all([import('@/lib/pdf/auditReport'), import('@/lib/pdf/doc')])
      if (!canEncode(result.modules.map((m) => m.name + m.summary).join(''))) {
        // Alfabetos no latinos: el navegador los imprime bien, jsPDF no.
        window.print()
        return
      }
      // El PDF sale entero en el idioma del informe, aunque se lea en otro.
      const lang = result.lang ?? i18n.language ?? 'en'
      const same = isCurrentLanguage(lang)
      const tr = same ? t : await translatorFor(lang, 'report')
      const doc = await buildAuditPdf(result, same ? cfg : { ...cfg, ...await getConfig(lang) }, tr, lang)
      doc.pdf.save(`${tr('report.pdf_filename_prefix')}-${result.domain}-${new Date(result.timestamp).toISOString().slice(0, 10)}.pdf`)
    } catch (err) {
      console.error('PDF:', err)
      toast.error(t('report.pdf_error'))
    } finally {
      setGenerating(false)
    }
  }

  const label = generating ? t('report.pdf_button_generating') : t('report.pdf_button_download')
  return (
    <Button variant="outline" size="sm" onClick={generate} disabled={generating} aria-label={label} className="h-9 px-2.5 sm:px-3">
      {generating ? <Loader2 className="h-4 w-4 animate-spin" strokeWidth={1.5} /> : <Download className="h-4 w-4" strokeWidth={1.5} />}
      <span className="hidden sm:inline">{label}</span>
    </Button>
  )
}
