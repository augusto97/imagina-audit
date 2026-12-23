Guías de solución. Cada una empieza con "# " y las comprobaciones a las que sirve
(la primera es la principal). El admin puede reescribirlas en /admin/guides.

# wp_version wp_version_internal core_vulnerabilities
**Por qué importa.** Cada versión corrige fallos de seguridad que quedan publicados: un sitio sin actualizar se puede atacar con recetas conocidas.

1. Haz una copia de seguridad de archivos y base de datos.
2. Si el sitio es importante, prueba antes en una copia (staging).
3. Actualiza primero plugins y tema, y después WordPress en **Escritorio → Actualizaciones**.
4. Abre la portada, un formulario y, si hay tienda, haz un pedido de prueba.
5. Vacía la caché del sitio y del CDN.

Si no puedes saltar a la última versión, instala al menos el último parche de tu rama (por ejemplo, de 6.7.1 a 6.7.4).

**Comprueba:** en **Escritorio → Actualizaciones** debe decir que tienes la última versión.

# wp_theme theme_active
**Por qué importa.** Un tema sin actualizar arrastra fallos de seguridad y deja de ser compatible con las versiones nuevas de PHP y WordPress.

1. Haz una copia de seguridad.
2. Mira si alguien editó archivos del tema. Si es así, pasa esos cambios a un tema hijo: al actualizar se pierden.
3. Actualiza desde **Apariencia → Temas**. Los temas de pago necesitan la licencia activa.
4. Revisa la portada, el menú y las páginas principales en móvil y en escritorio.

**Comprueba:** la ficha del tema en **Apariencia → Temas** no debe ofrecer una versión nueva.

# plugin_vulnerabilities theme_vulnerabilities
**Por qué importa.** El fallo es público y hay robots que buscan sitios con esa versión exacta. Es la causa más común de sitios WordPress hackeados.

1. Haz una copia de seguridad.
2. Actualiza el plugin o el tema a la versión corregida que indica el informe.
3. Si todavía no hay corrección, desactívalo y bórralo, o cámbialo por otro que se mantenga.
4. Revisa si alguien ya entró: usuarios administradores que no reconoces, archivos `.php` en `wp-content/uploads` y archivos modificados hace poco.
5. Si encuentras algo raro, cambia todas las contraseñas y las claves de `wp-config.php`.

**Comprueba:** vuelve a analizar el sitio. La versión nueva no debe aparecer en la lista.

# wp_plugins plugins_outdated
**Por qué importa.** Los plugins desactualizados son la puerta de entrada más habitual a un WordPress.

1. Haz una copia de seguridad.
2. Actualiza de a pocos y mira el sitio entre un grupo y otro: así sabes cuál falla.
3. Deja para el final los más delicados: tienda, constructor de páginas y caché.
4. En los de pago, confirma que la licencia sigue activa. Sin licencia no llegan las actualizaciones.
5. Si algo se rompe, vuelve a la versión anterior con el plugin WP Rollback y avisa al autor.

**Comprueba:** en **Plugins → Actualización disponible** la lista debe quedar vacía.

# plugins_abandoned
**Por qué importa.** Si nadie mantiene el plugin, el próximo fallo de seguridad que aparezca no se va a corregir.

1. Averigua qué hace el plugin y en qué páginas se usa.
2. Mira si se mudó: algunos dejaron wordpress.org y siguen en la web de su autor.
3. Si está abandonado, busca un reemplazo con actualizaciones en los últimos meses.
4. Instala el reemplazo en una copia del sitio, pasa la configuración y comprueba que todo funciona.
5. Borra el plugin viejo. Desactivarlo no basta: sus archivos siguen en el servidor.

**Comprueba:** la carpeta del plugin ya no debe existir en `wp-content/plugins`.

# user_enumeration
**Por qué importa.** Con el nombre de usuario, a un atacante solo le falta la contraseña. Si además es `admin`, ya lo iba a probar.

1. Activa en tu plugin de seguridad la opción de impedir que se descubran los nombres de usuario (en Wordfence está en **Firewall → Brute Force Protection**).
2. Si no usas plugin de seguridad, añade esto en un plugin propio o en el `functions.php` del tema hijo:

```php
add_filter('rest_endpoints', function ($rutas) {
    if (!is_user_logged_in()) {
        unset($rutas['/wp/v2/users'], $rutas['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $rutas;
});
add_action('template_redirect', function () {
    if (isset($_GET['author']) && !is_user_logged_in()) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 1);
```

3. Si el usuario se llama `admin`, crea otro administrador, entra con él y borra el antiguo pasándole su contenido al nuevo.
4. Pon contraseñas largas y verificación en dos pasos a todos los administradores.

**Comprueba:** abre `/wp-json/wp/v2/users` y `/?author=1` en una ventana privada. No debe salir ningún nombre.

# xmlrpc_active xmlrpc_status
**Por qué importa.** XML-RPC es una forma antigua de conectarse a WordPress. Permite probar cientos de contraseñas en una sola petición.

1. Mira si algo lo necesita: la app móvil de WordPress, Jetpack o un servicio que publique por ti.
2. Si no lo usas, ciérralo en el `.htaccess` (Apache o LiteSpeed):

```apache
<Files xmlrpc.php>
    Require all denied
</Files>
```

3. En nginx, dentro del bloque `server`:

```nginx
location = /xmlrpc.php { deny all; }
```

4. Si usas Jetpack, no lo cierres del todo: limita los intentos de acceso con el plugin de seguridad.

**Comprueba:** `/xmlrpc.php` debe responder con un error 403.

# debug_mode wp_debug
**Por qué importa.** Los errores a la vista enseñan rutas y nombres de archivos del servidor, y dan mala imagen a tus visitantes.

1. En `wp-config.php` deja estas líneas, antes de `/* That's all, stop editing! */`:

```php
define('WP_DEBUG', false);
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', false);
```

2. Si necesitas investigar un error, guarda el registro fuera de la web: `define('WP_DEBUG_LOG', '/home/usuario/logs/wp.log');`
3. Borra `wp-content/debug.log` si existe.
4. Corrige la causa: el mensaje dice qué plugin o tema falla y en qué línea.

**Comprueba:** abre el sitio sin haber iniciado sesión. No debe verse ningún "Warning", "Notice" ni "Fatal error".

# sensitive_files
**Por qué importa.** Estos archivos pueden contener la contraseña de la base de datos o una copia entera del sitio. Cualquiera los puede descargar.

1. Borra ahora mismo los archivos de la lista. Si es una copia de seguridad, guárdala fuera del servidor.
2. Da por filtrado lo que había dentro. Cambia la contraseña de la base de datos y las claves de `wp-config.php` con <https://api.wordpress.org/secret-key/1.1/salt/>
3. Bloquea este tipo de archivos en el `.htaccess`:

