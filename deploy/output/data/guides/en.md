Fix-it guides. Each one starts with "# " and the checks it applies to (the first one
is the main one). The admin can rewrite them in /admin/guides.

# wp_version wp_version_internal core_vulnerabilities
**Why it matters.** Every release fixes security holes that then become public: an outdated site can be attacked with known recipes.

1. Back up the files and the database.
2. If the site is important, test on a copy (staging) first.
3. Update plugins and theme first, then WordPress in **Dashboard → Updates**.
4. Open the home page, a form and, if there is a store, place a test order.
5. Clear the site and CDN caches.

If you can't jump to the latest version, at least install the last patch of your branch (for example, from 6.7.1 to 6.7.4).

**Check:** **Dashboard → Updates** should say you have the latest version.

# wp_theme theme_active
**Why it matters.** An outdated theme carries security holes and stops being compatible with new versions of PHP and WordPress.

1. Make a backup.
2. Check whether someone edited the theme's files. If so, move those changes to a child theme: updating erases them.
3. Update from **Appearance → Themes**. Paid themes need an active license.
4. Review the home page, the menu and the main pages on mobile and desktop.

**Check:** the theme card in **Appearance → Themes** should not offer a new version.

# plugin_vulnerabilities theme_vulnerabilities
**Why it matters.** The hole is public and bots look for sites running that exact version. It is the most common way WordPress sites get hacked.

1. Make a backup.
2. Update the plugin or theme to the fixed version shown in the report.
3. If there is no fix yet, deactivate and delete it, or replace it with one that is maintained.
4. Check whether someone already got in: administrators you don't recognize, `.php` files in `wp-content/uploads` and recently modified files.
5. If you find anything odd, change every password and the keys in `wp-config.php`.

**Check:** scan the site again. The new version should not be on the list.

# wp_plugins plugins_outdated
**Why it matters.** Outdated plugins are the most common way into a WordPress site.

1. Make a backup.
2. Update a few at a time and look at the site in between: that way you know which one fails.
3. Leave the delicate ones for last: store, page builder and cache.
4. For paid plugins, confirm the license is still active. Without it, updates don't arrive.
5. If something breaks, go back to the previous version with the WP Rollback plugin and tell the author.

**Check:** **Plugins → Update Available** should be empty.

# plugins_abandoned
**Why it matters.** If nobody maintains the plugin, the next security hole will never be fixed.

1. Find out what the plugin does and which pages use it.
2. Check whether it moved: some left wordpress.org and continue on their author's website.
3. If it is abandoned, look for a replacement updated in recent months.
4. Install the replacement on a copy of the site, move the settings and check that everything works.
5. Delete the old plugin. Deactivating it is not enough: its files stay on the server.

**Check:** the plugin's folder should no longer exist in `wp-content/plugins`.

# user_enumeration
**Why it matters.** With the username, an attacker only needs the password. And if it is `admin`, they were going to try it anyway.

1. In your security plugin, turn on the option that prevents username discovery (in Wordfence it is in **Firewall → Brute Force Protection**).
2. If you don't use a security plugin, add this to a plugin of your own or to the child theme's `functions.php`:

```php
add_filter('rest_endpoints', function ($routes) {
    if (!is_user_logged_in()) {
        unset($routes['/wp/v2/users'], $routes['/wp/v2/users/(?P<id>[\d]+)']);
    }
    return $routes;
});
add_action('template_redirect', function () {
    if (isset($_GET['author']) && !is_user_logged_in()) {
        wp_safe_redirect(home_url('/'), 301);
        exit;
    }
}, 1);
```

3. If the user is called `admin`, create another administrator, log in with it and delete the old one, assigning its content to the new one.
4. Use long passwords and two-factor authentication for every administrator.

**Check:** open `/wp-json/wp/v2/users` and `/?author=1` in a private window. No name should appear.

# xmlrpc_active xmlrpc_status
**Why it matters.** XML-RPC is an old way of connecting to WordPress. It allows hundreds of passwords to be tried in a single request.

1. Check whether anything needs it: the WordPress mobile app, Jetpack or a service that publishes for you.
2. If you don't use it, close it in `.htaccess` (Apache or LiteSpeed):

```apache
<Files xmlrpc.php>
    Require all denied
</Files>
```

3. In nginx, inside the `server` block:

```nginx
location = /xmlrpc.php { deny all; }
```

4. If you use Jetpack, don't close it completely: limit login attempts with the security plugin.

**Check:** `/xmlrpc.php` should answer with a 403 error.

# debug_mode wp_debug
**Why it matters.** Visible errors reveal paths and file names on the server, and look bad to your visitors.

1. In `wp-config.php` leave these lines, before `/* That's all, stop editing! */`:

```php
define('WP_DEBUG', false);
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', false);
```

2. If you need to investigate an error, keep the log outside the website: `define('WP_DEBUG_LOG', '/home/user/logs/wp.log');`
3. Delete `wp-content/debug.log` if it exists.
4. Fix the cause: the message says which plugin or theme fails and on which line.

**Check:** open the site without logging in. No "Warning", "Notice" or "Fatal error" should appear.

# sensitive_files
**Why it matters.** These files may contain the database password or a full copy of the site. Anyone can download them.

1. Delete the listed files right now. If one is a backup, store it outside the server.
2. Assume its contents have leaked. Change the database password and the keys in `wp-config.php` with <https://api.wordpress.org/secret-key/1.1/salt/>
3. Block this kind of file in `.htaccess`:

