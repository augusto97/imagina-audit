<?php
return [
    // ——— Common across admin endpoints ——————————————————————————
    'common.audit_id_required' => 'audit_id is required',
    'common.id_required'       => 'The id parameter is required.',
    'common.audit_not_found'   => 'Audit not found',
    'common.unknown_action'    => 'Unknown action.',

    // ——— /admin/ai-translate.php ————————————————————————————————
    'ai_translate.lang_same'          => 'Source and target languages cannot be the same',
    'ai_translate.lang_not_supported' => 'Target language not supported',
    'ai_translate.provider_invalid'   => 'Invalid provider',
    'ai_translate.items_required'     => 'items is required',
    'ai_translate.namespace_required' => 'namespace is required',

    // ——— /admin/backup.php ——————————————————————————————————————
    'backup.not_found'             => 'Backup not found.',
    'backup.create_failed'         => 'The backup could not be created: {{reason}}',
    'backup.restore_failed'        => 'The backup could not be restored: {{reason}}',
    'backup.busy'                  => 'A backup or restore is already running. Wait for it to finish.',
    'backup.dir_not_writable'      => 'The storage/backups folder is not writable. Check its permissions.',
    'backup.no_space'              => 'There is not enough disk space to create the backup.',
    'backup.write_failed'          => 'The backup file could not be written. Check disk space and permissions.',
    'backup.unreadable'            => 'The backup file could not be read.',
    'backup.no_zlib'               => "The server is missing PHP's zlib extension, which is needed to open this backup.",
    'backup.verify_failed'         => 'The backup did not pass verification and was discarded.',
    'backup.corrupt'               => 'The backup file is damaged. The database was not changed.',
    'backup.incomplete'            => 'The backup is incomplete: it was cut off before finishing. The database was not changed.',
    'backup.unknown_format'        => 'This file is not a backup of this application.',
    'backup.wrong_driver'          => 'The backup is from {{backup}} and this installation uses {{current}}.',
    'backup.missing_tables'        => 'The backup does not contain the required tables: {{tables}}.',
    'backup.unexpected_statement'  => 'The backup contains statements this application never writes, so it was not restored.',

    // ——— /admin/checklist.php ———————————————————————————————————
    'checklist.audit_and_metric_required' => 'auditId and metricId are required',

    // ——— /admin/dashboard.php ———————————————————————————————————
    'dashboard.stats_error' => 'Failed to retrieve statistics.',

    // ——— /admin/export-leads.php ————————————————————————————————
    'export_leads.error' => 'Export failed.',

    // ——— /admin/lead-detail.php —————————————————————————————————
    'lead_detail.fetch_error' => 'Failed to retrieve the detail.',
    'lead_detail.not_found'   => 'Audit not found.',

    // ——— /admin/leads.php ———————————————————————————————————————
    'leads.fetch_error'      => 'Failed to retrieve leads.',
    'leads.protected_report' => 'This report is protected. Unprotect it before deleting.',

    // ——— /admin/leads-bulk.php ——————————————————————————————————
    'leads_bulk.exec_error'    => 'Error executing the bulk action.',
    'leads_bulk.no_valid_id'   => 'No valid id in the batch',
    'leads_bulk.action_invalid' => 'Invalid action (delete|pin|unpin)',
    'leads_bulk.ids_required'  => 'ids is required (non-empty array)',

    // ——— /admin/pin-audit.php ———————————————————————————————————
    'pin_audit.update_error' => 'Update failed.',
    'pin_audit.id_required'  => 'auditId is required',

    // ——— /admin/plugin-vault.php ————————————————————————————————
    'plugin_vault.github_error'   => 'Could not download the latest release from GitHub. Check the logs.',
    'plugin_vault.unknown_plugin' => 'Unknown plugin',

    // ——— /admin/queue-status.php ————————————————————————————————
    'queue_status.error' => 'Failed to retrieve queue status.',

    // ——— /admin/retention-preview.php ———————————————————————————
    'retention.preview_error'  => 'Failed to compute preview.',
    'retention.months_invalid' => 'months must be between 1 and 120',

    // ——— /admin/settings.php ————————————————————————————————————
    'settings.save_error'         => 'Failed to save the configuration.',
    'settings.fetch_error'        => 'Failed to retrieve the configuration.',
    'settings.password_too_short' => 'Password must be at least 10 characters.',

    // ——— /admin/snapshot.php ————————————————————————————————————
    'snapshot.audit_id_required'    => 'auditId is required',
    'snapshot.missing_sections'     => 'The JSON does not have the expected wp-snapshot structure (missing "sections").',
    'snapshot.too_many_sections'    => 'The snapshot has too many sections (possibly a malicious payload).',
    'snapshot.rate_limit'           => 'You have uploaded several files in a row. Wait an hour before uploading another one.',
    'snapshot.analyze_error'        => 'Failed to analyze the snapshot: {{details}}',
    'snapshot.json_invalid_reason'  => 'Invalid JSON: {{reason}}',
    'snapshot.json_invalid'         => 'Invalid JSON',
    'snapshot.json_data_too_big'    => 'jsonData exceeds the 10 MB limit',
    'snapshot.json_data_required'   => 'jsonData is required',

    // ——— /admin/snapshot-report.php —————————————————————————————
    'snapshot_report.build_error' => 'Failed to build the report: {{details}}',
    'snapshot_report.corrupt'     => 'Corrupt snapshot in DB.',

    // ——— /admin/translations.php ————————————————————————————————
    'translations.lang_unsupported'          => 'Unsupported language',
    'translations.namespace_invalid'         => 'Invalid namespace',
    'translations.namespace_and_key_optional' => 'namespace (and optionally key) are required',
    'translations.namespace_and_key_required' => 'namespace and key are required',
    'translations.source_invalid'            => 'Invalid source',

    // ——— /admin/languages.php ———————————————————————————————————
    'languages.fetch_error'         => 'Failed to retrieve languages.',
    'languages.code_invalid'        => 'Invalid language code (use 2-letter ISO 639-1, e.g. pt, fr, de).',
    'languages.already_exists'      => 'This language already exists.',
    'languages.not_found'           => 'Language not found.',
    'languages.save_error'          => 'Failed to save the language.',
    'languages.delete_error'        => 'Failed to delete the language.',
    'languages.cannot_delete_default' => 'The default language cannot be deleted.',

    // ——— /admin/translations-import.php —————————————————————————
    'translations_import.invalid_file' => 'Invalid file. Expected a language pack exported from Imagina Audit.',
    'translations_import.invalid_mode' => 'Invalid import mode.',
    'translations_import.apply_error'  => 'Failed to apply the import.',

    // ——— /admin/update-vulnerabilities.php ——————————————————————
    'update_vulns.update_error' => 'Update failed: {{details}}',

    // ——— /admin/upload.php ——————————————————————————————————————
    'upload.file_too_big'       => 'File too large. Maximum 2 MB.',
    'upload.register_error'     => 'File uploaded but could not be saved in the configuration.',
    'upload.bad_format'         => 'Format not allowed. Only JPG and PNG.',
    'upload.dir_error'          => 'Could not access the uploads directory on the server.',
    'upload.move_error'         => 'Could not move the uploaded file.',
    'upload.no_file'            => 'No file received, or upload error.',
    'upload.asset_type_invalid' => 'Invalid asset type. Use: logo, logo_collapsed or favicon.',

    // ——— /admin/vulnerabilities.php —————————————————————————————
    'vulns.fetch_error'  => 'Failed to retrieve vulnerabilities.',
    'vulns.create_error' => 'Failed to create the vulnerability.',
    'vulns.update_error' => 'Failed to update the vulnerability.',
    'vulns.delete_error' => 'Failed to delete the vulnerability.',

    // ——— /admin/waterfall.php ———————————————————————————————————
    'waterfall.id_required' => 'id is required',

    // ——— /admin/plans.php (P4.2) ————————————————————————————————
    'plans.fetch_error'  => 'Failed to load plans.',
    'plans.create_error' => 'Failed to create the plan.',
    'plans.update_error' => 'Failed to update the plan.',
    'plans.delete_error' => 'Failed to delete the plan.',
    'plans.name_required' => 'Plan name is required.',
    'plans.limit_invalid' => 'Monthly limit must be 0 or greater (0 = unlimited).',
    'plans.not_found'    => 'Plan not found.',
    'plans.in_use'       => 'Cannot delete: the plan is assigned to {{count}} user(s). Reassign them first.',

    // ——— /admin/users.php (P4.2) ————————————————————————————————
    'users.fetch_error'   => 'Failed to load users.',
    'users.create_error'  => 'Failed to create the user.',
    'users.update_error'  => 'Failed to update the user.',
    'users.delete_error'  => 'Failed to delete the user.',
    'users.not_found'     => 'User not found.',
    'users.email_required' => 'Email is required.',
    'users.email_invalid' => 'Invalid email address.',
    'users.email_exists'  => 'A user with that email already exists.',
    'users.password_too_short' => 'Password must be at least 10 characters.',

    // ——— /admin/projects.php (P5.3) ——————————————————————————————
    'projects.fetch_error'  => 'Failed to load projects.',
    'projects.delete_error' => 'Failed to delete the project.',
    'projects.not_found'    => 'Project not found.',

    // ——— /admin/perf-lab.php (Performance lab) ——————————————————
    'perf_lab.not_found'        => 'Test not found.',
    'perf_lab.invalid_strategy' => 'Invalid device.',
    'perf_lab.invalid_action'   => 'Invalid action.',
    'perf_lab.psi_timeout'      => 'PageSpeed did not respond in time (over 90 s). Please try again.',
    'perf_lab.psi_no_score'     => 'PageSpeed responded without a performance score.',
    'perf_lab.server_timeout'   => 'The server cut the measurement several times (hosting time limit). Check max_execution_time.',

    // ——— /admin/update.php (updates) ———————————————————————————
    'update.invalid_repo'   => 'Invalid repository. Use the owner/repository format.',
    'update.invalid_action' => 'Invalid action.',

    // ——— Leads CSV export ————————————————————————————————————————
    'export.date' => 'Date', 'export.url' => 'URL', 'export.domain' => 'Domain', 'export.name' => 'Name',
    'export.email' => 'Email', 'export.whatsapp' => 'WhatsApp', 'export.company' => 'Company',
    'export.score' => 'Score', 'export.level' => 'Level', 'export.wordpress' => 'WordPress',
    'export.yes' => 'Yes', 'export.no' => 'No',

    // ——— Settings: notifications and impact ————————————————————————
    'settings.current_password'       => 'Enter your current password to change the password or the recovery email.',
    'settings.invalid_adminEmail'     => 'The recovery email is not valid.',
    'settings.invalid_appUrl'         => 'The public address is not valid. Example: https://audit.yourdomain.com',
    'settings.invalid_leadWebhookUrl' => 'The webhook address is not valid. It must start with https://',
    'settings.invalid_currency'       => 'The currency must be a three-letter code, such as USD or EUR.',

    // ——— Outbox (emails and webhooks) ——————————————————————————————
    'outbox.expired' => 'This email contained a link that has expired. A new one must be requested.',
    'outbox.mail_failed'  => 'The mail server did not accept the message. Check the SMTP settings.',
    'outbox.not_found'    => 'That message is no longer pending.',
    'outbox.no_app_url'   => 'The public address of the app is missing in Alerts and email.',
    'outbox.no_email'     => 'This lead has no valid email.',
    'outbox.webhook_required' => 'Enter the webhook address first.',

    // ——— Monitoring ————————————————————————————————————————————————
    'monitor.lost'           => 'The scan never ran. Check the cron in Diagnostics.',
    'monitor.not_found'      => 'Monitored site not found.',
    'monitor.invalid_action' => 'Invalid action.',

    // ——— Sitio completo ————————————————————————————————————————————
    'site_audit.server_timeout' => 'The server stopped the review several times at the same point (hosting time limit). Try with fewer pages.',
    'site_audit.not_found'      => 'Review not found.',
    'site_audit.invalid_action' => 'Invalid action.',
    'common.failed'           => 'It couldn’t be completed: {{details}}',
    'common.audit_corrupt'    => 'That audit’s data is damaged.',
    'guides.unknown'          => 'That guide doesn’t exist.',
    'guides.too_long'         => 'The guide is too long ({{max}} characters at most).',
    'dbmigrate.invalid_field' => 'The {{field}} field isn’t valid.',
    'dbmigrate.connection'    => 'Couldn’t connect: {{details}}',
    'dbmigrate.already'       => 'The app already uses MySQL: there is nothing to move.',
    'dbmigrate.no_source'     => 'The SQLite database wasn’t found at {{path}}',
    'dbmigrate.required'      => 'Enter the MySQL database name and user.',
    'dbmigrate.not_ready'     => 'The MySQL database doesn’t respond or doesn’t have the data yet. Nothing was changed.',
    'dbmigrate.env'           => 'The .env file couldn’t be written. Check its permissions.',

    // Queue
    'queue_status.frequency' => 'every 5 minutes',

    // AI translation: missing key
    'ai_translate.no_key' => 'The {{provider}} key is missing. Save it in Settings.',
];
