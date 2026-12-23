import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Download, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { translatorFor } from '@/i18n'
import { useConfigStore } from '@/store/configStore'
import type { ProposalData } from './types'

/** Descarga la propuesta en PDF, siempre en el idioma de la propuesta. */
export default function ProposalPdfButton({ domain, getData, size }: {
  domain: string
  /** null cancela: por ejemplo, si no se pudo guardar antes. */
  getData: () => Promise<ProposalData | null>
  size?: 'sm' | 'default'
}) {
  const { t } = useTranslation()
  const cfg = useConfigStore((s) => s.config)
  const [busy, setBusy] = useState(false)

  const download = async () => {
    setBusy(true)
    try {
      const data = await getData()
      if (data) {
        const [{ buildProposalPdf }, tr] = await Promise.all([import('@/lib/pdf/proposal'), translatorFor(data.lang, 'client')])
        const doc = await buildProposalPdf(data, domain, cfg, tr)
        doc.pdf.save(`${tr('proposal.filename')}-${domain}.pdf`)
      }
    } catch (err) {
      console.error('PDF:', err)
      toast.error(t('proposal.pdf_error'))
    }
    setBusy(false)
  }

  return (
    <Button variant="outline" size={size} onClick={download} disabled={busy}>
      {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Download className="h-4 w-4" strokeWidth={1.5} />} PDF
    </Button>
  )
}
