import { useEffect, useState } from 'react'
import { toast } from 'sonner'
import i18n from '@/i18n'

/** Mensaje de error de la API, o el texto alternativo. */
export function apiError(err: unknown, fallback: string): string {
  return (err as { response?: { data?: { error?: string } } })?.response?.data?.error || fallback
}

export async function copyText(text: string, done: string) {
  try {
    await navigator.clipboard.writeText(text)
    toast.success(done)
  } catch {
    // Sin permiso de portapapeles: se enseña para copiarlo a mano.
    window.prompt(i18n.t('common.copy_manually'), text)
  }
}

let prettyWorks: Promise<boolean> | null = null

/** Enlace del informe listo para compartir; se corrige solo si hace falta. */
export function useReportShareUrl(id: string | undefined): string {
  const [url, setUrl] = useState(`${window.location.origin}/results/${id ?? ''}`)
  useEffect(() => {
    if (!id) return
    let active = true
    setUrl(`${window.location.origin}/results/${id}`)
    reportShareUrl(id).then((u) => { if (active) setUrl(u) })
    return () => { active = false }
  }, [id])
  return url
}

/**
 * Enlace de un informe con título e imagen propios al compartirlo.
 *
 * Con Apache, /results/{id} ya los lleva. En nginx esa dirección entrega el
 * index.html genérico, así que se comparte la que sirve PHP, que abre el mismo
 * informe.
 */
async function reportShareUrl(id: string): Promise<string> {
  const pretty = `${window.location.origin}/results/${id}`
  prettyWorks ??= fetch(pretty, { method: 'HEAD' }).then((r) => r.headers.get('X-Report-Page') === '1').catch(() => true)
  return (await prettyWorks) ? pretty : `${window.location.origin}/api/report.php?id=${id}`
}
