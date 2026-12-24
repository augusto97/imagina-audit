<?php
return [
    // Nombre genérico cuando el API no da el nombre de la vulnerabilidad.

    // ——— Environment ——————————————————————————————————————————————
    'env.wp_outdated.title'   => 'WordPress {{version}} — disponible {{latest}}',
    'env.wp_outdated.action'  => 'Actualizar WordPress desde Escritorio → Actualizaciones, después de hacer una copia de seguridad.',
    'env.php_outdated.title'  => 'PHP {{version}} quedará sin soporte',
    'env.php_outdated.action' => 'Actualizar a PHP 8.2 o superior. Verificar compatibilidad con todos los plugins activos primero.',
    'env.missing_exts.title'  => 'Extensiones PHP recomendadas ausentes: {{exts}}',
    'env.missing_exts.action' => 'Instalarlas desde el panel de PHP del hosting. Imagick es la más importante: con ella WordPress crea imágenes WebP y las comprime mejor.',
    'env.debug_critical.title'  => 'Modo de depuración activo y a la vista de los visitantes',
    'env.debug_critical.action' => 'Los errores de PHP se muestran a los visitantes, con rutas y versiones del servidor. Desactivar WP_DEBUG_DISPLAY en wp-config.php cuanto antes.',
    'env.debug_warning.title'   => 'Modo de depuración (WP_DEBUG) activo',
    'env.debug_warning.action'  => 'Aceptable si solo escribe en un registro interno. En un sitio publicado lo ideal es apagarlo del todo.',

    // ——— Themes ———————————————————————————————————————————————————
    'themes.no_child.title'         => 'Tema {{name}} sin tema hijo',
    'themes.no_child.action'        => 'Cualquier cambio hecho directamente en el tema se pierde al actualizarlo. Crear un tema hijo con Template: {{slug}}.',
    'themes.outdated.title'         => 'Tema activo desactualizado: {{name}}',
    'themes.outdated.action'        => 'Actualizar desde Apariencia → Temas.',
    'themes.inactive_excess.title'  => '{{count}} temas inactivos en disco',
    'themes.inactive_excess.action' => 'Eliminar los temas sin usar en Apariencia → Temas. Basta con el activo y uno de los que trae WordPress, por si el activo falla.',

    // ——— Security actions (por check key) —————————————————————————
    'security.action.wp_debug'           => 'En wp-config.php: define("WP_DEBUG", false); — o al menos desactivar WP_DEBUG_DISPLAY.',
    'security.action.wp_debug_display'   => 'define("WP_DEBUG_DISPLAY", false); en wp-config.php para no mostrar errores a los visitantes.',
    'security.action.file_editing'       => 'define("DISALLOW_FILE_EDIT", true); en wp-config.php.',
    'security.action.file_mods'          => 'define("DISALLOW_FILE_MODS", true); impide instalar o actualizar plugins desde el panel. Solo se recomienda si los cambios se publican de forma automática.',
    'security.action.db_prefix'          => 'Cambiar el prefijo wp_ por uno propio con un script de migración (wp-config, nombres de tablas y opciones serializadas).',
    'security.action.auto_updates_core'  => 'Activar las actualizaciones menores automáticas: add_filter("auto_update_core", "__return_true"); o dejar lo que WordPress trae de fábrica.',
    'security.action.app_passwords'      => 'Si no usas aplicaciones externas (Jetpack, la app móvil), desactivarlas con add_filter("wp_is_application_passwords_available", "__return_false");',
    'security.action.wp_config_writable' => 'Permisos de wp-config.php en 440 o 400 (solo lectura).',
    'security.action.xmlrpc'             => 'Desactivar XML-RPC si no se usa: add_filter("xmlrpc_enabled", "__return_false"); Es una puerta habitual para probar contraseñas en masa.',
    'security.action.ssl'                => 'Pasar a HTTPS: instalar el certificado, actualizar site_url y home_url, y redirigir desde HTTP con un 301.',

    // ——— Database —————————————————————————————————————————————————
    'db.autoload.title'    => 'Carga automática pesada: {{size}} en {{count}} opciones',
    'db.autoload.action'   => 'Frena todo el sitio: cada visita carga estas opciones. Usar WP-Optimize o Autoload Options Monitor para encontrar las más pesadas y ponerlas en autoload=no.',
    'db.revisions.title'   => '{{count}} revisiones acumuladas',
    'db.revisions.action'  => 'Limitar las nuevas con define("WP_POST_REVISIONS", 5); y borrar las antiguas con WP-Optimize.',
    'db.myisam.title'      => '{{count}} tablas con motor MyISAM',
    'db.myisam.action'     => 'Convertir a InnoDB: ALTER TABLE nombre ENGINE=InnoDB; (una por una y con copia de seguridad antes).',
    'db.orphaned.title'    => '{{count}} datos de entradas que ya no existen',
    'db.orphaned.action'   => 'Limpiarlos con WP-Optimize, después de hacer una copia de seguridad.',

    // ——— Performance ——————————————————————————————————————————————
    'perf.opcache.title'      => 'OPcache desactivado',
    'perf.opcache.action'     => 'En php.ini: opcache.enable=1 y opcache.memory_consumption=256. PHP suele responder entre un 30 y un 60 % más rápido.',
    'perf.object_cache.title' => 'Sin caché de objetos permanente',
    'perf.object_cache.action'=> 'Instalar Redis o Memcached y el plugin Redis Object Cache. Evita repetir las mismas consultas a la base de datos.',
    'perf.page_cache.title'   => 'No se detecta caché de página',
    'perf.page_cache.action'  => 'Instalar WP Rocket, LiteSpeed Cache o W3 Total Cache, o activar la caché del servidor (Nginx FastCGI, Varnish).',
    'perf.image_editor.title' => 'WordPress usa {{editor}} para las imágenes (sin Imagick)',
    'perf.image_editor.action'=> 'Instalar la extensión Imagick de PHP: da mejor calidad y permite WebP y AVIF.',

    // ——— Cron —————————————————————————————————————————————————————
    'cron.overdue.title'               => '{{count}} tareas programadas atrasadas',
    'cron.overdue.action_disabled'     => 'El cron de WordPress está desactivado (DISABLE_WP_CRON). Comprobar que el del servidor llama a wp-cron.php cada pocos minutos.',
    'cron.overdue.action_low_traffic'  => 'Con pocas visitas WordPress no lanza sus tareas. Programar en el servidor: */5 * * * * wget -qO- https://tu-sitio.com/wp-cron.php',
    'cron.hook_abuse.title'            => 'La tarea {{hook}} está programada {{count}} veces',
    'cron.hook_abuse.action'           => 'Algún plugin la programa una y otra vez sin quitar la anterior. Buscar cuál y actualizarlo o reemplazarlo.',

    // ——— Media ————————————————————————————————————————————————————
    'media.no_webp.title'   => 'Imágenes sin formato WebP',
    'media.no_webp.action'  => 'Instalar ShortPixel, Imagify o EWWW para convertir JPEG y PNG a WebP. Suelen pesar entre un 25 y un 35 % menos.',
    'media.heavy.title'     => 'Biblioteca pesada ({{size}})',
    'media.heavy.action'    => 'Cargar las imágenes solo cuando se van a ver, servirlas desde un CDN y comprimirlas con una calidad del 75 al 85 %.',

    // ——— Users ————————————————————————————————————————————————————
    'users.too_many_admins.title'  => '{{count}} usuarios con rol de administrador',
    'users.too_many_admins.action' => 'Dejar como administradores solo a quienes tocan plugins o temas y pasar a los demás a Editor. A los que queden, exigirles verificación en dos pasos.',
    'users.no_admins.title'        => 'Ningún administrador visible',
    'users.no_admins.action'       => 'Puede que el sitio use un rol propio. Comprobar quién tiene de verdad el permiso manage_options.',
    'users.many_users.title'       => '{{count}} usuarios registrados',
    'users.many_users.action'      => 'Revisar si la tabla wp_users crece por registros falsos. Conviene poner un filtro en el registro (Cloudflare Turnstile o reCAPTCHA).',

    // ——— Content ——————————————————————————————————————————————————
    'content.rest_bloat.title'         => '{{count}} rutas REST expuestas',
    'content.rest_bloat.action'        => 'Hay muchas rutas REST, normalmente por exceso de plugins. Revisar cuáles se usan; algunas se pueden desactivar con rest_api_init.',
    'content.cpt_rest_exposed.title'   => 'El tipo de contenido «{{slug}}» se puede leer desde la API REST',
    'content.cpt_rest_exposed.action'  => 'Si no debería verse sin iniciar sesión, restringirlo con rest_authentication_errors o con show_in_rest=false.',
];
