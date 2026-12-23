import { useEffect, useState } from 'react'
import { showInLanguage } from '@/i18n'
import api from '@/lib/api'

/**
 * Carga lo que se comparte por enlace. Si el contenido tiene idioma propio, la
 * página se muestra en ese idioma para no mezclar dos en el mismo documento.
 */
export function useShared<T>(endpoint: string, token: string | undefined, langOf?: (data: T) => string) {
  const [data, setData] = useState<T | null>(null)
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    let active = true
    ;(async () => {
      try {
        const value = (await api.get<{ data: T }>(endpoint, { params: { token } })).data.data
        if (langOf) await showInLanguage(langOf(value))
        if (active) setData(value)
      } catch { if (active) setFailed(true) }
    })()
    return () => { active = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- langOf es una función fija de cada página
  }, [endpoint, token])

  return { data, failed }
}
