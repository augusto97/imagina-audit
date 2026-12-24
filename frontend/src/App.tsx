import { lazy, Suspense, useEffect, useState, type ComponentType } from 'react'
import { Outlet, Routes, Route, useLocation, useNavigate } from 'react-router-dom'
import FrameGuard from './components/FrameGuard'
import { Toaster } from 'sonner'
import { Loader2 } from 'lucide-react'
import HomePage from './pages/HomePage'
import { ErrorBoundary } from './components/ErrorBoundary'
import { ensureLocale, type LocalePart } from './i18n'
import api from './lib/api'

/**
 * Página que se descarga al visitarla, junto con los textos que necesita.
 * La portada es lo único que va en la primera carga.
 */
// eslint-disable-next-line @typescript-eslint/no-explicit-any -- cada página declara sus propias props
function page<T extends ComponentType<any>>(parts: LocalePart[], load: () => Promise<{ default: T }>) {
  return lazy(() => Promise.all([load(), ensureLocale(...parts)]).then(([m]) => m))
}

const ResultsPage = page(['report'], () => import('./pages/ResultsPage'))
const ComparePage = page([], () => import('./pages/ComparePage'))
const NotFoundPage = page([], () => import('./pages/NotFoundPage'))
const AdminPage = page(['report', 'client', 'app'], () => import('./pages/AdminPage'))
const SetupPage = page(['app'], () => import('./pages/SetupPage'))
const UserLoginPage = page(['app'], () => import('./pages/UserLoginPage'))
const ForgotPasswordPage = page(['app'], () => import('./pages/ForgotPasswordPage'))
const ResetPasswordPage = page(['app'], () => import('./pages/ResetPasswordPage'))
const UserAccountPage = page(['app'], () => import('./pages/UserAccountPage'))
const UserProjectsPage = page(['app'], () => import('./pages/UserProjectsPage'))
const UserProjectDetailPage = page(['report', 'app'], () => import('./pages/UserProjectDetailPage'))
const SharedProjectPage = page(['report', 'client', 'app'], () => import('./pages/SharedProjectPage'))
const SharedWaterfallPage = page(['app'], () => import('./pages/SharedWaterfallPage'))
const ProgressPage = page(['client'], () => import('./pages/ProgressPage'))
const SharedSitePage = page(['client'], () => import('./pages/SharedSitePage'))
const ProposalPage = page(['client'], () => import('./pages/ProposalPage'))
const UserAuditViewPage = page(['report', 'app'], () => import('./pages/UserAuditViewPage'))

function PageLoader() {
  return (
    <div className="flex h-screen items-center justify-center bg-[var(--bg-secondary)]" role="status" aria-busy="true">
      <Loader2 className="h-8 w-8 animate-spin text-[var(--accent-strong)]" />
    </div>
  )
}

function App() {
  return (
    <SetupGate>
      <ErrorBoundary>
        <Suspense fallback={<PageLoader />}>
          <Routes>
            <Route path="/" element={<HomePage />} />
            <Route path="/results/:auditId" element={<ResultsPage />} />
            <Route path="/compare" element={<ComparePage />} />
            <Route element={<FrameGuard><Outlet /></FrameGuard>}>
              <Route path="/admin/forgot-password" element={<ForgotPasswordPage admin />} />
              <Route path="/admin/reset-password" element={<ResetPasswordPage admin />} />
              <Route path="/admin/*" element={<AdminPage />} />
              <Route path="/setup" element={<SetupPage />} />
              <Route path="/login" element={<UserLoginPage />} />
              <Route path="/forgot-password" element={<ForgotPasswordPage />} />
              <Route path="/reset-password" element={<ResetPasswordPage />} />
              <Route path="/account" element={<UserAccountPage />} />
              <Route path="/account/projects" element={<UserProjectsPage />} />
              <Route path="/account/projects/:id" element={<UserProjectDetailPage />} />
              <Route path="/account/audits/:id" element={<UserAuditViewPage view="detail" />} />
              <Route path="/account/audits/:id/report" element={<UserAuditViewPage view="report" />} />
              <Route path="/account/audits/:id/internal" element={<UserAuditViewPage view="internal" />} />
              <Route path="/account/audits/:id/waterfall" element={<UserAuditViewPage view="waterfall" />} />
            </Route>
            <Route path="/shared/:token" element={<SharedProjectPage />} />
            <Route path="/waterfall/:token" element={<SharedWaterfallPage />} />
            <Route path="/progress/:token" element={<ProgressPage />} />
            <Route path="/site/:token" element={<SharedSitePage />} />
            <Route path="/proposal/:token" element={<ProposalPage />} />
            <Route path="*" element={<NotFoundPage />} />
          </Routes>
        </Suspense>
      </ErrorBoundary>
      <Toaster
        position="top-right"
        toastOptions={{
          style: {
            background: 'var(--bg-primary)',
            border: '1px solid var(--border-default)',
            color: 'var(--text-primary)',
          },
        }}
      />
    </SetupGate>
  )
}

/**
 * SetupGate — lleva a /setup mientras la app no esté instalada.
 * Si /api/setup/status indica installed=false y la ruta actual no es
 * /setup, redirige a /setup. Una vez instalado, el componente es un
 * pass-through.
 *
 * El check se hace una sola vez al montar; el resultado se cachea en
 * estado local. Errores de red (sin backend) caen al modo "asumir
 * instalado" para no bloquear el dev local.
 */
function SetupGate({ children }: { children: React.ReactNode }) {
  // Cache local: si ya verificamos que la app está instalada, no preguntamos
  // /setup/status.php en cada page load (en hosting compartido cada request
  // cuenta). Se invalida vía localStorage.removeItem('imagina_installed')
  // si el operador necesita forzar el check (p.ej. reinstaló).
  const cachedInstalled = typeof window !== 'undefined' && window.localStorage.getItem('imagina_installed') === '1'
  const [checking, setChecking] = useState(!cachedInstalled)
  const [installed, setInstalled] = useState<boolean>(cachedInstalled || true)
  const navigate = useNavigate()
  const location = useLocation()

  useEffect(() => {
    if (cachedInstalled) return  // ya tenemos la respuesta
    let cancelled = false
    ;(async () => {
      try {
        const res = await api.get('/setup/status.php')
        const isInstalled = !!res.data?.data?.installed
        if (!cancelled) {
          setInstalled(isInstalled)
          if (isInstalled) window.localStorage.setItem('imagina_installed', '1')
        }
      } catch { /* asumimos instalado si el endpoint no responde */ }
      if (!cancelled) setChecking(false)
    })()
    return () => { cancelled = true }
  }, [cachedInstalled])

  useEffect(() => {
    if (checking) return
    if (!installed && location.pathname !== '/setup') {
      navigate('/setup', { replace: true })
    }
  }, [checking, installed, location.pathname, navigate])

  // La página se pinta sin esperar la respuesta: solo una app sin instalar
  // tiene que irse a /setup, y eso ocurre una única vez.
  return <>{children}</>
}

export default App
