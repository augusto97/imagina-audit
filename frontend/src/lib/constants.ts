// Constantes de la aplicación

export const API_BASE_URL = import.meta.env.VITE_API_URL || '/api'

/** Largo mínimo de una contraseña (PasswordReset::MIN_LENGTH en el servidor). */
export const PASSWORD_MIN = 10

/** Configuración por defecto del branding */
export const DEFAULT_CONFIG = {
  companyName: 'Imagina WP',
  companyUrl: 'https://imaginawp.com',
  companyWhatsapp: '',
  companyEmail: 'hola@imaginawp.com',
  companyPlansUrl: 'https://imaginawp.com/mensualidad',
  logoUrl: '',
  ctaTitle: 'Todos estos problemas tienen solución',
  ctaDescription: 'En Imagina WP somos especialistas exclusivos en WordPress con más de 15 años de experiencia.',
  ctaButtonWhatsappText: 'Hablar con un Experto por WhatsApp',
  ctaButtonPlansText: 'Ver Planes y Precios',
  plans: [
    { name: 'Basic', price: '97', currency: 'USD' },
    { name: 'Pro', price: '197', currency: 'USD' },
    { name: 'Custom', price: 'Cotizar', currency: 'USD' },
  ],
  salesMessages: {} as Record<string, string>,
  leadCapture: {
    mode: 'upfront' as 'upfront' | 'gated',
    requireEmail: true,
    requireName: false,
    requireWhatsapp: false,
  },
}

/**
 * Nombres de módulos por defecto (fallback). Para el grid de la home y
 * los settings de mensajes preferimos resolver `public.module_name_<id>`
 * desde i18n; este record queda como red de seguridad si la key no
 * existe (idiomas dinámicos sin esa clave todavía).
 */
export const MODULE_NAMES: Record<string, string> = {
  wordpress: 'WordPress',
  security: 'Security',
  performance: 'Performance',
  seo: 'SEO',
  mobile: 'Mobile',
  infrastructure: 'Infrastructure',
  conversion: 'Conversion',
  page_health: 'Page health',
  wp_internal: 'Internal analysis',
}
