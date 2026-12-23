<?php
return [
    'summary' => 'Tu infraestructura tiene una puntuación de {{score}}/100.',

    // domain_expiry
    'domain.name'            => 'Vencimiento del dominio',
    'domain.display.ok'      => 'Vence el {{date}}',
    'domain.display.soon'    => 'Vence en {{days}} días',
    'domain.display.urgent'  => 'Vence en {{days}} días',
    'domain.display.expired' => 'Venció el {{date}}',
    'domain.display.lost'    => 'Vencido y en riesgo de perderse',
    'domain.display.unknown' => 'No verificable',
    'domain.desc.ok'         => 'El dominio {{domain}} está registrado hasta el {{date}}.',
    'domain.desc.soon'       => 'El dominio {{domain}} vence el {{date}} (en {{days}} días). Si no se renueva, dejan de funcionar el sitio y el correo.',
    'domain.desc.urgent'     => 'El dominio {{domain}} vence el {{date}} (en {{days}} días). Si no tiene renovación automática, el sitio y el correo dejarán de funcionar.',
    'domain.desc.expired'    => 'El dominio {{domain}} venció el {{date}}. El sitio y el correo pueden dejar de funcionar en cualquier momento.',
    'domain.desc.lost'       => 'El registro indica que {{domain}} venció y está en el último plazo de recuperación. Después cualquiera podrá registrarlo.',
    'domain.desc.unknown'    => 'La extensión de este dominio no publica la fecha de vencimiento, o el servicio no respondió. No afecta la nota.',
    'domain.recommend'       => 'Renovar {{domain}} con el registrador ({{registrar}}) y activar la renovación automática.',
    'domain.solution'        => 'Vigilamos el vencimiento de tu dominio y te avisamos con tiempo.',

    // php_eol
    'php.name'        => 'Versión de PHP',
    'php.desc.ok'     => 'El servidor usa PHP {{version}}, que sigue recibiendo correcciones de seguridad.',
    'php.desc.distro' => 'El servidor usa PHP {{version}}. PHP ya no corrige esa versión, pero el sistema operativo suele seguir haciéndolo por su cuenta. Vale la pena actualizarla por velocidad.',
    'php.desc.ended'  => 'El servidor usa PHP {{version}}, que dejó de recibir correcciones de seguridad ({{date}}). Los fallos que se descubran ya no se arreglan, y los plugins nuevos dejan de ser compatibles.',
    'php.recommend'   => 'Actualizar a una versión de PHP con soporte, probando antes la compatibilidad de los plugins.',
    'php.solution'    => 'Actualizamos PHP en un entorno de pruebas y verificamos que todo funcione antes de aplicarlo.',

    // http_protocol
    'proto.name'         => 'Protocolo HTTP',
    'proto.desc.modern'  => 'El sitio usa HTTP/{{version}}, que descarga muchos archivos a la vez por una sola conexión.',
    'proto.desc.old'     => 'El sitio usa HTTP/{{version}}. Con HTTP/2 los archivos se descargan en paralelo y la página carga antes.',
    'proto.desc.unknown' => 'No se pudo saber qué versión de HTTP usa el servidor.',
    'proto.recommend'    => 'Activar HTTP/2 en el servidor o poner el sitio detrás de un CDN que lo incluya.',
    'proto.solution'     => 'Activamos HTTP/2 o HTTP/3 en tu servidor o CDN.',

    // cdn
    'cdn.name'         => 'CDN (red de distribución)',
    'cdn.display.none' => 'No detectado',
    'cdn.desc.ok'      => 'El sitio se entrega por {{name}}, desde servidores cercanos a cada visitante.',
    'cdn.desc.none'    => 'No se detectó un CDN: el contenido sale siempre del mismo servidor. Conviene si recibes visitas de varios países o picos de tráfico.',
    'cdn.recommend'    => 'Considerar un CDN como Cloudflare, que además filtra ataques.',
    'cdn.solution'     => 'Configuramos un CDN para que tu sitio cargue rápido desde cualquier país.',

    // server
    'server.name'         => 'Servidor web',
    'server.display.none' => 'No visible',
    'server.desc.ok'      => 'Servidor web: {{name}}.',
    'server.desc.none'    => 'El servidor no dice qué programa usa.',
    'server.solution'     => 'Ajustamos la configuración del servidor para WordPress.',

    // hosting
    'host.name'             => 'Hosting',
    'host.display'          => '{{provider}} · {{ip}}',
    'host.provider.unknown' => 'Proveedor no identificado',
    'host.desc.ok'          => 'El dominio apunta a la IP {{ip}}, de {{provider}}{{place}}.',
    'host.desc.hidden'      => 'El dominio apunta a la IP {{ip}}, de {{provider}}. El hosting real queda oculto detrás de esa red.',
    'host.solution'         => 'Evaluamos tu hosting y recomendamos la mejor opción para WordPress.',
];
