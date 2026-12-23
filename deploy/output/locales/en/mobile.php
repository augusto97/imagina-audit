<?php
/**
 * Strings for MobileAnalyzer (English).
 */
return [
    'summary' => 'Your site has a mobile score of {{score}}/100.',

    // viewport
    'viewport.name'               => 'Screen adaptation (viewport)',
    'viewport.display.missing'    => 'Not configured',
    'viewport.desc.ok'            => 'The page tells phones to use the real width of their screen.',
    'viewport.desc.no_zoom'       => 'The page adapts to the screen but blocks pinch-to-zoom. People with low vision cannot enlarge the text.',
    'viewport.desc.incomplete'    => 'The viewport tag exists but does not use the real screen width (width=device-width).',
    'viewport.desc.fixed'         => 'The viewport tag sets a fixed width in pixels. On most phones the page looks cut off or shrunk.',
    'viewport.desc.missing'       => 'The viewport tag is missing: phones show a shrunken desktop version and visitors must zoom in to read.',
    'viewport.recommendation.fix'  => 'Use <meta name="viewport" content="width=device-width, initial-scale=1">.',
    'viewport.recommendation.zoom' => 'Remove user-scalable=no and maximum-scale from the viewport tag.',
    'viewport.solution'           => 'We configure the viewport and review the whole mobile experience.',

    // responsive
    'responsive.name'            => 'Responsive design',
    'responsive.display.ok'      => 'Adapts ({{list}})',
    'responsive.display.missing' => 'Not detected',
    'responsive.display.unknown' => 'Not verifiable',
    'responsive.desc.ok'         => 'The design has rules for different screen sizes: {{list}}.',
    'responsive.desc.missing'    => 'We checked every stylesheet on the page and none has rules for small screens.',
    'responsive.desc.unknown'    => 'Not every stylesheet could be read, so we cannot tell whether the design adapts. This does not affect the score.',
    'responsive.recommendation'  => 'Add CSS rules for tablets and phones, or switch to a responsive theme.',
    'responsive.solution'        => 'We adjust your site so it looks right on any screen.',
    'responsive.sign.srcset'     => 'images per screen size',
    'responsive.sign.media'      => 'CSS rules per screen size',
    'responsive.sign.framework'  => 'responsive columns',

    // mobile_speed
    'mobile_speed.name'     => 'Mobile speed',
    'mobile_speed.desc'     => 'Google PageSpeed rates mobile speed at {{score}}/100. This score already counts in the performance module and is shown here for information only.',
    'mobile_speed.solution' => 'We optimize speed with phones in mind first.',
];
