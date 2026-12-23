<?php
return [
    'summary' => 'Tu sitio tiene una puntuación de SEO de {{score}}/100.',

    // meta_robots
    'metarobots.name'               => 'Permiso para aparecer en Google',
    'metarobots.display.ok'         => 'Permitido',
    'metarobots.display.nofollow'   => 'Permitido, sin seguir enlaces',
    'metarobots.display.noindex'    => 'Bloqueado (noindex)',
    'metarobots.desc.ok'            => 'La página permite que los buscadores la muestren.',
    'metarobots.desc.nofollow'      => 'La página le pide a Google que no siga ninguno de sus enlaces (nofollow en {{source}}), así que le cuesta más descubrir el resto del sitio.',
    'metarobots.desc.noindex'       => 'La página le pide a Google que no la muestre (noindex en {{source}}). Mientras siga así no aparecerá en los resultados.',
    'metarobots.recommend.nofollow' => 'Quitar "nofollow" y usarlo solo en enlaces puntuales.',
    'metarobots.recommend.noindex'  => 'Si no es intencional, quitar "noindex". En WordPress suele ser la casilla "Disuadir a los motores de búsqueda" en Ajustes → Lectura.',
    'metarobots.solution'           => 'Revisamos qué páginas deben aparecer en Google y corregimos los bloqueos.',

    // robots
    'robots.name'             => 'Archivo robots.txt',
    'robots.display.ok'       => 'Correcto ({{lines}} líneas)',
    'robots.display.none'     => 'No tiene',
    'robots.display.unknown'  => 'No verificable',
    'robots.display.blocks'   => 'Bloquea esta página',
    'robots.desc.ok'          => 'El archivo permite que Google visite esta página. Tiene {{disallow}} restricciones.',
    'robots.desc.none'        => 'El sitio no tiene robots.txt. Es válido: sin él, Google puede visitar todo.',
    'robots.desc.unknown'     => 'El servidor no dejó leer el archivo, así que no se pudo comprobar.',
    'robots.desc.blocks'      => 'El archivo le prohíbe a Google visitar esta página, así que no puede leer su contenido para posicionarla.',
    'robots.recommend.none'   => 'Agregar un robots.txt que indique dónde está el sitemap.',
    'robots.recommend.blocks' => 'Quitar la regla "Disallow" que bloquea esta página.',
    'robots.solution'         => 'Configuramos robots.txt para que Google visite lo importante.',

    // title
    'title.name'              => 'Título de la página',
    'title.display'           => '"{{title}}" ({{length}} caracteres)',
    'title.display.none'      => 'No tiene',
    'title.desc.ok'           => 'Título: "{{title}}". Tiene {{length}} caracteres y se ve completo en Google.',
    'title.desc.none'         => 'La página no tiene título. Es el texto principal del resultado en Google y de la pestaña del navegador.',
    'title.desc.generic'      => 'El título es "{{title}}": no dice qué ofreces ni quién eres.',
    'title.desc.short'        => 'El título "{{title}}" tiene {{length}} caracteres. Hay espacio para decir qué ofreces y dónde.',
    'title.desc.long'         => 'El título tiene {{length}} caracteres y Google suele mostrar unos 60, así que se verá cortado: "{{title}}".',
    'title.recommend.none'    => 'Escribir un título con lo que ofreces y el nombre de tu empresa.',
    'title.recommend.generic' => 'Cambiarlo por lo que ofreces, tu ciudad y el nombre de tu empresa.',
    'title.recommend.short'   => 'Agregar lo que ofreces o tu ciudad junto al nombre.',
    'title.recommend.long'    => 'Poner lo más importante en los primeros 60 caracteres.',
    'title.solution'          => 'Escribimos títulos que explican lo que ofreces e invitan a entrar.',

    // meta_description
    'metadesc.name'         => 'Descripción para Google',
    'metadesc.display'      => '"{{preview}}" ({{length}} caracteres)',
    'metadesc.display.none' => 'No tiene',
    'metadesc.desc.ok'      => 'La página tiene una descripción de {{length}} caracteres: "{{preview}}".',
    'metadesc.desc.none'    => 'La página no tiene descripción. Google mostrará un fragmento cualquiera del texto, que invita menos a entrar.',
    'metadesc.desc.short'   => 'La descripción tiene {{length}} caracteres. Hay espacio para dar una razón para entrar.',
    'metadesc.desc.long'    => 'La descripción tiene {{length}} caracteres y Google suele mostrar unos 155, así que se verá cortada.',
    'metadesc.recommend'    => 'Escribir entre 70 y 155 caracteres con lo que ofreces y por qué elegirte.',
    'metadesc.solution'     => 'Escribimos descripciones que consiguen más clics desde Google.',

    // serp_preview
    'serp.name'     => 'Vista previa en Google',
    'serp.no_title' => 'Sin título',
    'serp.desc'     => 'Así se vería la página en los resultados. Google puede cambiar el título o la descripción según la búsqueda.',
    'serp.solution' => 'Cuidamos cómo se presenta tu sitio en Google.',

    // h1
    'h1.name'            => 'Encabezado principal (H1)',
    'h1.display.ok'      => '"{{text}}"',
    'h1.display.several' => '{{count}} encabezados H1',
    'h1.display.none'    => 'No tiene',
    'h1.desc.ok'         => 'La página tiene un encabezado principal: "{{text}}".',
    'h1.desc.several'    => 'La página tiene {{count}} encabezados H1. Google lo acepta sin problema. El primero es "{{text}}".',
    'h1.desc.none'       => 'La página no tiene un encabezado H1 con texto. Es la señal más clara de qué trata la página.',
    'h1.recommend'       => 'Marcar como H1 el título visible de la página.',
    'h1.solution'        => 'Ordenamos los encabezados para que Google y tus visitantes entiendan la página.',

    // content_length
    'content.name'        => 'Texto de la página',
    'content.display'     => '{{count}} palabras',
    'content.desc.ok'     => 'La página tiene {{count}} palabras: suficiente para entender de qué trata.',
    'content.desc.short'  => 'La página tiene {{count}} palabras. Alcanza para lo básico, pero deja poco para responder dudas de un cliente.',
    'content.desc.scarce' => 'El HTML de la página tiene solo {{count}} palabras. Si el resto se carga después con JavaScript o está dentro de imágenes, a los buscadores les cuesta más leerlo.',
    'content.recommend'   => 'Explicar en texto qué ofreces, para quién y cómo contactarte.',
    'content.solution'    => 'Escribimos el contenido que tus clientes y Google necesitan.',

    // images_alt
    'imgalt.name'         => 'Texto alternativo de imágenes',
    'imgalt.display'      => '{{withAlt}} de {{total}} imágenes',
    'imgalt.display.none' => 'La página no usa imágenes',
    'imgalt.desc.none'    => 'No se encontraron imágenes en el HTML de la página.',
    'imgalt.desc.ok'      => 'Las {{total}} imágenes tienen su atributo alt.',
    'imgalt.desc.missing' => 'A {{count}} de {{total}} imágenes les falta el atributo alt, que usan Google Imágenes y los lectores de pantalla: {{sample}}.',
    'imgalt.recommend'    => 'Escribir una descripción corta en esas {{count}} imágenes, o alt="" si son decorativas.',
    'imgalt.solution'     => 'Describimos tus imágenes para que aparezcan en Google Imágenes y sean accesibles.',

    // sitemap
    'sitemap.name'            => 'Mapa del sitio (sitemap)',
    'sitemap.display.ok'      => '{{path}}',
    'sitemap.display.urls'    => '{{path}} ({{count}} direcciones)',
    'sitemap.display.index'   => '{{path}} ({{count}} sitemaps)',
    'sitemap.display.none'    => 'No encontrado',
    'sitemap.display.broken'  => 'El anunciado no funciona',
    'sitemap.display.unknown' => 'No verificable',
    'sitemap.desc.ok'         => 'El sitio tiene un sitemap en {{path}}.',
    'sitemap.desc.urls'       => 'El sitio tiene un sitemap en {{path}} con {{count}} direcciones.',
    'sitemap.desc.index'      => 'El sitio tiene un índice en {{path}} con {{count}} sitemaps.',
    'sitemap.desc.none'       => 'No se encontró un sitemap. Google puede tardar más en descubrir páginas nuevas.',
    'sitemap.desc.broken'     => 'robots.txt anuncia un sitemap en {{path}}, pero esa dirección no entrega uno válido.',
    'sitemap.desc.unknown'    => 'El servidor no dejó comprobar si existe un sitemap.',
    'sitemap.recommend'       => 'Generar un sitemap y enviarlo en Google Search Console.',
    'sitemap.solution'        => 'Creamos el sitemap, lo enviamos a Google y vigilamos que siga funcionando.',

    // canonical
    'canonical.name'               => 'Dirección principal (canonical)',
    'canonical.display.self'       => 'Correcta',
    'canonical.display.none'       => 'No declarada',
    'canonical.display.other'      => 'Señala otra página',
    'canonical.display.several'    => '{{count}} distintas',
    'canonical.display.external'   => 'Señala otro sitio',
    'canonical.desc.self'          => 'La página se declara a sí misma como la dirección principal: {{canonical}}.',
    'canonical.desc.none'          => 'La página no indica cuál es su dirección principal. Google la elige por su cuenta cuando hay varias parecidas.',
    'canonical.desc.other'         => 'La página dice que la principal es {{canonical}}. Google mostrará esa en lugar de esta.',
    'canonical.desc.several'       => 'La página declara {{count}} direcciones principales distintas y Google puede ignorarlas todas: {{list}}.',
    'canonical.desc.external'      => 'La página dice que la principal está en otro sitio: {{canonical}}. Google puede dejar de mostrar la tuya.',
    'canonical.recommend.none'     => 'Agregar la etiqueta canonical con la dirección de la página.',
    'canonical.recommend.other'    => 'Confirmar que sea intencional. Si no, declarar la dirección de esta misma página.',
    'canonical.recommend.several'  => 'Dejar una sola etiqueta canonical. Suelen repetirse cuando hay dos plugins de SEO.',
    'canonical.recommend.external' => 'Confirmar que sea intencional. Suele quedar así después de copiar o mudar un sitio.',
    'canonical.solution'           => 'Corregimos las direcciones principales de todas las páginas.',

    // structured_data
    'schema.name'              => 'Datos estructurados (Schema.org)',
    'schema.display.ok'        => '{{list}}',
    'schema.display.partial'   => '{{list}} (y {{broken}} con errores)',
    'schema.display.invalid'   => 'Con errores',
    'schema.display.none'      => 'No detectados',
    'schema.desc.ok'           => 'La página describe a Google {{count}} tipos de datos: {{list}}.',
    'schema.desc.partial'      => 'La página incluye {{list}}, pero {{broken}} bloques tienen errores de escritura y Google los ignora.',
    'schema.desc.invalid'      => 'La página intenta incluir datos estructurados, pero tienen errores de escritura y Google los ignora.',
    'schema.desc.none'         => 'La página no usa datos estructurados. Con ellos Google puede mostrar estrellas, precios, horarios o preguntas en el resultado.',
    'schema.recommend.none'    => 'Agregar los datos de tu negocio con Schema.org (Organization o LocalBusiness).',
    'schema.recommend.invalid' => 'Corregir los bloques con errores y comprobarlos con la prueba de resultados enriquecidos de Google.',
    'schema.solution'          => 'Agregamos los datos estructurados que corresponden a tu negocio.',

    // open_graph
    'og.name'             => 'Vista previa al compartir (Open Graph)',
    'og.display.ok'       => 'Completa',
    'og.display.partial'  => 'Falta {{missing}}',
    'og.display.no_image' => 'Sin imagen',
    'og.display.none'     => 'No configurada',
    'og.desc.ok'          => 'Al compartir la página en WhatsApp, Facebook o LinkedIn se ven título, descripción e imagen.',
    'og.desc.partial'     => 'Al compartir la página falta: {{missing}}.',
    'og.desc.no_image'    => 'Al compartir la página en WhatsApp o Facebook no se ve la imagen que elegiste. Falta: {{missing}}.',
    'og.desc.none'        => 'La página no define cómo se ve al compartirla. En WhatsApp y Facebook puede salir solo el enlace o una imagen cualquiera.',
    'og.recommend'        => 'Agregar {{missing}}. La imagen debe medir 1200 × 630 píxeles.',
    'og.solution'         => 'Preparamos la vista previa de tus páginas para que se vean bien al compartirlas.',

    // twitter_cards
    'twitter.name'            => 'Vista previa en X (Twitter)',
    'twitter.display.ok'      => 'Completa',
    'twitter.display.no_card' => 'Usa los datos de Open Graph',
    'twitter.display.none'    => 'No configurada',
    'twitter.desc.ok'         => 'La página se ve con título e imagen al compartirla en X.',
    'twitter.desc.no_card'    => 'X toma el título y la imagen de Open Graph. Con twitter:card la imagen se ve en grande.',
    'twitter.desc.none'       => 'X necesita título e imagen para mostrar una vista previa. Se resuelve al completar Open Graph.',
    'twitter.recommend'       => 'Agregar twitter:card con el valor summary_large_image.',
    'twitter.solution'        => 'Configuramos la vista previa para X junto con la de las demás redes.',

    // language
    'lang.name'         => 'Idioma declarado',
    'lang.display.none' => 'No declarado',
    'lang.desc.ok'      => 'La página declara su idioma: {{lang}}.',
    'lang.desc.none'    => 'La página no declara su idioma. Los lectores de pantalla pueden leerla con otra pronunciación y el navegador puede ofrecer traducirla.',
    'lang.recommend'    => 'Agregar el atributo lang en la etiqueta <html>.',
    'lang.solution'     => 'Configuramos el idioma correcto en todo el sitio.',

    // favicon
    'favicon.name'            => 'Icono del sitio (favicon)',
    'favicon.display.ok'      => 'Presente',
    'favicon.display.none'    => 'No encontrado',
    'favicon.display.unknown' => 'No verificable',
    'favicon.desc.ok'         => 'El sitio tiene icono para la pestaña del navegador y los resultados de Google.',
    'favicon.desc.none'       => 'El sitio no tiene icono. En la pestaña y en Google se ve uno genérico.',
    'favicon.desc.unknown'    => 'El servidor no dejó comprobar si existe el icono.',
    'favicon.recommend'       => 'Subir el icono de tu marca en Apariencia → Personalizar.',
    'favicon.solution'        => 'Preparamos el icono de tu marca en todos los tamaños.',

    // heading_hierarchy
    'hhier.name'         => 'Orden de los encabezados',
    'hhier.display.none' => 'No tiene encabezados',
    'hhier.desc.ok'      => 'Los {{total}} encabezados siguen un orden lógico ({{summary}}).',
    'hhier.desc.jumps'   => 'Los encabezados saltan niveles ({{jumps}}). A Google no le afecta, pero dificulta la lectura con lectores de pantalla.',
    'hhier.desc.none'    => 'La página no usa encabezados. Ayudan a recorrerla, sobre todo con lectores de pantalla.',
    'hhier.recommend'    => 'Usar los encabezados en orden: H1, luego H2, luego H3.',
    'hhier.solution'     => 'Organizamos los encabezados de tus páginas.',

    // hreflang
    'hreflang.name'         => 'Idiomas alternativos (hreflang)',
    'hreflang.display'      => '{{count}} idiomas: {{list}}',
    'hreflang.desc.ok'      => 'La página indica sus versiones en otros idiomas: {{list}}.',
    'hreflang.desc.invalid' => 'Google no reconoce estos códigos de idioma: {{invalid}}. Esas versiones no se mostrarán a su público.',
    'hreflang.recommend'    => 'Corregir los códigos: {{invalid}}. Por ejemplo, es-419 para Latinoamérica y en-GB para Reino Unido.',
    'hreflang.solution'     => 'Configuramos los idiomas para que cada país vea su versión.',

    // oversized_alt
    'alt_over.name'      => 'Textos alternativos muy largos',
    'alt_over.display'   => '{{count}} imágenes',
    'alt_over.desc'      => '{{count}} imágenes tienen un texto alternativo de más de 200 caracteres. Un lector de pantalla lo lee completo cada vez.',
    'alt_over.recommend' => 'Resumir cada imagen en una frase corta.',
    'alt_over.solution'  => 'Escribimos textos alternativos claros y breves.',

    // keyword_density
    'kw.name'     => 'De qué habla la página',
    'kw.desc'     => 'Las palabras que más se repiten son: {{words}}. Si no describen tu negocio, conviene revisar el texto.',
    'kw.solution' => 'Alineamos el contenido con lo que buscan tus clientes.',

    // rss_feeds
    'rss.name'     => 'Canal RSS',
    'rss.display'  => '{{count}} disponibles',
    'rss.desc'     => 'El sitio ofrece {{count}} canales para seguir sus publicaciones.',
    'rss.solution' => 'Mantenemos tus canales activos para lectores y boletines.',
];