```apache
<FilesMatch "\.(env|log|sql|bak|old|orig|save|swp)$|^wp-config\.">
    Require all denied
</FilesMatch>
```

4. Set up backups to be stored outside the public folder.

**Check:** open the file's address in a private window. It should return 403 or 404.

# security_headers
**Why it matters.** They are instructions for the browser that prevent, for example, another site from framing yours to trick your visitors.

1. Add the missing ones in `.htaccess` (Apache or LiteSpeed):

```apache
<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
    Header always set Strict-Transport-Security "max-age=31536000"
</IfModule>
```

2. Only set `Strict-Transport-Security` if the whole site works over HTTPS: the browser will remember it for a year.
3. If the site uses maps or the camera, adjust `Permissions-Policy`.
4. `Content-Security-Policy` is prepared separately. Start with `Content-Security-Policy-Report-Only` to see what it would block without breaking anything.
5. With Cloudflare you can also add them in **Rules → Transform Rules**.

**Check:** run the site through <https://securityheaders.com>

# exposed_headers
**Why it matters.** Giving away the exact version of the server or PHP saves work for anyone looking for known holes. It is a minor detail, but it takes a minute to remove.

1. Remove `X-Powered-By` in `.htaccess`:

```apache
<IfModule mod_headers.c>
    Header unset X-Powered-By
    Header always unset X-Powered-By
</IfModule>
```

2. Or in the hosting's `php.ini`: `expose_php = Off`
3. Hiding the Apache version requires `ServerTokens Prod`, and nginx needs `server_tokens off`. The hosting provider changes both.

**Check:** in the browser tools, **Network** tab, look at the headers of the first request.

# sri
**Why it matters.** If someone tampers with a file you load from another server, your page would still run it. With the `integrity` fingerprint, the browser rejects it.

1. Use it only with fixed-version files, such as those on cdnjs or jsDelivr.
2. Generate the code at <https://www.srihash.org> and replace the tag:

```html
<script src="https://cdn.example.com/lib@1.2.3/lib.min.js" integrity="sha384-…" crossorigin="anonymous"></script>
```

3. Don't add it to Google Analytics, pixels or chats: they change on their own and would stop loading.
4. Better still: host the library on your own server.

**Check:** the browser console should show no `integrity` errors.

# malware_signs
**Why it matters.** There are signs that someone modified the site. Google may flag it as dangerous and the hosting may suspend it.

1. Tell the owner and keep everyone out of the dashboard until you finish: passwords may be stolen.
2. Save a copy as it is, to investigate.
3. Scan the site with Wordfence or the hosting's scanner.
4. Replace the WordPress core, plugins and theme with clean, freshly downloaded copies. Review `wp-config.php`, `.htaccess` and `wp-content/uploads` by hand.
5. Delete administrators you don't recognize. Change the WordPress, database, FTP and hosting passwords, and the keys in `wp-config.php`.
6. Update everything. If you don't close the way in, it happens again.

**Check:** scan again and check the site at <https://sitecheck.sucuri.net>

# spf
**Why it matters.** SPF says which servers can send email with your domain. Without it, your messages land in spam and others can pretend to be you.

1. List everything that sends email with your domain: Google Workspace or Microsoft 365, the hosting, the newsletter tool and the site's SMTP.
2. In the domain's DNS create **a single** TXT record at the root (`@`) that includes them:

```text
v=spf1 include:_spf.google.com include:spf.brevo.com ~all
```

3. If there are already two SPF records, merge them: with two, neither works.
4. Don't exceed 10 included services: that is the limit.

**Check:** use <https://mxtoolbox.com/spf.aspx>. Changes can take a few hours.

# dmarc
**Why it matters.** DMARC says what to do with emails that impersonate your domain. Gmail and Yahoo require it from bulk senders.

1. First, get SPF and DKIM working in your email service.
2. Create a TXT record named `_dmarc` that only observes:

```text
v=DMARC1; p=none; rua=mailto:dmarc@yourdomain.com
```

3. After two to four weeks, review the reports. If your legitimate emails pass, move to `p=quarantine` and then to `p=reject`.
4. There can only be one DMARC record. If there are two, delete one: with two, both are ignored.

**Check:** use <https://mxtoolbox.com/dmarc.aspx>

# safe_browsing
**Why it matters.** Google flags the site as dangerous: Chrome shows a red screen and almost nobody gets through.

1. Open Search Console, **Security & Manual Actions → Security issues**: it says what was found and on which pages.
2. Clean the site (see the guide for signs of malicious code).
3. Update WordPress, plugins and theme, and change every password.
4. Request a review on that same Search Console screen. It usually takes from a day to a week.

**Check:** at <https://transparencyreport.google.com/safe-browsing/search>

# ssl_valid
**Why it matters.** With an expired or missing certificate, the browser blocks the page with a "not secure" warning.

1. In the hosting panel open the SSL section (in cPanel: **SSL/TLS Status**) and run **AutoSSL** or install a Let's Encrypt certificate.
2. Include the domain with and without `www`.
3. If it doesn't renew itself, check that the DNS points to this server and that `/.well-known/acme-challenge/` isn't blocked.
4. With Cloudflare, use **Full (strict)** mode and a valid certificate on the server too.
5. Set a reminder for the next expiry.

**Check:** <https://www.ssllabs.com/ssltest/> should give A or A+.

