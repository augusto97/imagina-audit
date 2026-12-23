<?php
return [
    'summary' => 'Tu sitio tiene una puntuación de conversión de {{score}}/100.',

    // analytics
    'analytics.name'            => 'Medición de visitas',
    'analytics.display.ok'      => '{{list}}',
    'analytics.display.none'    => 'No detectada',
    'analytics.display.retired' => 'Solo Universal Analytics (retirado)',
    'analytics.display.unknown' => 'No verificable',
    'analytics.display.bundled' => 'No verificable',
    'analytics.desc.ok'         => 'El sitio mide sus visitas con {{list}}.',
    'analytics.desc.none'       => 'No se encontró ninguna herramienta de medición en la página ni en Tag Manager. Sin datos no se sabe cuántas visitas llegan, de dónde vienen ni cuáles se convierten en clientes.',
    'analytics.desc.retired'    => 'Solo se encontró Universal Analytics, que Google apagó en julio de 2023. Hoy no está registrando visitas.',
    'analytics.desc.unknown'    => 'El sitio usa Google Tag Manager, pero no se pudo leer su contenido para saber si mide las visitas.',
    'analytics.desc.bundled'    => 'La página es una aplicación JavaScript y la medición puede ir dentro de su código. Desde fuera no se puede confirmar si mide las visitas.',
    'analytics.recommend'       => 'Instalar Google Analytics 4 u otra herramienta de medición.',
    'analytics.solution'        => 'Instalamos y configuramos Google Analytics 4 con seguimiento de contactos y ventas.',

    // forms
    'forms.name'         => 'Formas de contacto',
    'forms.display.ok'   => '{{list}}',
    'forms.display.none' => 'No detectadas',
    'forms.desc.ok'      => 'Un visitante puede contactarte desde esta página: {{list}}.',
    'forms.desc.none'    => 'En esta página no se ve formulario, WhatsApp, teléfono, correo ni enlace a contacto. Un visitante interesado no tiene cómo escribirte.',
    'forms.recommend'    => 'Agregar al menos una forma de contacto visible desde la portada.',
    'forms.solution'     => 'Ponemos formularios y botones de contacto donde más ayudan a conseguir clientes.',
    'forms.way.form'     => 'formulario',
    'forms.way.whatsapp' => 'WhatsApp',
    'forms.way.phone'    => 'teléfono',
    'forms.way.email'    => 'correo',
    'forms.way.page'     => 'página de contacto',
    'forms.way.chat'     => 'chat',

    // cookies_legal
    'cookies.name'                => 'Textos legales y cookies',
    'cookies.display.ok'          => 'Presentes',
    'cookies.display.no_banner'   => 'Sin aviso de cookies',
    'cookies.display.none'        => 'No detectados',
    'cookies.desc.ok'             => 'La página enlaza sus textos legales o muestra un aviso de cookies.',
    'cookies.desc.no_banner'      => 'La página enlaza sus textos legales y usa herramientas que dejan cookies de medición o publicidad, pero no se vio un aviso para aceptarlas o rechazarlas. Si recibes visitas de Europa, ese aviso es obligatorio.',
    'cookies.desc.none'           => 'No se encontró en la página un enlace a la política de privacidad o de tratamiento de datos. La mayoría de países la exige cuando un sitio recoge datos de contacto.',
    'cookies.recommend.no_banner' => 'Agregar un aviso de cookies que permita aceptar o rechazar.',
    'cookies.recommend.none'      => 'Publicar la política de tratamiento de datos y enlazarla en el pie de página.',
    'cookies.solution'            => 'Configuramos el aviso de cookies y enlazamos tus textos legales.',

    // chat
    'chat.name'         => 'Atención inmediata (chat o WhatsApp)',
    'chat.display.ok'   => '{{list}}',
    'chat.display.none' => 'No detectada',
    'chat.desc.ok'      => 'El sitio ofrece atención inmediata: {{list}}.',
    'chat.desc.none'    => 'No se vio un chat ni un botón de WhatsApp. No es obligatorio, pero suele facilitar la primera conversación.',
    'chat.recommend'    => 'Considerar un botón de WhatsApp si tu equipo puede responder rápido.',
    'chat.solution'     => 'Instalamos el botón de WhatsApp o el chat que mejor se ajuste a tu equipo.',

    // email_marketing
    'email.name'         => 'Correo de marketing',
    'email.display.ok'   => '{{list}}',
    'email.display.none' => 'No detectado',
    'email.desc.ok'      => 'El sitio usa {{list}} para suscripciones o envíos.',
    'email.desc.none'    => 'No se detectó una herramienta de suscripción por correo. Sirve para volver a contactar a quien todavía no compra.',
    'email.recommend'    => 'Considerar un formulario de suscripción si vas a enviar contenido con regularidad.',
    'email.solution'     => 'Conectamos tu sitio con la herramienta de correo que uses.',

    // social_media
    'social.name'         => 'Redes sociales',
    'social.display.ok'   => '{{list}}',
    'social.display.none' => 'No detectadas',
    'social.desc.ok'      => 'La página enlaza a: {{list}}.',
    'social.desc.none'    => 'La página no enlaza a perfiles de redes sociales.',
    'social.recommend'    => 'Si la empresa tiene redes activas, enlazarlas en el pie de página.',
    'social.solution'     => 'Enlazamos tus redes y preparamos cómo se ve tu sitio al compartirlo.',

    // Herramientas que solo se mencionan si están
    'gtm.name'      => 'Google Tag Manager',
    'gtm.desc'      => 'El sitio administra sus etiquetas de medición con Google Tag Manager ({{list}}).',
    'gtm.solution'  => 'Mantenemos ordenadas las etiquetas para que no frenen el sitio.',
    'fb.name'       => 'Píxeles de redes sociales',
    'fb.desc'       => 'El sitio mide campañas en redes sociales con {{list}}.',
    'fb.solution'   => 'Configuramos eventos de conversión para tus campañas.',
    'ads.name'      => 'Publicidad de buscadores',
    'ads.desc'      => 'El sitio usa {{list}}.',
    'ads.solution'  => 'Configuramos la medición de conversiones de tus anuncios.',
    'push.name'     => 'Notificaciones push',
    'push.desc'     => 'El sitio envía notificaciones push con {{list}}.',
    'push.solution' => 'Configuramos las notificaciones para que no molesten al visitante.',
];
