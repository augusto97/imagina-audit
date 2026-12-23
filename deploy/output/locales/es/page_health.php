<?php
return [
    'summary' => 'La salud técnica de la página tiene una puntuación de {{score}}/100.',

    // mixed_content
    'mixed.name'         => 'Contenido inseguro (HTTP) en la página',
    'mixed.display.ok'   => 'No detectado',
    'mixed.display.bad'  => '{{count}} archivos',
    'mixed.desc.ok'      => 'Todos los archivos de la página se piden de forma segura.',
    'mixed.desc.blocked' => 'La página pide por HTTP scripts, estilos o marcos que el navegador bloquea, así que parte del sitio puede no funcionar: {{list}}.',
    'mixed.desc.form'    => 'Un formulario envía los datos sin cifrar y el navegador le muestra una advertencia al visitante: {{list}}.',
    'mixed.desc.media'   => 'La página pide imágenes o videos por HTTP. El navegador intenta cargarlos por HTTPS y, si no puede, no se ven: {{list}}.',
    'mixed.recommend'    => 'Cambiar esas direcciones de http:// a https://.',
    'mixed.solution'     => 'Corregimos las direcciones inseguras en todo el sitio.',

    // broken_resources
    'broken.name'            => 'Archivos que ya no existen',
    'broken.display.ok'      => 'Ninguno detectado',
    'broken.display.bad'     => '{{count}} de {{checked}}',
    'broken.display.unknown' => 'No verificable',
    'broken.desc.ok'         => 'Se revisaron {{checked}} imágenes, estilos y scripts de la página y todos existen.',
    'broken.desc.bad'        => 'De {{checked}} archivos revisados, {{count}} responden "no encontrado": {{list}}.',
    'broken.desc.unknown'    => 'Los archivos de la página no respondieron a tiempo, así que no se pudo comprobar.',
    'broken.recommend'       => 'Volver a subir esos archivos o quitarlos de la página.',
    'broken.solution'        => 'Encontramos y corregimos los archivos rotos del sitio.',

    // url_resolution
    'urlres.name'                => 'Dirección con y sin www',
    'urlres.display.ok'          => 'Ambas llegan al sitio',
    'urlres.display.missing'     => '{{twin}} no abre',
    'urlres.display.certificate' => '{{twin}} muestra una alerta',
    'urlres.display.split'       => 'Dos direcciones para el mismo sitio',
    'urlres.display.unknown'     => 'No verificable',
    'urlres.desc.ok'             => '{{twin}} y {{host}} llevan al mismo sitio.',
    'urlres.desc.missing'        => 'Quien escriba {{twin}} no llega a tu sitio: esa dirección no responde.',
    'urlres.desc.certificate'    => 'Quien escriba {{twin}} ve una alerta de seguridad, porque el certificado no cubre esa dirección.',
    'urlres.desc.split'          => 'El sitio abre en {{twin}} y en {{host}} sin que una lleve a la otra. Google puede tratarlas como dos sitios repetidos.',
    'urlres.desc.unknown'        => 'No se pudo comprobar a dónde lleva {{twin}}.',
    'urlres.recommend'           => 'Redirigir {{twin}} a {{host}} e incluir ambas direcciones en el certificado.',
    'urlres.solution'            => 'Configuramos las redirecciones y el certificado para todas las formas de escribir tu dominio.',

    // custom_404
    'n404.name'             => 'Páginas que no existen',
    'n404.display.ok'       => 'Responde {{code}}',
    'n404.display.soft'     => 'Responde 200 en vez de 404',
    'n404.display.redirect' => 'Redirige ({{code}})',
    'n404.display.other'    => 'No verificable',
    'n404.desc.ok'          => 'El servidor avisa correctamente cuando una página no existe.',
    'n404.desc.soft'        => 'El servidor responde "todo bien" (200) a direcciones que no existen. Google pierde tiempo en ellas y puede mostrar páginas vacías.',
    'n404.desc.redirect'    => 'El servidor redirige las direcciones que no existen en vez de avisar que no están. El visitante termina en otra página sin saber por qué.',
    'n404.desc.other'       => 'El servidor respondió {{code}} a la prueba, así que no se pudo comprobar.',
    'n404.recommend'        => 'Responder con código 404 y mostrar una página útil con enlaces.',
    'n404.solution'         => 'Configuramos una página 404 que ayuda al visitante a encontrar lo que busca.',

    // html_errors
    'htmlerr.name'           => 'Estructura del HTML',
    'htmlerr.display.ok'     => 'Sin errores detectados',
    'htmlerr.display.bad'    => '{{count}} observaciones',
    'htmlerr.desc.ok'        => 'No se detectaron errores de estructura.',
    'htmlerr.desc.bad'       => 'Hay errores que confunden a Google o al navegador: {{list}}.',
    'htmlerr.desc.old'       => 'La página usa etiquetas antiguas que los navegadores todavía entienden: {{list}}.',
    'htmlerr.err.unclosed'   => 'Etiqueta <{{tag}}> sin cerrar',
    'htmlerr.err.repeated'   => '{{count}} etiquetas "{{tag}}" (debe haber una)',
    'htmlerr.err.deprecated' => 'Etiqueta antigua: <{{tag}}>',
    'htmlerr.recommend'      => 'Corregir esas etiquetas en el tema o en el plugin que las genera.',
    'htmlerr.solution'       => 'Corregimos los errores de estructura del sitio.',

    // doctype
    'doctype.name'         => 'Declaración DOCTYPE',
    'doctype.display.ok'   => 'Presente',
    'doctype.display.none' => 'No encontrada',
    'doctype.desc.ok'      => 'La página declara su tipo de documento.',
    'doctype.desc.none'    => 'La página no empieza con <!DOCTYPE html>. El navegador usa un modo antiguo y el diseño puede verse distinto en cada uno.',
    'doctype.recommend'    => 'Agregar <!DOCTYPE html> como primera línea del documento.',
    'doctype.solution'     => 'Corregimos la plantilla para que el diseño se vea igual en todos los navegadores.',

    // charset
    'charset.name'         => 'Codificación de caracteres',
    'charset.display.none' => 'No declarada',
    'charset.desc.utf8'    => 'La página declara UTF-8, así que tildes y eñes se ven bien.',
    'charset.desc.other'   => 'La página usa {{charset}}. Funciona, pero UTF-8 evita problemas con emojis y otros idiomas.',
    'charset.desc.none'    => 'La página no declara su codificación. Las tildes y eñes pueden verse como símbolos extraños.',
    'charset.recommend'    => 'Agregar <meta charset="UTF-8"> al inicio del <head>.',
    'charset.solution'     => 'Corregimos la codificación en todas las páginas.',

    // meta_refresh
    'mrefresh.name'      => 'Redirección dentro de la página',
    'mrefresh.display'   => 'Detectada',
    'mrefresh.desc'      => 'La página lleva al visitante a {{url}} con una etiqueta en vez de una redirección del servidor. Es más lenta y los buscadores la entienden peor.',
    'mrefresh.recommend' => 'Reemplazarla por una redirección 301 del servidor.',
    'mrefresh.solution'  => 'Configuramos las redirecciones desde el servidor.',

    // frames
    'frames.name'      => 'Marcos (framesets)',
    'frames.display'   => 'Usa <frameset>',
    'frames.desc'      => 'El sitio está hecho con <frameset>, retirado de HTML. No se adapta al celular y Google no puede leer bien su contenido.',
    'frames.recommend' => 'Rehacer la página con un diseño actual.',
    'frames.solution'  => 'Migramos el sitio a un diseño moderno.',

    // link_stats
    'links.name'     => 'Enlaces de la página',
    'links.display'  => '{{total}} enlaces ({{internal}} int. · {{external}} ext.)',
    'links.desc'     => 'La página tiene {{total}} enlaces: {{internal}} a tu propio sitio y {{external}} a otros. {{nofollow}} llevan nofollow.',
    'links.solution' => 'Ordenamos los enlaces internos para que Google y tus visitantes encuentren lo importante.',
];