# https_redirect ssl_internal
**Why it matters.** If the unencrypted version stays open, whatever is typed in a form travels in plain sight, and Google sees two identical sites.

1. Confirm the certificate works by opening the site with `https://`.
2. In **Settings → General** set both addresses to `https://`.
3. Redirect everything in `.htaccess`, before the WordPress block:

```apache
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteCond %{HTTP:X-Forwarded-Proto} !https
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]
</IfModule>
```

4. With Cloudflare, just turn on **SSL/TLS → Edge Certificates → Always Use HTTPS**.
5. Replace old `http://` links stored in the database with the Better Search Replace plugin.

**Check:** open `http://yourdomain.com`. It should go to `https://` in a single hop.

# weak_tls
**Why it matters.** TLS 1.0 and 1.1 have known flaws and browsers no longer use them. Leaving them on breaks standards such as PCI, required to take card payments.

1. Ask the hosting to leave only TLS 1.2 and 1.3. It is usually a server change, not a site one.
2. With Cloudflare: **SSL/TLS → Edge Certificates → Minimum TLS Version → 1.2**.
3. If you manage the server, in Apache: `SSLProtocol -all +TLSv1.2 +TLSv1.3`. In nginx: `ssl_protocols TLSv1.2 TLSv1.3;`

**Check:** at <https://www.ssllabs.com/ssltest/> versions 1.0 and 1.1 should show "No".

# dnssec
**Why it matters.** DNSSEC signs DNS answers so nobody can divert the domain to another server. It is an extra improvement, not an emergency.

1. Turn it on at the provider that manages the DNS (in Cloudflare: **DNS → Settings → DNSSEC**). It will give you a DS record.
2. Copy that DS record into the panel where you bought the domain.
3. If you are going to change DNS providers, turn it off first: otherwise the domain stops resolving.

**Check:** at <https://dnssec-analyzer.verisignlabs.com>

# source_code_exposure
**Why it matters.** With the `.git` folder or configuration files in sight, anyone can download the site's code and passwords.

1. Delete the listed folders and files from the server, or block them in `.htaccess`:

```apache
RedirectMatch 404 /\.(git|svn|hg)(/|$)
<FilesMatch "^\.|^(composer|package)(-lock)?\.json$">
    Require all denied
</FilesMatch>
```

2. Change any passwords and keys found in that code. Assume they have leaked.
3. Publish only the files you need, not the whole working folder.

**Check:** `/.git/HEAD` should return 403 or 404.

# wp_install_files
**Why it matters.** An accessible installer reveals the state of the site and, if the database fails, allows reinstalling on top of it.

1. Block the installers in `.htaccess`:

```apache
<FilesMatch "^(install|setup-config|upgrade)\.php$">
    Require all denied
</FilesMatch>
```

2. If you block `upgrade.php`, open it briefly when WordPress asks to update the database.
3. Delete migration leftovers such as Duplicator's `installer.php` and its `.zip` and `.sql` files.

**Check:** `/wp-admin/install.php` should return 403.

# directory_listing
**Why it matters.** Anyone can see and download every file in those folders: invoices, backups or documents uploaded by customers.

1. Add one line to the root `.htaccess`:

```apache
Options -Indexes
```

2. If the site returns error 500, the hosting doesn't allow that option. Put an empty `index.html` file in each folder instead.
3. In nginx, make sure `autoindex` is `off`.
4. Check whether any private file was exposed and move it.

**Check:** `/wp-content/uploads/` should return 403.

# wp_info_files
**Why it matters.** `readme.html` and `license.txt` confirm the site uses WordPress. It isn't dangerous, just more information than needed.

1. Block them in `.htaccess`, because they come back with every update:

```apache
<FilesMatch "^(readme\.html|license\.txt|wp-config-sample\.php)$">
    Require all denied
</FilesMatch>
```

**Check:** `/readme.html` should return 403.

# security_plugin
**Why it matters.** A security plugin slows down login attempts, warns about file changes and blocks known attacks.

1. Install just one: Wordfence, Solid Security or the one your hosting recommends. Two get in each other's way.
2. Turn on the login attempt limit and two-factor authentication for administrators.
3. Schedule a weekly scan at quiet hours.
4. Send the alerts to an inbox somebody reads.

