import React from 'react'
import ReactDOM from 'react-dom/client'
import { BrowserRouter } from 'react-router-dom'
import App from './App'
import { bootLocale, i18nReady, onLanguageChange } from './i18n'
import { useConfigStore } from './store/configStore'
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

// Textos y configuración pública antes del primer render, para que nada salte
// de sitio al llegar. Si algo falla o tarda, se pinta igual con lo que haya.
const config = Promise.race([i18nReady.then(() => useConfigStore.getState().reload()), new Promise((done) => setTimeout(done, 2500))])
onLanguageChange((lang) => useConfigStore.getState().reload(lang))
Promise.all([bootLocale().catch(() => {}), config]).then(() => {
  ReactDOM.createRoot(document.getElementById('root')!).render(
    <React.StrictMode>
      <BrowserRouter>
        <App />
      </BrowserRouter>
    </React.StrictMode>
  )
})
