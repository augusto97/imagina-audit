<?php
return [
    // ——— /api/admin/login.php ——————————————————————————————————
    'login.password_required'  => 'La contraseña es obligatoria.',
    'login.password_incorrect' => 'Contraseña incorrecta.',
    'login.backoff'            => 'Demasiados intentos fallidos. Espera {{seconds}}s antes de volver a intentar.',
    'login.ip_blocked'         => 'Demasiados intentos. IP bloqueada por {{minutes}} minutos.',

    // ——— /api/admin/login-2fa.php ——————————————————————————————
    'login2fa.no_pending'      => 'Escribe primero tu contraseña.',
    'login2fa.session_expired' => 'La sesión 2FA expiró. Vuelve a ingresar tu contraseña.',
    'login2fa.blocked'         => 'Demasiados códigos incorrectos. Espera {{minutes}} minutos o entra con un código de recuperación.',
    'login2fa.code_required'   => 'Código requerido',
    'login2fa.invalid_code'    => 'El código no es válido. Revisa la hora de tu teléfono o usa un código de recuperación.',

    // ——— /api/admin/2fa.php ————————————————————————————————————
    '2fa.already_enabled_reconfigure' => 'El 2FA ya está habilitado. Desactívalo primero si quieres re-configurar.',
    '2fa.already_enabled'             => 'El 2FA ya está habilitado.',
    '2fa.secret_and_code_required'    => 'Falta el código de tu app.',
    '2fa.invalid_totp'                => 'Código inválido. Revisa la hora de tu dispositivo y vuelve a intentarlo.',
    '2fa.password_and_code_required'  => 'Faltan la contraseña y el código.',
    '2fa.password_incorrect'          => 'Contraseña incorrecta',
    '2fa.invalid_totp_or_recovery'    => 'El código de tu app o de recuperación no es válido.',
    '2fa.not_enabled'                 => '2FA no está habilitado',
    '2fa.invalid_totp_only'           => 'Código TOTP inválido',
    '2fa.unknown_action'              => 'Acción desconocida',

    // ——— /api/setup.php ————————————————————————————————————————
    'setup.already_done'       => 'La app ya está instalada. Para cambiar la contraseña, entra al panel y ve a Configuración general.',
    'setup.password_too_short' => 'La contraseña debe tener al menos 10 caracteres.',
    'setup.passwords_mismatch' => 'Las contraseñas no coinciden.',
    'setup.save_error'         => 'Error al guardar la configuración.',

    // ——— /api/admin/test-email.php ————————————————————————————
    'test_email.invalid_address' => 'Correo de destino inválido.',
    'test_email.send_failed'     => 'No se pudo enviar el correo. Verifica la configuración SMTP.',
    'test_email.sent_ok'         => 'Correo de prueba enviado correctamente.',
];