```apache
<FilesMatch "\.(env|log|sql|bak|old|orig|save|swp)$|^wp-config\.">
    Require all denied
</FilesMatch>
```

4. Configura las copias para que se guarden fuera de la carpeta pública.

**Comprueba:** abre la dirección del archivo en una ventana privada. Debe dar 403 o 404.

# security_headers
**Por qué importa.** Son instrucciones para el navegador que impiden, por ejemplo, que otro sitio meta el tuyo en un marco para engañar a tus visitantes.

1. Añade las que faltan en el `.htaccess` (Apache o LiteSpeed):

```apache
<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
    Header always set Strict-Transport-Security "max-age=31536000"
</IfModule>
```

2. Pon `Strict-Transport-Security` solo si todo el sitio funciona con HTTPS: el navegador lo recordará durante un año.
3. Si usas mapas o cámara en la web, ajusta `Permissions-Policy`.
4. `Content-Security-Policy` se prepara aparte. Empieza con `Content-Security-Policy-Report-Only` para ver qué bloquearía sin romper nada.
5. Con Cloudflare también puedes añadirlas en **Rules → Transform Rules**.

**Comprueba:** pasa el sitio por <https://securityheaders.com>

# exposed_headers
**Por qué importa.** Decir la versión exacta del servidor o de PHP ahorra trabajo a quien busca fallos conocidos. Es un detalle menor, pero se quita en un minuto.

1. Quita `X-Powered-By` en el `.htaccess`:

```apache
<IfModule mod_headers.c>
    Header unset X-Powered-By
    Header always unset X-Powered-By
</IfModule>
```

2. O en el `php.ini` del hosting: `expose_php = Off`
3. Para ocultar la versión de Apache hace falta `ServerTokens Prod`, y la de nginx `server_tokens off`. Las dos las cambia el proveedor de hosting.

**Comprueba:** en las herramientas del navegador, pestaña **Red**, mira las cabeceras de la primera petición.

# sri
**Por qué importa.** Si alguien altera un archivo que cargas desde otro servidor, tu página lo ejecutaría igual. Con la huella `integrity`, el navegador lo rechaza.

1. Úsalo solo con archivos de versión fija, como los de cdnjs o jsDelivr.
2. Genera el código en <https://www.srihash.org> y reemplaza la etiqueta:

```html
<script src="https://cdn.ejemplo.com/lib@1.2.3/lib.min.js" integrity="sha384-…" crossorigin="anonymous"></script>
```

3. No lo pongas en Google Analytics, píxeles ni chats: cambian solos y dejarían de cargar.
4. Mejor todavía: aloja la librería en tu propio servidor.

**Comprueba:** la consola del navegador no debe mostrar errores de `integrity`.

# malware_signs
**Por qué importa.** Hay señales de que alguien modificó el sitio. Google puede marcarlo como peligroso y el hosting puede suspenderlo.

1. Avisa al dueño y evita que alguien entre al panel hasta terminar: las contraseñas pueden estar robadas.
2. Guarda una copia tal como está, para investigar.
3. Analiza el sitio con Wordfence o con el escáner del hosting.
4. Reemplaza el núcleo de WordPress, los plugins y el tema por copias limpias y descargadas de nuevo. Revisa a mano `wp-config.php`, `.htaccess` y `wp-content/uploads`.
5. Borra los administradores que no reconozcas. Cambia las contraseñas de WordPress, base de datos, FTP y hosting, y las claves de `wp-config.php`.
6. Actualiza todo. Si no cierras la puerta de entrada, vuelve a pasar.

**Comprueba:** repite el análisis y revisa el sitio en <https://sitecheck.sucuri.net>

# spf
**Por qué importa.** SPF dice qué servidores pueden enviar correo con tu dominio. Sin él, tus mensajes caen en spam y otros pueden hacerse pasar por ti.

1. Haz la lista de todo lo que envía correo con tu dominio: Google Workspace o Microsoft 365, el hosting, la herramienta de boletines y el SMTP del sitio.
2. En el DNS del dominio crea **un solo** registro TXT en la raíz (`@`) que los incluya:

```text
v=spf1 include:_spf.google.com include:spf.brevo.com ~all
```

3. Si ya hay dos registros SPF, júntalos en uno: con dos no funciona ninguno.
4. No pases de 10 servicios incluidos: es el límite.

**Comprueba:** usa <https://mxtoolbox.com/spf.aspx>. Los cambios pueden tardar unas horas.

# dmarc
**Por qué importa.** DMARC dice qué hacer con los correos que suplantan tu dominio. Gmail y Yahoo lo exigen a quien envía muchos mensajes.

1. Antes, deja funcionando SPF y DKIM en tu servicio de correo.
2. Crea un registro TXT llamado `_dmarc` que solo observe:

```text
v=DMARC1; p=none; rua=mailto:dmarc@tudominio.com
```

3. Tras dos a cuatro semanas, revisa los informes. Si tus envíos legítimos pasan, sube a `p=quarantine` y después a `p=reject`.
4. Solo puede haber un registro DMARC. Si hay dos, borra uno: con dos se ignoran los dos.

**Comprueba:** usa <https://mxtoolbox.com/dmarc.aspx>

# safe_browsing
**Por qué importa.** Google marca el sitio como peligroso: Chrome muestra una pantalla roja y casi nadie llega a entrar.

1. Abre Search Console, sección **Seguridad y acciones manuales → Problemas de seguridad**: dice qué encontró y en qué páginas.
2. Limpia el sitio (mira la guía de señales de código malicioso).
3. Actualiza WordPress, plugins y tema, y cambia todas las contraseñas.
4. Pide la revisión en esa misma pantalla de Search Console. Suele tardar entre un día y una semana.

**Comprueba:** en <https://transparencyreport.google.com/safe-browsing/search>

# ssl_valid
**Por qué importa.** Con un certificado vencido o ausente, el navegador bloquea la página con un aviso de sitio no seguro.

1. En el panel del hosting abre la sección SSL (en cPanel: **SSL/TLS Status**) y ejecuta **AutoSSL** o instala un certificado de Let's Encrypt.
2. Inclúyelo para el dominio con `www` y sin `www`.
3. Si no se renueva solo, mira que el DNS apunte a este servidor y que `/.well-known/acme-challenge/` no esté bloqueado.
4. Con Cloudflare, usa el modo **Full (strict)** y un certificado válido también en el servidor.
5. Pon un aviso para el próximo vencimiento.

**Comprueba:** <https://www.ssllabs.com/ssltest/> debe dar A o A+.

