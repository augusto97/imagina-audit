import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { Loader2, Save } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/components/ui/tabs'
import { useAdmin } from '@/hooks/useAdmin'
import { Skeleton } from '@/components/ui/skeleton'
import { MODULE_NAMES } from '@/lib/constants'
import { useConfigStore } from '@/store/configStore'
import { ModuleIcon } from '@/components/ModuleIcon'
import TextsLanguage from './TextsLanguage'

const moduleIds = ['wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health']

export default function SettingsMessages() {
  const { t, i18n } = useTranslation()
  const [lang, setLang] = useState(i18n.language.slice(0, 2))
  const reloadConfig = useConfigStore((s) => s.reload)
  const { fetchSettings, updateSettings } = useAdmin()
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const { register, handleSubmit, reset, watch, formState: { isDirty } } = useForm()

  useEffect(() => {
    let active = true
    fetchSettings(lang).then((data: Record<string, unknown>) => {
      if (!active || !data) return
      const flat: Record<string, unknown> = {}
      const msgs = data.salesMessages as Record<string, string> || {}
      for (const id of moduleIds) flat[`sales_${id}`] = msgs[id] || ''
      flat.ctaTitle = data.ctaTitle
      flat.ctaDescription = data.ctaDescription
      flat.ctaButtonWhatsappText = data.ctaButtonWhatsappText
      flat.ctaButtonPlansText = data.ctaButtonPlansText
      reset(flat)
      setLoading(false)
    })
    return () => { active = false }
  }, [fetchSettings, reset, lang])

  const onSubmit = async (data: Record<string, unknown>) => {
    setSaving(true)
    try {
      const salesMessages: Record<string, string> = {}
      for (const id of moduleIds) {
        salesMessages[id] = (data[`sales_${id}`] as string) || ''
      }
      await updateSettings({
        textsLang: lang,
        salesMessages,
        ctaTitle: data.ctaTitle,
        ctaDescription: data.ctaDescription,
        ctaButtonWhatsappText: data.ctaButtonWhatsappText,
        ctaButtonPlansText: data.ctaButtonPlansText,
      })
      reset(data)
      toast.success(t('settings.messages_saved'))
      void reloadConfig()
    } catch { toast.error(t('settings.save_error')) }
    setSaving(false)
  }

  if (loading) return <div className="space-y-4">{[...Array(4)].map((_, i) => <Skeleton key={i} className="h-24 rounded-xl" />)}</div>

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.messages_title')}</h1>
        <p className="text-sm text-[var(--text-secondary)] mt-1">{t('settings.messages_subtitle')}</p>
      </div>

      <TextsLanguage value={lang} dirty={isDirty} onChange={setLang} />

      <form onSubmit={handleSubmit(onSubmit)} className="space-y-6">
        <Tabs defaultValue="modules">
          <TabsList>
            <TabsTrigger value="modules">{t('settings.messages_tab_modules')}</TabsTrigger>
            <TabsTrigger value="cta">{t('settings.messages_tab_cta')}</TabsTrigger>
          </TabsList>

          <TabsContent value="modules">
            <Card>
              <CardContent className="space-y-5 pt-6">
                {moduleIds.map((id) => {
                  const name = t(`public.module_name_${id}`, { defaultValue: MODULE_NAMES[id] })
                  return (
                    <div key={id} className="space-y-1.5">
                      <Label htmlFor={`f-sales-${id}`} className="flex items-center gap-2">
                        <ModuleIcon id={id} className="h-4 w-4 text-[var(--text-secondary)]" />
                        {name}
                      </Label>
                      <Textarea id={`f-sales-${id}`} {...register(`sales_${id}`)} rows={3} placeholder={t('settings.messages_module_placeholder', { name })} />
                    </div>
                  )
                })}
              </CardContent>
            </Card>
          </TabsContent>

          <TabsContent value="cta">
            <Card>
              <CardHeader><CardTitle>{t('settings.messages_cta_card_title')}</CardTitle></CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-1.5">
                  <Label htmlFor="f-messages-cta-title-label">{t('settings.messages_cta_title_label')}</Label>
                  <Input id="f-messages-cta-title-label" {...register('ctaTitle')} />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="f-messages-cta-description-label">{t('settings.messages_cta_description_label')}</Label>
                  <Textarea id="f-messages-cta-description-label" {...register('ctaDescription')} rows={3} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-1.5">
                    <Label htmlFor="f-messages-cta-btn-whatsapp">{t('settings.messages_cta_btn_whatsapp')}</Label>
                    <Input id="f-messages-cta-btn-whatsapp" {...register('ctaButtonWhatsappText')} />
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="f-messages-cta-btn-plans">{t('settings.messages_cta_btn_plans')}</Label>
                    <Input id="f-messages-cta-btn-plans" {...register('ctaButtonPlansText')} />
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Preview */}
            <Card className="mt-4 border-[var(--accent-primary)]/20 bg-gradient-to-br from-[#F0FDFE] to-white">
              <CardContent className="text-center pt-6">
                <p className="text-xs font-medium text-[var(--text-tertiary)] mb-3">{t('settings.preview')}</p>
                <h3 className="text-lg font-bold text-[var(--text-primary)]">{watch('ctaTitle') as string || t('settings.messages_preview_title')}</h3>
                <p className="mt-2 text-sm text-[var(--text-secondary)]">{watch('ctaDescription') as string || t('settings.messages_preview_description')}</p>
                <div className="mt-4 flex flex-wrap justify-center gap-2">
                  <Button size="sm" variant="success">{watch('ctaButtonWhatsappText') as string || t('settings.messages_preview_whatsapp')}</Button>
                  <Button size="sm" variant="outline">{watch('ctaButtonPlansText') as string || t('settings.messages_preview_plans')}</Button>
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>

        <Button type="submit" disabled={saving}>
          {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />}
          {t('settings.messages_save')}
        </Button>
      </form>
    </div>
  )
}
