<?php
return [
    // ——— Email de prueba (verificación SMTP) ————————————————————
    'test.subject' => 'Imagina Audit — Email de prueba',
    'test.body'    => "Este es un email de prueba enviado desde Imagina Audit.\n\n"
                    . "Si recibes este mensaje, la configuración SMTP está correcta.\n\n"
                    . "Fecha: {{date}}",

    // ——— Notificación de lead enviada al admin cuando un prospecto
    //     deja datos de contacto al final de una auditoría ——————————
    'lead.fallback' => 'No proporcionado',
    'lead.subject'  => 'Nuevo lead: {{domain}} (Score: {{score}}/100)',
    'lead.body'     => "Nuevo lead capturado en Imagina Audit\n\n"
                     . "Sitio: {{url}}\nScore: {{score}}/100 ({{level}})\n\n"
                     . "Nombre: {{name}}\nEmail: {{email}}\n"
                     . "WhatsApp: {{whatsapp}}\n"
                     . "Empresa: {{company}}\nFecha: {{date}}\n",

    // ——— Aviso al admin: contraseña correcta y códigos 2FA fallidos ———
    'two_factor_alert.subject' => 'Aviso de seguridad: intentos de acceso al panel',
    'two_factor_alert.body'    => "Alguien ha escrito la contraseña correcta del panel de Imagina Audit y está probando códigos de verificación.\n\n"
                                . "Si no has sido tú, cambia la contraseña cuanto antes: panel → Configuración general → Contraseña.\n\n"
                                . "Mientras tanto hemos frenado los intentos. Tú puedes seguir entrando desde los navegadores en los que ya habías entrado, o con un código de recuperación.\n",
];
