<?php
return [
    'summary' => 'Your site has a conversion score of {{score}}/100.',

    // analytics
    'analytics.name'            => 'Visitor measurement',
    'analytics.display.ok'      => '{{list}}',
    'analytics.display.none'    => 'Not detected',
    'analytics.display.retired' => 'Only Universal Analytics (retired)',
    'analytics.display.unknown' => 'Not verifiable',
    'analytics.display.bundled' => 'Not verifiable',
    'analytics.desc.ok'         => 'The site measures its visits with {{list}}.',
    'analytics.desc.none'       => 'No measurement tool was found on the page or in Tag Manager. Without data you cannot know how many visits arrive, where they come from or which ones become customers.',
    'analytics.desc.retired'    => 'Only Universal Analytics was found, which Google shut down in July 2023. It is not recording any visits today.',
    'analytics.desc.unknown'    => 'The site uses Google Tag Manager, but its content could not be read to know whether visits are measured.',
    'analytics.desc.bundled'    => 'The page is a JavaScript application and tracking may be bundled inside its code. It cannot be confirmed from outside whether visits are measured.',
    'analytics.recommend'       => 'Install Google Analytics 4 or another measurement tool.',
    'analytics.solution'        => 'We install and configure Google Analytics 4 with contact and sales tracking.',

    // forms
    'forms.name'         => 'Ways to get in touch',
    'forms.display.ok'   => '{{list}}',
    'forms.display.none' => 'Not detected',
    'forms.desc.ok'      => 'A visitor can contact you from this page: {{list}}.',
    'forms.desc.none'    => 'This page shows no form, WhatsApp, phone, email or contact link. An interested visitor has no way to reach you.',
    'forms.recommend'    => 'Add at least one contact option visible from the home page.',
    'forms.solution'     => 'We place forms and contact buttons where they best help you win customers.',
    'forms.way.form'     => 'form',
    'forms.way.whatsapp' => 'WhatsApp',
    'forms.way.phone'    => 'phone',
    'forms.way.email'    => 'email',
    'forms.way.page'     => 'contact page',
    'forms.way.chat'     => 'chat',

    // cookies_legal
    'cookies.name'                => 'Legal texts and cookies',
    'cookies.display.ok'          => 'Present',
    'cookies.display.no_banner'   => 'No cookie notice',
    'cookies.display.none'        => 'Not detected',
    'cookies.desc.ok'             => 'The page links to its legal texts or shows a cookie notice.',
    'cookies.desc.no_banner'      => 'The page links to its legal texts and uses tools that set measurement or advertising cookies, but no notice to accept or reject them was seen. If you get visits from Europe, that notice is mandatory.',
    'cookies.desc.none'           => 'No link to a privacy or data processing policy was found on the page. Most countries require one when a site collects contact details.',
    'cookies.recommend.no_banner' => 'Add a cookie notice that lets visitors accept or reject.',
    'cookies.recommend.none'      => 'Publish the data processing policy and link it in the footer.',
    'cookies.solution'            => 'We set up the cookie notice and link your legal texts.',

    // chat
    'chat.name'         => 'Instant contact (chat or WhatsApp)',
    'chat.display.ok'   => '{{list}}',
    'chat.display.none' => 'Not detected',
    'chat.desc.ok'      => 'The site offers instant contact: {{list}}.',
    'chat.desc.none'    => 'No chat or WhatsApp button was seen. It is not mandatory, but it usually makes the first conversation easier.',
    'chat.recommend'    => 'Consider a WhatsApp button if your team can reply quickly.',
    'chat.solution'     => 'We install the WhatsApp button or the chat that best suits your team.',

    // email_marketing
    'email.name'         => 'Email marketing',
    'email.display.ok'   => '{{list}}',
    'email.display.none' => 'Not detected',
    'email.desc.ok'      => 'The site uses {{list}} for subscriptions or mailings.',
    'email.desc.none'    => 'No email subscription tool was detected. It helps you reach again people who are not ready to buy yet.',
    'email.recommend'    => 'Consider a subscription form if you plan to send content regularly.',
    'email.solution'     => 'We connect your site with the email tool you use.',

    // social_media
    'social.name'         => 'Social networks',
    'social.display.ok'   => '{{list}}',
    'social.display.none' => 'Not detected',
    'social.desc.ok'      => 'The page links to: {{list}}.',
    'social.desc.none'    => 'The page does not link to any social network profile.',
    'social.recommend'    => 'If the company has active profiles, link them in the footer.',
    'social.solution'     => 'We link your profiles and prepare how your site looks when shared.',

    // Tools mentioned only when present
    'gtm.name'      => 'Google Tag Manager',
    'gtm.desc'      => 'The site manages its measurement tags with Google Tag Manager ({{list}}).',
    'gtm.solution'  => 'We keep tags tidy so they do not slow the site down.',
    'fb.name'       => 'Social network pixels',
    'fb.desc'       => 'The site measures social campaigns with {{list}}.',
    'fb.solution'   => 'We set up conversion events for your campaigns.',
    'ads.name'      => 'Search advertising',
    'ads.desc'      => 'The site uses {{list}}.',
    'ads.solution'  => 'We set up conversion measurement for your ads.',
    'push.name'     => 'Push notifications',
    'push.desc'     => 'The site sends push notifications with {{list}}.',
    'push.solution' => 'We configure notifications so they do not annoy visitors.',
];
