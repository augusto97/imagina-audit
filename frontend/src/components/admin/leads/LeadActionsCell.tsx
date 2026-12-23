import { useState, type MouseEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { FileText, MessageCircle, Pin, PinOff, Trash2, Loader2 } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Tooltip, TooltipTrigger, TooltipContent } from '@/components/ui/tooltip'
import type { Lead } from '@/types/lead'

/**
 * Columna de acciones de la fila de un lead. Reducida a lo esencial — el
 * click en el resto de la fila abre el detalle (donde LeadReportNav ya
 * ofrece Waterfall, Reporte Técnico y Análisis Interno), así que aquí
 * solo mostramos:
 *   - Abrir lead (ícono grande, obvio)
 *   - WhatsApp (si aplica)
 *   - Pin / Unpin (protección)
 *   - Eliminar (bloqueado si está pinned; confirm inline)
 *
 * Todos los botones hacen stopPropagation para no colisionar con el
 * onClick de la fila contenedora.
 */
export function LeadActionsCell({
  lead,
  onOpen,
  onTogglePin,
  onDelete,
}: {
  lead: Lead
  onOpen: (lead: Lead) => void
  onTogglePin: (lead: Lead) => Promise<void> | void
  onDelete: (lead: Lead) => Promise<void> | void
}) {
  const { t } = useTranslation()
  const [confirmingDelete, setConfirmingDelete] = useState(false)
  const [pinBusy, setPinBusy] = useState(false)

  const stop = (fn: () => void) => (e: MouseEvent) => { e.stopPropagation(); fn() }

  const togglePin = stop(async () => {
    setPinBusy(true)
    try { await onTogglePin(lead) } finally { setPinBusy(false) }
  })

  if (confirmingDelete) {
    return (
      <div className="flex justify-end gap-1" onClick={(e) => e.stopPropagation()}>
        <Button variant="destructive" size="sm" className="h-8 text-xs" onClick={() => { onDelete(lead); setConfirmingDelete(false) }}>
          {t('common.confirm')}
        </Button>
        <Button variant="ghost" size="sm" className="h-8 text-xs" onClick={() => setConfirmingDelete(false)}>
          {t('common.cancel')}
        </Button>
      </div>
    )
  }

  return (
    <div className="flex justify-end gap-0.5">
      <Tooltip>
        <TooltipTrigger asChild>
          <Button variant="ghost" size="icon" aria-label={`${t('leads.action_open')}: ${lead.domain}`} className="h-8 w-8 text-[var(--accent-strong)]" onClick={stop(() => onOpen(lead))}>
            <FileText className="h-4 w-4" strokeWidth={1.5} />
          </Button>
        </TooltipTrigger>
        <TooltipContent>{t('leads.action_open')}</TooltipContent>
      </Tooltip>

      {lead.leadWhatsapp && (
        <Tooltip>
          <TooltipTrigger asChild>
            <Button asChild variant="ghost" size="icon" className="h-8 w-8 text-emerald-700"><a
              href={`https://wa.me/${lead.leadWhatsapp.replace(/[^0-9]/g, '')}`}
              aria-label={`${t('leads.action_whatsapp')}: ${lead.domain}`}
              target="_blank"
              rel="noreferrer"
              onClick={(e) => e.stopPropagation()}>
                <MessageCircle className="h-4 w-4" strokeWidth={1.5} />
              </a></Button>
          </TooltipTrigger>
          <TooltipContent>{t('leads.action_whatsapp')}</TooltipContent>
        </Tooltip>
      )}

      <Tooltip>
        <TooltipTrigger asChild>
          <Button
            variant="ghost"
            size="icon"
            className={`h-8 w-8 ${lead.isPinned ? 'text-amber-800 hover:text-amber-800' : 'text-[var(--text-tertiary)] hover:text-amber-800'}`}
            aria-label={`${lead.isPinned ? t('leads.action_unpin') : t('leads.action_pin')}: ${lead.domain}`}
            disabled={pinBusy}
            onClick={togglePin}
          >
            {pinBusy
              ? <Loader2 className="h-4 w-4 animate-spin" />
              : lead.isPinned
                ? <PinOff className="h-4 w-4" strokeWidth={1.5} />
                : <Pin className="h-4 w-4" strokeWidth={1.5} />}
          </Button>
        </TooltipTrigger>
        <TooltipContent>
          {lead.isPinned ? t('leads.action_unpin') : t('leads.action_pin')}
        </TooltipContent>
      </Tooltip>

      <Tooltip>
        <TooltipTrigger asChild>
          <Button
            variant="ghost"
            size="icon"
            className="h-8 w-8 text-red-700 hover:text-red-700 disabled:opacity-30"
            aria-label={`${t('common.delete')}: ${lead.domain}`}
            disabled={lead.isPinned}
            onClick={stop(() => setConfirmingDelete(true))}
          >
            <Trash2 className="h-4 w-4" strokeWidth={1.5} />
          </Button>
        </TooltipTrigger>
        <TooltipContent>
          {lead.isPinned ? t('leads.action_unprotect_first') : t('leads.action_delete')}
        </TooltipContent>
      </Tooltip>
    </div>
  )
}