# https_redirect ssl_internal
**Por qué importa.** Si la versión sin cifrar sigue abierta, lo que se escribe en un formulario viaja a la vista, y Google ve dos sitios iguales.

1. Confirma que el certificado funciona abriendo el sitio con `https://`.
2. En **Ajustes → Generales** pon las dos direcciones con `https://`.
3. Redirige todo en el `.htaccess`, antes del bloque de WordPress:

```apache
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
</IfModule>
```

4. Con Cloudflare basta con activar **SSL/TLS → Edge Certificates → Always Use HTTPS**.
5. Cambia los enlaces antiguos `http://` guardados en la base de datos con el plugin Better Search Replace.

**Comprueba:** abre `http://tudominio.com`. Debe pasar a `https://` en un solo salto.

# weak_tls
**Por qué importa.** TLS 1.0 y 1.1 tienen fallos conocidos y los navegadores ya no los usan. Dejarlos activos incumple normas como PCI, que se pide para cobrar con tarjeta.

1. Pide al hosting que deje solo TLS 1.2 y 1.3. Suele ser un cambio del servidor, no del sitio.
2. Con Cloudflare: **SSL/TLS → Edge Certificates → Minimum TLS Version → 1.2**.
3. Si administras el servidor, en Apache: `SSLProtocol -all +TLSv1.2 +TLSv1.3`. En nginx: `ssl_protocols TLSv1.2 TLSv1.3;`

**Comprueba:** en <https://www.ssllabs.com/ssltest/> las versiones 1.0 y 1.1 deben salir como "No".

# dnssec
**Por qué importa.** DNSSEC firma las respuestas del DNS para que nadie pueda desviar el dominio a otro servidor. Es una mejora extra, no una urgencia.

1. Actívalo en el proveedor que administra el DNS (en Cloudflare: **DNS → Settings → DNSSEC**). Te dará un registro DS.
2. Copia ese registro DS en el panel donde compraste el dominio.
3. Si vas a cambiar de proveedor de DNS, desactívalo antes: si no, el dominio deja de resolver.

**Comprueba:** en <https://dnssec-analyzer.verisignlabs.com>

# source_code_exposure
**Por qué importa.** Con la carpeta `.git` o los archivos de configuración a la vista, cualquiera puede descargar el código y las contraseñas del sitio.

1. Borra del servidor las carpetas y archivos de la lista, o bloquéalos en el `.htaccess`:

```apache
RedirectMatch 404 /\.(git|svn|hg)(/|$)
<FilesMatch "^\.|^(composer|package)(-lock)?\.json$">
    Require all denied
</FilesMatch>
```

2. Cambia las contraseñas y claves que aparezcan en ese código. Dalas por filtradas.
3. Publica solo los archivos que hacen falta, no la carpeta de trabajo entera.

**Comprueba:** `/.git/HEAD` debe dar 403 o 404.

# wp_install_files
**Por qué importa.** El instalador accesible sirve para averiguar el estado del sitio y, si la base de datos falla, para volver a instalarlo encima.

1. Bloquea los instaladores en el `.htaccess`:

```apache
<FilesMatch "^(install|setup-config|upgrade)\.php$">
    Require all denied
</FilesMatch>
```

2. Si dejas bloqueado `upgrade.php`, ábrelo un momento cuando WordPress pida actualizar la base de datos.
3. Borra restos de migraciones como `installer.php` de Duplicator y sus archivos `.zip` y `.sql`.

**Comprueba:** `/wp-admin/install.php` debe dar 403.

# directory_listing
**Por qué importa.** Cualquiera puede ver y descargar todos los archivos de esas carpetas: facturas, copias de seguridad o documentos subidos por clientes.

1. Añade una línea al `.htaccess` de la raíz:

```apache
Options -Indexes
```

2. Si el sitio da error 500, el hosting no permite esa opción. Pon entonces un archivo `index.html` vacío en cada carpeta.
3. En nginx, asegúrate de que `autoindex` esté en `off`.
4. Mira si algún archivo privado quedó a la vista y muévelo.

**Comprueba:** `/wp-content/uploads/` debe dar 403.

# wp_info_files
**Por qué importa.** `readme.html` y `license.txt` confirman que el sitio usa WordPress. No es peligroso, solo da información de más.

1. Bloquéalos en el `.htaccess`, porque vuelven con cada actualización:

```apache
<FilesMatch "^(readme\.html|license\.txt|wp-config-sample\.php)$">
    Require all denied
</FilesMatch>
```

**Comprueba:** `/readme.html` debe dar 403.

# security_plugin
**Por qué importa.** Un plugin de seguridad frena los intentos de entrar, avisa de cambios en los archivos y bloquea ataques conocidos.

1. Instala uno solo: Wordfence, Solid Security o el que recomiende tu hosting. Con dos se estorban.
2. Activa el límite de intentos de acceso y la verificación en dos pasos para administradores.
3. Programa un análisis semanal en horas de poco tráfico.
4. Configura los avisos a un correo que alguien lea.

Si tu hosting ya tiene firewall (Imunify360, Patchstack, el de Cloudflare), puede bastar con eso.

**Comprueba:** falla la contraseña varias veces. Debe bloquearte por un rato.

# pagespeed_mobile pagespeed_desktop mobile_speed
**Por qué importa.** Es la nota de velocidad de Google. En una página lenta, parte de los visitantes se va antes de ver nada.

1. Activa la caché de página (WP Rocket, LiteSpeed Cache o la del hosting).
2. Convierte las imágenes a WebP o AVIF, con el tamaño real en que se muestran.
3. Quita lo que no se usa: sliders, animaciones, tipografías de más, plugins que cargan en todas las páginas.
4. Aplaza el JavaScript y retrasa chat, píxeles y mapas hasta que el visitante interactúe.
5. Cambia una cosa a la vez y mide: el **Laboratorio de rendimiento** hace la mediana de tres pruebas.

La nota varía unos puntos entre una medición y otra. No persigas el 100: con 70 o más en móvil vas bien.

**Comprueba:** en <https://pagespeed.web.dev>

# lcp fcp
**Por qué importa.** Es lo que tarda en verse lo más grande de la pantalla, casi siempre la imagen o el título principal. Google pide menos de 2,5 segundos.

1. Mira qué elemento es: sale en la vista de waterfall y en PageSpeed.
2. Si es una imagen, redúcela a su tamaño real, pásala a WebP y **no** le pongas carga diferida. Dale prioridad:

```html
<img src="portada.webp" width="1200" height="600" fetchpriority="high" alt="…">
```

3. Si es un fondo CSS o un slider, cámbialo por una imagen normal: el navegador la descubre antes.
4. Si el servidor tarda en responder, empieza por ahí: sin caché, nada de lo demás alcanza.
5. Aloja las tipografías en tu servidor y usa `font-display: swap`.

