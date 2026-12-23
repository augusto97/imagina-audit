import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Mail, MessageCircle } from 'lucide-react'
import ClientPage from '@/components/layout/ClientPage'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import ScoreGauge from '@/components/audit/ScoreGauge'
import ProposalPdfButton from '@/components/proposal/ProposalPdfButton'
import { formatDay, isExpired, type Proposal } from '@/components/proposal/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useShared } from '@/hooks/useShared'
import { useContactLinks } from '@/lib/contact'
import { formatPrice, getLevelColor, getLevelTextColor } from '@/lib/utils'

/** Propuesta comercial tal como la ve el cliente. */
export default function ProposalPage() {
  const { t, i18n } = useTranslation()
  const { token } = useParams<{ token: string }>()
  const { data: proposal, failed } = useShared<Proposal>('/proposal.php', token, (p) => p.data.lang)
  const p = proposal?.data
  const links = useContactLinks(null, p && proposal ? t('proposal.accept_message', { title: p.title, domain: proposal.domain }) : undefined)
  const accept = links.whatsapp ? { href: links.whatsapp, Icon: MessageCircle, label: t('proposal.accept_whatsapp') }
    : links.email ? { href: links.email, Icon: Mail, label: t('proposal.accept_email') } : null
  const lang = i18n.language

  return (
    <ClientPage narrow title={p?.title} loading={!p} notFound={failed ? t('share.not_found') : null}>
      {p && proposal && (
        <>
          <div className="py-2">
            <h1 className="text-2xl font-bold text-[var(--text-primary)] sm:text-3xl">{p.title}</h1>
            <p className="mt-1 text-sm text-[var(--text-secondary)]">
              {[p.client && t('proposal.prepared_for', { client: p.client }), p.validUntil && t('proposal.valid_until', { date: formatDay(p.validUntil, lang) })].filter(Boolean).join(' · ')}
            </p>
            {isExpired(p.validUntil) && <p className="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{t('proposal.expired')}</p>}
          </div>

          <Card><CardContent className="space-y-3 p-6 text-[var(--text-primary)]">
            {p.intro.split(/\n+/).map((x, i) => <p key={i} className="leading-relaxed">{x}</p>)}
          </CardContent></Card>

          {p.modules.length > 0 && (
            <Card>
              <CardHeader><CardTitle>{t('proposal.current_state')}</CardTitle></CardHeader>
              <CardContent className="grid items-center gap-6 sm:grid-cols-[auto_1fr]">
                <div className="flex justify-center"><ScoreGauge score={p.score} level={p.level} /></div>
                <dl className="space-y-2.5">
                  {p.modules.map((m) => (
                    <div key={m.id} className="flex items-center gap-3 text-sm">
                      <dt className="w-32 shrink-0 text-[var(--text-primary)] sm:w-40">{m.name}</dt>
                      <span className="h-2 flex-1 overflow-hidden rounded-full bg-[var(--bg-tertiary)]" aria-hidden="true">
                        <span className="block h-full rounded-full" style={{ width: `${m.score}%`, background: getLevelColor(m.level) }} />
                      </span>
                      <dd className="w-8 text-right font-semibold tabular-nums" style={{ color: getLevelTextColor(m.level) }}>{m.score}</dd>
                    </div>
                  ))}
                </dl>
              </CardContent>
            </Card>
          )}

          {p.items.length > 0 && (
            <Card>
              <CardHeader><CardTitle>{t('proposal.items_title')}</CardTitle></CardHeader>
              <CardContent>
                <ul className="divide-y divide-[var(--border-default)]">
                  {p.items.map((i, n) => (
                    <li key={n} className="flex gap-3 py-3">
                      <span className="mt-0.5"><SemaphoreIcon level={i.level} /></span>
                      <div className="min-w-0">
                        <p className="font-medium text-[var(--text-primary)]">{i.name}</p>
                        <p className="text-sm text-[var(--text-secondary)]">{i.solution}</p>
                      </div>
                    </li>
                  ))}
                </ul>
              </CardContent>
            </Card>
          )}

          {p.lines.length > 0 && (
            <Card>
              <CardHeader><CardTitle>{t('proposal.investment')}</CardTitle></CardHeader>
              <CardContent>
                <ul className="divide-y divide-[var(--border-default)]">
                  {p.lines.map((l, n) => (
                    <li key={n} className="flex items-start justify-between gap-4 py-3">
                      <div className="min-w-0">
                        <p className="font-medium text-[var(--text-primary)]">{l.concept}</p>
                        {l.detail && <p className="whitespace-pre-line text-sm text-[var(--text-secondary)]">{l.detail}</p>}
                      </div>
                      <div className="shrink-0 text-right">
                        <p className="font-semibold tabular-nums text-[var(--text-primary)]">{l.price === null ? t('proposal.to_agree') : formatPrice(l.price, p.currency, lang)}</p>
                        <p className="text-xs text-[var(--text-secondary)]">{t(`proposal.period_${l.period}`)}</p>
                      </div>
                    </li>
                  ))}
                </ul>
                <dl className="mt-3 space-y-1 rounded-lg bg-[var(--bg-secondary)] p-4">
                  {(p.totals ?? []).map((x) => (
                    <div key={x.period} className="flex items-baseline justify-between gap-4">
                      <dt className="font-medium">{t(`proposal.total_${x.period}`)}</dt>
                      <dd className="text-right text-xl font-bold tabular-nums text-[var(--accent-strong)]">
                        {formatPrice(x.total, p.currency, lang)}{x.open && <span className="text-sm font-medium"> + {t('proposal.to_agree').toLowerCase()}</span>}
                      </dd>
                    </div>
                  ))}
                </dl>
              </CardContent>
            </Card>
          )}

          {p.terms && (
            <Card>
              <CardHeader><CardTitle>{t('proposal.terms')}</CardTitle></CardHeader>
              <CardContent className="whitespace-pre-line text-sm text-[var(--text-secondary)]">{p.terms}</CardContent>
            </Card>
          )}

          <div className="flex flex-col gap-3 pb-8 sm:flex-row print:hidden">
            {accept && (
              <Button asChild size="xl" variant="success" className="w-full whitespace-normal sm:w-auto">
                <a href={accept.href} target="_blank" rel="noopener noreferrer"><accept.Icon className="h-5 w-5" strokeWidth={1.5} /> {accept.label}</a>
              </Button>
            )}
            <ProposalPdfButton domain={proposal.domain} getData={async () => p} />
          </div>
        </>
      )}
    </ClientPage>
  )
}
