<?php
return [
    'summary' => 'The technical health of the page has a score of {{score}}/100.',

    // mixed_content
    'mixed.name'         => 'Insecure (HTTP) content on the page',
    'mixed.display.ok'   => 'Not detected',
    'mixed.display.bad'  => '{{count}} files',
    'mixed.desc.ok'      => 'Every file on the page is requested securely.',
    'mixed.desc.blocked' => 'The page requests over HTTP scripts, styles or frames that the browser blocks, so part of the site may not work: {{list}}.',
    'mixed.desc.form'    => 'A form sends data unencrypted and the browser shows the visitor a warning: {{list}}.',
    'mixed.desc.media'   => 'The page requests images or videos over HTTP. The browser tries to load them over HTTPS and, if it cannot, they are not shown: {{list}}.',
    'mixed.recommend'    => 'Change those addresses from http:// to https://.',
    'mixed.solution'     => 'We fix insecure addresses across the whole site.',

    // broken_resources
    'broken.name'            => 'Files that no longer exist',
    'broken.display.ok'      => 'None detected',
    'broken.display.bad'     => '{{count}} of {{checked}}',
    'broken.display.unknown' => 'Not verifiable',
    'broken.desc.ok'         => 'We checked {{checked}} images, styles and scripts on the page and all of them exist.',
    'broken.desc.bad'        => 'Of {{checked}} files checked, {{count}} answer "not found": {{list}}.',
    'broken.desc.unknown'    => 'The files on the page did not respond in time, so this could not be checked.',
    'broken.recommend'       => 'Upload those files again or remove them from the page.',
    'broken.solution'        => 'We find and fix broken files on the site.',

    // url_resolution
    'urlres.name'                => 'Address with and without www',
    'urlres.display.ok'          => 'Both reach the site',
    'urlres.display.missing'     => '{{twin}} does not open',
    'urlres.display.certificate' => '{{twin}} shows a warning',
    'urlres.display.split'       => 'Two addresses for the same site',
    'urlres.display.unknown'     => 'Not verifiable',
    'urlres.desc.ok'             => '{{twin}} and {{host}} lead to the same site.',
    'urlres.desc.missing'        => 'Anyone typing {{twin}} does not reach your site: that address does not respond.',
    'urlres.desc.certificate'    => 'Anyone typing {{twin}} sees a security warning, because the certificate does not cover that address.',
    'urlres.desc.split'          => 'The site opens at {{twin}} and at {{host}} without one leading to the other. Google may treat them as two repeated sites.',
    'urlres.desc.unknown'        => 'We could not check where {{twin}} leads.',
    'urlres.recommend'           => 'Redirect {{twin}} to {{host}} and include both addresses in the certificate.',
    'urlres.solution'            => 'We set up redirects and the certificate for every way of typing your domain.',

    // custom_404
    'n404.name'             => 'Pages that do not exist',
    'n404.display.ok'       => 'Responds {{code}}',
    'n404.display.soft'     => 'Responds 200 instead of 404',
    'n404.display.redirect' => 'Redirects ({{code}})',
    'n404.display.other'    => 'Not verifiable',
    'n404.desc.ok'          => 'The server correctly says when a page does not exist.',
    'n404.desc.soft'        => 'The server answers "all good" (200) to addresses that do not exist. Google wastes time on them and may show empty pages.',
    'n404.desc.redirect'    => 'The server redirects addresses that do not exist instead of saying they are missing. Visitors end up on another page without knowing why.',
    'n404.desc.other'       => 'The server answered {{code}} to the test, so this could not be checked.',
    'n404.recommend'        => 'Respond with code 404 and show a useful page with links.',
    'n404.solution'         => 'We set up a 404 page that helps visitors find what they need.',

    // html_errors
    'htmlerr.name'           => 'HTML structure',
    'htmlerr.display.ok'     => 'No errors detected',
    'htmlerr.display.bad'    => '{{count}} remarks',
    'htmlerr.desc.ok'        => 'No structural errors were detected.',
    'htmlerr.desc.bad'       => 'There are errors that confuse Google or the browser: {{list}}.',
    'htmlerr.desc.old'       => 'The page uses old tags that browsers still understand: {{list}}.',
    'htmlerr.err.unclosed'   => 'Unclosed <{{tag}}> tag',
    'htmlerr.err.repeated'   => '{{count}} "{{tag}}" tags (there should be one)',
    'htmlerr.err.deprecated' => 'Old tag: <{{tag}}>',
    'htmlerr.recommend'      => 'Fix those tags in the theme or plugin that generates them.',
    'htmlerr.solution'       => 'We fix structural errors on the site.',

    // doctype
    'doctype.name'         => 'DOCTYPE declaration',
    'doctype.display.ok'   => 'Present',
    'doctype.display.none' => 'Not found',
    'doctype.desc.ok'      => 'The page declares its document type.',
    'doctype.desc.none'    => 'The page does not start with <!DOCTYPE html>. The browser uses an old mode and the design may look different in each one.',
    'doctype.recommend'    => 'Add <!DOCTYPE html> as the first line of the document.',
    'doctype.solution'     => 'We fix the template so the design looks the same in every browser.',

    // charset
    'charset.name'         => 'Character encoding',
    'charset.display.none' => 'Not declared',
    'charset.desc.utf8'    => 'The page declares UTF-8, so accented letters are shown correctly.',
    'charset.desc.other'   => 'The page uses {{charset}}. It works, but UTF-8 avoids problems with emojis and other languages.',
    'charset.desc.none'    => 'The page does not declare its encoding. Accented letters may show up as strange symbols.',
    'charset.recommend'    => 'Add <meta charset="UTF-8"> at the start of the <head>.',
    'charset.solution'     => 'We fix the encoding on every page.',

    // meta_refresh
    'mrefresh.name'      => 'Redirect inside the page',
    'mrefresh.display'   => 'Detected',
    'mrefresh.desc'      => 'The page takes visitors to {{url}} with a tag instead of a server redirect. It is slower and search engines understand it worse.',
    'mrefresh.recommend' => 'Replace it with a 301 server redirect.',
    'mrefresh.solution'  => 'We set up redirects on the server.',

    // frames
    'frames.name'      => 'Frames (framesets)',
    'frames.display'   => 'Uses <frameset>',
    'frames.desc'      => 'The site is built with <frameset>, removed from HTML. It does not adapt to phones and Google cannot read its content well.',
    'frames.recommend' => 'Rebuild the page with a current design.',
    'frames.solution'  => 'We migrate the site to a modern design.',

    // link_stats
    'links.name'     => 'Links on the page',
    'links.display'  => '{{total}} links ({{internal}} int. · {{external}} ext.)',
    'links.desc'     => 'The page has {{total}} links: {{internal}} to your own site and {{external}} to others. {{nofollow}} are nofollow.',
    'links.solution' => 'We organize internal links so Google and your visitors find what matters.',
];