**Comprueba:** repite la medición en el laboratorio y compara con la anterior.

# cls
**Por qué importa.** Es cuánto salta la página mientras carga. Los saltos hacen que la gente pulse donde no quería.

1. Pon ancho y alto a todas las imágenes, videos e iframes.
2. Reserva espacio para banners, anuncios y avisos de cookies, o muéstralos flotando sin empujar el contenido.
3. Precarga la tipografía principal para que el texto no cambie de tamaño.
4. Evita insertar contenido arriba de lo que ya se ve.

**Comprueba:** debe quedar por debajo de 0,1.

# tbt
**Por qué importa.** Es el tiempo en que la página se ve pero no responde al tocarla, porque el navegador está ocupado con JavaScript.

1. En el waterfall, ordena los scripts por tamaño y mira cuáles son de terceros.
2. Quita los que nadie usa: píxeles viejos, chats que no se atienden, mapas de calor olvidados.
3. Retrasa los que quedan hasta la primera interacción (WP Rocket: **Optimización de archivos → Retrasar la ejecución de JavaScript**).
4. Desactiva los plugins en las páginas donde no hacen falta, con Asset CleanUp o Perfmatters.
5. Prueba menú, formularios y carrito después de cada cambio.

**Comprueba:** debe quedar por debajo de 200 ms.

# core_web_vitals_field
**Por qué importa.** Son tiempos de visitantes reales de los últimos 28 días. Es el dato que Google usa para posicionar, más que la nota de la prueba.

1. Mira cuál falla y ve a su guía: LCP (carga), CLS (saltos) o INP (respuesta).
2. Para INP, reduce JavaScript y evita efectos pesados al pulsar botones o abrir menús.
3. Aplica los cambios en todas las plantillas, no solo en la portada: se mide el sitio entero.
4. Ten paciencia: los datos tardan hasta 28 días en reflejar la mejora.

**Comprueba:** en Search Console, sección **Métricas web principales**.

# pagespeed_opportunities
**Por qué importa.** Es la lista de cambios que más tiempo ahorrarían según Google, ordenada por ahorro.

1. Empieza por la primera: suele valer más que todas las demás juntas.
2. **Recursos que bloquean la carga:** aplaza el JavaScript y genera el CSS crítico con tu plugin de caché.
3. **Imágenes:** formato WebP o AVIF, tamaño correcto y carga diferida en las que no se ven al abrir.
4. **CSS y JavaScript sin usar:** quita plugins y no cargues en todas las páginas lo que se usa en una.
5. Mide después de cada cambio y deshaz lo que no ayude.

**Comprueba:** repite la prueba en el **Laboratorio de rendimiento** con mediana de tres.

# ttfb page_cache
**Por qué importa.** Es lo que tarda el servidor en empezar a responder. Todo lo demás espera a que termine.

1. Activa la caché de página: WP Rocket, LiteSpeed Cache (si el servidor es LiteSpeed) o la del hosting.
2. Comprueba que las páginas salen de la caché: la segunda visita debe ser mucho más rápida.
3. Usa PHP 8.2 o superior, con OPcache activo.
4. Si solo va lento sin caché, busca el plugin culpable con Query Monitor.
5. Limpia la base de datos: opciones de carga automática, revisiones y transitorios vencidos.
6. Si nada de esto basta, el hosting se quedó corto.

**Comprueba:** debe bajar de 0,8 segundos, y de 0,2 con caché.

# compression
**Por qué importa.** Comprimir HTML, CSS y JavaScript reduce su peso cerca de un 70 %. Es gratis y no cambia nada a la vista.

1. En muchos hostings se activa en el panel (en cPanel: **Optimize Website**).
2. Si no, en el `.htaccess`:

```apache
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/css text/plain text/xml application/javascript application/json image/svg+xml
</IfModule>
```

3. Cloudflare comprime por su cuenta con Brotli.
4. No comprimas imágenes ni archivos `.zip`: ya lo están.

**Comprueba:** en el navegador, pestaña **Red**, la respuesta debe traer `content-encoding: br` o `gzip`.

# cache_headers
**Por qué importa.** Sin estas instrucciones, quien vuelve al sitio descarga otra vez el logo, los estilos y las tipografías.

1. Los plugins de caché suelen añadirlas. Mira que esa opción esté activa.
2. A mano, en el `.htaccess`:

```apache
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType image/webp "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/svg+xml "access plus 1 year"
    ExpiresByType font/woff2 "access plus 1 year"
    ExpiresByType text/css "access plus 1 year"
    ExpiresByType application/javascript "access plus 1 year"
</IfModule>
```

3. No pongas un año a las páginas HTML: los visitantes verían contenido viejo.

**Comprueba:** en la pestaña **Red**, la segunda carga debe decir "desde la caché".

# open_graph twitter_cards
**Por qué importa.** Es lo que se ve al compartir la página por WhatsApp, Facebook o LinkedIn. Sin esto sale un enlace pelado o una imagen cualquiera.

1. Con Yoast SEO, Rank Math u otro plugin de SEO, activa las opciones de redes sociales.
2. Sube una imagen general de 1200 × 630 píxeles, con poco texto y el logo.
3. En las páginas importantes, elige imagen, título y descripción propios.
4. Si usas dos plugins de SEO, quita uno: duplican las etiquetas.

**Comprueba:** pega el enlace en un chat de WhatsApp contigo. Si sale la versión vieja, actualízala en <https://developers.facebook.com/tools/debug/>

# structured_data
**Por qué importa.** Ayuda a Google a entender qué es la página y puede mostrar estrellas, precios o el horario en los resultados.

1. En tu plugin de SEO, completa los datos de la empresa: nombre, logo, teléfono y redes.
2. Elige el tipo según el contenido: negocio local, artículo, producto o preguntas frecuentes.
3. Marca solo lo que se ve en la página. Google penaliza reseñas o precios que no están a la vista.
4. Corrige los errores que indique la prueba de Google.

**Comprueba:** en <https://search.google.com/test/rich-results>

# title
**Por qué importa.** Es el título azul que se ve en Google. Es de lo que más pesa para que alguien haga clic.

1. Escríbelo en tu plugin de SEO, al final del editor de la página.
2. Que diga qué ofreces y dónde: "Dentista en Medellín | Clínica Sonrisa".
3. Usa entre 30 y 60 caracteres, con lo importante al principio.
4. Un título distinto para cada página.

**Comprueba:** la pestaña del navegador muestra el título. En Google puede tardar unos días en cambiar.

