<?php
return [
    'summary' => 'Your site has an SEO score of {{score}}/100.',

    // meta_robots
    'metarobots.name'               => 'Permission to appear on Google',
    'metarobots.display.ok'         => 'Allowed',
    'metarobots.display.nofollow'   => 'Allowed, links not followed',
    'metarobots.display.noindex'    => 'Blocked (noindex)',
    'metarobots.desc.ok'            => 'The page lets search engines show it.',
    'metarobots.desc.nofollow'      => 'The page asks Google not to follow any of its links (nofollow in {{source}}), so it is harder to discover the rest of the site.',
    'metarobots.desc.noindex'       => 'The page asks Google not to show it (noindex in {{source}}). While this stays, it will not appear in results.',
    'metarobots.recommend.nofollow' => 'Remove "nofollow" and use it only on specific links.',
    'metarobots.recommend.noindex'  => 'If this is not intentional, remove "noindex". In WordPress it is usually the "Discourage search engines" box under Settings → Reading.',
    'metarobots.solution'           => 'We review which pages should appear on Google and fix the blocks.',

    // robots
    'robots.name'             => 'robots.txt file',
    'robots.display.ok'       => 'Correct ({{lines}} lines)',
    'robots.display.none'     => 'Not present',
    'robots.display.unknown'  => 'Not verifiable',
    'robots.display.blocks'   => 'Blocks this page',
    'robots.desc.ok'          => 'The file lets Google visit this page. It has {{disallow}} restrictions.',
    'robots.desc.none'        => 'The site has no robots.txt. That is valid: without it, Google can visit everything.',
    'robots.desc.unknown'     => 'The server did not let us read the file, so this could not be checked.',
    'robots.desc.blocks'      => 'The file forbids Google from visiting this page, so it cannot read its content to rank it.',
    'robots.recommend.none'   => 'Add a robots.txt that says where the sitemap is.',
    'robots.recommend.blocks' => 'Remove the "Disallow" rule that blocks this page.',
    'robots.solution'         => 'We set up robots.txt so Google visits what matters.',

    // title
    'title.name'              => 'Page title',
    'title.display'           => '"{{title}}" ({{length}} characters)',
    'title.display.none'      => 'Missing',
    'title.desc.ok'           => 'Title: "{{title}}". It has {{length}} characters and shows in full on Google.',
    'title.desc.none'         => 'The page has no title. It is the main text of the Google result and of the browser tab.',
    'title.desc.generic'      => 'The title is "{{title}}": it does not say what you offer or who you are.',
    'title.desc.short'        => 'The title "{{title}}" has {{length}} characters. There is room to say what you offer and where.',
    'title.desc.long'         => 'The title has {{length}} characters and Google usually shows about 60, so it will be cut: "{{title}}".',
    'title.recommend.none'    => 'Write a title with what you offer and your company name.',
    'title.recommend.generic' => 'Replace it with what you offer, your city and your company name.',
    'title.recommend.short'   => 'Add what you offer or your city next to the name.',
    'title.recommend.long'    => 'Put the most important part in the first 60 characters.',
    'title.solution'          => 'We write titles that explain what you offer and invite people in.',

    // meta_description
    'metadesc.name'         => 'Description for Google',
    'metadesc.display'      => '"{{preview}}" ({{length}} characters)',
    'metadesc.display.none' => 'Missing',
    'metadesc.desc.ok'      => 'The page has a description of {{length}} characters: "{{preview}}".',
    'metadesc.desc.none'    => 'The page has no description. Google will show any fragment of the text, which is less inviting.',
    'metadesc.desc.short'   => 'The description has {{length}} characters. There is room to give a reason to visit.',
    'metadesc.desc.long'    => 'The description has {{length}} characters and Google usually shows about 155, so it will be cut.',
    'metadesc.recommend'    => 'Write 70 to 155 characters with what you offer and why to choose you.',
    'metadesc.solution'     => 'We write descriptions that get more clicks from Google.',

    // serp_preview
    'serp.name'     => 'Google preview',
    'serp.no_title' => 'No title',
    'serp.desc'     => 'This is how the page would look in results. Google may change the title or description depending on the search.',
    'serp.solution' => 'We take care of how your site is presented on Google.',

    // h1
    'h1.name'            => 'Main heading (H1)',
    'h1.display.ok'      => '"{{text}}"',
    'h1.display.several' => '{{count}} H1 headings',
    'h1.display.none'    => 'Missing',
    'h1.desc.ok'         => 'The page has one main heading: "{{text}}".',
    'h1.desc.several'    => 'The page has {{count}} H1 headings. Google accepts this without issue. The first one is "{{text}}".',
    'h1.desc.none'       => 'The page has no H1 heading with text. It is the clearest signal of what the page is about.',
    'h1.recommend'       => 'Mark the visible title of the page as H1.',
    'h1.solution'        => 'We organize headings so Google and your visitors understand the page.',

    // content_length
    'content.name'        => 'Page text',
    'content.display'     => '{{count}} words',
    'content.desc.ok'     => 'The page has {{count}} words: enough to understand what it is about.',
    'content.desc.short'  => 'The page has {{count}} words. It covers the basics but leaves little room to answer customer questions.',
    'content.desc.scarce' => 'The HTML of the page has only {{count}} words. If the rest loads later with JavaScript or sits inside images, search engines find it harder to read.',
    'content.recommend'   => 'Explain in text what you offer, for whom and how to contact you.',
    'content.solution'    => 'We write the content your customers and Google need.',

    // images_alt
    'imgalt.name'         => 'Image alternative text',
    'imgalt.display'      => '{{withAlt}} of {{total}} images',
    'imgalt.display.none' => 'The page uses no images',
    'imgalt.desc.none'    => 'No images were found in the HTML of the page.',
    'imgalt.desc.ok'      => 'All {{total}} images have their alt attribute.',
    'imgalt.desc.missing' => '{{count}} of {{total}} images lack the alt attribute, used by Google Images and screen readers: {{sample}}.',
    'imgalt.recommend'    => 'Write a short description on those {{count}} images, or alt="" if they are decorative.',
    'imgalt.solution'     => 'We describe your images so they appear on Google Images and are accessible.',

    // sitemap
    'sitemap.name'            => 'Sitemap',
    'sitemap.display.ok'      => '{{path}}',
    'sitemap.display.urls'    => '{{path}} ({{count}} addresses)',
    'sitemap.display.index'   => '{{path}} ({{count}} sitemaps)',
    'sitemap.display.none'    => 'Not found',
    'sitemap.display.broken'  => 'The announced one does not work',
    'sitemap.display.unknown' => 'Not verifiable',
    'sitemap.desc.ok'         => 'The site has a sitemap at {{path}}.',
    'sitemap.desc.urls'       => 'The site has a sitemap at {{path}} with {{count}} addresses.',
    'sitemap.desc.index'      => 'The site has an index at {{path}} with {{count}} sitemaps.',
    'sitemap.desc.none'       => 'No sitemap was found. Google may take longer to discover new pages.',
    'sitemap.desc.broken'     => 'robots.txt announces a sitemap at {{path}}, but that address does not return a valid one.',
    'sitemap.desc.unknown'    => 'The server did not let us check whether a sitemap exists.',
    'sitemap.recommend'       => 'Generate a sitemap and submit it in Google Search Console.',
    'sitemap.solution'        => 'We create the sitemap, submit it to Google and make sure it keeps working.',

    // canonical
    'canonical.name'               => 'Main address (canonical)',
    'canonical.display.self'       => 'Correct',
    'canonical.display.none'       => 'Not declared',
    'canonical.display.other'      => 'Points to another page',
    'canonical.display.several'    => '{{count}} different ones',
    'canonical.display.external'   => 'Points to another site',
    'canonical.desc.self'          => 'The page declares itself as the main address: {{canonical}}.',
    'canonical.desc.none'          => 'The page does not say which is its main address. Google chooses on its own when several look alike.',
    'canonical.desc.other'         => 'The page says the main one is {{canonical}}. Google will show that one instead of this.',
    'canonical.desc.several'       => 'The page declares {{count}} different main addresses and Google may ignore them all: {{list}}.',
    'canonical.desc.external'      => 'The page says the main one is on another site: {{canonical}}. Google may stop showing yours.',
    'canonical.recommend.none'     => 'Add the canonical tag with the address of the page.',
    'canonical.recommend.other'    => 'Confirm it is intentional. If not, declare the address of this same page.',
    'canonical.recommend.several'  => 'Keep a single canonical tag. They are usually repeated when there are two SEO plugins.',
    'canonical.recommend.external' => 'Confirm it is intentional. It often stays like this after copying or moving a site.',
    'canonical.solution'           => 'We fix the main addresses of every page.',

    // structured_data
    'schema.name'              => 'Structured data (Schema.org)',
    'schema.display.ok'        => '{{list}}',
    'schema.display.partial'   => '{{list}} (and {{broken}} with errors)',
    'schema.display.invalid'   => 'With errors',
    'schema.display.none'      => 'Not detected',
    'schema.desc.ok'           => 'The page describes {{count}} types of data to Google: {{list}}.',
    'schema.desc.partial'      => 'The page includes {{list}}, but {{broken}} blocks have syntax errors and Google ignores them.',
    'schema.desc.invalid'      => 'The page tries to include structured data, but it has syntax errors and Google ignores it.',
    'schema.desc.none'         => 'The page uses no structured data. With it, Google can show stars, prices, opening hours or questions in the result.',
    'schema.recommend.none'    => 'Add your business details with Schema.org (Organization or LocalBusiness).',
    'schema.recommend.invalid' => 'Fix the blocks with errors and check them with Google\'s rich results test.',
    'schema.solution'          => 'We add the structured data that fits your business.',

    // open_graph
    'og.name'             => 'Preview when shared (Open Graph)',
    'og.display.ok'       => 'Complete',
    'og.display.partial'  => 'Missing {{missing}}',
    'og.display.no_image' => 'No image',
    'og.display.none'     => 'Not configured',
    'og.desc.ok'          => 'When the page is shared on WhatsApp, Facebook or LinkedIn, the title, description and image are shown.',
    'og.desc.partial'     => 'When the page is shared, this is missing: {{missing}}.',
    'og.desc.no_image'    => 'When the page is shared on WhatsApp or Facebook, the image you chose is not shown. Missing: {{missing}}.',
    'og.desc.none'        => 'The page does not define how it looks when shared. WhatsApp and Facebook may show only the link or any random image.',
    'og.recommend'        => 'Add {{missing}}. The image should be 1200 × 630 pixels.',
    'og.solution'         => 'We prepare the preview of your pages so they look good when shared.',

    // twitter_cards
    'twitter.name'            => 'Preview on X (Twitter)',
    'twitter.display.ok'      => 'Complete',
    'twitter.display.no_card' => 'Uses the Open Graph data',
    'twitter.display.none'    => 'Not configured',
    'twitter.desc.ok'         => 'The page shows a title and image when shared on X.',
    'twitter.desc.no_card'    => 'X takes the title and image from Open Graph. With twitter:card the image is shown large.',
    'twitter.desc.none'       => 'X needs a title and image to show a preview. Completing Open Graph solves it.',
    'twitter.recommend'       => 'Add twitter:card with the value summary_large_image.',
    'twitter.solution'        => 'We set up the preview for X along with the other networks.',

    // language
    'lang.name'         => 'Declared language',
    'lang.display.none' => 'Not declared',
    'lang.desc.ok'      => 'The page declares its language: {{lang}}.',
    'lang.desc.none'    => 'The page does not declare its language. Screen readers may read it with the wrong pronunciation and the browser may offer to translate it.',
    'lang.recommend'    => 'Add the lang attribute to the <html> tag.',
    'lang.solution'     => 'We set the right language across the whole site.',

    // favicon
    'favicon.name'            => 'Site icon (favicon)',
    'favicon.display.ok'      => 'Present',
    'favicon.display.none'    => 'Not found',
    'favicon.display.unknown' => 'Not verifiable',
    'favicon.desc.ok'         => 'The site has an icon for the browser tab and Google results.',
    'favicon.desc.none'       => 'The site has no icon. A generic one is shown in the tab and on Google.',
    'favicon.desc.unknown'    => 'The server did not let us check whether the icon exists.',
    'favicon.recommend'       => 'Upload your brand icon under Appearance → Customize.',
    'favicon.solution'        => 'We prepare your brand icon in every size.',

    // heading_hierarchy
    'hhier.name'         => 'Heading order',
    'hhier.display.none' => 'No headings',
    'hhier.desc.ok'      => 'The {{total}} headings follow a logical order ({{summary}}).',
    'hhier.desc.jumps'   => 'Headings skip levels ({{jumps}}). It does not affect Google, but it makes reading harder with screen readers.',
    'hhier.desc.none'    => 'The page uses no headings. They help people move around it, especially with screen readers.',
    'hhier.recommend'    => 'Use headings in order: H1, then H2, then H3.',
    'hhier.solution'     => 'We organize the headings on your pages.',

    // hreflang
    'hreflang.name'         => 'Alternate languages (hreflang)',
    'hreflang.display'      => '{{count}} languages: {{list}}',
    'hreflang.desc.ok'      => 'The page points to its versions in other languages: {{list}}.',
    'hreflang.desc.invalid' => 'Google does not recognize these language codes: {{invalid}}. Those versions will not be shown to their audience.',
    'hreflang.recommend'    => 'Fix the codes: {{invalid}}. For example, es-419 for Latin America and en-GB for the United Kingdom.',
    'hreflang.solution'     => 'We configure languages so each country sees its version.',

    // oversized_alt
    'alt_over.name'      => 'Very long alternative texts',
    'alt_over.display'   => '{{count}} images',
    'alt_over.desc'      => '{{count}} images have an alternative text of more than 200 characters. A screen reader reads it in full every time.',
    'alt_over.recommend' => 'Summarize each image in one short sentence.',
    'alt_over.solution'  => 'We write clear and brief alternative texts.',

    // keyword_density
    'kw.name'     => 'What the page is about',
    'kw.desc'     => 'The most repeated words are: {{words}}. If they do not describe your business, the text is worth reviewing.',
    'kw.solution' => 'We align the content with what your customers search for.',

    // rss_feeds
    'rss.name'     => 'RSS feed',
    'rss.display'  => '{{count}} available',
    'rss.desc'     => 'The site offers {{count}} feeds to follow its posts.',
    'rss.solution' => 'We keep your feeds active for readers and newsletters.',
];
