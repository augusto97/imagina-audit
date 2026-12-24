import { useEffect, useMemo, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import * as Dialog from '@radix-ui/react-dialog'
import { CornerDownLeft, Plus, Search } from 'lucide-react'
import api from '@/lib/api'
import { cn } from '@/lib/utils'
import { ScorePill } from './leads/ScorePill'
import { NAV_SECTIONS } from './nav'
import type { Lead } from '@/types/lead'

interface Item {
  id: string
  group: string
  label: string
  hint?: string
  icon: React.ElementType
  lead?: Lead
  run: () => void
}

const plain = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const isMac = /Mac|iPhone|iPad/.test(navigator.platform)

/** Buscador del panel (Ctrl+K): páginas, leads y auditorías nuevas desde el teclado. */
export default function CommandPalette() {
  const { t, i18n } = useTranslation()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const [query, setQuery] = useState('')
  const [active, setActive] = useState(0)
  const [leads, setLeads] = useState<Lead[]>([])
  const listRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); setOpen((o) => !o) }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  useEffect(() => { if (!open) { setQuery(''); setLeads([]) } }, [open])

  // Leads: se piden al dejar de escribir y se descarta una respuesta que llega tarde.
  const q = query.trim()
  useEffect(() => {
    if (!open || q.length < 2) { setLeads([]); return }
    const ctrl = new AbortController()
    const timer = setTimeout(() => {
      api.get('/admin/leads.php', { params: { search: q, limit: 6, page: 1 }, signal: ctrl.signal })
        .then((r) => setLeads(r.data?.data?.leads ?? []))
        .catch(() => { /* cancelada o sin conexión: quedan las páginas */ })
    }, 200)
    return () => { clearTimeout(timer); ctrl.abort() }
  }, [open, q])

  const items = useMemo<Item[]>(() => {
    const words = plain(q).split(/\s+/).filter(Boolean)
    const pages = NAV_SECTIONS.flatMap((s) => s.items.map((i) => ({ section: t(s.titleKey), label: t(i.labelKey), ...i })))
      .filter((p) => words.every((w) => plain(`${p.label} ${p.section}`).includes(w)))
      .map((p): Item => ({ id: p.to, group: t('nav.search_pages'), label: p.label, hint: p.section, icon: p.icon, run: () => navigate(p.to) }))
    const found = leads.map((l): Item => ({
      id: `lead-${l.id}`, group: t('nav.leads'), label: l.domain, icon: Search, lead: l,
      hint: [l.leadName || l.leadEmail, new Date(l.createdAt).toLocaleDateString(i18n.language, { day: 'numeric', month: 'short' })].filter(Boolean).join(' · '),
      run: () => navigate(`/admin/leads/${l.id}`),
    }))
    const url = /^(https?:\/\/)?[^\s.]+(\.[^\s.]+)+$/i.test(q) ? q : ''
    const audit: Item[] = url ? [{
      id: 'nueva', group: t('nav.search_actions'), label: t('nav.search_audit', { site: url.replace(/^https?:\/\//i, '') }), icon: Plus,
      run: () => window.open(`/?url=${encodeURIComponent(url)}`, '_blank', 'noopener'),
    }] : []
    return [...audit, ...found, ...pages]
  }, [q, leads, t, i18n.language, navigate])

  useEffect(() => { setActive(0) }, [items.length, q])
  useEffect(() => { listRef.current?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' }) }, [active])

  const choose = (item?: Item) => { if (item) { setOpen(false); item.run() } }

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      setActive((i) => (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % Math.max(1, items.length))
    } else if (e.key === 'Enter') { e.preventDefault(); choose(items[active]) }
  }

  return (
    <Dialog.Root open={open} onOpenChange={setOpen}>
      <Dialog.Trigger asChild>
        <button type="button" aria-label={t('nav.search')}
          className="flex h-9 w-9 cursor-pointer items-center justify-center gap-2.5 sm:w-full sm:max-w-xs sm:justify-start sm:px-3 rounded-[10px] border border-[var(--border-default)] bg-[var(--canvas)] text-[13px] text-[var(--text-tertiary)] transition-colors hover:border-[var(--border-hover)] hover:bg-white">
          <Search className="h-4 w-4 shrink-0" strokeWidth={1.75} />
          <span className="hidden flex-1 truncate text-left sm:block">{t('nav.search')}</span>
          <kbd className="hidden rounded-md border border-[var(--border-default)] bg-white px-1.5 py-0.5 font-sans text-[11px] sm:block">{isMac ? '⌘K' : 'Ctrl K'}</kbd>
        </button>
      </Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay data-slot="dialog-overlay" className="fixed inset-0 z-50 bg-[#0B1220]/40 backdrop-blur-[2px]" />
        <Dialog.Content data-slot="dialog-content" aria-describedby={undefined} onKeyDown={onKeyDown}
          className="fixed inset-x-3 top-[12vh] z-50 mx-auto flex max-h-[70vh] max-w-xl flex-col overflow-hidden rounded-2xl border border-[var(--border-card)] bg-white shadow-[var(--shadow-float)]">
          <Dialog.Title className="sr-only">{t('nav.search')}</Dialog.Title>
          <div className="flex items-center gap-3 border-b border-[var(--border-card)] px-4">
            <Search className="h-5 w-5 shrink-0 text-[var(--text-tertiary)]" strokeWidth={1.75} aria-hidden="true" />
            <input autoFocus value={query} onChange={(e) => setQuery(e.target.value)} data-slot="input"
              role="combobox" aria-expanded="true" aria-controls="buscador-lista" aria-autocomplete="list" aria-activedescendant={items[active] ? `buscador-${active}` : undefined}
              aria-label={t('nav.search')} placeholder={t('nav.search_placeholder')} autoComplete="off" spellCheck={false}
              className="h-14 w-full bg-transparent text-base text-[var(--text-primary)] outline-none placeholder:text-[var(--text-tertiary)]" />
          </div>
          <div ref={listRef} id="buscador-lista" role="listbox" aria-label={t('nav.search_results')} className="overflow-y-auto p-2">
            {items.length === 0 && <p className="px-3 py-10 text-center text-sm text-[var(--text-secondary)]">{t('nav.search_empty')}</p>}
            {items.map((item, i) => (
              <div key={item.id} role="presentation">
                {items[i - 1]?.group !== item.group && <p role="presentation" className="px-3 pb-1 pt-3 text-xs font-medium text-[var(--text-tertiary)] first:pt-1">{item.group}</p>}
                <div id={`buscador-${i}`} role="option" aria-selected={i === active} onClick={() => choose(item)} onMouseMove={() => i !== active && setActive(i)}
                  className={cn('flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2 text-sm', i === active && 'bg-[var(--accent-primary)]/10')}>
                  {item.lead ? <ScorePill score={item.lead.globalScore} level={item.lead.globalLevel} />
                    : <item.icon className={cn('h-4 w-4 shrink-0', i === active ? 'text-[var(--accent-strong)]' : 'text-[var(--text-tertiary)]')} strokeWidth={1.75} />}
                  <span className="min-w-0 truncate font-medium text-[var(--text-primary)]">{item.label}</span>
                  <span className="ml-auto shrink-0 truncate text-xs text-[var(--text-secondary)]">{item.hint}</span>
                  {i === active && <CornerDownLeft className="h-3.5 w-3.5 shrink-0 text-[var(--text-tertiary)]" aria-hidden="true" />}
                </div>
              </div>
            ))}
          </div>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  )
}