# meta_description
**Por qué importa.** Es el texto gris bajo el título en Google. No sube posiciones, pero convence a quien está eligiendo.

1. Escríbela en tu plugin de SEO, al final del editor de la página.
2. Entre 120 y 155 caracteres, con un beneficio concreto y una invitación: "Pide tu cita hoy".
3. Una distinta para cada página importante. En las demás, Google la arma solo.

**Comprueba:** la vista previa del plugin de SEO no debe cortarla.

# h1 heading_hierarchy
**Por qué importa.** El H1 es el título principal de la página. Google y los lectores de pantalla lo usan para saber de qué trata.

1. Deja un solo H1 con el tema de la página.
2. En Elementor, elige el widget del título y cambia **Etiqueta HTML** a H1. Los demás títulos, a H2 o H3.
3. Si el logo o el nombre del sitio es un H1, cámbialo a `div` en la configuración del encabezado.
4. No elijas H2 o H3 por el tamaño: el tamaño se cambia en el estilo.

**Comprueba:** la extensión de navegador HeadingsMap muestra la lista de encabezados.

# images_alt oversized_alt
**Por qué importa.** Es lo que "lee" quien no ve la imagen, y lo que usa Google Imágenes.

1. En **Medios → Biblioteca**, completa el campo **Texto alternativo**.
2. Describe lo que se ve en una frase corta: "Equipo de la clínica en la recepción". Sin "imagen de" ni listas de palabras clave.
3. En las que son solo decoración, déjalo vacío a propósito.
4. En productos, usa el nombre y un rasgo: "Bolso de cuero negro, vista frontal".
5. Si el constructor guardó la imagen con el texto viejo, vuelve a insertarla.

**Comprueba:** analiza de nuevo la página. Debe bajar la cantidad de imágenes sin texto.

# favicon
**Por qué importa.** Es el icono de la pestaña y también sale junto a tu sitio en los resultados de Google en móvil.

1. Prepara el logo en un cuadrado de 512 × 512 píxeles que se entienda en pequeño.
2. Súbelo en **Ajustes → Generales → Icono del sitio** (o en **Apariencia → Personalizar → Identidad del sitio**).
3. Vacía la caché.

**Comprueba:** abre el sitio en una ventana privada y mira la pestaña.

# language
**Por qué importa.** Le dice al navegador en qué idioma está la página. Sin eso puede ofrecer traducirla mal, y los lectores de pantalla la pronuncian con otro acento.

1. En **Ajustes → Generales → Idioma del sitio**, elige el correcto.
2. Si no cambia, el tema lo tiene escrito a mano. En `header.php` debe decir:

```php
<html <?php language_attributes(); ?>>
```

**Comprueba:** en el código fuente, la etiqueta `<html>` debe llevar `lang="es"` o el que corresponda.

# content_length
**Por qué importa.** Con muy poco texto, Google no sabe para qué búsquedas mostrarte y el visitante se queda con dudas.

1. Explica en la portada qué haces, para quién, dónde y por qué elegirte.
2. Responde las preguntas que siempre te hacen: precio, tiempos, garantías.
3. Escribe texto de verdad, no dentro de imágenes.
4. No rellenes por rellenar: 300 palabras útiles valen más que 1000 vacías.

**Comprueba:** pide a alguien que no conozca el negocio que lea la portada y te diga qué vendes.

# meta_robots
**Por qué importa.** La página le pide a Google que no la muestre. Si es la portada o un servicio, nadie la va a encontrar buscando.

1. Mira **Ajustes → Lectura**: la casilla "Disuadir a los motores de búsqueda" debe estar **desmarcada**. Suele quedarse así tras publicar un sitio en construcción.
2. En el plugin de SEO, revisa la configuración avanzada de la página.
3. Si `noindex` viene en una cabecera (`X-Robots-Tag`), está en el servidor o en un plugin.
4. Pide la indexación en Search Console con **Inspección de URLs**.

Está bien usar `noindex` en carrito, pago, gracias o cuenta.

**Comprueba:** busca `site:tudominio.com` en Google pasados unos días.

# robots
**Por qué importa.** Este archivo dice a los buscadores qué pueden visitar. Una línea mal puesta puede sacar el sitio entero de Google.

1. Ábrelo en `/robots.txt`. Si dice `Disallow: /` a secas, bloquea todo: quítalo.
2. Un archivo normal para WordPress es:

```text
User-agent: *
Disallow: /wp-admin/
Allow: /wp-admin/admin-ajax.php

Sitemap: https://tudominio.com/sitemap_index.xml
```

3. No bloquees `wp-content` ni `wp-includes`: Google necesita los estilos para entender la página.
4. Se edita desde el plugin de SEO, o con un archivo real en la raíz del sitio.

**Comprueba:** en Search Console, **Configuración → robots.txt**.

# sitemap
**Por qué importa.** Es la lista de páginas que quieres en Google. Ayuda a que encuentre las nuevas.

1. Tu plugin de SEO lo crea: activa la opción de sitemap XML. WordPress trae uno básico en `/wp-sitemap.xml`.
2. Si da 404, entra a **Ajustes → Enlaces permanentes** y pulsa **Guardar** sin cambiar nada.
3. Deja fuera lo que no aporta: etiquetas vacías, autores, páginas de gracias.
4. Envíalo en Search Console, sección **Sitemaps**, y añádelo al `robots.txt`.

**Comprueba:** Search Console debe mostrarlo como "Correcto".

# canonical
**Por qué importa.** Cuando una página se puede abrir con varias direcciones, esta etiqueta dice cuál es la buena. Si apunta a otra, Google muestra esa otra.

1. Tu plugin de SEO la pone sola. Mira que no haya dos plugins de SEO activos.
2. Debe apuntar a la misma página, con `https://` y con o sin `www`, igual que el sitio.
3. Si apunta a un dominio viejo o de pruebas, corrige las direcciones en **Ajustes → Generales** y el campo **URL canónica** de la página.

**Comprueba:** en el código fuente debe haber una sola línea `rel="canonical"`.

# hreflang
**Por qué importa.** Le dice a Google qué versión mostrar a cada idioma o país. Si está mal, puede enseñar la página en inglés a quien busca en español.

1. WPML, Polylang o TranslatePress las generan. Mira que todos los idiomas estén configurados.
2. Cada versión debe enlazar a todas las demás y a sí misma.
3. Usa códigos válidos: `es`, `en`, `es-CO`. No existe `es-LA`.
4. Añade una versión general con `x-default`.

**Comprueba:** en <https://technicalseo.com/tools/hreflang/>

# viewport
**Por qué importa.** Sin esta línea, los celulares muestran la página de escritorio en miniatura.

1. En el `<head>` del tema debe estar:

