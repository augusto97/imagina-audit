# Changelog — Imagina Audit

Cada versión se publica automáticamente como GitHub Release al fusionar a
`main` con un `VERSION` nuevo. Las notas del release salen de la sección
correspondiente de este archivo. El historial anterior a v2.6.0 está en el
README de la rama `release`.

## v2.10.1

Correcciones de una revisión de seguridad y de fallos de toda la app. Instálala cuanto antes.

**Después de instalarla:** si el panel te muestra un aviso rojo, cambia la contraseña ese mismo día.

### Seguridad
- **Aviso si sigues usando la contraseña de fábrica del panel.** La de las primeras versiones se puede encontrar en el historial público del código.
- **Para cambiar la contraseña del panel o el correo de recuperación se pide la contraseña actual.** Así, quien encuentre tu sesión abierta no se queda con el panel.
- **El asistente de instalación no se puede volver a abrir en una app ya instalada**, tampoco si falta un archivo o si la base de datos deja de responder un momento.
- Las contraseñas y claves de API ya no aparecen en los registros ni en Diagnóstico. Las que hubiera en registros antiguos se borran al actualizar.
- Las instalaciones nuevas con SQLite guardan la base fuera de cualquier carpeta pública y con un nombre que no se puede adivinar. Actualizaciones avisa si la tuya está dentro de la carpeta de otro sitio de tu hosting.
- **El plugin de análisis interno ya no se renueva solo.** Lo hace otra persona, así que ahora te avisa de que hay una versión nueva y tus clientes la reciben cuando tú la publiques.
- El panel, la cuenta de cliente y los accesos no se pueden usar dentro de otra página, y el navegador solo ejecuta los archivos de la propia app.
- Al cancelar una cuenta de cliente, sus informes siguen siendo privados: ya no se reutilizan para otros visitantes ni salen en el historial público del sitio.
- Las versiones se publican con un proceso más cerrado: lo que compila y prueba no tiene permiso para publicar.

### Correcciones
- **Con MySQL, marcar una tarea del informe técnico no se guardaba.**
- **Un solo carácter mal codificado en el sitio analizado podía dejar el informe vacío** o repetir sin fin el análisis del sitio completo.
- Si el hosting corta la conexión con la base durante un análisis largo, la app se vuelve a conectar y el informe se guarda.
- Una actualización de la base interrumpida a la mitad continúa donde quedó.
- **Subir el análisis interno tarda un momento, no un minuto:** se añade al informe sin repetir el análisis entero.
- El formulario de contacto no acepta un envío vacío ni un WhatsApp sin números.
- /Tienda y /tienda se tratan como páginas distintas también con MySQL.
- Si la base falla, la app lo dice en vez de quitar los límites de uso o mostrar cero análisis usados.

## v2.10.0

Quien olvida su contraseña ya puede recuperarla sin pedírtelo, y tú también la del panel.

### Contraseñas
- **«¿Olvidaste tu contraseña?» en el acceso de clientes:** escriben su correo y les llega un enlace para elegir otra. Sirve una sola vez y caduca en 2 horas.
- **También en el panel.** El enlace llega al **correo de recuperación**, que se ve y se cambia en Ajustes generales → Contraseña del panel. Si tienes activada la verificación en dos pasos, se sigue pidiendo el código.
- **Cada cliente puede cambiar su contraseña** desde su cuenta, con la actual.
- Al cambiar una contraseña se cierran las sesiones abiertas en otros dispositivos y se avisa por correo al dueño de la cuenta.
- La pantalla responde lo mismo exista o no la cuenta, y limita cuántos enlaces se pueden pedir por hora: nadie puede usarla para averiguar quién es cliente ni para llenar un buzón.
- Botón para ver la contraseña mientras se escribe.

### Correcciones
- Varios avisos mandaban a buscar la dirección pública de la app en Configuración general; está en Avisos y correo.
- El formulario para cambiar la contraseña del panel decía «mínimo 8 caracteres» y son 10.

## v2.9.0

La app se ve y se siente nueva, aguanta mejor los picos de uso y cuida mejor los datos. Incluye la corrección urgente de la 2.8.1.

### Diseño
- **Portada, análisis e informe renovados:** tarjetas con sombras suaves, más aire, tu color de marca en toda la página y un informe de ejemplo en la portada para que el visitante vea lo que va a recibir.
- **Panel nuevo:** menú más claro, resumen con lo que pide atención, tablas y formularios con el mismo estilo y un **buscador rápido** (Ctrl+K) para ir a cualquier pantalla, encontrar un lead o lanzar una auditoría.
- **Cuenta de cliente rediseñada:** auditorías, proyectos con la evolución de la nota y una lista de tareas que se marca al ir arreglando. Antes mezclaba inglés y español.
- El historial de un sitio aparece como gráfica en su informe.
- Cada pestaña del navegador lleva el nombre de la pantalla y de tu empresa.
- Textos revisados otra vez en español, incluido todo el análisis interno de WordPress.

### Estabilidad
- **Copia automática de la base de datos** cada semana (o cada día, o nunca: se elige en Copias de seguridad). Se conservan las 4 últimas.
- **Basta con programar un cron, el de la cola.** Las demás tareas (limpieza, vulnerabilidades, copias, archivo del plugin) se hacen solas cuando no hay análisis esperando.
- Un análisis que agota la memoria o el tiempo del servidor avisa al momento en vez de dejar al visitante esperando 5 minutos.
- Las páginas enormes o mal hechas ya no bloquean el análisis.
- Los proyectos compartidos muestran la fecha y la hora correctas en cada país.

### Seguridad
- **Cambiar la contraseña cierra las demás sesiones** abiertas, tanto del panel como de los clientes.
- Detrás de Cloudflare o de un proxy del hosting se reconoce la IP real de cada visitante. Antes todos podían compartir el mismo límite de uso.
- Los límites de intentos ya no se esquivan cambiando de dirección IPv6.
- La cuota mensual de una cuenta no se puede superar lanzando varios análisis a la vez, y una sola cuenta no ocupa toda la cola.
- Tope de correos automáticos por hora, para que nadie use el formulario para enviar correo en masa a tu nombre.
- El diagnóstico público ya no muestra versiones ni rutas del servidor.

### Velocidad
- El resumen del panel carga menos código: las gráficas ya no dependen de una librería externa.
- El lector de páginas trabaja una sola vez por análisis y usa menos memoria.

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
