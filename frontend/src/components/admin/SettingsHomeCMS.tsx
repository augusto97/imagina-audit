import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2, Save, Search, FileText, Eye, Globe, Layout as LayoutIcon } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useAdmin } from '@/hooks/useAdmin'
import { useConfigStore } from '@/store/configStore'
import { renderStyledText } from '@/lib/styled-text'

interface HomeForm {
  seoTitle: string
  seoDescription: string
  seoOgImage: string
  heroHeadline: string
  heroSubheadline: string
  formButtonText: string
  formMicrocopy: string
  featuresTitle: string
  trustText: string
  formPlaceholderUrl: string
  formPlaceholderName: string
  formPlaceholderEmail: string
  formPlaceholderWhatsapp: string
  headerCompareText: string
  headerExternalText: string
  headerExternalUrl: string
  footerTagline: string
  footerExperienceText: string
  footerPrivacyUrl: string
  footerPrivacyText: string
}

const FIELD_LIMITS = {
  seoTitle: 70,       // Google corta ~60-70 chars
  seoDescription: 160,
}

const SETTING_KEYS: Record<keyof HomeForm, string> = {
  seoTitle: 'homeSeoTitle',
  seoDescription: 'homeSeoDescription',
  seoOgImage: 'homeSeoOgImage',
  heroHeadline: 'homeHeroHeadline',
  heroSubheadline: 'homeHeroSubheadline',
  formButtonText: 'homeFormButtonText',
  formMicrocopy: 'homeFormMicrocopy',
  featuresTitle: 'homeFeaturesTitle',
  trustText: 'homeTrustText',
  formPlaceholderUrl: 'formPlaceholderUrl',
  formPlaceholderName: 'formPlaceholderName',
  formPlaceholderEmail: 'formPlaceholderEmail',
  formPlaceholderWhatsapp: 'formPlaceholderWhatsapp',
  headerCompareText: 'headerCompareText',
  headerExternalText: 'headerExternalText',
  headerExternalUrl: 'headerExternalUrl',
  footerTagline: 'footerTagline',
  footerExperienceText: 'footerExperienceText',
  footerPrivacyUrl: 'footerPrivacyUrl',
  footerPrivacyText: 'footerPrivacyText',
}

