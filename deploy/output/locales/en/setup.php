<?php
/** Asistente de instalación. */
return [
    'done'           => 'The app is already installed.',
    'driver'         => 'Choose MySQL or SQLite.',
    'email'          => 'The administrator’s email isn’t valid.',
    'password'       => 'The password must have at least 10 characters.',
    'sqlite_dir'     => 'The database folder couldn’t be created: {{dir}}',
    'mysql_required' => 'Enter the MySQL database name and user.',
    'connection'     => 'Couldn’t connect to the database: {{details}}',
    'env'            => 'The .env file couldn’t be written. Check its permissions.',
    'migrations'     => 'The tables couldn’t be created: {{details}}',
    'credentials'    => 'The administrator’s account couldn’t be saved: {{details}}',
    'unreachable'    => 'The database is not responding or returns an error. Wait for it to come back, or check the DB_ values in the .env file. To install from scratch, delete that file first.',
    'code'           => 'Open the link the installer gave you. If you lost it, delete data/setup-code.php from your hosting file manager and try again.',
];
