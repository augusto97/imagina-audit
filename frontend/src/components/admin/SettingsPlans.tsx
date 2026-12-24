import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2, Save, Plus, X } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { Select, SelectTrigger, SelectValue, SelectContent, SelectItem } from '@/components/ui/select'
import { Field } from '@/components/ui/field'
import { Switch } from '@/components/ui/switch'
import { useAdmin } from '@/hooks/useAdmin'
import { apiError } from '@/lib/share'

interface Plan { name: string; price: string; currency: string }
/** Supuestos de «lo que podría costarte la lentitud». */
interface Impact { impactEnabled: boolean; impactMonthlyVisits: number; impactConversionRate: number; impactAvgTicket: number; impactCurrency: string }

export default function SettingsPlans() {
  const { t } = useTranslation()
  const { fetchSettings, updateSettings } = useAdmin()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [plans, setPlans] = useState<Plan[]>([])
  const [impact, setImpact] = useState<Impact>({ impactEnabled: true, impactMonthlyVisits: 3000, impactConversionRate: 2, impactAvgTicket: 50, impactCurrency: 'USD' })

  useEffect(() => {
    fetchSettings().then((data: { plans?: Plan[] } & Partial<Impact>) => {
      setImpact((prev) => ({
        impactEnabled: data.impactEnabled ?? prev.impactEnabled,
        impactMonthlyVisits: data.impactMonthlyVisits ?? prev.impactMonthlyVisits,
        impactConversionRate: data.impactConversionRate ?? prev.impactConversionRate,
        impactAvgTicket: data.impactAvgTicket ?? prev.impactAvgTicket,
        impactCurrency: data.impactCurrency ?? prev.impactCurrency,
      }))
      setPlans(data.plans || [{ name: 'Basic', price: '97', currency: 'USD' }])
      setLoading(false)
    })
  }, [fetchSettings])

  const updatePlan = (idx: number, field: keyof Plan, value: string) => {
    setPlans((prev) => prev.map((p, i) => i === idx ? { ...p, [field]: value } : p))
  }

  const addPlan = () => setPlans((prev) => [...prev, { name: '', price: '', currency: 'USD' }])
  const removePlan = (idx: number) => { if (plans.length > 1) setPlans((prev) => prev.filter((_, i) => i !== idx)) }

  const save = async () => {
    setSaving(true)
    try {
      await updateSettings({ plans, ...impact })
      toast.success(t('settings.plans_saved'))
    } catch (err) { toast.error(apiError(err, t('settings.save_error'))) }
    setSaving(false)
  }

  if (loading) return <Skeleton className="h-64 rounded-2xl" />

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.plans_title')}</h1>
        <p className="text-sm text-[var(--text-secondary)]">{t('settings.plans_subtitle')}</p>
      </div>

      <Card>
        <CardHeader><CardTitle>{t('settings.plans_card_title')}</CardTitle></CardHeader>
        <CardContent className="space-y-3">
          {plans.map((plan, idx) => (
            <div key={idx} className="flex flex-wrap items-center gap-2">
              <div className="space-y-1"><span className="block text-xs font-medium">{t('settings.plans_name')}</span><Input aria-label={t('settings.plans_name')} value={plan.name} onChange={(e) => updatePlan(idx, 'name', e.target.value)} placeholder={t('settings.plans_name_placeholder')} className="w-40" /></div>
              <div className="space-y-1"><span className="block text-xs font-medium">{t('settings.plans_price')}</span><Input aria-label={t('settings.plans_price')} value={plan.price} onChange={(e) => updatePlan(idx, 'price', e.target.value)} placeholder={t('settings.plans_price_placeholder')} className="w-28" /></div>
              <div className="space-y-1">
                <span className="block text-xs font-medium">{t('settings.plans_currency')}</span>
                <Select value={plan.currency} onValueChange={(v) => updatePlan(idx, 'currency', v)}>
                  <SelectTrigger aria-label={t('settings.plans_currency')} className="w-[90px]"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectItem value="USD">USD</SelectItem>
                    <SelectItem value="COP">COP</SelectItem>
                    <SelectItem value="EUR">EUR</SelectItem>
                  </SelectContent>
                </Select>
              </div>
              {plans.length > 1 && (
                <Button variant="ghost" size="icon" className="h-8 w-8 text-red-700 mt-5" aria-label={`${t('common.delete')}: ${plan.name}`} onClick={() => removePlan(idx)}><X className="h-4 w-4" /></Button>
              )}
            </div>
          ))}
          <Button variant="outline" size="sm" onClick={addPlan}><Plus className="h-4 w-4" strokeWidth={1.5} /> {t('settings.plans_add')}</Button>
        </CardContent>
      </Card>

      {/* Preview */}
      <Card>
        <CardContent className="p-5">
          <p className="text-xs font-medium text-[var(--text-tertiary)] mb-3">{t('settings.preview')}</p>
          <div className="flex flex-wrap gap-2">
            {plans.filter((p) => p.name).map((p, i) => (
              <Badge key={i} variant="secondary" className="text-sm px-3 py-1">
                {p.name}: {/^\d+([.,]\d+)?$/.test(p.price.trim()) ? `${p.price.trim()} ${p.currency}` : p.price}
              </Badge>
            ))}
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{t('settings.impact_card')}</CardTitle>
          <p className="text-sm text-[var(--text-secondary)]">{t('settings.impact_hint')}</p>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="flex items-center gap-3 text-sm">
            <Switch checked={impact.impactEnabled} onCheckedChange={(v) => setImpact({ ...impact, impactEnabled: v })} aria-labelledby="impact-on" />
            <span id="impact-on">{t('settings.impact_enabled')}</span>
          </div>
          {impact.impactEnabled && (
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <Field label={t('settings.impact_visits')} type="number" min={0} value={impact.impactMonthlyVisits} onChange={(e) => setImpact({ ...impact, impactMonthlyVisits: Number(e.target.value) })} />
              <Field label={t('settings.impact_rate')} type="number" min={0} max={100} step={0.1} value={impact.impactConversionRate} onChange={(e) => setImpact({ ...impact, impactConversionRate: Number(e.target.value) })} />
              <Field label={t('settings.impact_ticket')} type="number" min={0} value={impact.impactAvgTicket} onChange={(e) => setImpact({ ...impact, impactAvgTicket: Number(e.target.value) })} />
              <Field label={t('proposal.f_currency')} maxLength={3} value={impact.impactCurrency} onChange={(e) => setImpact({ ...impact, impactCurrency: e.target.value.toUpperCase() })} />
            </div>
          )}
        </CardContent>
      </Card>

      <Button onClick={save} disabled={saving}>
        {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />}
        {t('settings.plans_save')}
      </Button>
    </div>
  )
}