export default function SettingsHomeCMS() {
  const { t } = useTranslation()
  const { fetchSettings, updateSettings } = useAdmin()
  const reloadConfig = useConfigStore((s) => s.reload)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [form, setForm] = useState<HomeForm>({
    seoTitle: '', seoDescription: '', seoOgImage: '',
    heroHeadline: '', heroSubheadline: '',
    formButtonText: '', formMicrocopy: '',
    featuresTitle: '', trustText: '',
    formPlaceholderUrl: '', formPlaceholderName: '',
    formPlaceholderEmail: '', formPlaceholderWhatsapp: '',
    headerCompareText: '', headerExternalText: '', headerExternalUrl: '',
    footerTagline: '', footerExperienceText: '',
    footerPrivacyUrl: '', footerPrivacyText: '',
  })

  useEffect(() => {
    fetchSettings().then((data: Record<string, string>) => {
      setForm({
        seoTitle:        data.homeSeoTitle        ?? data.home_seo_title        ?? '',
        seoDescription:  data.homeSeoDescription  ?? data.home_seo_description  ?? '',
        seoOgImage:      data.homeSeoOgImage      ?? data.home_seo_og_image     ?? '',
        heroHeadline:    data.homeHeroHeadline    ?? data.home_hero_headline    ?? '',
        heroSubheadline: data.homeHeroSubheadline ?? data.home_hero_subheadline ?? '',
        formButtonText:  data.homeFormButtonText  ?? data.home_form_button_text ?? '',
        formMicrocopy:   data.homeFormMicrocopy   ?? data.home_form_microcopy   ?? '',
        featuresTitle:   data.homeFeaturesTitle   ?? data.home_features_title   ?? '',
        trustText:       data.homeTrustText       ?? data.home_trust_text       ?? '',
        formPlaceholderUrl:      data.formPlaceholderUrl      ?? data.form_placeholder_url      ?? '',
        formPlaceholderName:     data.formPlaceholderName     ?? data.form_placeholder_name     ?? '',
        formPlaceholderEmail:    data.formPlaceholderEmail    ?? data.form_placeholder_email    ?? '',
        formPlaceholderWhatsapp: data.formPlaceholderWhatsapp ?? data.form_placeholder_whatsapp ?? '',
        headerCompareText:    data.headerCompareText     ?? data.header_compare_text     ?? '',
        headerExternalText:   data.headerExternalText    ?? data.header_external_text    ?? '',
        headerExternalUrl:    data.headerExternalUrl     ?? data.header_external_url     ?? '',
        footerTagline:        data.footerTagline         ?? data.footer_tagline          ?? '',
        footerExperienceText: data.footerExperienceText  ?? data.footer_experience_text  ?? '',
        footerPrivacyUrl:     data.footerPrivacyUrl      ?? data.footer_privacy_url      ?? '',
        footerPrivacyText:    data.footerPrivacyText     ?? data.footer_privacy_text     ?? '',
      })
      setLoading(false)
    })
  }, [fetchSettings])

  const update = <K extends keyof HomeForm>(key: K, value: HomeForm[K]) => {
    setForm((f) => ({ ...f, [key]: value }))
  }

  const save = async () => {
    setSaving(true)
    try {
      const payload: Record<string, string> = {}
      for (const k of Object.keys(SETTING_KEYS) as (keyof HomeForm)[]) {
        payload[SETTING_KEYS[k]] = form[k]
      }
      await updateSettings(payload)
      toast.success(t('settings.home_saved'))
      reloadConfig()
    } catch { toast.error(t('settings.save_error')) }
    setSaving(false)
  }

  if (loading) return <Skeleton className="h-96 rounded-2xl" />

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.home_title')}</h1>
        <p className="text-sm text-[var(--text-secondary)] mt-1">
          {t('settings.home_subtitle', { origin: window.location.origin })}
        </p>
      </div>

      <Tabs defaultValue="seo">
        <TabsList>
          <TabsTrigger value="seo"><Search className="h-4 w-4 mr-1" strokeWidth={1.5} /> {t('settings.home_tab_seo')}</TabsTrigger>
          <TabsTrigger value="texts"><FileText className="h-4 w-4 mr-1" strokeWidth={1.5} /> {t('settings.home_tab_texts')}</TabsTrigger>
          <TabsTrigger value="form"><Globe className="h-4 w-4 mr-1" strokeWidth={1.5} /> {t('settings.home_tab_form')}</TabsTrigger>
          <TabsTrigger value="nav"><LayoutIcon className="h-4 w-4 mr-1" strokeWidth={1.5} /> {t('settings.home_tab_nav')}</TabsTrigger>
          <TabsTrigger value="preview"><Eye className="h-4 w-4 mr-1" strokeWidth={1.5} /> {t('settings.home_tab_preview')}</TabsTrigger>
        </TabsList>

        {/* SEO */}
        <TabsContent value="seo">
          <Card>
            <CardHeader><CardTitle>{t('settings.home_seo_card')}</CardTitle></CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <Label>{t('settings.home_seo_title')}</Label>
                  <span className={`text-[11px] ${form.seoTitle.length > FIELD_LIMITS.seoTitle ? 'text-red-700' : 'text-[var(--text-tertiary)]'}`}>
                    {form.seoTitle.length} / {FIELD_LIMITS.seoTitle}
                  </span>
                </div>
                <Input
                  value={form.seoTitle}
                  onChange={(e) => update('seoTitle', e.target.value)}
                  placeholder={t('settings.home_seo_title_placeholder')}
                />
              </div>

              <div className="space-y-1.5">
                <div className="flex items-center justify-between">
                  <Label>{t('settings.home_seo_description')}</Label>
                  <span className={`text-[11px] ${form.seoDescription.length > FIELD_LIMITS.seoDescription ? 'text-red-700' : 'text-[var(--text-tertiary)]'}`}>
                    {form.seoDescription.length} / {FIELD_LIMITS.seoDescription}
                  </span>
                </div>
                <Textarea
                  rows={3}
                  value={form.seoDescription}
                  onChange={(e) => update('seoDescription', e.target.value)}
                  placeholder={t('settings.home_seo_description_placeholder')}
                />
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="f-home-seo-og-image">{t('settings.home_seo_og_image')}</Label>
                <Input id="f-home-seo-og-image"
                  value={form.seoOgImage}
                  onChange={(e) => update('seoOgImage', e.target.value)}
                  placeholder={t('settings.home_seo_og_image_placeholder')}
                />
                <p className="text-xs text-[var(--text-tertiary)]">
                  {t('settings.home_seo_og_image_hint')}
                </p>
              </div>

              {/* Preview Google */}
              <div className="mt-6 rounded-lg border border-[var(--border-default)] bg-white p-4">
                <p className="text-[11px] uppercase tracking-wider text-[var(--text-tertiary)] mb-2">{t('settings.home_seo_google_preview')}</p>
                <div className="font-serif">
                  <div className="text-[13px] text-[#4d5156]">{window.location.hostname}</div>
                  <div className="text-[18px] text-[#1a0dab] truncate">{form.seoTitle || t('settings.home_seo_title_fallback')}</div>
                  <div className="text-[13px] text-[#4d5156] line-clamp-2">{form.seoDescription || t('settings.home_seo_description_fallback')}</div>
                </div>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        {/* Textos */}
        <TabsContent value="texts">
          <Card>
            <CardHeader>
              <CardTitle>{t('settings.home_texts_card')}</CardTitle>
              <div className="mt-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-secondary)] p-3 text-xs text-[var(--text-secondary)]">
                <p className="font-medium text-[var(--text-primary)] mb-1">{t('settings.home_texts_highlight_title')}</p>
                <p
                  dangerouslySetInnerHTML={{
                    __html: t('settings.home_texts_highlight_body')
                      .replace(/<code>/g, '<code class="px-1 py-0.5 bg-white rounded font-mono">')
                      .replace(/<accent>/g, '<span class="text-[var(--accent-strong)] font-semibold">')
                      .replace(/<\/accent>/g, '</span>')
                      .replace(/<yellow>/g, '<span class="highlight-yellow">')
                      .replace(/<\/yellow>/g, '</span>')
                  }}
                />
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-1.5">
                <Label htmlFor="f-home-texts-hero-headline">{t('settings.home_texts_hero_headline')}</Label>
                <Input id="f-home-texts-hero-headline" value={form.heroHeadline} onChange={(e) => update('heroHeadline', e.target.value)} />
                <p className="text-xs text-[var(--text-tertiary)]">{t('settings.home_texts_hero_headline_hint')}</p>
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="f-home-texts-hero-subheadline">{t('settings.home_texts_hero_subheadline')}</Label>
                <Textarea id="f-home-texts-hero-subheadline" rows={2} value={form.heroSubheadline} onChange={(e) => update('heroSubheadline', e.target.value)} />
              </div>

              <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-texts-form-btn">{t('settings.home_texts_form_btn')}</Label>
                  <Input id="f-home-texts-form-btn" value={form.formButtonText} onChange={(e) => update('formButtonText', e.target.value)} />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-texts-form-microcopy">{t('settings.home_texts_form_microcopy')}</Label>
                  <Input id="f-home-texts-form-microcopy" value={form.formMicrocopy} onChange={(e) => update('formMicrocopy', e.target.value)} />
                </div>
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="f-home-texts-features-title">{t('settings.home_texts_features_title')}</Label>
                <Input id="f-home-texts-features-title" value={form.featuresTitle} onChange={(e) => update('featuresTitle', e.target.value)} />
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="f-home-texts-trust">{t('settings.home_texts_trust')}</Label>
                <Input id="f-home-texts-trust" value={form.trustText} onChange={(e) => update('trustText', e.target.value)} />
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        {/* Formulario */}
        <TabsContent value="form">
          <Card>
            <CardHeader>
              <CardTitle>{t('settings.home_form_card')}</CardTitle>
              <p className="text-xs text-[var(--text-tertiary)] mt-1">
                {t('settings.home_form_card_hint')}
              </p>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="space-y-1.5">
                <Label htmlFor="f-home-form-url">{t('settings.home_form_url')}</Label>
                <Input id="f-home-form-url" value={form.formPlaceholderUrl} onChange={(e) => update('formPlaceholderUrl', e.target.value)} />
              </div>
              <div className="grid gap-4 sm:grid-cols-3">
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-form-name">{t('settings.home_form_name')}</Label>
                  <Input id="f-home-form-name" value={form.formPlaceholderName} onChange={(e) => update('formPlaceholderName', e.target.value)} />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-form-email">{t('settings.home_form_email')}</Label>
                  <Input id="f-home-form-email" value={form.formPlaceholderEmail} onChange={(e) => update('formPlaceholderEmail', e.target.value)} />
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-form-whatsapp">{t('settings.home_form_whatsapp')}</Label>
                  <Input id="f-home-form-whatsapp" value={form.formPlaceholderWhatsapp} onChange={(e) => update('formPlaceholderWhatsapp', e.target.value)} />
                </div>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        {/* Header + Footer */}
        <TabsContent value="nav">
          <div className="space-y-4">
            <Card>
              <CardHeader><CardTitle>{t('settings.home_nav_header_card')}</CardTitle></CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-nav-compare">{t('settings.home_nav_compare')}</Label>
                  <Input id="f-home-nav-compare" value={form.headerCompareText} onChange={(e) => update('headerCompareText', e.target.value)} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-1.5">
                    <Label htmlFor="f-home-nav-ext-text">{t('settings.home_nav_ext_text')}</Label>
                    <Input id="f-home-nav-ext-text" value={form.headerExternalText} onChange={(e) => update('headerExternalText', e.target.value)} />
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="f-home-nav-ext-url">{t('settings.home_nav_ext_url')}</Label>
                    <Input id="f-home-nav-ext-url" value={form.headerExternalUrl} onChange={(e) => update('headerExternalUrl', e.target.value)} placeholder="https://..." />
                  </div>
                </div>
              </CardContent>
            </Card>

            <Card>
              <CardHeader><CardTitle>{t('settings.home_nav_footer_card')}</CardTitle></CardHeader>
              <CardContent className="space-y-4">
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-nav-footer-tagline">{t('settings.home_nav_footer_tagline')}</Label>
                  <Input id="f-home-nav-footer-tagline" value={form.footerTagline} onChange={(e) => update('footerTagline', e.target.value)} />
                  <p className="text-xs text-[var(--text-tertiary)]">{t('settings.home_nav_footer_tagline_hint')}</p>
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="f-home-nav-footer-experience">{t('settings.home_nav_footer_experience')}</Label>
                  <Input id="f-home-nav-footer-experience" value={form.footerExperienceText} onChange={(e) => update('footerExperienceText', e.target.value)} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                  <div className="space-y-1.5">
                    <Label htmlFor="f-home-nav-footer-privacy-text">{t('settings.home_nav_footer_privacy_text')}</Label>
                    <Input id="f-home-nav-footer-privacy-text" value={form.footerPrivacyText} onChange={(e) => update('footerPrivacyText', e.target.value)} />
                    <p className="text-xs text-[var(--text-tertiary)]">{t('settings.home_nav_footer_privacy_text_hint')}</p>
                  </div>
                  <div className="space-y-1.5">
                    <Label htmlFor="f-home-nav-footer-privacy-url">{t('settings.home_nav_footer_privacy_url')}</Label>
                    <Input id="f-home-nav-footer-privacy-url" value={form.footerPrivacyUrl} onChange={(e) => update('footerPrivacyUrl', e.target.value)} placeholder="https://..." />
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        {/* Preview — una maqueta visual del home real con los textos editados */}
        <TabsContent value="preview">
          <Card>
            <CardHeader>
              <CardTitle>{t('settings.home_preview_card')}</CardTitle>
              <p className="text-xs text-[var(--text-tertiary)] mt-1">
                {t('settings.home_preview_hint')}
              </p>
            </CardHeader>
            <CardContent>
              <HomePreview form={form} />
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <Button onClick={save} disabled={saving}>
        {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />}
        {t('settings.home_save_changes')}
      </Button>
    </div>
  )
}

