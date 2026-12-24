import { useCallback, useEffect, useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ArrowLeft, ChevronRight, Loader2, RotateCcw, Save, Search } from 'lucide-react'
import { toast } from 'sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Skeleton } from '@/components/ui/skeleton'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { Textarea } from '@/components/ui/textarea'
import api from '@/lib/api'
import { Markdown } from '@/lib/markdown'
import { apiError } from '@/lib/share'
import { useLanguagesStore } from '@/store/languagesStore'
import { ModuleIcon } from '@/components/ModuleIcon'
import { forgetGuides } from './report/StepGuide'

const ENDPOINT = '/admin/guides.php'

interface Guide {
  id: string
  names: string[]
  module: string
  area: string
  body: string
  original: string
  custom: boolean
}
type GuidesResponse = { data: { guides: Guide[] } }

const plain = (s: string) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

/** Guías "cómo arreglarlo" del informe técnico: leerlas y adaptarlas a la agencia. */
export default function SettingsGuides() {
  const { t, i18n } = useTranslation()
  const [lang, setLang] = useState(i18n.language)
  const [guides, setGuides] = useState<Guide[] | null>(null)
  const [query, setQuery] = useState('')
  const [editing, setEditing] = useState<string | null>(null)
  const [draft, setDraft] = useState('')
  const [busy, setBusy] = useState('')
  const languages = useLanguagesStore((s) => s.languages)

  useEffect(() => {
    let active = true
    setGuides(null)
    api.get<GuidesResponse>(ENDPOINT, { params: { lang } })
      .then((r) => { if (active) setGuides(r.data.data.guides) })
      .catch((err) => { if (active) { setGuides([]); toast.error(apiError(err, t('settings.guides_load_error'))) } })
    return () => { active = false }
    // i18n.language: los nombres llegan en el idioma de la pantalla.
  }, [lang, i18n.language, t])

  const current = guides?.find((g) => g.id === editing) ?? null
  useEffect(() => { if (current) setDraft(current.body) }, [current])
  const dirty = !!current && draft !== current.body

  const leave = useCallback((next: () => void) => {
    if (!dirty || confirm(t('settings.guides_discard'))) next()
  }, [dirty, t])

  // Cerrar la pestaña con cambios a medias también avisa.
  useEffect(() => {
    if (!dirty) return
    const warn = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [dirty])

  const areas = useMemo(() => {
    const q = plain(query.trim())
    const out = new Map<string, { name: string; items: Guide[] }>()
    for (const g of guides ?? []) {
      if (q && !plain([...g.names, g.area, g.body].join(' ')).includes(q)) continue
      if (!out.has(g.module)) out.set(g.module, { name: g.area, items: [] })
      out.get(g.module)!.items.push(g)
    }
    return [...out]
  }, [guides, query])

  const send = async (name: string, request: () => Promise<{ data: GuidesResponse }>, done: string) => {
    setBusy(name)
    try {
      setGuides((await request()).data.data.guides)
      forgetGuides()
      toast.success(done)
    } catch (err) {
      toast.error(apiError(err, t('settings.save_error')))
    }
    setBusy('')
  }

  if (current) {
    return (
      <div className="space-y-5">
        <Button variant="ghost" size="sm" onClick={() => leave(() => setEditing(null))}>
          <ArrowLeft className="h-4 w-4" strokeWidth={1.5} /> {t('settings.guides_back')}
        </Button>
        <div>
          <h1 className="text-2xl font-bold text-[var(--text-primary)]">{current.names[0]}</h1>
          <p className="mt-1 text-sm text-[var(--text-secondary)]">
            {current.area} · {languages.find((l) => l.code === lang)?.nativeName ?? lang}
            {current.names.length > 1 && ` · ${t('settings.guides_also', { list: current.names.slice(1).join(', ') })}`}
          </p>
        </div>
        <Tabs defaultValue="preview">
          <TabsList>
            <TabsTrigger value="preview">{t('settings.preview')}</TabsTrigger>
            <TabsTrigger value="edit">{t('settings.guides_edit')}</TabsTrigger>
          </TabsList>
          <TabsContent value="preview">
            <Card><CardContent className="max-w-3xl pt-6">
              {draft.trim() ? <Markdown source={draft} /> : <p className="text-sm text-[var(--text-secondary)]">{t('settings.guides_empty')}</p>}
            </CardContent></Card>
          </TabsContent>
          <TabsContent value="edit">
            <Card><CardContent className="space-y-2 pt-6">
              <Label htmlFor="guide-body">{t('settings.guides_text')}</Label>
              <Textarea id="guide-body" value={draft} onChange={(e) => setDraft(e.target.value)} rows={22} maxLength={20000} spellCheck
                aria-describedby="guide-help" className="font-mono text-[13px] leading-relaxed" />
              <p id="guide-help" className="text-xs text-[var(--text-secondary)]">{t('settings.guides_help')}</p>
            </CardContent></Card>
          </TabsContent>
        </Tabs>
        <div className="flex flex-wrap items-center gap-2">
          <Button disabled={!dirty || !!busy}
            onClick={() => send('save', () => api.put<GuidesResponse>(ENDPOINT, { id: current.id, lang, body: draft }), t('common.saved'))}>
            {busy === 'save' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" strokeWidth={1.5} />} {t('common.save')}
          </Button>
          {current.custom && (
            <Button variant="outline" disabled={!!busy} onClick={() => {
              if (confirm(t('settings.guides_restore_confirm'))) {
                void send('restore', () => api.delete<GuidesResponse>(ENDPOINT, { params: { id: current.id, lang } }), t('settings.guides_restored'))
              }
            }}>
              {busy === 'restore' ? <Loader2 className="h-4 w-4 animate-spin" /> : <RotateCcw className="h-4 w-4" strokeWidth={1.5} />} {t('settings.guides_restore')}
            </Button>
          )}
        </div>
      </div>
    )
  }

  return (
    <div className="space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.guides_title')}</h1>
        <p className="mt-1 max-w-3xl text-sm text-[var(--text-secondary)]">{t('settings.guides_subtitle')}</p>
      </div>
      <Tabs value={lang} onValueChange={setLang} className="gap-5">
      <div className="flex flex-wrap items-center gap-3">
        <div className="relative w-full sm:w-80">
          <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-tertiary)]" strokeWidth={1.5} />
          <Input type="search" className="pl-9" value={query} onChange={(e) => setQuery(e.target.value)}
            placeholder={t('settings.guides_search')} aria-label={t('settings.guides_search')} />
        </div>
        <TabsList aria-label={t('settings.guides_language')}>
          {languages.map((l) => <TabsTrigger key={l.code} value={l.code}>{l.nativeName}</TabsTrigger>)}
        </TabsList>
      </div>

      <TabsContent value={lang} className="space-y-5">
      {!guides ? [...Array(3)].map((_, i) => <Skeleton key={i} className="h-40 rounded-2xl" />)
        : areas.length === 0 ? <p className="py-10 text-center text-sm text-[var(--text-secondary)]">{t('settings.guides_none')}</p>
        : areas.map(([module, area]) => (
          <Card key={module}>
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-base"><ModuleIcon id={module} className="h-4 w-4 text-[var(--text-secondary)]" /> {area.name}</CardTitle>
            </CardHeader>
            <CardContent>
              <ul className="divide-y divide-[var(--border-default)]">
                {area.items.map((g) => (
                  <li key={g.id}>
                    <button type="button" onClick={() => setEditing(g.id)}
                      className="flex min-h-11 w-full cursor-pointer items-center gap-3 rounded-md px-2 py-2 text-left hover:bg-[var(--bg-secondary)]">
                      <span className="min-w-0 flex-1">
                        <span className="block text-sm font-medium text-[var(--text-primary)]">{g.names[0]}</span>
                        {g.names.length > 1 && <span className="block text-xs text-[var(--text-secondary)]">{g.names.slice(1).join(', ')}</span>}
                      </span>
                      {!g.body.trim() ? <Badge variant="secondary">{t('settings.guides_hidden')}</Badge>
                        : g.custom && <Badge variant="secondary">{t('settings.guides_custom')}</Badge>}
                      <ChevronRight className="h-4 w-4 shrink-0 text-[var(--text-tertiary)]" strokeWidth={1.5} />
                    </button>
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        ))}
      </TabsContent>
      </Tabs>
    </div>
  )
}
