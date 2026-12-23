<?php
/**
 * Strings del MobileAnalyzer (español).
 */
return [
    'summary' => 'Tu sitio tiene una puntuación móvil de {{score}}/100.',

    // viewport
    'viewport.name'               => 'Adaptación a la pantalla (viewport)',
    'viewport.display.missing'    => 'No configurada',
    'viewport.desc.ok'            => 'La página le indica al celular que use el ancho real de su pantalla.',
    'viewport.desc.no_zoom'       => 'La página se adapta a la pantalla, pero impide ampliar con los dedos. Las personas con baja visión no pueden agrandar el texto.',
    'viewport.desc.incomplete'    => 'La etiqueta viewport existe, pero no usa el ancho real de la pantalla (width=device-width).',
    'viewport.desc.fixed'         => 'La etiqueta viewport fija un ancho en píxeles. En la mayoría de celulares la página se ve cortada o en miniatura.',
    'viewport.desc.missing'       => 'Falta la etiqueta viewport: los celulares muestran la versión de escritorio en miniatura y hay que ampliar para leer.',
    'viewport.recommendation.fix'  => 'Usar <meta name="viewport" content="width=device-width, initial-scale=1">.',
    'viewport.recommendation.zoom' => 'Quitar user-scalable=no y maximum-scale de la etiqueta viewport.',
    'viewport.solution'           => 'Configuramos el viewport y revisamos la experiencia móvil completa.',

    // responsive
    'responsive.name'            => 'Diseño adaptable',
    'responsive.display.ok'      => 'Se adapta ({{list}})',
    'responsive.display.missing' => 'No detectado',
    'responsive.display.unknown' => 'No verificable',
    'responsive.desc.ok'         => 'El diseño tiene reglas para distintos tamaños de pantalla: {{list}}.',
    'responsive.desc.missing'    => 'Revisamos todas las hojas de estilo de la página y ninguna tiene reglas para pantallas pequeñas.',
    'responsive.desc.unknown'    => 'No fue posible leer todas las hojas de estilo, así que no se puede afirmar si el diseño se adapta. No afecta la nota.',
    'responsive.recommendation'  => 'Agregar reglas CSS para tabletas y celulares, o cambiar a un tema adaptable.',
    'responsive.solution'        => 'Ajustamos tu sitio para que se vea bien en cualquier pantalla.',
    'responsive.sign.srcset'     => 'imágenes por tamaño de pantalla',
    'responsive.sign.media'      => 'reglas CSS por tamaño de pantalla',
    'responsive.sign.framework'  => 'columnas adaptables',

    // mobile_speed
    'mobile_speed.name'     => 'Velocidad en móvil',
    'mobile_speed.desc'     => 'Google PageSpeed califica la velocidad en móvil con {{score}}/100. Esta nota ya cuenta en el módulo de rendimiento y aquí es solo informativa.',
    'mobile_speed.solution' => 'Optimizamos la velocidad pensando primero en los celulares.',
];
