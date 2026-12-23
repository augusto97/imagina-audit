<?php
return [
    'summary' => 'Your infrastructure has a score of {{score}}/100.',

    // domain_expiry
    'domain.name'            => 'Domain expiry',
    'domain.display.ok'      => 'Expires on {{date}}',
    'domain.display.soon'    => 'Expires in {{days}} days',
    'domain.display.urgent'  => 'Expires in {{days}} days',
    'domain.display.expired' => 'Expired on {{date}}',
    'domain.display.lost'    => 'Expired and at risk of being lost',
    'domain.display.unknown' => 'Not verifiable',
    'domain.desc.ok'         => 'The domain {{domain}} is registered until {{date}}.',
    'domain.desc.soon'       => 'The domain {{domain}} expires on {{date}} (in {{days}} days). If it is not renewed, the site and email will stop working.',
    'domain.desc.urgent'     => 'The domain {{domain}} expires on {{date}} (in {{days}} days). Without automatic renewal, the site and email will stop working.',
    'domain.desc.expired'    => 'The domain {{domain}} expired on {{date}}. The site and email may stop working at any moment.',
    'domain.desc.lost'       => 'The registry shows that {{domain}} expired and is in its last recovery period. After that, anyone can register it.',
    'domain.desc.unknown'    => 'This domain extension does not publish the expiry date, or the service did not respond. This does not affect the score.',
    'domain.recommend'       => 'Renew {{domain}} with the registrar ({{registrar}}) and turn on automatic renewal.',
    'domain.solution'        => 'We watch your domain expiry and warn you in good time.',

    // php_eol
    'php.name'        => 'PHP version',
    'php.desc.ok'     => 'The server runs PHP {{version}}, which still receives security fixes.',
    'php.desc.distro' => 'The server runs PHP {{version}}. PHP no longer fixes that version, but the operating system usually keeps doing so. Upgrading is still worth it for speed.',
    'php.desc.ended'  => 'The server runs PHP {{version}}, which no longer receives security fixes ({{date}}). Newly found flaws are not fixed, and new plugins stop being compatible.',
    'php.recommend'   => 'Upgrade to a supported PHP version, testing plugin compatibility first.',
    'php.solution'    => 'We upgrade PHP in a test environment and check that everything works before applying it.',

    // http_protocol
    'proto.name'         => 'HTTP protocol',
    'proto.desc.modern'  => 'The site uses HTTP/{{version}}, which downloads many files at once over a single connection.',
    'proto.desc.old'     => 'The site uses HTTP/{{version}}. With HTTP/2, files download in parallel and the page loads sooner.',
    'proto.desc.unknown' => 'We could not tell which HTTP version the server uses.',
    'proto.recommend'    => 'Enable HTTP/2 on the server or put the site behind a CDN that includes it.',
    'proto.solution'     => 'We enable HTTP/2 or HTTP/3 on your server or CDN.',

    // cdn
    'cdn.name'         => 'CDN (content delivery network)',
    'cdn.display.none' => 'Not detected',
    'cdn.desc.ok'      => 'The site is delivered through {{name}}, from servers close to each visitor.',
    'cdn.desc.none'    => 'No CDN detected: content always comes from the same server. A CDN helps if you get visits from several countries or traffic peaks.',
    'cdn.recommend'    => 'Consider a CDN such as Cloudflare, which also filters attacks.',
    'cdn.solution'     => 'We set up a CDN so your site loads fast from any country.',

    // server
    'server.name'         => 'Web server',
    'server.display.none' => 'Not visible',
    'server.desc.ok'      => 'Web server: {{name}}.',
    'server.desc.none'    => 'The server does not say which software it runs.',
    'server.solution'     => 'We tune the server configuration for WordPress.',

    // hosting
    'host.name'             => 'Hosting',
    'host.display'          => '{{provider}} · {{ip}}',
    'host.provider.unknown' => 'Provider not identified',
    'host.desc.ok'          => 'The domain points to IP {{ip}}, from {{provider}}{{place}}.',
    'host.desc.hidden'      => 'The domain points to IP {{ip}}, from {{provider}}. The real hosting is hidden behind that network.',
    'host.solution'         => 'We evaluate your hosting and recommend the best option for WordPress.',
];
