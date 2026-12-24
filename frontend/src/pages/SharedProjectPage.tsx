import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import ClientPage from '@/components/layout/ClientPage'
import { AuditRows, EvolutionCard, ProjectScore } from '@/components/account/ProjectParts'
import type { ProjectDetail } from '@/hooks/useUser'
import api from '@/lib/api'
import { formatDateTime } from '@/lib/dates'

interface SharedAudit {
  id: string
  url: string
  globalScore: number
  globalLevel: string
  isWordPress: boolean
  scanDurationMs: number
  createdAt: string
}

interface SharedProject {
  id: number
  name: string
  url: string
  domain: string
  icon: string | null
  color: string | null
  createdAt: string
}

interface SharedResponse {
  project: SharedProject
  audits: SharedAudit[]
  evolution: ProjectDetail['evolution']
}

/**
 * Vista pública de un proyecto compartido. Accesible sin login vía el
 * share_token del proyecto. Deliberadamente minimalista: score actual,
 * timeline, historial, y diff evolutivo. Sin datos del owner ni del
 * checklist (son internos del dueño).
 */
export default function SharedProjectPage() {
  const { t, i18n } = useTranslation()
  const { token } = useParams<{ token: string }>()

  const [data, setData] = useState<SharedResponse | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    let active = true
    if (!token) return
    setLoading(true)
    api.get<{ success: boolean; data: SharedResponse }>('/shared/project.php', { params: { token } })
      .then((res) => {
        if (!active) return
        setData(res.data.data)
        setError(null)
      })
      .catch((err) => {
        if (!active) return
        const msg = (err?.response?.data?.error as string | undefined) ?? t('share.not_found')
        setError(msg)
      })
      .finally(() => { if (active) setLoading(false) })
    return () => { active = false }
  }, [token])

  const latest = data?.audits[0]
  return (
    <ClientPage title={data?.project.name} loading={loading} notFound={error}>
      {data && (
        <>
          <div>
            <h1 className="text-2xl font-bold tracking-tight text-[var(--text-primary)]">{data.project.name}</h1>
            <p className="mt-1 text-sm text-[var(--text-secondary)]">
              <a href={data.project.url} target="_blank" rel="noreferrer" className="hover:underline">{data.project.domain}</a>
              {latest && <> · {formatDateTime(latest.createdAt, i18n.language)}</>}
            </p>
          </div>
          <ProjectScore audits={data.audits} evolution={data.evolution} />
          <EvolutionCard evolution={data.evolution} />
          {data.audits.length > 0 && (
            <section className="surface p-5 sm:p-6">
              <h2 className="mb-4 text-lg font-bold text-[var(--text-primary)]">{t('projects.detail_history_title')}</h2>
              <AuditRows audits={data.audits.map((a) => ({ ...a, domain: undefined }))} base="/results" />
            </section>
          )}
          <p className="py-2 text-center text-xs text-[var(--text-secondary)]">{t('projects.shared_view_owner_note')}</p>
        </>
      )}
    </ClientPage>
  )
}
