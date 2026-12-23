import { useCallback, useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { Loader2, Plus, RotateCcw, Save, Trash2 } from 'lucide-react'
import { toast } from 'sonner'
import SemaphoreIcon from '@/components/audit/SemaphoreIcon'
import ProposalPdfButton from '@/components/proposal/ProposalPdfButton'
import { PERIODS, type Period, type Proposal, type ProposalData } from '@/components/proposal/types'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { apiError } from '@/lib/share'
import LeadReportNav from './LeadReportNav'
import ShareLink from './ShareLink'
import api from '@/lib/api'

const ENDPOINT = '/admin/proposals.php'
const selectCls = 'h-9 rounded-lg border border-[var(--border-default)] bg-white px-3 text-sm'

interface Plan { name: string; price: number | null; currency: string }
/** Mientras se escribe, el precio es el texto del campo. */
type FormLine = { key: number; concept: string; detail: string; price: string; period: Period }
type Form = Omit<ProposalData, 'lines' | 'items'> & { lines: FormLine[]; items: (ProposalData['items'][number] & { key: number })[] }

let nextKey = 1
const toForm = (d: ProposalData): Form => ({
  ...d,
  lines: d.lines.map((l) => ({ ...l, key: nextKey++, price: l.price === null ? '' : String(l.price) })),
  items: d.items.map((i) => ({ ...i, key: nextKey++ })),
})

/** Propuesta comercial: llega redactada con los datos del informe y se retoca. */
export default function ProposalEditor() {
  const { t } = useTranslation()
  const { id } = useParams<{ id: string }>()
  const [saved, setSaved] = useState<Proposal | null>(null)
  const [draft, setDraft] = useState<ProposalData | null>(null)
  const [plans, setPlans] = useState<Plan[]>([])
  const [domain, setDomain] = useState('')
  const [form, setForm] = useState<Form | null>(null)
  const [dirty, setDirty] = useState(false)
  const [saving, setSaving] = useState(false)
  const [failed, setFailed] = useState(false)

  const load = useCallback(() => api.get<{ data: { proposal: Proposal | null; draft: ProposalData; plans: Plan[] } }>(ENDPOINT, { params: { auditId: id } })
    .then((r) => {
      const { proposal, draft: d, plans: p } = r.data.data
      setSaved(proposal)
      setDraft(d)
      setPlans(p)
      setDomain(proposal?.domain ?? new URL(d.url).hostname.replace(/^www\./, ''))
      setForm(toForm(proposal?.data ?? d))
      setDirty(false)
    }).catch(() => setFailed(true)), [id])
  useEffect(() => { load() }, [load])

  // Avisa antes de cerrar la pestaña con cambios sin guardar.
  useEffect(() => {
    if (!dirty) return
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  const patch = (p: Partial<Form>) => { setForm((f) => f && { ...f, ...p }); setDirty(true) }
  const patchLine = (key: number, p: Partial<FormLine>) => patch({ lines: form!.lines.map((l) => (l.key === key ? { ...l, ...p } : l)) })
  const patchItem = (key: number, p: Partial<Form['items'][number]>) => patch({ items: form!.items.map((i) => (i.key === key ? { ...i, ...p } : i)) })

  const save = async (): Promise<Proposal | null> => {
    if (saved && !dirty) return saved
    setSaving(true)
    try {
      const r = await api.put<{ data: Proposal }>(ENDPOINT, { auditId: id, data: form })
      setSaved(r.data.data)
      setForm(toForm(r.data.data.data))
      setDirty(false)
      return r.data.data
    } catch (err) {
      toast.error(apiError(err, t('proposal.save_error')))
      return null
    } finally { setSaving(false) }
  }

  const reset = async () => {
    if (!draft || !confirm(t('proposal.reset_confirm'))) return
    try {
      if (saved) await api.delete(ENDPOINT, { params: { auditId: id } })
      setSaved(null)
      setForm(toForm(draft))
      setDirty(false)
    } catch (err) { toast.error(apiError(err, t('proposal.save_error'))) }
  }

  if (failed) return <p className="py-12 text-center text-[var(--text-secondary)]">{t('proposal.load_error')}</p>
  if (!form || !id) return <div className="space-y-4"><Skeleton className="h-8 w-48" /><Skeleton className="h-64 rounded-2xl" /></div>

  return (
    <div className="space-y-5">
      <LeadReportNav auditId={id} domain={domain} />

      <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
        <p className="text-sm text-[var(--text-secondary)]" role="status">
          {t(!saved ? 'proposal.status_draft' : dirty ? 'proposal.status_dirty' : saved.token ? 'proposal.status_shared' : 'proposal.status_saved')}
        </p>
        <div className="flex flex-wrap items-center gap-2">
          <ShareLink path="/proposal" token={saved?.token ?? null} onChange={async (enable) => {
            if (enable && !(await save())) throw new Error('save')
            const r = await api.post<{ data: Proposal }>(ENDPOINT, { auditId: id, action: 'share', enable })
            setSaved(r.data.data)
            return r.data.data.token
          }} />
          <ProposalPdfButton size="sm" domain={domain} getData={async () => (await save())?.data ?? null} />
          <Button size="sm" onClick={async () => { if (await save()) toast.success(t('proposal.saved')) }} disabled={saving || (!!saved && !dirty)}>
            {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />} {t('common.save')}
          </Button>
        </div>
      </CardContent></Card>

      <Card>
        <CardHeader><CardTitle>{t('proposal.sec_intro')}</CardTitle></CardHeader>
        <CardContent className="space-y-4">
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label={t('proposal.f_title')} value={form.title} onChange={(e) => patch({ title: e.target.value })} wrapperClassName="sm:col-span-2" maxLength={200} />
            <Field label={t('proposal.f_client')} value={form.client} onChange={(e) => patch({ client: e.target.value })} maxLength={200} />
            <Field label={t('proposal.f_valid')} type="date" value={form.validUntil ?? ''} onChange={(e) => patch({ validUntil: e.target.value || null })} />
          </div>
          <div className="space-y-1.5">
            <label htmlFor="pr-intro" className="block text-sm font-medium">{t('proposal.f_intro')}</label>
            <Textarea id="pr-intro" value={form.intro} onChange={(e) => patch({ intro: e.target.value })} rows={4} maxLength={3000} />
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('proposal.investment')}</CardTitle>
          <p className="text-sm text-[var(--text-secondary)]">{t('proposal.investment_hint')}</p>
        </CardHeader>
        <CardContent className="space-y-4">
          {form.lines.map((l, n) => (
            <fieldset key={l.key} className="space-y-2 rounded-xl border border-[var(--border-default)] p-3">
              <legend className="sr-only">{t('proposal.line_n', { n: n + 1 })}</legend>
              <div className="flex flex-wrap gap-2">
                <Input className="min-w-0 flex-1 basis-56" aria-label={t('proposal.l_concept')} placeholder={t('proposal.l_concept')} value={l.concept} onChange={(e) => patchLine(l.key, { concept: e.target.value })} maxLength={200} />
                <Input className="w-32 text-right" inputMode="decimal" aria-label={`${t('proposal.l_price')} (${form.currency})`} placeholder={t('proposal.to_agree')} value={l.price} onChange={(e) => patchLine(l.key, { price: e.target.value })} />
                <select className={selectCls} aria-label={t('proposal.l_period')} value={l.period} onChange={(e) => patchLine(l.key, { period: e.target.value as Period })}>
                  {PERIODS.map((x) => <option key={x} value={x}>{t(`proposal.period_${x}`)}</option>)}
                </select>
                <Button type="button" variant="ghost" size="icon" aria-label={`${t('common.delete')}: ${l.concept || t('proposal.line_n', { n: n + 1 })}`} onClick={() => patch({ lines: form.lines.filter((x) => x.key !== l.key) })}>
                  <Trash2 className="h-4 w-4" strokeWidth={1.5} />
                </Button>
              </div>
              <Textarea aria-label={t('proposal.l_detail')} placeholder={t('proposal.l_detail')} rows={2} className="min-h-0" value={l.detail} onChange={(e) => patchLine(l.key, { detail: e.target.value })} maxLength={1000} />
            </fieldset>
          ))}
          <div className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" size="sm" onClick={() => patch({ lines: [...form.lines, { key: nextKey++, concept: '', detail: '', price: '', period: 'month' }] })}>
              <Plus className="h-4 w-4" strokeWidth={1.5} /> {t('proposal.add_line')}
            </Button>
            {plans.map((p) => (
              <Button key={p.name} type="button" variant="outline" size="sm" onClick={() => patch({
                currency: form.lines.length ? form.currency : p.currency,
                lines: [...form.lines, { key: nextKey++, concept: p.name, detail: '', price: p.price === null ? '' : String(p.price), period: 'month' }],
              })}><Plus className="h-4 w-4" strokeWidth={1.5} /> {p.name}</Button>
            ))}
            <div className="ml-auto flex items-center gap-2 text-sm">
              <label htmlFor="pr-cur">{t('proposal.f_currency')}</label>
              <Input id="pr-cur" value={form.currency} onChange={(e) => patch({ currency: e.target.value.toUpperCase().slice(0, 3) })} className="w-20 uppercase" maxLength={3} />
            </div>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('proposal.items_title')}</CardTitle>
          <p className="text-sm text-[var(--text-secondary)]">{t('proposal.items_hint')}</p>
        </CardHeader>
        <CardContent className="space-y-3">
          {form.items.map((i) => (
            <div key={i.key} className="flex gap-3">
              <span className="mt-2.5"><SemaphoreIcon level={i.level} /></span>
              <div className="min-w-0 flex-1 space-y-1.5">
                <Input aria-label={t('proposal.i_name')} value={i.name} onChange={(e) => patchItem(i.key, { name: e.target.value })} maxLength={200} />
                <Textarea aria-label={t('proposal.i_solution')} rows={2} className="min-h-0" value={i.solution} onChange={(e) => patchItem(i.key, { solution: e.target.value })} maxLength={1000} />
              </div>
              <Button type="button" variant="ghost" size="icon" aria-label={`${t('common.delete')}: ${i.name}`} onClick={() => patch({ items: form.items.filter((x) => x.key !== i.key) })}>
                <Trash2 className="h-4 w-4" strokeWidth={1.5} />
              </Button>
            </div>
          ))}
          <Button type="button" variant="outline" size="sm" onClick={() => patch({ items: [...form.items, { key: nextKey++, name: '', solution: '', level: 'info' }] })}>
            <Plus className="h-4 w-4" strokeWidth={1.5} /> {t('proposal.add_item')}
          </Button>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('proposal.terms')}</CardTitle>
          <p className="text-sm text-[var(--text-secondary)]">{t('proposal.terms_hint')}</p>
        </CardHeader>
        <CardContent>
          <Textarea aria-label={t('proposal.terms')} value={form.terms} onChange={(e) => patch({ terms: e.target.value })} rows={5} maxLength={4000} />
        </CardContent>
      </Card>

      <Button variant="ghost" size="sm" onClick={reset} disabled={!saved && !dirty}><RotateCcw className="h-4 w-4" strokeWidth={1.5} /> {t('proposal.reset')}</Button>
    </div>
  )
}
