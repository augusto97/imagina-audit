<?php
return [
    // ——— Compartidos entre endpoints ——————————————————————————————
    'common.method_not_allowed'  => 'Método no permitido',
    'common.endpoint_not_found'  => 'Esa dirección de la API no existe.',
    'common.internal_error'      => 'Error interno',
    'common.param_required'      => 'El parámetro {{param}} es obligatorio.',

    // ——— /api/audit.php ————————————————————————————————————————
    'audit.url_required'   => 'La URL es obligatoria.',
    'audit.rate_limit'     => 'Has alcanzado el límite de auditorías por hora. Intenta más tarde.',
    'audit.not_found'      => 'Auditoría no encontrada.',
    'audit.fetch_error'    => 'Error al obtener la auditoría.',
    'audit.id_required'    => 'El parámetro id es obligatorio.',
    'audit.runtime_error'  => 'Ocurrió un error al analizar el sitio. Intenta nuevamente.',
    'audit.save_error'     => 'Error guardando el resultado. Intenta nuevamente.',

    // ——— /api/compare.php ——————————————————————————————————————
    'compare.urls_required' => 'Ambas URLs son obligatorias.',
    'compare.rate_limit'    => 'Has alcanzado el límite de comparaciones por hora.',
    'compare.busy'          => 'Ahora mismo hay muchos análisis en marcha. Inténtalo de nuevo en un minuto.',
    'compare.runtime_error' => 'Error al analizar los sitios: {{details}}',

    // ——— /api/history.php ——————————————————————————————————————
    'history.domain_required' => 'El parámetro domain es obligatorio.',
    'history.fetch_error'     => 'Error al obtener historial.',

    // ——— /api/scan-progress.php ————————————————————————————————
    'progress.id_required' => 'id requerido',
    'progress.not_found'   => 'Progreso no encontrado o expirado',

    // ——— /api/capture-lead.php ————————————————————————————————
    'lead.email_required'    => 'El correo es obligatorio.',
    'lead.email_invalid'     => 'El correo no es válido.',
    'lead.name_required'     => 'El nombre es obligatorio.',
    'lead.whatsapp_required' => 'El WhatsApp es obligatorio.',
    'lead.whatsapp_invalid'  => 'El WhatsApp no parece un número de teléfono.',
    'lead.contact_required'  => 'Déjanos un correo o un WhatsApp para enviarte el informe.',
    'lead.rate_limit'        => 'Demasiados intentos. Espera unos minutos y vuelve a probar.',
    'lead.capture_error'     => 'No se pudieron guardar tus datos. Intenta nuevamente.',
    'url.invalid'         => 'Esa dirección no es válida. Escríbela como tusitio.com o https://tusitio.com.',
    'url.local'           => 'No se pueden analizar direcciones locales.',
    'url.unresolved'      => 'No encontramos ese dominio. Revisa que esté bien escrito.',
    'url.private'         => 'No se pueden analizar direcciones IP privadas.',
    'common.csrf'         => 'Tu sesión cambió. Recarga la página y vuelve a intentarlo.',
    'common.unauthorized' => 'Tu sesión terminó. Vuelve a entrar.',
    'common.too_large'    => 'Los datos enviados son demasiado grandes.',
    'common.bad_json'     => 'La petición no se entendió. Recarga la página y vuelve a intentarlo.',
];
