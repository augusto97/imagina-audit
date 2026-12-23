<?php
/**
 * Mensajes del proceso de escaneo (español).
 */
return [
    // Motivos por los que no se puede auditar: el usuario los lee tal cual
    'error.unreachable' => 'No fue posible conectar con el sitio. Verifica que la dirección sea correcta y que el sitio esté en línea.',
    'error.timeout'     => 'El sitio no respondió en {{seconds}} segundos. Puede estar caído o muy lento: inténtalo de nuevo en unos minutos.',
    'error.tls'         => 'El sitio no aceptó una conexión segura (HTTPS). Los navegadores tampoco podrán abrirlo hasta que se corrija la configuración SSL del servidor.',
    'error.too_large'   => 'La página pesa más de 5 MB de HTML y no se puede analizar.',
    'error.empty'       => 'El sitio respondió con una página vacía, así que no hay nada que analizar. No se generó informe.',
    'error.not_html'    => 'La dirección no es una página web, es un archivo ({{type}}). Escribe la dirección de una página del sitio.',
    'error.blocked'     => 'El sitio bloqueó el escaneo con una verificación anti-bots ({{provider}}, código {{code}}). No se generó informe porque no pudimos ver la página real. Para auditarlo, hay que permitir a "ImaginaAudit" en ese firewall.',
    'error.denied'      => 'El sitio rechazó el escaneo con el código {{code}} (acceso denegado). No se generó informe porque no pudimos ver la página real. Para auditarlo, hay que permitir a "ImaginaAudit" en el firewall o hosting.',
    'error.not_found'   => 'El sitio respondió con el código {{code}}: esa página no existe. Revisa la dirección o prueba con la portada del sitio.',
    'error.server'      => 'El sitio respondió con el código {{code}} (error del servidor). No se generó informe porque el sitio no está mostrando su página en este momento.',
    'error.status'      => 'El sitio respondió con el código {{code}} en vez de mostrar su página. No se generó informe.',

    'module.no_score'   => 'En este módulo no hubo datos suficientes para calcular una nota.',

    // Textos comunes a varias métricas
    'unverifiable'      => 'No verificable',
    'soft404'           => 'El servidor responde "encontrado" a cualquier dirección, así que no se puede comprobar desde fuera.',
];
