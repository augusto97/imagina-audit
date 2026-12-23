import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Switch } from '@/components/ui/switch'
import { apiError } from '@/lib/share'
import api from '@/lib/api'
import type { MonitorDetailData, MonitorRow } from '@/components/monitor/types'

const selectCls = 'h-9 w-full rounded-lg border border-[var(--border-default)] bg-white px-3 text-sm'

/** Alta y edición de un sitio vigilado. */
export default function MonitorForm({ monitor, onSaved, onCancel }: {
  monitor?: MonitorRow
  onSaved: (m: MonitorDetailData) => void
  onCancel: () => void
}) {
  const { t, i18n } = useTranslation()
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [f, setF] = useState({
    name: monitor?.name ?? '',
    url: monitor?.url ?? '',
    lang: monitor?.lang ?? i18n.language.slice(0, 2),
    frequency: monitor?.frequency ?? 'weekly',
    emails: monitor?.emails.join(', ') ?? '',
    notify: monitor?.notify ?? 'changes',
    dropPoints: monitor?.dropPoints ?? 5,
    isActive: monitor?.isActive ?? true,
  })
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => ({ ...x, [k]: v }))

  const submit = async (e: React.FormEvent) => {
    e.preventDefault()
    if (!f.url.trim()) { setError(t('monitor.url_required')); return }
    const emails = f.emails.split(/[,;\s]+/).filter(Boolean)
    const bad = emails.find((x) => !/^\S+@\S+\.\S+$/.test(x))
    if (bad) { toast.error(t('monitor.bad_email', { email: bad })); return }
    setSaving(true)
    try {
      const res = await api.post<{ data: MonitorDetailData }>('/admin/monitors.php', {
        ...f, emails, action: monitor ? 'update' : 'create', id: monitor?.id,
      })
      onSaved(res.data.data)
    } catch (err) {
      setError(apiError(err, t('monitor.save_error')))
    }
    setSaving(false)
  }

  return (
    <Card>
      <CardHeader><CardTitle>{t(monitor ? 'monitor.edit_title' : 'monitor.add_title')}</CardTitle></CardHeader>
      <CardContent>
        <form onSubmit={submit} className="space-y-4" noValidate>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label={t('monitor.f_url')} value={f.url} onChange={(e) => { set('url', e.target.value); setError('') }} placeholder="https://" error={error} required
              hint={monitor ? t('monitor.f_url_hint') : undefined} inputMode="url" />
            <Field label={t('monitor.f_name')} value={f.name} onChange={(e) => set('name', e.target.value)} placeholder={t('monitor.f_name_placeholder')} />
            <Field label={t('monitor.f_emails')} value={f.emails} onChange={(e) => set('emails', e.target.value)} hint={t('monitor.f_emails_hint')} placeholder="cliente@empresa.com, equipo@agencia.com" wrapperClassName="sm:col-span-2" />
            <div className="space-y-1.5">
              <label htmlFor="mon-freq" className="block text-sm font-medium">{t('monitor.f_frequency')}</label>
              <select id="mon-freq" className={selectCls} value={f.frequency} onChange={(e) => set('frequency', e.target.value as 'weekly')}>
                <option value="weekly">{t('monitor.weekly')}</option>
                <option value="monthly">{t('monitor.monthly')}</option>
              </select>
            </div>
            <div className="space-y-1.5">
              <label htmlFor="mon-notify" className="block text-sm font-medium">{t('monitor.f_notify')}</label>
              <select id="mon-notify" className={selectCls} value={f.notify} onChange={(e) => set('notify', e.target.value as 'changes')}>
                <option value="changes">{t('monitor.notify_changes')}</option>
                <option value="always">{t('monitor.notify_always')}</option>
              </select>
            </div>
            <Field label={t('monitor.f_drop')} type="number" min={1} max={50} value={f.dropPoints} onChange={(e) => set('dropPoints', Number(e.target.value))} hint={t('monitor.f_drop_hint')} />
            <div className="space-y-1.5">
              <label htmlFor="mon-lang" className="block text-sm font-medium">{t('monitor.f_lang')}</label>
              <select id="mon-lang" className={selectCls} value={f.lang} onChange={(e) => set('lang', e.target.value)}>
                <option value="es">Español</option>
                <option value="en">English</option>
              </select>
            </div>
          </div>
          {monitor && (
            <div className="flex items-center gap-3 text-sm">
              <Switch checked={f.isActive} onCheckedChange={(v) => set('isActive', v)} aria-labelledby="mon-active" />
              <span id="mon-active">{t('monitor.f_active')}</span>
            </div>
          )}
          <div className="flex gap-2">
            <Button type="submit" disabled={saving}>{saving && <Loader2 className="h-4 w-4 animate-spin" />} {t(monitor ? 'common.save' : 'monitor.add_button')}</Button>
            <Button type="button" variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button>
          </div>
        </form>
      </CardContent>
    </Card>
  )
}