```html
<meta name="viewport" content="width=device-width, initial-scale=1">
```

2. Los temas actuales la traen. Si falta, el tema es muy antiguo o alguien la borró de `header.php`.
3. No uses `user-scalable=no` ni `maximum-scale=1`: impide ampliar a quien lo necesita.

**Comprueba:** abre el sitio en un celular. Debe leerse sin ampliar.

# responsive
**Por qué importa.** La mayoría de las visitas llegan desde el celular, y Google evalúa esa versión.

1. Recorre el sitio en un celular de verdad: menú, formularios, botones y tablas.
2. En Elementor, usa la vista móvil para ajustar tamaños y espacios.
3. Las tablas y los elementos con ancho fijo en píxeles son lo que más se sale de la pantalla.
4. Los botones deben medir al menos 44 píxeles de alto y tener separación.
5. Si el tema no se adapta, cambiarlo sale mejor que parcharlo.

**Comprueba:** ninguna página debe moverse hacia los lados al deslizar.

# domain_expiry
**Por qué importa.** Si el dominio vence se caen la web y el correo a la vez, y otra persona puede registrarlo.

1. Entra al proveedor donde se compró el dominio y renuévalo hoy. Mejor por varios años.
2. Activa la renovación automática y mira que la tarjeta no esté vencida.
3. Confirma que el correo de contacto del dominio sea uno que alguien lea.
4. Si ya venció, renueva cuanto antes: pasadas unas semanas la recuperación es más cara, y después queda libre.

**Comprueba:** en <https://lookup.icann.org>

# php_eol env_php
**Por qué importa.** Esa versión de PHP ya no recibe correcciones de seguridad. Además, las nuevas son más rápidas.

1. Haz una copia de seguridad.
2. Actualiza WordPress, el tema y los plugins antes de cambiar PHP.
3. En una copia del sitio, prueba PHP 8.2 u 8.3 (en cPanel: **MultiPHP Manager** o **Select PHP Version**).
4. Recorre el sitio y el panel. Si algo falla, el registro de errores dice qué plugin es.
5. Cambia la versión en el sitio real. Se puede volver atrás en un clic.

**Comprueba:** **Herramientas → Salud del sitio → Información → Servidor**.

# http_protocol
**Por qué importa.** HTTP/2 y HTTP/3 descargan muchos archivos a la vez por una sola conexión. Se nota sobre todo en el celular.

1. Hace falta HTTPS. Con eso, la mayoría de los hostings lo activan solos.
2. Con Cloudflare viene activado. HTTP/3 está en **Speed → Settings**.
3. Si no, pídelo al hosting: es un cambio del servidor.

**Comprueba:** en el navegador, pestaña **Red**, la columna **Protocolo** debe decir `h2` o `h3`.

# cdn
**Por qué importa.** Un CDN guarda copias de tus archivos en muchos países, así cada visitante los recibe de cerca. Si todos tus clientes están en la misma ciudad que el servidor, casi no se nota.

1. Cloudflare tiene un plan gratuito. Se activa cambiando los servidores DNS del dominio.
2. Antes de cambiar, copia todos los registros DNS, sobre todo los del correo (MX).
3. Usa el modo SSL **Full (strict)**.
4. Que no guarde en caché el panel, el carrito ni el pago.

**Comprueba:** las respuestas deben traer la cabecera `cf-ray` o la de tu CDN.

# analytics tag_manager
**Por qué importa.** Sin medición no sabes de dónde llegan los clientes ni qué página los hace irse.

1. Crea una propiedad de Google Analytics 4 y copia el identificador `G-…`.
2. Instálalo con Site Kit de Google o con Google Tag Manager. Usa un solo método: con dos se cuentan las visitas dobles.
3. Marca como conversiones lo que importa: envío de formulario, clic en WhatsApp, compra.
4. Carga la medición después de que el visitante acepte las cookies, si tu país lo exige.

**Comprueba:** abre el sitio y míralo en Analytics, **Informes → Tiempo real**.

# forms
**Por qué importa.** Si no hay una forma fácil de escribir, el visitante interesado se va a la competencia.

1. Pon un formulario corto: nombre, correo o teléfono y mensaje. Cada campo de más reduce los envíos.
2. Configura el envío con un SMTP real (plugin WP Mail SMTP). El correo por defecto de WordPress suele acabar en spam.
3. Añade protección contra spam: Turnstile, reCAPTCHA o un campo trampa.
4. Muestra un mensaje claro después de enviar y guarda una copia de cada contacto.

**Comprueba:** envía uno de prueba y mira que llegue al correo.

# cookies_legal
**Por qué importa.** Si recoges datos o usas analítica, la ley obliga a explicarlo. En Colombia es la Ley 1581 y en Europa el RGPD.

1. Publica la política de privacidad y enlázala en el pie de página y junto a cada formulario. WordPress trae un borrador en **Ajustes → Privacidad**.
2. Si usas analítica o publicidad, pon un aviso que deje aceptar y rechazar con la misma facilidad (Complianz o CookieYes).
3. Haz que los scripts de medición esperen la respuesta.
4. En una tienda, añade términos de compra y devoluciones.

Para un caso concreto, consulta con un abogado.

**Comprueba:** en una ventana privada, rechaza las cookies y mira que Analytics no cargue.

# mixed_content
**Por qué importa.** La página es segura pero carga archivos sin cifrar. El navegador los bloquea o quita el candado.

1. Con el plugin Better Search Replace, cambia `http://tudominio.com` por `https://tudominio.com` en toda la base de datos. Haz antes una copia de seguridad y la prueba sin guardar.
2. En Elementor: **Herramientas → Reemplazar URL**, y después **Regenerar CSS**.
3. Si el archivo es de otro sitio, usa su versión `https://` o aloja una copia.
4. Vacía la caché.

**Comprueba:** la consola del navegador no debe mostrar avisos de "Mixed Content".

# broken_resources
**Por qué importa.** Son archivos que la página pide y no existen. Pueden romper el diseño o una función, y siempre frenan la carga.

1. Mira la lista del informe: la dirección suele decir de qué plugin o tema es.
2. Si es un archivo de caché, vacía la caché y vuelve a generarla.
3. Si es de Elementor, usa **Herramientas → Regenerar archivos y datos**.
4. Si es una imagen borrada, súbela otra vez o quítala de la página.
5. Si es de un plugin que ya no está, busca el código que quedó suelto en el tema.

**Comprueba:** en el navegador, pestaña **Red**, filtra por estado 404. Debe quedar vacía.

# url_resolution
**Por qué importa.** El sitio debe abrir con una sola dirección. Si responde con y sin `www`, Google lo ve repetido.

