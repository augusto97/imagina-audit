<?php
/**
 * Scan process messages (English).
 */
return [
    // Reasons why a site cannot be audited: the user reads them as they are
    'error.unreachable' => 'We could not connect to the site. Check that the address is correct and that the site is online.',
    'error.timeout'     => 'The site did not respond within {{seconds}} seconds. It may be down or very slow: try again in a few minutes.',
    'error.tls'         => 'The site did not accept a secure connection (HTTPS). Browsers will not be able to open it either until the server SSL configuration is fixed.',
    'error.too_large'   => 'The page has more than 5 MB of HTML and cannot be analyzed.',
    'error.empty'       => 'The site returned an empty page, so there is nothing to analyze. No report was created.',
    'error.not_html'    => 'That address is a file ({{type}}), not a web page. Enter the address of a page on the site.',
    'error.blocked'     => 'The site blocked the scan with an anti-bot check ({{provider}}, code {{code}}). No report was created because we could not see the real page. To audit it, "ImaginaAudit" must be allowed in that firewall.',
    'error.denied'      => 'The site refused the scan with code {{code}} (access denied). No report was created because we could not see the real page. To audit it, "ImaginaAudit" must be allowed in the firewall or hosting.',
    'error.not_found'   => 'The site returned code {{code}}: that page does not exist. Check the address or try the site home page.',
    'error.server'      => 'The site returned code {{code}} (server error). No report was created because the site is not showing its page right now.',
    'error.status'      => 'The site returned code {{code}} instead of showing its page. No report was created.',

    // Texts shared by several metrics
    'unverifiable'      => 'Not verifiable',

    // Steps shown while a scan runs
    'step.queued'         => 'Waiting: your scan starts in a moment',
    'step.init'           => 'Starting the scan…',
    'step.fetch'          => 'Downloading the page…',
    'step.wordpress'      => 'Looking for WordPress, theme and plugins…',
    'step.security'       => 'Checking security…',
    'step.performance'    => 'Measuring speed with Google PageSpeed…',
    'step.seo'            => 'Checking SEO…',
    'step.mobile'         => 'Checking the mobile version…',
    'step.infrastructure' => 'Checking the server…',
    'step.conversion'     => 'Looking for marketing tools…',
    'step.page_health'    => 'Looking for broken links and files…',
    'step.wp_internal'    => 'Checking the internal data…',
    'step.techstack'      => 'Identifying the technologies…',
    'step.compile'        => 'Preparing the report…',

    // Our own failures (QueueManager::FAIL_*)
    'fail.stale'    => 'The scan took too long and was cancelled. Try again.',
    'fail.attempts' => 'The scan failed several times and was stopped. If it keeps happening, contact us.',
    'fail.save'     => 'The result could not be saved. Try again.',
    'fail.restored' => 'Cancelled when a backup was restored.',
    'fail.internal' => 'Something went wrong while scanning the site. Try again.',
];
