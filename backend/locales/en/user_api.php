<?php
return [
    // ——— Shared auth errors used by UserAuth ————————————————————
    'not_authenticated' => 'Not authenticated',
    'csrf_invalid'      => 'Invalid or missing CSRF token',

    // ——— /api/user/login.php ————————————————————————————————————
    'login.credentials_required' => 'Email and password are required.',
    'login.invalid_credentials'  => 'Invalid credentials.',
    'login.account_disabled'     => 'This account is disabled. Contact the administrator.',
    'login.backoff'              => 'Too many failed attempts. Wait {{seconds}}s before trying again.',
    'login.ip_blocked'           => 'Too many attempts. IP blocked for {{minutes}} minutes.',

    // ——— Password recovery and change ————————————————————————————
    'password.email_invalid'  => 'Enter a valid email.',
    'password.no_mail'        => "We can't send emails right now. Contact us and we'll help you sign in.",
    'password.no_mail_admin'  => 'The app cannot send emails yet: set up email, or save the public address in Alerts and email.',
    'password.no_admin_email' => 'There is no recovery email saved for the panel. Add one in General settings while signed in.',
    'password.too_many_links' => 'You already requested several links. Check your email, including the spam folder, or try again in an hour.',
    'password.too_many'       => 'Too many attempts. Wait a while before trying again.',
    'password.link_invalid'   => 'This link no longer works. Request a new one.',
    'password.too_short'      => 'The password must be at least {{min}} characters long.',
    'password.current_wrong'  => 'The current password is not correct.',

    // ——— /api/user/audits.php ——————————————————————————————————
    'audits.fetch_error'  => 'Failed to load your audit history.',
    'audits.delete_error' => 'Failed to delete the audit.',

    // ——— Quota enforcement in /api/audit.php (P4.4) ——————————————
    'quota.exceeded'        => 'You have reached your monthly quota ({{used}}/{{limit}}). It resets at the start of next month.',
    'quota.no_plan'         => 'Your account has no plan assigned. Please contact the administrator.',
    'quota.pending'       => 'You already have several audits running (up to {{max}} at a time). Wait for them to finish.',
    'quota.plan_inactive'   => 'Your plan is currently inactive. Please contact the administrator.',
];