/**
 * Maqueta simplificada del home público con los textos que el admin está
 * editando. Replica la estructura visual del HomePage real: hero + grid
 * de 8 módulos + trust bar.
 */
function HomePreview({ form }: { form: HomeForm }) {
  const { t } = useTranslation()
  const moduleIds = ['security', 'performance', 'seo', 'wordpress', 'mobile', 'infrastructure', 'conversion', 'page_health']
  const moduleLabels: Record<string, { icon: string; name: string }> = {
    security: { icon: '🛡️', name: 'Seguridad' },
    performance: { icon: '⚡', name: 'Rendimiento' },
    seo: { icon: '🔍', name: 'SEO' },
    wordpress: { icon: '🧩', name: 'WordPress' },
    mobile: { icon: '📱', name: 'Móvil' },
    infrastructure: { icon: '🖥️', name: 'Infraestructura' },
    conversion: { icon: '📊', name: 'Conversión' },
    page_health: { icon: '🩺', name: 'Salud de Página' },
  }
  const microItems = (form.formMicrocopy || '').split(/\s*[·•|]\s*/).filter(Boolean)
  const tools = ['Elementor', 'WP Rocket', 'Rank Math', 'Gravity Forms', 'Cloudflare', 'WooCommerce']

  return (
    <div className="rounded-xl border border-[var(--border-default)] overflow-hidden shadow-sm">
      {/* Fake browser chrome */}
      <div className="flex items-center gap-1.5 bg-[#ececec] px-3 py-1.5 border-b border-[var(--border-default)]">
        <span className="h-2.5 w-2.5 rounded-full bg-[#ff5f57]" />
        <span className="h-2.5 w-2.5 rounded-full bg-[#ffbd2e]" />
        <span className="h-2.5 w-2.5 rounded-full bg-[#28c840]" />
        <span className="ml-3 text-[11px] text-[#595959] font-mono">{window.location.hostname}/</span>
      </div>

      {/* Hero */}
      <div className="bg-gradient-to-b from-white to-[var(--bg-secondary)] px-8 py-12 text-center">
        <h1 className="text-2xl sm:text-4xl font-bold text-[var(--text-primary)]">
          {form.heroHeadline ? renderStyledText(form.heroHeadline) : <span className="italic text-[var(--text-tertiary)]">{t('settings.home_preview_empty_headline')}</span>}
        </h1>
        <p className="mx-auto mt-3 max-w-xl text-sm sm:text-base text-[var(--text-secondary)]">
          {form.heroSubheadline ? renderStyledText(form.heroSubheadline) : <span className="italic">{t('settings.home_preview_empty_subheadline')}</span>}
        </p>

        {/* Form fake */}
        <div className="mx-auto mt-8 max-w-md rounded-xl border border-[var(--border-default)] bg-white p-4 shadow-sm">
          <div className="rounded border border-[var(--border-default)] px-3 py-2 text-left text-xs text-[var(--text-tertiary)]">
            {form.formPlaceholderUrl || 'https://tusitio.com'}
          </div>
          <button className="mt-3 w-full rounded px-5 py-2.5 text-sm font-medium text-white" style={{ backgroundColor: 'var(--accent-primary)' }}>
            {form.formButtonText || t('settings.home_preview_empty_btn')}
          </button>
          <div className="mt-3 flex flex-wrap justify-center gap-x-3 gap-y-1 text-[11px] text-[var(--text-tertiary)]">
            {microItems.length > 0 ? microItems.map((m) => <span key={m}>{m}</span>) : <span className="italic">{t('settings.home_preview_empty_microcopy')}</span>}
          </div>
        </div>
      </div>

      {/* Features */}
      <div className="bg-white px-8 py-10">
        <h2 className="mb-6 text-center text-lg sm:text-xl font-bold text-[var(--text-primary)]">
          {form.featuresTitle ? renderStyledText(form.featuresTitle) : <span className="italic text-[var(--text-tertiary)]">{t('settings.home_preview_empty_features')}</span>}
        </h2>
        <div className="mx-auto grid max-w-2xl grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3">
          {moduleIds.map((id) => (
            <div key={id} className="flex flex-col items-center gap-1 rounded-lg border border-[var(--border-default)] bg-white p-3 text-center">
              <span className="text-xl">{moduleLabels[id].icon}</span>
              <span className="text-[11px] font-semibold text-[var(--text-primary)]">{moduleLabels[id].name}</span>
            </div>
          ))}
        </div>
      </div>

      {/* Trust bar */}
      <div className="border-t border-[var(--border-default)] bg-[var(--bg-secondary)] px-8 py-8 text-center">
        <p className="text-xs sm:text-sm font-medium text-[var(--text-secondary)]">
          {form.trustText ? renderStyledText(form.trustText) : <span className="italic text-[var(--text-tertiary)]">{t('settings.home_preview_empty_trust')}</span>}
        </p>
        <div className="mt-3 flex flex-wrap items-center justify-center gap-2">
          {tools.map((t) => (
            <span key={t} className="rounded-full border border-[var(--border-default)] bg-white px-3 py-1 text-[10px] font-medium text-[var(--text-secondary)]">{t}</span>
          ))}
        </div>
      </div>
    </div>
  )
}
