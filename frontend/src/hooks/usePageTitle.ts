import { useEffect } from 'react'
import { useConfigStore } from '@/store/configStore'

/** Nombre de la pestaña del navegador: «Leads y auditorías · Mi agencia». */
export function usePageTitle(title?: string | null) {
  const company = useConfigStore((s) => s.config.companyName)
  useEffect(() => {
    if (title) document.title = company ? `${title} · ${company}` : title
  }, [title, company])
}