If your hosting already has a firewall (Imunify360, Patchstack, Cloudflare's), that may be enough.

**Check:** get the password wrong several times. It should lock you out for a while.

# pagespeed_mobile pagespeed_desktop mobile_speed
**Why it matters.** It is Google's speed score. On a slow page, some visitors leave before seeing anything.

1. Turn on page caching (WP Rocket, LiteSpeed Cache or the hosting's).
2. Convert images to WebP or AVIF, at the size they are actually shown.
3. Remove what isn't used: sliders, animations, extra fonts, plugins that load on every page.
4. Defer JavaScript and delay chat, pixels and maps until the visitor interacts.
5. Change one thing at a time and measure: the **Performance lab** takes the median of three tests.

The score moves a few points between measurements. Don't chase 100: 70 or more on mobile is fine.

**Check:** at <https://pagespeed.web.dev>

# lcp fcp
**Why it matters.** It is how long the biggest thing on screen takes to appear, almost always the main image or title. Google asks for under 2.5 seconds.

1. See which element it is: it's in the waterfall view and in PageSpeed.
2. If it is an image, reduce it to its real size, convert it to WebP and do **not** lazy-load it. Give it priority:

```html
<img src="hero.webp" width="1200" height="600" fetchpriority="high" alt="…">
```

3. If it is a CSS background or a slider, replace it with a normal image: the browser finds it sooner.
4. If the server is slow to answer, start there: without caching, nothing else is enough.
5. Host the fonts on your server and use `font-display: swap`.

**Check:** measure again in the lab and compare with the previous run.

# cls
**Why it matters.** It is how much the page jumps while loading. Jumps make people tap the wrong thing.

1. Set width and height on every image, video and iframe.
2. Reserve space for banners, ads and cookie notices, or float them without pushing the content.
3. Preload the main font so the text doesn't change size.
4. Avoid inserting content above what is already visible.

**Check:** it should stay below 0.1.

# tbt
**Why it matters.** It is the time when the page is visible but doesn't respond, because the browser is busy with JavaScript.

1. In the waterfall, sort scripts by size and see which ones are third-party.
2. Remove the ones nobody uses: old pixels, unattended chats, forgotten heatmaps.
3. Delay the rest until the first interaction (WP Rocket: **File Optimization → Delay JavaScript execution**).
4. Disable plugins on pages that don't need them, with Asset CleanUp or Perfmatters.
5. Test menu, forms and cart after each change.

**Check:** it should stay below 200 ms.

# core_web_vitals_field
**Why it matters.** These are times from real visitors over the last 28 days. It is the data Google uses for ranking, more than the test score.

1. See which one fails and go to its guide: LCP (loading), CLS (jumps) or INP (response).
2. For INP, reduce JavaScript and avoid heavy effects when pressing buttons or opening menus.
3. Apply the changes to every template, not just the home page: the whole site is measured.
4. Be patient: the data takes up to 28 days to reflect the improvement.

**Check:** in Search Console, **Core Web Vitals** section.

# pagespeed_opportunities
**Why it matters.** It is the list of changes that would save the most time according to Google, sorted by savings.

1. Start with the first one: it's usually worth more than all the others together.
2. **Render-blocking resources:** defer JavaScript and generate critical CSS with your cache plugin.
3. **Images:** WebP or AVIF format, correct size and lazy loading for those not visible at first.
4. **Unused CSS and JavaScript:** remove plugins and don't load on every page what is used on one.
5. Measure after each change and undo whatever doesn't help.

**Check:** repeat the test in the **Performance lab** with the median of three.

# ttfb page_cache
**Why it matters.** It is how long the server takes to start answering. Everything else waits for it.

1. Turn on page caching: WP Rocket, LiteSpeed Cache (if the server is LiteSpeed) or the hosting's.
2. Check that pages come from the cache: the second visit should be much faster.
3. Use PHP 8.2 or later, with OPcache on.
4. If it is only slow without cache, find the culprit plugin with Query Monitor.
5. Clean the database: autoloaded options, revisions and expired transients.
6. If none of this is enough, the hosting is too small.

**Check:** it should drop below 0.8 seconds, and below 0.2 with cache.

# compression
**Why it matters.** Compressing HTML, CSS and JavaScript cuts their weight by about 70%. It is free and changes nothing visible.

1. Many hostings let you turn it on in the panel (in cPanel: **Optimize Website**).
2. Otherwise, in `.htaccess`:

```apache
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/css text/plain text/xml application/javascript application/json image/svg+xml
</IfModule>
```

3. Cloudflare compresses by itself with Brotli.
4. Don't compress images or `.zip` files: they already are.

**Check:** in the browser, **Network** tab, the response should include `content-encoding: br` or `gzip`.

# cache_headers
**Why it matters.** Without these instructions, returning visitors download the logo, styles and fonts again.

1. Cache plugins usually add them. Check that the option is on.
2. By hand, in `.htaccess`:

```apache
<IfModule mod_expires.c>
    ExpiresActive On
    ExpiresByType image/webp "access plus 1 year"
    ExpiresByType image/jpeg "access plus 1 year"
    ExpiresByType image/png "access plus 1 year"
    ExpiresByType image/svg+xml "access plus 1 year"
    ExpiresByType font/woff2 "access plus 1 year"
    ExpiresByType text/css "access plus 1 year"
    ExpiresByType application/javascript "access plus 1 year"
</IfModule>
```

3. Don't set a year for HTML pages: visitors would see old content.

**Check:** in the **Network** tab, the second load should say "from cache".

# open_graph twitter_cards
**Why it matters.** It is what people see when the page is shared on WhatsApp, Facebook or LinkedIn. Without it, they get a bare link or a random image.

1. With Yoast SEO, Rank Math or another SEO plugin, turn on the social media options.
2. Upload a general image of 1200 × 630 pixels, with little text and the logo.
3. On important pages, choose their own image, title and description.
4. If you use two SEO plugins, remove one: they duplicate the tags.

**Check:** paste the link in a WhatsApp chat with yourself. If the old version appears, refresh it at <https://developers.facebook.com/tools/debug/>

# structured_data
**Why it matters.** It helps Google understand what the page is, and can show stars, prices or opening hours in the results.

1. In your SEO plugin, complete the company details: name, logo, phone and social profiles.
2. Choose the type that fits the content: local business, article, product or FAQ.
3. Only mark up what is visible on the page. Google penalizes reviews or prices that aren't shown.
4. Fix the errors reported by Google's test.

**Check:** at <https://search.google.com/test/rich-results>

# title
**Why it matters.** It is the blue title shown on Google. It weighs heavily on whether someone clicks.

1. Write it in your SEO plugin, below the page editor.
2. Say what you offer and where: "Dentist in Austin | Smile Clinic".
3. Use 30 to 60 characters, with the important part first.
4. A different title for each page.

**Check:** the browser tab shows the title. On Google it can take a few days to change.

# meta_description
**Why it matters.** It is the gray text under the title on Google. It doesn't improve rankings, but it convinces people who are choosing.

1. Write it in your SEO plugin, below the page editor.
2. 120 to 155 characters, with a specific benefit and an invitation: "Book your appointment today".
3. A different one for each important page. For the rest, Google writes its own.

**Check:** the SEO plugin's preview should not cut it off.

# h1 heading_hierarchy
**Why it matters.** The H1 is the page's main title. Google and screen readers use it to know what the page is about.

1. Keep a single H1 with the page's topic.
2. In Elementor, pick the title widget and change **HTML Tag** to H1. The other titles, to H2 or H3.
3. If the logo or site name is an H1, change it to `div` in the header settings.
4. Don't choose H2 or H3 for their size: change the size in the style.

**Check:** the HeadingsMap browser extension shows the list of headings.

# images_alt oversized_alt
**Why it matters.** It is what people who can't see the image "read", and what Google Images uses.

1. In **Media → Library**, fill in the **Alternative Text** field.
2. Describe what is shown in one short sentence: "Clinic team at the front desk". No "image of" and no keyword lists.
3. For purely decorative images, leave it empty on purpose.
4. For products, use the name and a feature: "Black leather bag, front view".
5. If the page builder saved the image with the old text, insert it again.

**Check:** scan the page again. The number of images without text should go down.

# favicon
**Why it matters.** It is the icon in the tab and also appears next to your site in Google's mobile results.

1. Prepare the logo in a 512 × 512 pixel square that is still clear when small.
2. Upload it in **Settings → General → Site Icon** (or **Appearance → Customize → Site Identity**).
3. Clear the cache.

**Check:** open the site in a private window and look at the tab.

# language
**Why it matters.** It tells the browser which language the page is in. Without it, it may offer a wrong translation, and screen readers use the wrong accent.

1. In **Settings → General → Site Language**, choose the right one.
2. If it doesn't change, the theme has it hard-coded. `header.php` should say:

```php
<html <?php language_attributes(); ?>>
```

**Check:** in the source code, the `<html>` tag should have `lang="en"` or the right one.

# content_length
**Why it matters.** With very little text, Google doesn't know which searches to show you for, and visitors are left with questions.

1. On the home page, explain what you do, for whom, where and why to choose you.
2. Answer the questions people always ask: price, timing, guarantees.
3. Write real text, not text inside images.
4. Don't pad: 300 useful words are worth more than 1000 empty ones.

**Check:** ask someone who doesn't know the business to read the home page and tell you what you sell.

# meta_robots
**Why it matters.** The page asks Google not to show it. If it is the home page or a service, nobody will find it by searching.

1. Look at **Settings → Reading**: "Discourage search engines" must be **unchecked**. It often stays on after launching a site under construction.
2. In the SEO plugin, check the page's advanced settings.
3. If `noindex` comes in a header (`X-Robots-Tag`), it is in the server or a plugin.
4. Request indexing in Search Console with **URL Inspection**.

Using `noindex` on cart, checkout, thank-you or account pages is fine.

**Check:** search `site:yourdomain.com` on Google after a few days.

# robots
**Why it matters.** This file tells search engines what they can visit. One wrong line can remove the whole site from Google.

1. Open it at `/robots.txt`. If it says just `Disallow: /`, it blocks everything: remove it.
2. A normal file for WordPress is:

```text
User-agent: *
Disallow: /wp-admin/
Allow: /wp-admin/admin-ajax.php

Sitemap: https://yourdomain.com/sitemap_index.xml
```

3. Don't block `wp-content` or `wp-includes`: Google needs the styles to understand the page.
4. Edit it from the SEO plugin, or with a real file in the site's root.

**Check:** in Search Console, **Settings → robots.txt**.

# sitemap
**Why it matters.** It is the list of pages you want on Google. It helps it find new ones.

1. Your SEO plugin creates it: turn on the XML sitemap option. WordPress includes a basic one at `/wp-sitemap.xml`.
2. If it returns 404, go to **Settings → Permalinks** and press **Save** without changing anything.
3. Leave out what adds nothing: empty tags, authors, thank-you pages.
4. Submit it in Search Console, **Sitemaps**, and add it to `robots.txt`.

**Check:** Search Console should show it as "Success".

# canonical
**Why it matters.** When a page can be opened at several addresses, this tag says which is the right one. If it points to another page, Google shows that one.

1. Your SEO plugin adds it by itself. Check that there aren't two SEO plugins active.
2. It should point to the same page, with `https://` and with or without `www`, just like the site.
3. If it points to an old or test domain, fix the addresses in **Settings → General** and the page's **Canonical URL** field.

**Check:** the source code should have a single `rel="canonical"` line.

# hreflang
**Why it matters.** It tells Google which version to show for each language or country. If it is wrong, it may show the Spanish page to someone searching in English.

1. WPML, Polylang or TranslatePress generate them. Check that every language is set up.
2. Each version must link to all the others and to itself.
3. Use valid codes: `es`, `en`, `es-CO`. `es-LA` doesn't exist.
4. Add a general version with `x-default`.

**Check:** at <https://technicalseo.com/tools/hreflang/>

# viewport
**Why it matters.** Without this line, phones show a miniature of the desktop page.

1. The theme's `<head>` should contain:

```html
<meta name="viewport" content="width=device-width, initial-scale=1">
```

2. Current themes include it. If it is missing, the theme is very old or someone deleted it from `header.php`.
3. Don't use `user-scalable=no` or `maximum-scale=1`: it stops people who need to zoom in.

**Check:** open the site on a phone. It should be readable without zooming.

# responsive
**Why it matters.** Most visits come from phones, and Google evaluates that version.

1. Go through the site on a real phone: menu, forms, buttons and tables.
2. In Elementor, use the mobile view to adjust sizes and spacing.
3. Tables and elements with a fixed pixel width are what most often overflow the screen.
4. Buttons should be at least 44 pixels tall and have space between them.
5. If the theme doesn't adapt, replacing it is better than patching it.

**Check:** no page should move sideways when you swipe.

# domain_expiry
**Why it matters.** If the domain expires, the website and email go down together, and someone else can register it.

1. Go to the provider where the domain was bought and renew it today. Several years is better.
2. Turn on auto-renewal and check that the card hasn't expired.
3. Confirm the domain's contact email is one somebody reads.
4. If it has already expired, renew as soon as possible: after a few weeks recovery costs more, and then it becomes available to anyone.

**Check:** at <https://lookup.icann.org>

# php_eol env_php
**Why it matters.** That version of PHP no longer gets security fixes. Newer ones are also faster.

1. Make a backup.
2. Update WordPress, the theme and the plugins before changing PHP.
3. On a copy of the site, try PHP 8.2 or 8.3 (in cPanel: **MultiPHP Manager** or **Select PHP Version**).
4. Go through the site and the dashboard. If something fails, the error log says which plugin it is.
5. Change the version on the live site. You can go back in one click.

**Check:** **Tools → Site Health → Info → Server**.

# http_protocol
**Why it matters.** HTTP/2 and HTTP/3 download many files at once over a single connection. It is most noticeable on phones.

1. HTTPS is required. With that, most hostings turn it on by themselves.
2. With Cloudflare it's on by default. HTTP/3 is in **Speed → Settings**.
3. Otherwise, ask the hosting: it is a server change.

**Check:** in the browser, **Network** tab, the **Protocol** column should say `h2` or `h3`.

# cdn
**Why it matters.** A CDN keeps copies of your files in many countries, so each visitor gets them from nearby. If all your customers are in the same city as the server, you'll barely notice.

1. Cloudflare has a free plan. You activate it by changing the domain's name servers.
2. Before switching, copy every DNS record, especially email ones (MX).
3. Use the **Full (strict)** SSL mode.
4. Don't cache the dashboard, cart or checkout.

**Check:** responses should include the `cf-ray` header or your CDN's.

# analytics tag_manager
**Why it matters.** Without measurement you don't know where customers come from or which page makes them leave.

1. Create a Google Analytics 4 property and copy the `G-…` ID.
2. Install it with Site Kit by Google or Google Tag Manager. Use only one method: with two, visits are counted twice.
3. Mark what matters as conversions: form submission, WhatsApp click, purchase.
4. Load tracking after the visitor accepts cookies, if your country requires it.

**Check:** open the site and look at Analytics, **Reports → Realtime**.

# forms
**Why it matters.** If there is no easy way to write, an interested visitor goes to the competition.

1. Add a short form: name, email or phone, and message. Every extra field reduces submissions.
2. Send through a real SMTP (WP Mail SMTP plugin). WordPress's default email often ends up in spam.
3. Add spam protection: Turnstile, reCAPTCHA or a honeypot field.
4. Show a clear message after sending and keep a copy of every contact.

**Check:** send a test and make sure the email arrives.

# cookies_legal
**Why it matters.** If you collect data or use analytics, the law requires you to explain it. In Europe it's the GDPR; many countries have their own.

1. Publish a privacy policy and link it in the footer and next to every form. WordPress includes a draft in **Settings → Privacy**.
2. If you use analytics or advertising, show a notice that makes accepting and rejecting equally easy (Complianz or CookieYes).
3. Make tracking scripts wait for the answer.
4. For a store, add terms of sale and returns.

For a specific case, ask a lawyer.

**Check:** in a private window, reject cookies and make sure Analytics doesn't load.

# mixed_content
**Why it matters.** The page is secure but loads unencrypted files. The browser blocks them or removes the padlock.

1. With the Better Search Replace plugin, change `http://yourdomain.com` to `https://yourdomain.com` across the database. Make a backup and do a dry run first.
2. In Elementor: **Tools → Replace URL**, then **Regenerate CSS**.
3. If the file is from another site, use its `https://` version or host a copy.
4. Clear the cache.

**Check:** the browser console should show no "Mixed Content" warnings.

# broken_resources
**Why it matters.** These are files the page asks for that don't exist. They can break the design or a feature, and they always slow the page down.

1. Look at the list in the report: the address usually tells you which plugin or theme it is.
2. If it is a cache file, clear the cache and generate it again.
3. If it is from Elementor, use **Tools → Regenerate Files & Data**.
4. If it is a deleted image, upload it again or remove it from the page.
5. If it is from a plugin that is gone, look for leftover code in the theme.

**Check:** in the browser, **Network** tab, filter by status 404. It should be empty.

# url_resolution
**Why it matters.** The site should open at a single address. If it answers with and without `www`, Google sees it twice.

1. Decide whether you want `www`, and set it the same in both fields of **Settings → General**.
2. WordPress only redirects if both versions point to the same site. Check that both exist in the DNS and the certificate.
3. If it doesn't redirect, in `.htaccess` (example that removes `www`):

```apache
RewriteEngine On
RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]
RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L]
```

**Check:** open all four forms (`http`, `https`, with and without `www`). They should all end at the same one.

# custom_404
**Why it matters.** When a page doesn't exist, the server must say so with a 404 code. If it answers "all good", Google stores empty pages.

1. Check whether a plugin redirects every error to the home page and turn that off. Only redirect pages that moved.
2. Make a useful 404 page: a clear message, the search box and links to the main pages. In Elementor Pro: **Templates → Theme Builder → Error 404**.
3. For old addresses that get visits, create a 301 redirect to the equivalent page (Redirection plugin).

**Check:** open `/a-made-up-page`. The **Network** tab should say 404.

# html_errors
**Why it matters.** Badly closed code can look fine in one browser and broken in another, and it confuses screen readers.

1. Run the page through <https://validator.w3.org> and fix the errors first, not the warnings.
2. Two elements with the same `id`: change one. It usually happens when duplicating sections in the page builder.
3. Unclosed tags: check "Custom HTML" blocks and code pasted from other services.
4. Repeated titles or descriptions: there are two SEO plugins, or the theme adds its own.

**Check:** validate the page again.

# doctype
**Why it matters.** Without this line, the browser draws the page with twenty-year-old rules and the design falls apart.

1. The first line of `header.php` must be `<!DOCTYPE html>`, with nothing before it.
2. If it's already there, something writes before it: blank lines in `functions.php`, a PHP notice or a plugin.

**Check:** in the source code, the first line should be `<!DOCTYPE html>`.

# charset
**Why it matters.** If it isn't declared, accented letters can show up as strange symbols.

1. The `<head>` should include `<meta charset="UTF-8">` among its first lines. In WordPress:

```php
<meta charset="<?php bloginfo('charset'); ?>">
```

2. If the tag is there and accents still look wrong, the problem is in the database, usually after a migration. It has to be converted to `utf8mb4`, with a backup made first.

**Check:** look at a page with accented letters.

# meta_refresh
**Why it matters.** It is a redirect made from the page, not the server. It is slower, breaks the Back button and passes less value to the new page.

1. Look for `http-equiv="refresh"` in the theme, in HTML blocks and in old redirect plugins.
2. Replace it with a 301 redirect, with the Redirection plugin or in `.htaccess`:

```apache
Redirect 301 /old-page/ https://yourdomain.com/new-page/
```

**Check:** the old address should answer 301 in the **Network** tab.

# frames
**Why it matters.** Content inside a frame belongs to another page: Google doesn't count it as yours, and on phones it often overflows the screen.

1. For videos and maps it's fine. Add `loading="lazy"` and a `title`.
2. Old `<frameset>` pages have to be rebuilt as normal pages.
3. If the frame brings in an important external tool, see whether it offers a plugin or an API.

**Check:** on a phone, the frame should fit the screen.

# db_size db_revisions db_transients db_orphaned_meta
**Why it matters.** A database full of leftovers makes backups heavier and can slow down the dashboard. It rarely affects visitors.

1. Back up the database.
2. Clean revisions, auto-drafts, trash and expired transients with WP-Optimize or Advanced Database Cleaner.
3. Limit revisions in `wp-config.php`: `define('WP_POST_REVISIONS', 5);`
4. Look at the largest tables: they are usually logs from a security, statistics or email plugin. Adjust how many days it keeps.
5. Only delete tables from plugins you no longer use if you are sure which plugin they belong to.

**Check:** the size is in **Tools → Site Health → Info → Database**.

# db_autoload
**Why it matters.** These are settings WordPress loads on every visit. If they are heavy, the whole site is slower, including the dashboard.

1. Back up the database.
2. See which ones weigh the most (phpMyAdmin, with your table prefix):

```sql
SELECT option_name, ROUND(LENGTH(option_value)/1024) AS kb
FROM wp_options
WHERE autoload IN ('yes','on','auto','auto-on')
ORDER BY LENGTH(option_value) DESC LIMIT 20;
```

3. If they belong to a plugin you no longer use, delete them.
4. If they belong to an active one, keep them but without loading them every time: the Advanced Database Cleaner plugin can change that.

**Check:** the total should be below 800 KB.

# db_engine
**Why it matters.** MyISAM locks the whole table when writing and is easily damaged if the server shuts down. InnoDB isn't.

1. Back up the database.
2. In phpMyAdmin, convert each table on the list:

```sql
ALTER TABLE wp_example ENGINE = InnoDB;
```

3. Do it at a quiet hour if the table is large.

**Check:** in phpMyAdmin, the **Type** column should say InnoDB for all of them.

# cron_status
**Why it matters.** WordPress runs scheduled tasks (backups, emails, posts) only when someone visits the site. With few visits they fall behind.

1. Turn off the visit-based system in `wp-config.php`: `define('DISABLE_WP_CRON', true);`
2. Create a task in the hosting panel (**Cron Jobs**), every 5 or 10 minutes:

```text
*/10 * * * * curl -s "https://yourdomain.com/wp-cron.php?doing_wp_cron" > /dev/null
```

3. With the WP Crontrol plugin, check for stuck tasks or tasks from plugins you already deleted.

**Check:** **Tools → Site Health** should not warn about late tasks.

# media_library
**Why it matters.** A very large library makes hosting and backups more expensive.

1. Shrink images on upload: 2000 pixels wide is plenty for a website (Imagify, ShortPixel or EWWW do it automatically).
2. Convert existing ones to WebP.
3. Upload videos to YouTube or Vimeo, not to the hosting.
4. Media Cleaner can find unused files. Make a backup first: it sometimes gets it wrong with page builders.

**Check:** the size of `wp-content/uploads` in the file manager.

# env_database
**Why it matters.** Old versions of MySQL or MariaDB no longer get fixes and are slower.

1. Ask the hosting for the new version: MySQL 8.0 or later, or MariaDB 10.6 or later. It can't be changed from WordPress.
2. First, make a full backup of the database.
3. If the hosting doesn't offer it, it is a good time to change providers.

**Check:** **Tools → Site Health → Info → Database**.

# env_upload
**Why it matters.** With very low limits you can't upload large images, themes or plugins, and some processes stop halfway.

1. In the hosting panel, open the PHP options and set: `upload_max_filesize = 64M`, `post_max_size = 64M`, `memory_limit = 256M` and `max_execution_time = 120`.
2. `post_max_size` must be equal to or greater than `upload_max_filesize`.
3. If there is no panel, try a `.user.ini` file in the root with those same lines.

**Check:** **Media → Add New** shows the maximum size allowed.

# file_editing
**Why it matters.** If someone gets into an administrator account, the dashboard editor lets them write code on the server.

1. Turn it off in `wp-config.php`:

```php
define('DISALLOW_FILE_EDIT', true);
```

2. From now on, edit files over FTP or from the hosting panel.

**Check:** the file editor should no longer appear in **Appearance** and **Plugins**.

# core_auto_updates plugins_auto_update
**Why it matters.** Security patches are urgent: only hours may pass between their release and the first attacks.

1. Keep WordPress minor updates on; they are only fixes. Remove `AUTOMATIC_UPDATER_DISABLED` from `wp-config.php` if it is there.
2. Turn them on for simple plugins: **Plugins → Enable auto-updates**.
3. For the store, page builder and heavily customized plugins, update by hand with a backup.
4. To do it safely you need a daily backup and someone looking at the site.

**Check:** **Dashboard → Updates** says what updates by itself.

# object_cache
**Why it matters.** It keeps repeated queries in memory. It helps a lot on stores and sites with users, and little on a site with few pages.

1. See whether the hosting offers Redis or Memcached and turn it on in its panel.
2. Install the Redis Object Cache plugin and press **Enable Object Cache** (LiteSpeed Cache already has it in **Cache → Object**).
3. If several sites share the server, give each one its own prefix: `define('WP_REDIS_PREFIX', 'mysite');`
4. If something looks outdated, flush it from the same plugin.

**Check:** the plugin should say "Connected" and show hits.

# opcache
**Why it matters.** It keeps PHP code ready so it isn't read on every visit. It usually halves the server's time.

1. Turn it on in the hosting panel: PHP options, **opcache** extension.
2. If you manage the server, in `php.ini`: `opcache.enable=1`, `opcache.memory_consumption=128` and `opcache.max_accelerated_files=10000`.

**Check:** in **Site Health → Info → Server**.

# image_editor
**Why it matters.** Without an image library, WordPress doesn't create thumbnails and loads the original photo everywhere.

1. Turn on **imagick** or **gd** in the hosting's PHP extensions. Imagick gives better quality.
2. Rebuild the thumbnails with the Regenerate Thumbnails plugin.

**Check:** upload an image and see that several sizes appear.

# permalinks
**Why it matters.** Addresses like `/?p=123` say nothing to Google or to people.

1. In **Settings → Permalinks**, choose **Post name**.
2. If the site already gets visits, set up redirects from the old addresses with the Redirection plugin.
3. If pages return 404 after the change, check that `mod_rewrite` is on and that `.htaccess` is writable.

**Check:** open several pages and posts from the menu.

# plugins_inactive themes_inactive plugin_overload
**Why it matters.** A deactivated plugin is still on the server, and its holes can still be attacked. And every active plugin adds work and risk.

1. Delete deactivated plugins you won't use.
2. Keep the active theme, its parent if it is a child theme, and one from WordPress (such as Twenty Twenty-Five) for testing. Delete the rest.
3. Look for plugins that do the same thing: two for cache, two for SEO, two for forms.
4. What matters is what each one does, not how many there are. Query Monitor shows which ones are heavy.

**Check:** the **Inactive** tab in **Plugins** should be empty.

# users_roles
**Why it matters.** An administrator can do anything. Every extra account is another password someone can steal.

1. Review **Users → Administrator**. Delete accounts of people who no longer work on the site and assign their content to someone else.
2. Lower the role of anyone who doesn't need that much: **Editor** for content, **Shop manager** for orders.
3. One account per person. Never share one.
4. Two-factor authentication for every administrator.

**Check:** you should recognize every person on the list.

# app_passwords
**Why it matters.** They let other applications in without two-factor authentication. They are useful, but you need to know which ones exist.

1. In **Users → Profile → Application Passwords**, revoke those you don't recognize or that haven't been used for months.
2. Create one for each service, with a clear name.
3. If you don't use any, turn them off: `add_filter('wp_is_application_passwords_available', '__return_false');`

**Check:** the **Last Used** column of each one.
