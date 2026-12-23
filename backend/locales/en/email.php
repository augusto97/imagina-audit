<?php
return [
    // ——— Test email (SMTP verification) ———————————————————————————
    'test.subject' => 'Imagina Audit — Test email',
    'test.body'    => "This is a test email sent from Imagina Audit.\n\n"
                    . "If you received this message, your SMTP configuration is working.\n\n"
                    . "Date: {{date}}",

    // ——— Lead notification sent to the admin when a prospect leaves
    //     contact details at the end of an audit ———————————————————————
    'lead.fallback' => 'Not provided',
    'lead.subject'  => 'New lead: {{domain}} (Score: {{score}}/100)',
    'lead.body'     => "New lead captured in Imagina Audit\n\n"
                     . "Site: {{url}}\nScore: {{score}}/100 ({{level}})\n\n"
                     . "Name: {{name}}\nEmail: {{email}}\n"
                     . "WhatsApp: {{whatsapp}}\n"
                     . "Company: {{company}}\nDate: {{date}}\n",

    // ——— Aviso al admin: contraseña correcta y códigos 2FA fallidos ———
    'two_factor_alert.subject' => 'Security notice: attempts to access the admin panel',
    'two_factor_alert.body'    => "Someone entered the correct password for the Imagina Audit panel and is trying verification codes.\n\n"
                                . "If it was not you, change the password as soon as possible: panel → General settings → Password.\n\n"
                                . "We have slowed the attempts down meanwhile. You can still sign in from browsers where you had already signed in, or with a recovery code.\n",
];
