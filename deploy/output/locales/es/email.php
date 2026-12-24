<?php
return [
    // ——— Email de prueba (verificación SMTP) ————————————————————
    'test.subject' => 'Imagina Audit: correo de prueba',
    'test.body'    => "Este es un correo de prueba enviado desde Imagina Audit.\n\n"
                    . "Si recibes este mensaje, la configuración SMTP está correcta.\n\n"
                    . "Fecha: {{date}}",

    // ——— Niveles de la nota ————————————————————————————————————
    'level.critical'  => 'crítico',
    'level.warning'   => 'por mejorar',
    'level.good'      => 'bien',
    'level.excellent' => 'excelente',
    'level.unknown'   => 'sin datos',

    // ——— Aviso al equipo: alguien dejó sus datos ——————————————————
    'lead.fallback' => 'No proporcionado',
    'lead.subject'  => 'Nuevo lead: {{domain}} ({{score}}/100)',
    'lead.body'     => "Alguien dejó sus datos en Imagina Audit.\n\n"
                     . "Nombre: {{name}}\nEmail: {{email}}\nWhatsApp: {{whatsapp}}\nEmpresa: {{company}}\n\n"
                     . "Sitio: {{url}}\nNota: {{score}}/100 ({{level}})\n\n"
                     . "Lo más importante que arreglar:\n{{top}}\n\n{{link}}\n",

    // ——— Aviso al equipo: el análisis falló, pero hay un contacto ———
    'lead_failed.subject' => 'Lead sin informe: no se pudo analizar {{url}}',
    'lead_failed.body'    => "Alguien dejó sus datos, pero el análisis de su sitio no terminó.\n\n"
                           . "Nombre: {{name}}\nEmail: {{email}}\nWhatsApp: {{whatsapp}}\nEmpresa: {{company}}\n\n"
                           . "Sitio: {{url}}\nMotivo: {{reason}}\n\n"
                           . "Puedes escribirle igualmente o volver a lanzar el análisis.\n",

    // ——— Correo al prospecto con su informe ————————————————————
    'prospect.hello'      => 'Hola:',
    'prospect.hello_name' => 'Hola, {{name}}:',
    'prospect.subject'    => 'Tu informe de {{domain}}: {{score}}/100',
    'prospect.top'        => "Lo primero que conviene arreglar:\n{{list}}",
    'prospect.whatsapp'   => '¿Prefieres que lo revisemos contigo? Escríbenos por WhatsApp: {{link}}',
    'prospect.body'       => "{{greeting}}\n\n"
                           . "Ya está el informe de {{domain}}. Nota: {{score}}/100 ({{level}}).\n\n"
                           . "{{top}}\n\n"
                           . "Informe completo:\n{{link}}\n\n"
                           . "{{note}}\n\n{{whatsapp}}\n\n"
                           . "{{company}}\n\n"
                           . "Recibes este correo porque alguien pidió este informe con tu dirección. Si no fuiste tú, puedes ignorarlo.\n",

    // ——— Vigilancia ————————————————————————————————————————————
    'monitor.subject'       => '{{name}}: revisión hecha, {{score}}/100',
    'monitor.subject_alert' => '{{name}}: hay algo que revisar ({{score}}/100)',
    'monitor.first'         => 'Es la primera revisión: servirá de punto de partida.',
    'monitor.same'          => 'La nota no cambió desde la revisión anterior.',
    'monitor.up'            => 'Subió {{points}} puntos desde la revisión anterior ({{before}}).',
    'monitor.down'          => 'Bajó {{points}} puntos desde la revisión anterior ({{before}}).',
    'monitor.appeared'      => 'Problemas nuevos:',
    'monitor.resolved'      => 'Resuelto:',
    'monitor.more'          => 'y {{count}} más',
    'monitor.link'          => "Ver la evolución:\n{{link}}",
    'monitor.body'          => "Revisión de {{domain}}\n\n"
                             . "Nota: {{score}}/100 ({{level}}). {{change}}\n\n"
                             . "{{appeared}}\n\n{{resolved}}\n\n{{link}}\n\n{{company}}\n",
    'monitor_failed.subject' => '{{name}}: no se pudo revisar el sitio',
    'monitor_failed.body'    => "No se pudo completar la revisión de {{url}}.\n\nMotivo: {{reason}}\n\n"
                              . "Comprueba que el sitio abre bien. Se volverá a intentar en la próxima revisión.\n\n{{company}}\n",

    // ——— Aviso al admin: contraseña correcta y códigos 2FA fallidos ———
    'two_factor_alert.subject' => 'Aviso de seguridad: intentos de acceso al panel',
    'two_factor_alert.body'    => "Alguien ha escrito la contraseña correcta del panel de Imagina Audit y está probando códigos de verificación.\n\n"
                                . "Si no has sido tú, cambia la contraseña cuanto antes: panel → Ajustes generales → Contraseña.\n\n"
                                . "Mientras tanto hemos frenado los intentos. Tú puedes seguir entrando desde los navegadores en los que ya habías entrado, o con un código de recuperación.\n",

    // ——— Contraseña olvidada o cambiada ——————————————————————————
    'password.account'       => 'de tu cuenta en {{company}}',
    'password.panel'         => 'del panel de {{company}}',
    'password_reset.subject' => 'Cambia tu contraseña de {{company}}',
    'password_reset.body'    => "{{greeting}}\n\n"
                              . "Recibimos una solicitud para cambiar la contraseña {{what}}. Abre este enlace y elige una nueva:\n\n"
                              . "{{link}}\n\n"
                              . "El enlace sirve una sola vez y caduca en {{hours}} horas.\n\n"
                              . "Si no lo pediste tú, ignora este correo: tu contraseña sigue siendo la misma.\n\n"
                              . "{{company}}\n",
    'password_changed.subject' => 'Tu contraseña de {{company}} cambió',
    'password_changed.body'    => "{{greeting}}\n\n"
                                . "La contraseña {{what}} se cambió el {{date}}. Las sesiones que estaban abiertas en otros dispositivos se cerraron.\n\n"
                                . "Si fuiste tú, no tienes que hacer nada. Si no, pide un enlace nuevo desde la pantalla de acceso y avísanos cuanto antes.\n\n"
                                . "{{company}}\n",

    // ——— Borrador de propuesta comercial ———————————————————————————
    'proposal.title' => 'Propuesta para {{domain}}',
    'proposal.intro' => "Revisamos {{domain}} y obtuvo {{score}}/100. Encontramos {{count}} puntos por mejorar.\n\nEsta propuesta explica qué arreglaríamos primero y cómo mantendríamos el sitio en buen estado.",
    'proposal.plan'  => 'Plan {{plan}} de soporte y mantenimiento',

    // ——— Vista previa al compartir un informe ————————————————————————
    'share.kicker'         => 'Auditoría web',
    'share.title'          => '{{domain}}: {{score}}/100 en la auditoría web',
    'share.description'    => 'Lo primero que conviene arreglar: {{list}}.',
    'share.description_ok' => 'Sin problemas importantes. Mira el informe completo.',
    'share.critical'       => '{{count}} problemas críticos',
    'share.critical_one'   => '1 problema crítico',
    'share.warning'        => '{{count}} puntos por mejorar',
    'share.warning_one'    => '1 punto por mejorar',
    'share.none'           => 'Sin problemas importantes',
];
