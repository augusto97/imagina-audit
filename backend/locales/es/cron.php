<?php
return [
    // Labels y descripciones de los jobs
    'drain_queue.label'       => 'Cola de análisis',
    'drain_queue.description' => 'Procesa los análisis que están esperando. Cada pocos minutos.',
    'cleanup.label'           => 'Limpieza diaria',
    'cleanup.description'     => 'Borra registros caducados, caché vieja y, si lo activaste, informes antiguos.',
    'vacuum.label'            => 'Compactar la base de datos',
    'vacuum.description'      => 'Reduce el tamaño de la base y mejora los índices. Semanal.',
    'update_vulnerabilities.label'       => 'Actualización de vulnerabilidades',
    'update_vulnerabilities.description' => 'Actualiza la base local de fallos de seguridad. Diario.',
    'refresh_plugin_vault.label'         => 'Plugin de análisis interno',
    'refresh_plugin_vault.description'   => 'Busca versiones nuevas de wp-snapshot en GitHub. Mensual.',

    // Estados / mensajes
    'msg.never'    => 'Nunca se ha ejecutado',
    'msg.soon'     => 'Se hará sola en una de las próximas pasadas de la cola',
    'msg.ok'       => 'Funciona a tiempo',
    'msg.warning'  => 'Atrasado (posiblemente el cron del sistema no está configurado)',
    'msg.critical' => 'No ha corrido en mucho tiempo — el cron del sistema no está funcionando',

    // Intervalos humanos
    'unit.seconds'     => '{{count}} s',
    'unit.seconds_one' => '{{count}} s',
    'unit.minutes'     => '{{count}} min',
    'unit.minutes_one' => '{{count}} min',
    'unit.hours'       => '{{count}} h',
    'unit.hours_one'   => '{{count}} h',
    'unit.days'        => '{{count}} días',
    'unit.days_one'    => '1 día',
    'unit.weeks'       => '{{count}} semanas',
    'unit.weeks_one'   => '1 semana',
    'every.day'        => 'día',
    'every.week'       => 'semana',
    'every.month'      => 'mes',
];
