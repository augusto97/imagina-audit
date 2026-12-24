<?php
return [
    // ——— Shared across endpoints ——————————————————————————————————
    'common.method_not_allowed'  => 'Method not allowed',
    'common.endpoint_not_found'  => 'Endpoint not found',
    'common.internal_error'      => 'Internal error',
    // Genéricos con placeholder — usar cuando se necesite un mensaje
    // parametrizado por nombre de parámetro.
    'common.param_required'      => 'The {{param}} parameter is required.',

    // ——— /api/audit.php ————————————————————————————————————————
    'audit.url_required'   => 'The URL is required.',
    'audit.rate_limit'     => 'You have reached the hourly audit limit. Please try again later.',
    'audit.not_found'      => 'Audit not found.',
    'audit.fetch_error'    => 'Failed to retrieve the audit.',
    'audit.id_required'    => 'The id parameter is required.',
    'audit.runtime_error'  => 'An error occurred while analyzing the site. Please try again.',
    'audit.save_error'     => 'Error saving the result. Please try again.',

    // ——— /api/compare.php ——————————————————————————————————————
    'compare.urls_required' => 'Both URLs are required.',
    'compare.rate_limit'    => 'You have reached the hourly comparison limit.',
    'compare.busy'          => 'There are many scans running right now. Please try again in a minute.',
    'compare.runtime_error' => 'Error analyzing the sites: {{details}}',

    // ——— /api/history.php ——————————————————————————————————————
    'history.domain_required' => 'The domain parameter is required.',
    'history.fetch_error'     => 'Failed to retrieve history.',

    // ——— /api/scan-progress.php ————————————————————————————————
    'progress.id_required' => 'id is required',
    'progress.not_found'   => 'Progress not found or expired',

    // ——— /api/capture-lead.php ————————————————————————————————
    'lead.email_required'    => 'Email is required.',
    'lead.email_invalid'     => 'The email is not valid.',
    'lead.name_required'     => 'Name is required.',
    'lead.whatsapp_required' => 'WhatsApp is required.',
    'lead.whatsapp_invalid'  => 'That WhatsApp number does not look like a phone number.',
    'lead.contact_required'  => 'Leave us an email or a WhatsApp number to send you the report.',
    'lead.rate_limit'        => 'Too many attempts. Wait a few minutes and try again.',
    'lead.capture_error'     => 'Could not save your details. Please try again.',
    'url.invalid'         => 'That address isn’t valid. Write it like yoursite.com or https://yoursite.com.',
    'url.local'           => 'Local addresses can’t be scanned.',
    'url.unresolved'      => 'We couldn’t find that domain. Check the spelling.',
    'url.private'         => 'Private IP addresses can’t be scanned.',
    'common.csrf'         => 'Your session changed. Reload the page and try again.',
    'common.unauthorized' => 'Your session ended. Please sign in again.',
    'common.too_large'    => 'The data sent is too large.',
    'common.bad_json'     => 'The request wasn’t understood. Reload the page and try again.',
];
