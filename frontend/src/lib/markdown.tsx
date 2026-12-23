import { Fragment, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Copy } from 'lucide-react'
import { copyText } from '@/lib/share'

/**
 * Markdown sencillo para las guías: párrafos, listas, títulos, bloques de código,
 * negrita, `código` y enlaces. Todo pasa por React, así que no interpreta HTML.
 */

type Block =
  | { type: 'p' | 'h'; text: string }
  | { type: 'ul'; items: string[] }
  | { type: 'ol'; start: number; items: string[] }
  | { type: 'code'; text: string }

export function parseMarkdown(source: string): Block[] {
  const blocks: Block[] = []
  const lines = source.replace(/\r\n/g, '\n').split('\n')
  let open = false  // el último bloque admite más líneas
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i]
    const last = blocks[blocks.length - 1]
    if (/^\s*```/.test(line)) {
      const code: string[] = []
      while (++i < lines.length && !/^\s*```/.test(lines[i])) code.push(lines[i])
      blocks.push({ type: 'code', text: code.join('\n') })
      open = false
      continue
    }
    if (!line.trim()) { open = false; continue }

    const heading = /^#{1,4}\s+(.*)$/.exec(line)
    const bullet = /^\s*[-*]\s+(.*)$/.exec(line)
    const step = /^\s*(\d+)[.)]\s+(.*)$/.exec(line)
    if (heading) {
      blocks.push({ type: 'h', text: heading[1] })
      open = false
    } else if (bullet) {
      if (last?.type === 'ul') last.items.push(bullet[1])
      else blocks.push({ type: 'ul', items: [bullet[1]] })
      open = true
    } else if (step) {
      if (last?.type === 'ol') last.items.push(step[2])
      else blocks.push({ type: 'ol', start: Number(step[1]), items: [step[2]] })
      open = true
    } else if (open && last && (last.type === 'ul' || last.type === 'ol')) {
      last.items[last.items.length - 1] += ` ${line.trim()}`
    } else if (open && last?.type === 'p') {
      last.text += ` ${line.trim()}`
    } else {
      blocks.push({ type: 'p', text: line.trim() })
      open = true
    }
  }
  return blocks
}

const INLINE = /`([^`]+)`|\*\*([^*]+)\*\*|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|<(https?:\/\/[^\s>]+)>/g

function inline(text: string): ReactNode[] {
  const out: ReactNode[] = []
  let from = 0
  for (const m of text.matchAll(INLINE)) {
    if (m.index > from) out.push(text.slice(from, m.index))
    from = m.index + m[0].length
    const href = m[4] ?? m[5]
    if (m[1] !== undefined) out.push(<code key={from} className="rounded bg-black/5 px-1 py-0.5 font-mono text-[0.9em] break-words">{m[1]}</code>)
    // Dentro de la negrita puede ir otra marca (`código` o enlace).
    else if (m[2] !== undefined) out.push(<strong key={from} className="font-semibold text-[var(--text-primary)]">{inline(m[2])}</strong>)
    else out.push(
      <a key={from} href={href} target="_blank" rel="noopener noreferrer" className="break-all text-[var(--accent-strong)] underline">
        {m[3] ?? href.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '')}
      </a>,
    )
  }
  if (from < text.length) out.push(text.slice(from))
  return out
}

export function Markdown({ source }: { source: string }) {
  const { t } = useTranslation()
  return (
    <div className="space-y-3 text-sm leading-relaxed text-[var(--text-secondary)]">
      {parseMarkdown(source).map((b, i) => {
        if (b.type === 'code') return (
          <div key={i} className="relative">
            <pre tabIndex={0} className="overflow-x-auto rounded-lg bg-[#1f2937] p-3 pr-12 font-mono text-xs leading-relaxed text-[#f3f4f6]">{b.text}</pre>
            <button type="button" onClick={() => copyText(b.text, t('common.copied'))} aria-label={t('common.copy')} title={t('common.copy')}
              className="absolute right-1.5 top-1.5 flex h-8 w-8 cursor-pointer items-center justify-center rounded-md text-[#d1d5db] hover:bg-white/10 hover:text-white">
              <Copy className="h-4 w-4" strokeWidth={1.5} />
            </button>
          </div>
        )
        if (b.type === 'h') return <p key={i} className="font-semibold text-[var(--text-primary)]">{inline(b.text)}</p>
        if (b.type === 'ul') return <ul key={i} className="list-disc space-y-1.5 pl-5">{b.items.map((it, j) => <li key={j}>{inline(it)}</li>)}</ul>
        if (b.type === 'ol') return <ol key={i} start={b.start} className="list-decimal space-y-1.5 pl-5">{b.items.map((it, j) => <li key={j}>{inline(it)}</li>)}</ol>
        return <p key={i}>{inline(b.text).map((n, j) => <Fragment key={j}>{n}</Fragment>)}</p>
      })}
    </div>
  )
}
