import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Languages } from 'lucide-react'
import { useLanguagesStore } from '@/store/languagesStore'

/** Elige en qué idioma se editan los textos públicos. Con un solo idioma no aparece. */
export default function TextsLanguage({ value, dirty, onChange }: { value: string; dirty: boolean; onChange: (lang: string) => void }) {
  const { t } = useTranslation()
  const { languages, loaded, load } = useLanguagesStore()
  useEffect(() => { if (!loaded) void load() }, [loaded, load])
  if (languages.length < 2) return null

  return (
    <div className="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-[var(--border-default)] bg-[var(--bg-secondary)] px-4 py-3">
      <label htmlFor="texts-lang" className="flex items-center gap-2 text-sm font-medium text-[var(--text-primary)]">
        <Languages className="h-4 w-4 text-[var(--text-secondary)]" strokeWidth={1.5} /> {t('settings.texts_lang_label')}
      </label>
      <select
        id="texts-lang"
        value={value}
        onChange={(e) => { if (!dirty || window.confirm(t('settings.texts_lang_unsaved'))) onChange(e.target.value) }}
        className="h-9 rounded-lg border border-[var(--border-input)] bg-white px-3 text-sm"
      >
        {languages.map((l) => <option key={l.code} value={l.code}>{l.nativeName}</option>)}
      </select>
      <p className="text-xs text-[var(--text-secondary)]">{t('settings.texts_lang_hint')}</p>
    </div>
  )
}
