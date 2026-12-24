# Changelog — Imagina Audit

Cada versión se publica automáticamente como GitHub Release al fusionar a
`main` con un `VERSION` nuevo. Las notas del release salen de la sección
correspondiente de este archivo. El historial anterior a v2.6.0 está en el
README de la rama `release`.

## v2.8.1

Corrección urgente para servidores con Apache u OpenLiteSpeed. Instálala cuanto antes.

- **Los enlaces de los informes vuelven a abrir.** En la 2.8.0, al abrir el enlace de un informe (desde el correo, WhatsApp o recargando la página) se quedaba en «Cargando…».
- **El widget funciona en otros dominios.** El navegador rechazaba las respuestas de la app cuando el widget estaba en una web distinta.
- Cada versión se prueba ahora en un Apache real antes de publicarse.

## v2.8.0

Versión grande: copias de seguridad fiables, una nota que refleja los problemas reales, informe y panel renovados y herramientas nuevas para vender mantenimiento.

**Antes de instalarla:** la nota se calcula con una fórmula nueva, así que los informes guardados cambian de puntuación (se recalculan solos). Los enlaces compartidos siguen funcionando.

### Seguridad y datos
- **Copias de seguridad:** se verifican al crearlas y se restauran sin riesgo de perder informes. Restaurar una copia antigua podía dejar la base incompleta. Antes de cada restauración se guarda una copia de lo que hay.
- **Contactos protegidos:** en el modo «informe difuminado», el informe completo ya no se podía ver sin dejar los datos (antes bastaba mirar la respuesta del servidor). Cada visitante conserva su contacto aunque el resultado salga de la caché.
- Si un análisis falla, el equipo recibe igualmente los datos de quien lo pidió.
- Verificación en dos pasos y contraseñas con límite de intentos que no se puede esquivar.
- Borrar un lead borra todas sus copias. Las direcciones IP se olvidan a los 30 días.
- La app comprueba también si la base de datos o las copias se pueden descargar desde internet.

### Análisis
- **Nota nueva:** cada problema resta según su gravedad y arreglar cualquiera siempre la sube. Lo que no se pudo medir ya no cuenta como cero.
- Menos falsas alarmas: archivos rotos, certificados, plugins, versiones de WordPress, vulnerabilidades confirmadas, robots.txt y páginas de error se comprueban de otra forma.
- **Comprobaciones nuevas que venden mantenimiento:** vencimiento del dominio y del certificado, SPF y DMARC del correo, PHP sin soporte, plugins abandonados, código inyectado, avisos de privacidad y mediciones que no funcionan.
- Los sitios con el certificado vencido ya se pueden analizar.
- Datos de velocidad de visitantes reales cuando Google los tiene.

### Informe
- Orden nuevo: nota, prioridades, impacto económico con los datos de cada negocio, áreas con lo correcto plegado, soluciones y contacto.
- **PDF nuevo** de 4 a 6 páginas con tu marca.
- **Vista previa al compartir** por WhatsApp o redes, con el dominio, la nota y una imagen propia.
- Más rápido en móvil: entre 82 y 91 sobre 100 en nuestras pruebas con Lighthouse (antes 43 y 71).
- Accesible con teclado y lector de pantalla.
- Cada informe se abre, se comparte y se descarga en el idioma en que se hizo.

### Herramientas nuevas
- **Solo waterfall:** la cascada de carga de una página sin hacer una auditoría, con enlace para compartir.
- **Vigilancia:** revisa tus sitios cada semana o cada mes, avisa si aparece un problema crítico o baja la nota y ofrece una página de avance para el cliente.
- **Sitio completo:** revisa hasta 100 páginas de un sitio y agrupa lo que se repite.
- **Propuesta comercial:** sale del informe, se edita, se comparte con un enlace o en PDF y el cliente la acepta en línea.
- **Guías de solución** paso a paso para cada problema, en español e inglés, editables desde el panel.
- **Avisos y correo:** correo automático al prospecto con el enlace a su informe, aviso al equipo y webhook para conectar otras apps. Si un envío falla, se reintenta y se ve en pantalla.

