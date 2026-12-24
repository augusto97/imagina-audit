import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Loader2, Package, RefreshCw, Download, Copy, Check, ExternalLink } from 'lucide-react'
import { toast } from 'sonner'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Badge } from '@/components/ui/badge'
import { Skeleton } from '@/components/ui/skeleton'
import { useAdmin } from '@/hooks/useAdmin'
import { formatSize } from '@/lib/utils'

interface PluginInfo {
  slug: string
  displayName: string
  description: string
  githubRepo: string
  githubUrl: string
  version: string | null
  publishedAt: string | null
  downloadedAt: string | null
  checkedAt: string | null
  sizeBytes: number | null
  sha256: string | null
  source: string | null
  available: { version: string; publishedAt: string } | null
  fileExists: boolean
  publicUrl: string
}

/**
 * Pestaña /admin/plugin-vault — gestiona el caché local de plugins
 * de terceros que el operador comparte con clientes (wp-snapshot
 * por ahora; se puede ampliar editando PluginVault::catalog en PHP).
 */
export default function SettingsPluginVault() {
  const { t, i18n } = useTranslation()
  const { fetchPluginVault, refreshPluginVault } = useAdmin()
  const [plugins, setPlugins] = useState<PluginInfo[]>([])
  const [loading, setLoading] = useState(true)
  const [refreshing, setRefreshing] = useState<string | null>(null)
  const [copied, setCopied] = useState<string | null>(null)

  const load = async () => {
    setLoading(true)
    const data = await fetchPluginVault()
    if (data?.plugins) setPlugins(data.plugins as PluginInfo[])
    setLoading(false)
  }

  useEffect(() => { load() /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [])

  const handleRefresh = async (slug: string, force = false, approved?: string) => {
    setRefreshing(slug)
    try {
      const res = await refreshPluginVault(slug, force, approved)
      if (res?.plugin) {
        setPlugins(plugins.map(p => p.slug === slug ? res.plugin as PluginInfo : p))
        const p = res.plugin as PluginInfo
        if (p.available) toast.info(t('settings.vault_new', { version: p.available.version }))
        else toast.success(t(force ? 'settings.vault_updated' : 'settings.vault_up_to_date', { version: p.version ?? '?' }))
      }
    } catch {
      toast.error(t('settings.vault_refresh_error'))
    }
    setRefreshing(null)
  }

  const fullUrl = (publicUrl: string) => `${window.location.origin}${publicUrl}`

  const copyLink = async (publicUrl: string) => {
    try {
      await navigator.clipboard.writeText(fullUrl(publicUrl))
      setCopied(publicUrl)
      toast.success(t('settings.vault_copied'))
      setTimeout(() => setCopied(null), 2000)
    } catch {
      toast.error(t('settings.vault_copy_error'))
    }
  }

  const formatDate = (iso: string | null): string => {
    if (!iso) return t('settings.vault_date_never')
    try {
      return new Date(iso).toLocaleString(i18n.language, {
        day: '2-digit', month: 'short', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
      })
    } catch {
      return iso
    }
  }

  if (loading) return <Skeleton className="h-96 rounded-2xl" />

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-[var(--text-primary)]">{t('settings.vault_title')}</h1>
        <p className="text-sm text-[var(--text-secondary)] mt-1">
          {t('settings.vault_subtitle')}
        </p>
      </div>

      {plugins.map((p) => (
        <Card key={p.slug}>
          <CardHeader>
            <CardTitle className="flex flex-wrap items-center gap-2 text-base">
              <Package className="h-5 w-5 text-[var(--accent-strong)]" strokeWidth={1.5} />
              {p.displayName}
              {p.version && <Badge variant="secondary" className="ml-1 font-mono text-[11px]">{p.version.replace(/^v?(?=\d)/, 'v')}</Badge>}
              {p.fileExists
                ? <Badge variant="success" className="text-[11px]">{t('settings.vault_badge_cached')}</Badge>
                : <Badge variant="destructive" className="text-[11px]">{t('settings.vault_badge_uncached')}</Badge>}
            </CardTitle>
            <p className="mt-1 text-xs text-[var(--text-secondary)]">{p.description}</p>
          </CardHeader>
          <CardContent className="space-y-4">

            {/* Es código de otra persona: una versión nueva la aprueba el admin. */}
            {p.available && (
              <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-amber-50 p-3">
                <div className="min-w-0 flex-1 text-sm">
                  <p className="font-semibold text-amber-900">{t('settings.vault_new', { version: p.available.version })}</p>
                  <p className="mt-0.5 text-xs text-amber-900">{t('settings.vault_new_hint')}</p>
                </div>
                <Button size="sm" onClick={() => handleRefresh(p.slug, true, p.available?.publishedAt)} disabled={refreshing === p.slug}>
                  {refreshing === p.slug && <Loader2 className="h-3.5 w-3.5 animate-spin" />}
                  {t('settings.vault_publish')}
                </Button>
              </div>
            )}

            {/* Stats */}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              <Stat label={t('settings.vault_stat_version')} value={p.version || '—'} mono />
              <Stat label={t('settings.vault_stat_size')} value={p.sizeBytes ? formatSize(p.sizeBytes) : '—'} />
              <Stat label={t('settings.vault_stat_downloaded')} value={formatDate(p.downloadedAt)} hint={p.source ? t(p.source === 'branch' ? 'settings.vault_from_branch' : 'settings.vault_from_release') : undefined} />
              <Stat label={t('settings.vault_stat_checked')} value={formatDate(p.checkedAt)} />
            </div>

            {/* Link público */}
            <div className="rounded-lg border border-[var(--border-default)] bg-[var(--bg-secondary)] p-3">
              <p className="mb-1 text-[11px] font-semibold uppercase tracking-wider text-[var(--text-tertiary)]">
                {t('settings.vault_public_link')}
              </p>
              <div className="flex flex-wrap items-center gap-2">
                <code className="flex-1 rounded bg-white px-2 py-1.5 font-mono text-[11px] break-all">
                  {fullUrl(p.publicUrl)}
                </code>
                <Button size="sm" variant="outline" onClick={() => copyLink(p.publicUrl)}>
                  {copied === p.publicUrl
                    ? <><Check className="h-3.5 w-3.5 text-emerald-700" strokeWidth={2} /> {t('settings.vault_copied_label')}</>
                    : <><Copy className="h-3.5 w-3.5" strokeWidth={1.5} /> {t('settings.vault_copy_label')}</>}
                </Button>
              </div>
              <p className="mt-1.5 text-[11px] text-[var(--text-tertiary)]">
                {t('settings.vault_public_hint')}
              </p>
            </div>

            {/* SHA256 (verificación de integridad) */}
            {p.sha256 && (
              <div className="text-[11px] text-[var(--text-tertiary)]">
                <span className="font-semibold uppercase tracking-wider">SHA256:</span>{' '}
                <code className="break-all font-mono">{p.sha256}</code>
              </div>
            )}

            {/* Acciones */}
            <div className="flex flex-wrap gap-2 border-t border-[var(--border-default)] pt-3">
              <Button asChild size="sm">
                <a href={p.publicUrl} download>
                  <Download className="h-3.5 w-3.5" strokeWidth={1.5} /> {t('settings.vault_action_download')}
                </a>
              </Button>
              <Button size="sm" variant="outline" onClick={() => handleRefresh(p.slug, false)} disabled={refreshing === p.slug}>
                {refreshing === p.slug
                  ? <Loader2 className="h-3.5 w-3.5 animate-spin" />
                  : <RefreshCw className="h-3.5 w-3.5" strokeWidth={1.5} />}
                {t('settings.vault_action_check')}
              </Button>
              {!p.available && (
                <Button size="sm" variant="ghost" onClick={() => handleRefresh(p.slug, true)} disabled={refreshing === p.slug}>
                  {t('settings.vault_action_force')}
                </Button>
              )}
              <Button asChild size="sm" variant="ghost" className="ml-auto">
                <a href={p.githubUrl} target="_blank" rel="noreferrer">
                  {t('settings.vault_action_github')} <ExternalLink className="h-3 w-3" />
                </a>
              </Button>
            </div>
          </CardContent>
        </Card>
      ))}

      <p className="text-xs text-[var(--text-secondary)]">{t('settings.vault_auto')}</p>
    </div>
  )
}

function Stat({ label, value, hint, mono }: { label: string; value: string; hint?: string; mono?: boolean }) {
  return (
    <div className="rounded-lg border border-[var(--border-default)] bg-white p-3">
      <div className="text-[11px] font-medium uppercase tracking-wider text-[var(--text-tertiary)]">{label}</div>
      <div className={`mt-1 text-sm font-bold text-[var(--text-primary)] ${mono ? 'font-mono' : ''}`}>{value}</div>
      {hint && <div className="mt-0.5 text-[11px] text-[var(--text-tertiary)]">{hint}</div>}
    </div>
  )
}
