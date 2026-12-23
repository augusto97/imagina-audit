import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ExternalLink, Link2, Link2Off, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { apiError, copyText } from '@/lib/share'

/** Crear, copiar, abrir y retirar el enlace público de algo. */
export default function ShareLink({ path, token, onChange, disabled }: {
  /** Ruta pública sin el token: "/progress". */
  path: string
  token: string | null
  /** Pide al servidor crear o retirar el enlace y devuelve el token. */
  onChange: (enable: boolean) => Promise<string | null>
  disabled?: boolean
}) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const url = (tk: string) => `${window.location.origin}${path}/${tk}`

  const run = async (enable: boolean) => {
    if (!enable && !confirm(t('share.withdraw_confirm'))) return
    setBusy(true)
    try {
      const tk = await onChange(enable)
      if (tk) await copyText(url(tk), t('share.copied'))
      else toast.success(t('share.withdrawn'))
    } catch (err) {
      toast.error(apiError(err, t('share.error')))
    }
    setBusy(false)
  }

  if (!token) {
    return (
      <Button variant="outline" size="sm" onClick={() => run(true)} disabled={busy || disabled}>
        {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Link2 className="h-4 w-4" strokeWidth={1.5} />} {t('share.create')}
      </Button>
    )
  }
  return (
    <div className="flex flex-wrap items-center gap-2">
      <Button variant="outline" size="sm" onClick={() => copyText(url(token), t('share.copied'))}>
        <Link2 className="h-4 w-4" strokeWidth={1.5} /> {t('share.copy')}
      </Button>
      <Button asChild variant="outline" size="sm">
        <a href={url(token)} target="_blank" rel="noreferrer"><ExternalLink className="h-4 w-4" strokeWidth={1.5} /> {t('share.open')}</a>
      </Button>
      <Button variant="ghost" size="sm" onClick={() => run(false)} disabled={busy}>
        <Link2Off className="h-4 w-4" strokeWidth={1.5} /> {t('share.withdraw')}
      </Button>
    </div>
  )
}
