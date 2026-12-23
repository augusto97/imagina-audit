import React from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import App from './App'
import { bootLocale } from './i18n'
import './index.css'

// Tras una actualización los chunks con hash de la versión anterior ya no
// existen: una pestaña abierta que pida uno recibe un error de carga.
// Recargamos UNA vez (guardia en sessionStorage para no entrar en bucle).
window.addEventListener('vite:preloadError', (event) => {
  event.preventDefault()
  try {
    const last = Number(sessionStorage.getItem('imagina_preload_reload') || '0')
    if (Date.now() - last < 30000) return
    sessionStorage.setItem('imagina_preload_reload', String(Date.now()))
  } catch { /* sin storage: recargar igual */ }
  window.location.reload()
})

// Los textos del idioma activo se cargan antes del primer render. Si fallan
// (red caída) se pinta igual: i18next muestra las claves, no una página vacía.
bootLocale().catch(() => {}).then(() => {
  ReactDOM.createRoot(document.getElementById('root')!).render(
    <React.StrictMode>
      <BrowserRouter>
        <App />
      </BrowserRouter>
    </React.StrictMode>
  )
})