### Panel
- Menú ordenado por tareas, pantallas adaptadas al móvil y revisadas con herramientas de accesibilidad.
- Textos revisados: el panel en español ya no mezcla palabras en inglés. Estado del sistema y Diagnóstico explican qué hacer en cada caso.
- **Textos por idioma:** la portada, el menú, el pie y los mensajes de venta tienen una versión en cada idioma y se editan por separado. Antes la portada en inglés mostraba el título y el botón en español.
- Los mensajes de venta por área que se cambian en el panel ya aparecen en los informes (antes se guardaban sin efecto).
- **Actualizaciones:** esperan a que terminen los análisis en curso. Si uno se corta a la mitad, se repite solo.
- Widget: los acentos se ven bien en cualquier web, conserva el análisis si se cierra y se maneja con el teclado.

## v2.7.1

- **Protección de carpetas comprobada en vivo** (Configuración → Actualizaciones y Diagnóstico): la app intenta descargar un archivo de prueba de cada carpeta interna (`storage`, `cache`, `logs`, `lib`, `config`, `data`, `database`, `analyzers`) y el `.env` desde su propia URL pública, como lo haría cualquier visitante. Si algo es accesible, dice exactamente qué, detecta el servidor (Nginx, Apache, LiteSpeed) y da el bloque listo para copiar; si todo está protegido, lo confirma. Sustituye al aviso genérico sobre Nginx, que ya no aparece.
- Los avisos de una versión solo se muestran mientras esa versión está pendiente de instalar.
- **Consulta de versiones más robusta:** si la API de GitHub limita las consultas (60/hora por IP, compartida en hosting compartido), el actualizador lee el último release por la URL de descarga directa, sin ese límite. Si aun así no puede comprobarlo, el panel lo dice en lugar de mostrar «Estás al día».

## v2.7.0

**Actualizaciones automáticas desde GitHub Releases.**

- Nuevo panel **Configuración → Actualizaciones** (`/admin/updates`): muestra la versión instalada y la última publicada (la app revisa GitHub como mucho una vez por hora) y la instala con un clic.
- Instalación por pasos con progreso real: requisitos y espacio en disco (si no alcanza, avisa sin descargar) → descarga y verificación **sha256** → descompresión segura → **copia de la base** → **migraciones con el código nuevo, antes del cambio** → reparación del `.env` (añade variables nuevas sin pisar las tuyas) → cambio de versión y **verificación**. Si la verificación falla, **vuelve sola a la versión anterior**.
- Se conservan las 3 versiones anteriores (botón «Volver a vX») y las 5 últimas copias de la base previas a actualizar. La poda la hace la versión nueva al arrancar.
- Opción **«Instalar actualizaciones automáticamente»** (desactivada por defecto): con el cron de la cola activo, instala sola cada versión nueva una vez.
- Nunca toca `.env`, subidas, backups, la base de datos ni la configuración del servidor web; si editaste el `.htaccess` raíz a mano se conserva y la versión nueva deja el suyo como `.htaccess.new`.
- `update-rescue.php` en la raíz: vuelta atrás de emergencia si una versión nueva no arrancara.
- `installer.php` publicado en cada release para instalaciones nuevas: súbelo a la carpeta vacía y ábrelo en el navegador.
- Lector del `.env` más robusto (comillas, escapes, comentarios en línea, `export`, CRLF).
- Las pestañas abiertas durante una actualización se recargan solas una vez si piden archivos que ya no existen.
- `deploy/nginx.conf`: añade `storage` a las carpetas bloqueadas.

**Importante:** esta versión hay que instalarla a mano una última vez (extraer el zip como siempre). Desde aquí, las siguientes se instalan desde el panel.

## v2.6.0

- Laboratorio de rendimiento (`/admin/performance-lab`): mediciones de PageSpeed repetidas (rápida o mediana de 3; móvil, escritorio o ambos) sin generar informes ni leads, con historial, notas, cambios contra la prueba anterior y comparación antes/después.