1. Decide si quieres `www` o no, y ponlo igual en los dos campos de **Ajustes → Generales**.
2. WordPress redirige solo si las dos versiones apuntan al mismo sitio. Mira que ambas existan en el DNS y en el certificado.
3. Si no redirige, en el `.htaccess` (ejemplo para quitar `www`):

```apache
RewriteEngine On
RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L]
```

**Comprueba:** abre las cuatro formas (`http`, `https`, con y sin `www`). Todas deben acabar en la misma.

# custom_404
**Por qué importa.** Cuando una página no existe, el servidor debe decirlo con un código 404. Si responde "todo bien", Google guarda páginas vacías.

1. Mira si un plugin redirige todos los errores a la portada y desactiva esa opción. Redirige solo las páginas que se movieron.
2. Haz una página 404 útil: un mensaje claro, el buscador y enlaces a lo principal. En Elementor Pro: **Plantillas → Constructor de temas → Error 404**.
3. En las direcciones viejas con visitas, crea una redirección 301 a la página equivalente (plugin Redirection).

**Comprueba:** abre `/una-pagina-inventada`. En la pestaña **Red** debe decir 404.

# html_errors
**Por qué importa.** Un código mal cerrado puede verse bien en un navegador y roto en otro, y confunde a los lectores de pantalla.

1. Pasa la página por <https://validator.w3.org> y corrige primero los errores, no los avisos.
2. Dos elementos con el mismo `id`: cambia uno. Suele pasar al duplicar secciones en el constructor.
3. Etiquetas sin cerrar: mira los bloques de "HTML personalizado" y el código pegado de otros servicios.
4. Títulos o descripciones repetidos: hay dos plugins de SEO, o el tema añade los suyos.

**Comprueba:** valida la página otra vez.

# doctype
**Por qué importa.** Sin esta línea, el navegador dibuja la página con reglas de hace veinte años y el diseño se descuadra.

1. La primera línea de `header.php` debe ser `<!DOCTYPE html>`, sin nada antes.
2. Si ya está, algo escribe antes: espacios en `functions.php`, un aviso de PHP o un plugin.

**Comprueba:** en el código fuente, la primera línea debe ser `<!DOCTYPE html>`.

# charset
**Por qué importa.** Si no se declara, las tildes y las eñes pueden verse como símbolos raros.

1. En el `<head>`, entre las primeras líneas, debe ir `<meta charset="UTF-8">`. En WordPress:

```php
<meta charset="<?php bloginfo('charset'); ?>">
```

2. Si la etiqueta está y las tildes se ven mal, el problema está en la base de datos, normalmente por una migración. Hay que convertirla a `utf8mb4` con una copia de seguridad hecha.

**Comprueba:** mira una página con tildes y eñes.

# meta_refresh
**Por qué importa.** Es una redirección hecha desde la página, no desde el servidor. Es más lenta, rompe el botón Atrás y pasa menos valor a la página nueva.

1. Busca `http-equiv="refresh"` en el tema, en los bloques de HTML y en plugins de redirección antiguos.
2. Cámbiala por una redirección 301 con el plugin Redirection o en el `.htaccess`:

```apache
Redirect 301 /pagina-vieja/ https://tudominio.com/pagina-nueva/
```

**Comprueba:** la dirección vieja debe responder 301 en la pestaña **Red**.

# frames
**Por qué importa.** El contenido dentro de un marco pertenece a otra página: Google no lo cuenta como tuyo y en móvil suele salirse de la pantalla.

1. Para videos y mapas está bien. Añádeles `loading="lazy"` y un `title`.
2. Los `<frameset>` antiguos hay que rehacerlos como páginas normales.
3. Si el marco trae una herramienta externa importante, mira si ofrece un plugin o una API.

**Comprueba:** en el celular, el marco debe caber en la pantalla.

# db_size db_revisions db_transients db_orphaned_meta
**Por qué importa.** Una base de datos llena de restos hace más pesadas las copias de seguridad y puede frenar el panel. No suele afectar a los visitantes.

1. Haz una copia de la base de datos.
2. Limpia revisiones, borradores automáticos, papelera y transitorios vencidos con WP-Optimize o Advanced Database Cleaner.
3. Limita las revisiones en `wp-config.php`: `define('WP_POST_REVISIONS', 5);`
4. Mira las tablas más grandes: suelen ser registros de un plugin de seguridad, estadísticas o correos. Ajusta cuántos días guarda.
5. Borra tablas de plugins que ya no usas solo si estás seguro de a cuál pertenecen.

**Comprueba:** el tamaño aparece en **Herramientas → Salud del sitio → Información → Base de datos**.

# db_autoload
**Por qué importa.** Son ajustes que WordPress carga en cada visita. Si pesan mucho, todo el sitio va más lento, también el panel.

1. Haz una copia de la base de datos.
2. Mira cuáles pesan más (phpMyAdmin, con el prefijo de tu base):

```sql
SELECT option_name, ROUND(LENGTH(option_value)/1024) AS kb
FROM wp_options
WHERE autoload IN ('yes','on','auto','auto-on')
ORDER BY LENGTH(option_value) DESC LIMIT 20;
```

3. Si son de un plugin que ya no usas, bórralas.
4. Si son de uno activo, deja que las guarde pero sin cargarlas siempre: el plugin Advanced Database Cleaner permite cambiarlo.

**Comprueba:** el total debe quedar por debajo de 800 KB.

# db_engine
**Por qué importa.** MyISAM bloquea la tabla entera al escribir y se daña con facilidad si el servidor se apaga. InnoDB no.

1. Haz una copia de la base de datos.
2. En phpMyAdmin, convierte cada tabla de la lista:

```sql
ALTER TABLE wp_ejemplo ENGINE = InnoDB;
```

3. Hazlo en horas de poco tráfico si la tabla es grande.

**Comprueba:** en phpMyAdmin, la columna **Tipo** debe decir InnoDB en todas.

# cron_status
**Por qué importa.** WordPress hace tareas programadas (copias, correos, publicaciones) solo cuando alguien visita el sitio. Con pocas visitas se atrasan.

1. Desactiva el sistema por visitas en `wp-config.php`: `define('DISABLE_WP_CRON', true);`
2. Crea una tarea en el panel del hosting (**Cron Jobs**), cada 5 o 10 minutos:

```text
*/10 * * * * curl -s "https://tudominio.com/wp-cron.php?doing_wp_cron" > /dev/null
```

3. Con el plugin WP Crontrol, mira si hay tareas atascadas o de plugins que ya borraste.

**Comprueba:** **Herramientas → Salud del sitio** no debe avisar de tareas atrasadas.

# media_library
**Por qué importa.** Una biblioteca muy grande encarece el hosting y las copias de seguridad.

