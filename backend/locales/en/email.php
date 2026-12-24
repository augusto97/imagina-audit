<?php
return [
    // ——— Test email (SMTP verification) ———————————————————————————
    'test.subject' => 'Imagina Audit — Test email',
    'test.body'    => "This is a test email sent from Imagina Audit.\n\n"
                    . "If you received this message, your SMTP configuration is working.\n\n"
                    . "Date: {{date}}",

    // ——— Score levels ———————————————————————————————————————————
    'level.critical'  => 'critical',
    'level.warning'   => 'needs work',
    'level.good'      => 'good',
    'level.excellent' => 'excellent',
    'level.unknown'   => 'no data',

    // ——— Team notice: someone left their details ——————————————————
    'lead.fallback' => 'Not provided',
    'lead.subject'  => 'New lead: {{domain}} ({{score}}/100)',
    'lead.body'     => "Someone left their details in Imagina Audit.\n\n"
                     . "Name: {{name}}\nEmail: {{email}}\nWhatsApp: {{whatsapp}}\nCompany: {{company}}\n\n"
                     . "Site: {{url}}\nScore: {{score}}/100 ({{level}})\n\n"
                     . "Most important fixes:\n{{top}}\n\n{{link}}\n",

    // ——— Team notice: the scan failed but there is a contact ———————
    'lead_failed.subject' => 'Lead without a report: {{url}} could not be analyzed',
    'lead_failed.body'    => "Someone left their details, but the scan of their site did not finish.\n\n"
                           . "Name: {{name}}\nEmail: {{email}}\nWhatsApp: {{whatsapp}}\nCompany: {{company}}\n\n"
                           . "Site: {{url}}\nReason: {{reason}}\n\n"
                           . "You can still write to them or run the scan again.\n",

    // ——— Email to the prospect with their report ——————————————————
    'prospect.hello'      => 'Hello,',
    'prospect.hello_name' => 'Hello {{name}},',
    'prospect.subject'    => 'Your report for {{domain}}: {{score}}/100',
    'prospect.top'        => "What to fix first:\n{{list}}",
    'prospect.whatsapp'   => 'Would you rather go over it with us? Message us on WhatsApp: {{link}}',
    'prospect.body'       => "{{greeting}}\n\n"
                           . "The report for {{domain}} is ready. Score: {{score}}/100 ({{level}}).\n\n"
                           . "{{top}}\n\n"
                           . "Full report:\n{{link}}\n\n"
                           . "{{note}}\n\n{{whatsapp}}\n\n"
                           . "{{company}}\n\n"
                           . "You are receiving this email because someone requested this report with your address. If it wasn't you, you can ignore it.\n",

    // ——— Monitoring ————————————————————————————————————————————
    'monitor.subject'       => '{{name}}: check completed, {{score}}/100',
    'monitor.subject_alert' => '{{name}}: something needs attention ({{score}}/100)',
    'monitor.first'         => 'This is the first check: it will be the starting point.',
    'monitor.same'          => 'The score has not changed since the previous check.',
    'monitor.up'            => 'Up {{points}} points since the previous check ({{before}}).',
    'monitor.down'          => 'Down {{points}} points since the previous check ({{before}}).',
    'monitor.appeared'      => 'New issues:',
    'monitor.resolved'      => 'Resolved:',
    'monitor.more'          => 'and {{count}} more',
    'monitor.link'          => "See the progress:\n{{link}}",
    'monitor.body'          => "Check of {{domain}}\n\n"
                             . "Score: {{score}}/100 ({{level}}). {{change}}\n\n"
                             . "{{appeared}}\n\n{{resolved}}\n\n{{link}}\n\n{{company}}\n",
    'monitor_failed.subject' => '{{name}}: the site could not be checked',
    'monitor_failed.body'    => "The check of {{url}} could not be completed.\n\nReason: {{reason}}\n\n"
                              . "Make sure the site opens correctly. It will be tried again at the next check.\n\n{{company}}\n",

    // ——— Aviso al admin: contraseña correcta y códigos 2FA fallidos ———
    'two_factor_alert.subject' => 'Security notice: attempts to access the admin panel',
    'two_factor_alert.body'    => "Someone entered the correct password for the Imagina Audit panel and is trying verification codes.\n\n"
                                . "If it was not you, change the password as soon as possible: panel → General settings → Password.\n\n"
                                . "We have slowed the attempts down meanwhile. You can still sign in from browsers where you had already signed in, or with a recovery code.\n",

    // ——— Forgotten or changed password ———————————————————————————
    'password.account'       => 'your account at {{company}}',
    'password.panel'         => 'the {{company}} panel',
    'password_reset.subject' => 'Change your {{company}} password',
    'password_reset.body'    => "{{greeting}}\n\n"
                              . "We received a request to change the password for {{what}}. Open this link and choose a new one:\n\n"
                              . "{{link}}\n\n"
                              . "The link works only once and expires in {{hours}} hours.\n\n"
                              . "If you didn't request this, ignore this email: your password stays the same.\n\n"
                              . "{{company}}\n",
    'password_changed.subject' => 'Your {{company}} password was changed',
    'password_changed.body'    => "{{greeting}}\n\n"
                                . "The password for {{what}} was changed on {{date}}. Sessions open on other devices were closed.\n\n"
                                . "If it was you, there is nothing to do. If not, request a new link from the sign-in screen and let us know as soon as possible.\n\n"
                                . "{{company}}\n",

    // ——— Commercial proposal draft —————————————————————————————————
    'proposal.title' => 'Proposal for {{domain}}',
    'proposal.intro' => "We reviewed {{domain}} and it scored {{score}}/100. We found {{count}} points to improve.\n\nThis proposal explains what we would fix first and how we would keep the site in good shape.",
    'proposal.plan'  => '{{plan}} support and maintenance plan',

    // ——— Preview when sharing a report —————————————————————————————————
    'share.kicker'         => 'Website audit',
    'share.title'          => '{{domain}}: {{score}}/100 in the website audit',
    'share.description'    => 'What to fix first: {{list}}.',
    'share.description_ok' => 'No major issues. See the full report.',
    'share.critical'       => '{{count}} critical issues',
    'share.critical_one'   => '1 critical issue',
    'share.warning'        => '{{count}} points to improve',
    'share.warning_one'    => '1 point to improve',
    'share.none'           => 'No major issues',
];
