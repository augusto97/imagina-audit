import { useCallback, useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuthStore } from '@/store/authStore'
import api from '@/lib/api'

// Promesa compartida entre todos los consumidores de useAuth para que
// AdminPage + AdminLayout (que ambos montan useAuth) no disparen dos
// GET /admin/session.php por carga. Si la primera está en vuelo, la
// segunda se suscribe a la misma promesa.
let pendingSessionCheck: Promise<void> | null = null

export function useAuth() {
  const navigate = useNavigate()
  // Si la sesión caducó en otra pantalla, se vuelve a esa misma pantalla.
  const goAfterLogin = useCallback(() => {
    if (/^\/admin\/?$/.test(window.location.pathname)) navigate('/admin/dashboard')
  }, [navigate])
  const { isAuthenticated, isLoading, setAuthenticated, setLoading, setCsrfToken } = useAuthStore()

  const checkSession = useCallback(async () => {
    if (pendingSessionCheck) return pendingSessionCheck
    pendingSessionCheck = (async () => {
      try {
        const res = await api.get('/admin/session.php')
        const data = res.data?.data
        const authed = data?.authenticated === true
        setAuthenticated(authed)
        setCsrfToken(authed ? (data?.csrfToken ?? null) : null)
      } catch {
        setAuthenticated(false)
        setCsrfToken(null)
      } finally {
        setLoading(false)
      }
    })()
    try { await pendingSessionCheck } finally { pendingSessionCheck = null }
  }, [setAuthenticated, setLoading, setCsrfToken])

  /**
   * Paso 1 del login. Devuelve:
   *   { needs2fa: true }  → el UI debe pedir el código al usuario
   *   { needs2fa: false } → login completado, ya se seteó el auth state
   */
  const login = useCallback(async (password: string): Promise<{ needs2fa: boolean }> => {
    const res = await api.post('/admin/login.php', { password })
    const data = res.data?.data
    if (data?.needs2fa === true) {
      return { needs2fa: true }
    }
    if (data?.authenticated) {
      setAuthenticated(true)
      setCsrfToken(data?.csrfToken ?? null)
      goAfterLogin()
    }
    return { needs2fa: false }
  }, [setAuthenticated, setCsrfToken, goAfterLogin])

  /**
   * Paso 2 del login. El servidor exige que exista una sesión pending
   * (fijada por login paso 1). Devuelve el estado auth completo.
   */
  const verify2fa = useCallback(async (code: string): Promise<{ usedRecovery: boolean }> => {
    const res = await api.post('/admin/login-2fa.php', { code })
    const data = res.data?.data
    if (data?.authenticated) {
      setAuthenticated(true)
      setCsrfToken(data?.csrfToken ?? null)
      goAfterLogin()
    }
    return { usedRecovery: Boolean(data?.usedRecovery) }
  }, [setAuthenticated, setCsrfToken, goAfterLogin])

  const logout = useCallback(async () => {
    try {
      await api.post('/admin/logout.php')
    } catch { /* ignorar */ }
    setAuthenticated(false)
    setCsrfToken(null)
    navigate('/admin')
  }, [setAuthenticated, setCsrfToken, navigate])

  // Verificar sesión al montar
  useEffect(() => {
    checkSession()
  }, [checkSession])

  return { isAuthenticated, isLoading, login, verify2fa, logout, checkSession }
}