1. Reduce las imágenes al subirlas: 2000 píxeles de ancho sobran para una web (Imagify, ShortPixel o EWWW lo hacen solos).
2. Convierte las que ya están a WebP.
3. Sube los videos a YouTube o Vimeo, no al hosting.
4. Con Media Cleaner puedes buscar archivos sin usar. Haz antes una copia: a veces se equivoca con los constructores de páginas.

**Comprueba:** el tamaño de `wp-content/uploads` en el administrador de archivos.

# env_database
**Por qué importa.** Las versiones viejas de MySQL o MariaDB ya no reciben correcciones y son más lentas.

1. Pide al hosting la versión nueva: MySQL 8.0 o superior, o MariaDB 10.6 o superior. No se cambia desde WordPress.
2. Antes, haz una copia completa de la base de datos.
3. Si el hosting no la ofrece, es buen momento para cambiar de proveedor.

**Comprueba:** **Herramientas → Salud del sitio → Información → Base de datos**.

# env_upload
**Por qué importa.** Con límites muy bajos no se pueden subir imágenes, temas ni plugins grandes, y algunos procesos se cortan a la mitad.

1. En el panel del hosting, abre las opciones de PHP y pon: `upload_max_filesize = 64M`, `post_max_size = 64M`, `memory_limit = 256M` y `max_execution_time = 120`.
2. `post_max_size` debe ser igual o mayor que `upload_max_filesize`.
3. Si no hay panel, prueba con un archivo `.user.ini` en la raíz con esas mismas líneas.

**Comprueba:** **Medios → Añadir nuevo** muestra el tamaño máximo permitido.

# file_editing
**Por qué importa.** Si alguien entra con una cuenta de administrador, el editor del panel le permite escribir código en el servidor.

1. Desactívalo en `wp-config.php`:

```php
define('DISALLOW_FILE_EDIT', true);
```

2. Desde ahora, edita los archivos por FTP o desde el panel del hosting.

**Comprueba:** en **Apariencia** y **Plugins** ya no debe salir el editor de archivos.

# core_auto_updates plugins_auto_update
**Por qué importa.** Los parches de seguridad urgen: entre que se publican y empiezan los ataques pueden pasar horas.

1. Deja activas las actualizaciones menores de WordPress, que son solo correcciones. Quita `AUTOMATIC_UPDATER_DISABLED` de `wp-config.php` si está.
2. Activa las automáticas en plugins sencillos: **Plugins → Activar actualizaciones automáticas**.
3. En tienda, constructor de páginas y plugins con mucho código propio, actualiza a mano y con copia previa.
4. Para que sea seguro hace falta una copia diaria y alguien que mire el sitio.

**Comprueba:** **Escritorio → Actualizaciones** dice qué se actualiza solo.

# object_cache
**Por qué importa.** Guarda en memoria las consultas repetidas. Ayuda mucho en tiendas y sitios con usuarios, y poco en una web de pocas páginas.

1. Mira si el hosting ofrece Redis o Memcached y actívalo en su panel.
2. Instala el plugin Redis Object Cache y pulsa **Enable Object Cache** (LiteSpeed Cache ya lo trae en **Caché → Objeto**).
3. Si hay varios sitios en el mismo servidor, pon a cada uno su prefijo: `define('WP_REDIS_PREFIX', 'misitio');`
4. Si algo se ve desactualizado, vacíala desde el mismo plugin.

**Comprueba:** el plugin debe decir "Conectado" y mostrar aciertos.

# opcache
**Por qué importa.** Guarda el código de PHP ya preparado para no leerlo en cada visita. Suele reducir a la mitad el tiempo del servidor.

1. Actívalo en el panel del hosting: opciones de PHP, extensión **opcache**.
2. Si administras el servidor, en `php.ini`: `opcache.enable=1`, `opcache.memory_consumption=128` y `opcache.max_accelerated_files=10000`.

**Comprueba:** en **Salud del sitio → Información → Servidor**.

# image_editor
**Por qué importa.** Sin una librería de imágenes, WordPress no crea miniaturas y carga la foto original en todos lados.

1. Activa **imagick** o **gd** en las extensiones de PHP del hosting. Imagick da mejor calidad.
2. Vuelve a crear las miniaturas con el plugin Regenerate Thumbnails.

**Comprueba:** sube una imagen y mira que aparezcan varios tamaños.

# permalinks
**Por qué importa.** Direcciones como `/?p=123` no dicen nada a Google ni a las personas.

1. En **Ajustes → Enlaces permanentes**, elige **Nombre de la entrada**.
2. Si el sitio ya tiene visitas, prepara las redirecciones de las direcciones viejas con el plugin Redirection.
3. Si las páginas dan 404 después del cambio, revisa que `mod_rewrite` esté activo y que el `.htaccess` se pueda escribir.

**Comprueba:** abre varias páginas y entradas desde el menú.

# plugins_inactive themes_inactive plugin_overload
**Por qué importa.** Un plugin desactivado sigue en el servidor, y sus fallos también se pueden atacar. Y cada plugin activo suma trabajo y riesgo.

1. Borra los plugins desactivados que no vayas a usar.
2. Deja el tema activo, su padre si es un tema hijo, y uno de WordPress (como Twenty Twenty-Five) por si hay que probar. Borra el resto.
3. Busca plugins que hacen lo mismo: dos de caché, dos de SEO, dos de formularios.
4. Lo que cuenta es lo que hace cada uno, no cuántos son. Query Monitor muestra cuáles pesan.

**Comprueba:** la pestaña **Inactivos** en **Plugins** debe quedar vacía.

# users_roles
**Por qué importa.** Un administrador puede hacer de todo. Cada cuenta de más es otra contraseña que alguien puede robar.

1. Revisa **Usuarios → Administrador**. Borra las cuentas de quien ya no trabaja en el sitio y pasa su contenido a otra persona.
2. Baja de rol a quien no necesita tanto: **Editor** para contenidos, **Gestor de la tienda** para pedidos.
3. Una cuenta por persona. Nada de compartir la misma.
4. Verificación en dos pasos para todos los administradores.

**Comprueba:** deberías reconocer a cada persona de la lista.

# app_passwords
**Por qué importa.** Permiten que otras aplicaciones entren sin pasar por la verificación en dos pasos. Son útiles, pero hay que saber cuáles existen.

1. En **Usuarios → Perfil → Contraseñas de aplicación**, revoca las que no reconozcas o lleven meses sin usarse.
2. Crea una por cada servicio, con un nombre claro.
3. Si no usas ninguna, desactívalas: `add_filter('wp_is_application_passwords_available', '__return_false');`

**Comprueba:** la columna **Último uso** de cada una.
