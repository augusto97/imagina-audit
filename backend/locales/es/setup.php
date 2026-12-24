<?php
/** Asistente de instalación. */
return [
    'done'           => 'La app ya está instalada.',
    'driver'         => 'Elige MySQL o SQLite.',
    'email'          => 'El correo del administrador no es válido.',
    'password'       => 'La contraseña debe tener al menos 10 caracteres.',
    'sqlite_dir'     => 'No se pudo crear la carpeta de la base: {{dir}}',
    'mysql_required' => 'Escribe el nombre de la base y el usuario de MySQL.',
    'connection'     => 'No se pudo conectar con la base de datos: {{details}}',
    'env'            => 'No se pudo escribir el archivo .env. Revisa sus permisos.',
    'migrations'     => 'No se pudieron crear las tablas: {{details}}',
    'credentials'    => 'No se pudo guardar la cuenta del administrador: {{details}}',
    'unreachable'    => 'La base de datos no responde o da un error. Espera a que vuelva o revisa los datos DB_ del archivo .env. Si quieres instalar de cero, borra antes ese archivo.',
    'code'           => 'Entra desde el enlace que te dio el instalador. Si lo perdiste, borra el archivo data/setup-code.php desde el administrador de archivos de tu hosting y vuelve a intentarlo.',
];
