<?php
return [
    // ——— Errores de auth compartidos (UserAuth) ——————————————————
    'not_authenticated' => 'No autenticado',
    'csrf_invalid'      => 'Token CSRF inválido o ausente',

    // ——— /api/user/login.php ————————————————————————————————————
    'login.credentials_required' => 'Correo y contraseña son obligatorios.',
    'login.invalid_credentials'  => 'Credenciales inválidas.',
    'login.account_disabled'     => 'Esta cuenta está deshabilitada. Contacta al administrador.',
    'login.backoff'              => 'Demasiados intentos fallidos. Espera {{seconds}}s antes de volver a intentar.',
    'login.ip_blocked'           => 'Demasiados intentos. IP bloqueada por {{minutes}} minutos.',

    // ——— Recuperar y cambiar la contraseña ————————————————————————
    'password.email_invalid'  => 'Escribe un correo válido.',
    'password.no_mail'        => 'Ahora mismo no podemos enviar correos. Escríbenos y te ayudamos a entrar.',
    'password.no_mail_admin'  => 'La aplicación todavía no puede enviar correos: falta configurarlos o guardar la dirección pública en Avisos y correo.',
    'password.no_admin_email' => 'No hay un correo de recuperación guardado para el panel. Se añade en Ajustes generales, con la sesión iniciada.',
    'password.too_many_links' => 'Ya pediste varios enlaces. Revisa tu correo, también la carpeta de spam, o vuelve a intentarlo dentro de una hora.',
    'password.too_many'       => 'Demasiados intentos. Espera un rato antes de volver a probar.',
    'password.link_invalid'   => 'Este enlace ya no sirve. Pide uno nuevo.',
    'password.too_short'      => 'La contraseña debe tener al menos {{min}} caracteres.',
    'password.current_wrong'  => 'La contraseña actual no es correcta.',

    // ——— /api/user/audits.php ——————————————————————————————————
    'audits.fetch_error'  => 'Error al cargar tu historial de auditorías.',
    'audits.delete_error' => 'Error al eliminar la auditoría.',

    // ——— Cuota en /api/audit.php (P4.4) ——————————————————————————
    'quota.exceeded'      => 'Has alcanzado tu cuota mensual ({{used}}/{{limit}}). Se reinicia a principios del próximo mes.',
    'quota.no_plan'       => 'Tu cuenta no tiene plan asignado. Por favor contacta al administrador.',
    'quota.pending'       => 'Ya tienes varios análisis en marcha (máximo {{max}} a la vez). Espera a que terminen.',
    'quota.plan_inactive' => 'Tu plan está inactivo actualmente. Por favor contacta al administrador.',
];
