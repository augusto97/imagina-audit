<?php
return [
    // ——— Compartidos en endpoints admin ——————————————————————————
    'common.audit_id_required' => 'audit_id requerido',
    'common.id_required'       => 'El parámetro id es obligatorio.',
    'common.audit_not_found'   => 'Auditoría no encontrada',
    'common.unknown_action'    => 'Acción desconocida.',

    // ——— /admin/ai-translate.php ————————————————————————————————
    'ai_translate.lang_same'          => 'El idioma origen y destino no pueden ser iguales',
    'ai_translate.lang_not_supported' => 'Idioma destino no soportado',
    'ai_translate.provider_invalid'   => 'Ese servicio de traducción no existe.',
    'ai_translate.items_required'     => 'No hay ningún texto que traducir.',
    'ai_translate.namespace_required' => 'Falta indicar la sección de los textos.',

    // ——— /admin/backup.php ——————————————————————————————————————
    'backup.not_found'             => 'No se encontró el respaldo.',
    'backup.create_failed'         => 'No se pudo crear el respaldo: {{reason}}',
    'backup.restore_failed'        => 'No se pudo restaurar el respaldo: {{reason}}',
    'backup.busy'                  => 'Ya hay un respaldo o una restauración en curso. Espera a que termine.',
    'backup.dir_not_writable'      => 'La carpeta storage/backups no permite escribir. Revisa sus permisos.',
    'backup.no_space'              => 'No hay espacio suficiente en el disco para crear el respaldo.',
    'backup.write_failed'          => 'No se pudo escribir el archivo de respaldo. Revisa el espacio en disco y los permisos.',
    'backup.unreadable'            => 'No se pudo leer el archivo de respaldo.',
    'backup.no_zlib'               => 'El servidor no tiene la extensión zlib de PHP, necesaria para abrir este respaldo.',
    'backup.verify_failed'         => 'El respaldo no pasó la comprobación y se descartó.',
    'backup.corrupt'               => 'El archivo de respaldo está dañado. La base de datos no se modificó.',
    'backup.incomplete'            => 'El respaldo está incompleto: se cortó antes de terminar. La base de datos no se modificó.',
    'backup.unknown_format'        => 'El archivo no es un respaldo de esta aplicación.',
    'backup.wrong_driver'          => 'El respaldo es de {{backup}} y esta instalación usa {{current}}.',
    'backup.missing_tables'        => 'El respaldo no contiene las tablas necesarias: {{tables}}.',
    'backup.unexpected_statement'  => 'El respaldo contiene instrucciones que esta aplicación no genera, así que no se restauró.',

    // ——— /admin/checklist.php ———————————————————————————————————
    'checklist.audit_and_metric_required' => 'auditId y metricId requeridos',

    // ——— /admin/dashboard.php ———————————————————————————————————
    'dashboard.stats_error' => 'Error al obtener estadísticas.',

    // ——— /admin/export-leads.php ————————————————————————————————
    'export_leads.error' => 'Error al exportar.',

    // ——— /admin/lead-detail.php —————————————————————————————————
    'lead_detail.fetch_error' => 'Error al obtener el detalle.',
    'lead_detail.not_found'   => 'Auditoría no encontrada.',

    // ——— /admin/leads.php ———————————————————————————————————————
    'leads.fetch_error'      => 'Error al obtener leads.',
    'leads.protected_report' => 'Este informe está protegido. Desprotégelo antes de eliminarlo.',

    // ——— /admin/leads-bulk.php ——————————————————————————————————
    'leads_bulk.exec_error'    => 'Error ejecutando la acción en lote.',
    'leads_bulk.no_valid_id'   => 'Ningún id válido en el batch',
    'leads_bulk.action_invalid' => 'Esa acción no existe.',
    'leads_bulk.ids_required'  => 'ids requerido (array no vacío)',

    // ——— /admin/pin-audit.php ———————————————————————————————————
    'pin_audit.update_error' => 'Error al actualizar.',
    'pin_audit.id_required'  => 'auditId requerido',

    // ——— /admin/plugin-vault.php ————————————————————————————————
    'plugin_vault.github_error'   => 'No se pudo descargar la última versión desde GitHub. Revisa los logs.',
    'plugin_vault.unknown_plugin' => 'Plugin desconocido',

    // ——— /admin/queue-status.php ————————————————————————————————
    'queue_status.error' => 'Error obteniendo estado de la cola.',

    // ——— /admin/retention-preview.php ———————————————————————————
    'retention.preview_error'  => 'Error al calcular preview.',
    'retention.months_invalid' => 'months debe estar entre 1 y 120',

    // ——— /admin/settings.php ————————————————————————————————————
    'settings.save_error'         => 'Error al guardar configuración.',
    'settings.fetch_error'        => 'Error al obtener configuración.',
    'settings.password_too_short' => 'La contraseña debe tener al menos 10 caracteres.',

    // ——— /admin/snapshot.php ————————————————————————————————————
    'snapshot.audit_id_required'    => 'auditId requerido',
    'snapshot.missing_sections'     => 'El archivo no tiene la estructura de wp-snapshot (falta «sections»).',
    'snapshot.too_many_sections'    => 'El archivo tiene demasiadas secciones y no se aceptó por seguridad.',
    'snapshot.rate_limit'           => 'Has subido varios archivos seguidos. Espera una hora antes de subir otro.',
    'snapshot.analyze_error'        => 'No se pudieron analizar los datos internos: {{details}}',
    'snapshot.json_invalid_reason'  => 'JSON inválido: {{reason}}',
    'snapshot.json_invalid'         => 'JSON inválido',
    'snapshot.json_data_too_big'    => 'jsonData excede el tope de 10MB',
    'snapshot.json_data_required'   => 'jsonData requerido',

    // ——— /admin/snapshot-report.php —————————————————————————————
    'snapshot_report.build_error' => 'Error construyendo el reporte: {{details}}',
    'snapshot_report.corrupt'     => 'Los datos internos guardados están dañados. Vuelve a subir el archivo.',

    // ——— /admin/translations.php ————————————————————————————————
    'translations.lang_unsupported'          => 'Idioma no soportado',
    'translations.namespace_invalid'         => 'Esa sección de textos no existe.',
    'translations.namespace_and_key_optional' => 'Falta indicar la sección de los textos.',
    'translations.namespace_and_key_required' => 'Falta indicar la sección y el texto.',
    'translations.source_invalid'            => 'source inválido',

    // ——— /admin/languages.php ———————————————————————————————————
    'languages.fetch_error'         => 'Error al cargar los idiomas.',
    'languages.code_invalid'        => 'Código de idioma inválido (usa 2 letras ISO 639-1, ej. pt, fr, de).',
    'languages.already_exists'      => 'Este idioma ya existe.',
    'languages.not_found'           => 'Idioma no encontrado.',
    'languages.save_error'          => 'Error al guardar el idioma.',
    'languages.delete_error'        => 'Error al eliminar el idioma.',
    'languages.cannot_delete_default' => 'No se puede eliminar el idioma por defecto.',

    // ——— /admin/translations-import.php —————————————————————————
    'translations_import.invalid_file' => 'El archivo no sirve: tiene que ser un paquete de idioma exportado desde Imagina Audit.',
    'translations_import.invalid_mode' => 'Modo de import inválido.',
    'translations_import.apply_error'  => 'No se pudo aplicar el import.',

    // ——— /admin/update-vulnerabilities.php ——————————————————————
    'update_vulns.update_error' => 'Error al actualizar: {{details}}',

    // ——— /admin/upload.php ——————————————————————————————————————
    'upload.file_too_big'       => 'Archivo demasiado grande. Máximo 2 MB.',
    'upload.register_error'     => 'Archivo subido pero no se pudo registrar en la configuración.',
    'upload.bad_format'         => 'Formato no permitido. Solo JPG y PNG.',
    'upload.dir_error'          => 'No se pudo acceder al directorio de uploads en el servidor.',
    'upload.move_error'         => 'No se pudo mover el archivo subido.',
    'upload.no_file'            => 'No se recibió archivo o hubo un error de subida.',
    'upload.asset_type_invalid' => 'Tipo de asset inválido. Usa: logo, logo_collapsed o favicon.',

    // ——— /admin/vulnerabilities.php —————————————————————————————
    'vulns.fetch_error'  => 'Error al obtener vulnerabilidades.',
    'vulns.create_error' => 'Error al crear vulnerabilidad.',
    'vulns.update_error' => 'Error al actualizar vulnerabilidad.',
    'vulns.delete_error' => 'Error al eliminar vulnerabilidad.',

    // ——— /admin/waterfall.php ———————————————————————————————————
    'waterfall.id_required' => 'id requerido',

    // ——— /admin/plans.php (P4.2) ————————————————————————————————
    'plans.fetch_error'  => 'Error al cargar los planes.',
    'plans.create_error' => 'Error al crear el plan.',
    'plans.update_error' => 'Error al actualizar el plan.',
    'plans.delete_error' => 'Error al eliminar el plan.',
    'plans.name_required' => 'El nombre del plan es obligatorio.',
    'plans.limit_invalid' => 'El límite mensual debe ser 0 o mayor (0 = ilimitado).',
    'plans.not_found'    => 'Plan no encontrado.',
    'plans.in_use'       => 'No se puede eliminar: el plan está asignado a {{count}} usuario(s). Reasígnelos primero.',

    // ——— /admin/users.php (P4.2) ————————————————————————————————
    'users.fetch_error'   => 'Error al cargar los usuarios.',
    'users.create_error'  => 'Error al crear el usuario.',
    'users.update_error'  => 'Error al actualizar el usuario.',
    'users.delete_error'  => 'Error al eliminar el usuario.',
    'users.not_found'     => 'Usuario no encontrado.',
    'users.email_required' => 'El correo es obligatorio.',
    'users.email_invalid' => 'Correo inválido.',
    'users.email_exists'  => 'Ya existe un usuario con ese correo.',
    'users.password_too_short' => 'La contraseña debe tener al menos 10 caracteres.',

    // ——— /admin/projects.php (P5.3) ——————————————————————————————
    'projects.fetch_error'  => 'Error al cargar los proyectos.',
    'projects.delete_error' => 'Error al eliminar el proyecto.',
    'projects.not_found'    => 'Proyecto no encontrado.',

    // ——— /admin/perf-lab.php (Laboratorio de rendimiento) ——————————
    'perf_lab.not_found'        => 'Prueba no encontrada.',
    'perf_lab.invalid_strategy' => 'Dispositivo no válido.',
    'perf_lab.invalid_action'   => 'Acción no válida.',
    'perf_lab.psi_timeout'      => 'PageSpeed no respondió a tiempo (más de 90 s). Inténtalo de nuevo.',
    'perf_lab.psi_no_score'     => 'PageSpeed respondió sin puntuación de rendimiento.',
    'perf_lab.server_timeout'   => 'El servidor cortó la medición varias veces (límite de tiempo del hosting). Revisa max_execution_time.',

    // ——— /admin/update.php (actualizaciones) ——————————————————————
    'update.invalid_repo'   => 'Repositorio inválido. Usa el formato propietario/repositorio.',
    'update.invalid_action' => 'Acción no válida.',

    // ——— Exportación CSV de leads ————————————————————————————————
    'export.date' => 'Fecha', 'export.url' => 'URL', 'export.domain' => 'Dominio', 'export.name' => 'Nombre',
    'export.email' => 'Correo', 'export.whatsapp' => 'WhatsApp', 'export.company' => 'Empresa',
    'export.score' => 'Nota', 'export.level' => 'Nivel', 'export.wordpress' => 'WordPress',
    'export.yes' => 'Sí', 'export.no' => 'No',

    // ——— Configuración: avisos e impacto ——————————————————————————
    'settings.current_password'       => 'Escribe tu contraseña actual para cambiar la contraseña o el correo de recuperación.',
    'settings.invalid_adminEmail'     => 'El correo de recuperación no es válido.',
    'settings.invalid_appUrl'         => 'La dirección pública no es válida. Ejemplo: https://audit.tudominio.com',
    'settings.invalid_leadWebhookUrl' => 'La dirección del webhook no es válida. Debe empezar por https://',
    'settings.invalid_currency'       => 'La moneda debe ser un código de tres letras, como COP o USD.',

    // ——— Bandeja de salida (correos y webhooks) ———————————————————
    'outbox.expired' => 'Este correo llevaba un enlace que ya caducó. Hay que pedir otro.',
    'outbox.mail_failed'  => 'El servidor de correo no aceptó el envío. Revisa la configuración SMTP.',
    'outbox.not_found'    => 'Ese envío ya no está pendiente.',
    'outbox.no_app_url'   => 'Falta la dirección pública de la app en Avisos y correo.',
    'outbox.no_email'     => 'Este lead no tiene un correo válido.',
    'outbox.webhook_required' => 'Escribe primero la dirección del webhook.',

    // ——— Vigilancia ————————————————————————————————————————————————
    'monitor.lost'           => 'El análisis no llegó a ejecutarse. Comprueba el cron en Diagnóstico.',
    'monitor.not_found'      => 'Sitio vigilado no encontrado.',
    'monitor.invalid_action' => 'Acción no válida.',

    // ——— Sitio completo ————————————————————————————————————————————
    'site_audit.server_timeout' => 'El servidor cortó la revisión varias veces en el mismo punto (límite de tiempo del hosting). Prueba con menos páginas.',
    'site_audit.not_found'      => 'Revisión no encontrada.',
    'site_audit.invalid_action' => 'Acción no válida.',
    'common.failed'           => 'No se pudo completar: {{details}}',
    'common.audit_corrupt'    => 'Los datos de esa auditoría están dañados.',
    'guides.unknown'          => 'Esa guía no existe.',
    'guides.too_long'         => 'La guía es demasiado larga (máximo {{max}} caracteres).',
    'dbmigrate.invalid_field' => 'El campo {{field}} no es válido.',
    'dbmigrate.connection'    => 'No se pudo conectar: {{details}}',
    'dbmigrate.already'       => 'La app ya usa MySQL: no hay nada que pasar.',
    'dbmigrate.no_source'     => 'No se encontró la base SQLite en {{path}}',
    'dbmigrate.required'      => 'Escribe el nombre de la base y el usuario de MySQL.',
    'dbmigrate.not_ready'     => 'La base MySQL no responde o todavía no tiene los datos. No se cambió nada.',
    'dbmigrate.env'           => 'No se pudo escribir el archivo .env. Revisa sus permisos.',

    // Cola
    'queue_status.frequency' => 'cada 5 minutos',

    // Traducción con IA: falta la clave
    'ai_translate.no_key' => 'Falta la clave de {{provider}}. Guárdala en Configuración.',
];
