=== Emblem Studio Lite ===
Contributors: emblemstudio
Tags: lead capture, popup, opt-in form, newsletter, lead generation
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.4.25
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Opt-in forms and popups you design in your own HTML and CSS. Leads are saved on your site and can go straight to FunnelKit Automations.

== Description ==

Build opt-in forms and click popups with your own HTML and CSS. Place them with a shortcode, save signups in WordPress, and see views and signups per form.

= What you get in Lite =

* **Inline opt-in forms.** Put a form anywhere with a shortcode.
* **Click popups.** Open a form in a popup when a visitor clicks a link or button.
* **Your own HTML and CSS.** Each form renders inside a Shadow DOM, so your theme cannot restyle it and its styles cannot leak into your theme.
* **Leads saved on your site first.** Every signup is stored in your WordPress database. You can export it as a CSV file at any time.
* **FunnelKit Automations.** When FunnelKit Automations is active on the same site, new leads are added to it as contacts, with your tags and lists.
* **Bot filtering.** Known crawlers, AI scrapers and headless browsers are not counted as visitors, and spam signups are caught by a hidden field.
* **Views and signups per form.** See how often each form was shown and how many people signed up.
* **Standalone loading.** On an unconnected site, the plugin loads its public form scripts and styles on pages where a form is present.

= Connect an Emblem Studio account (optional) =

Lite works on its own. The plugin is optional for Emblem Studio beta users and recommended when you want to integrate the service with WordPress. If you connect a site to an Emblem Studio account, the service provides features such as:

* Popups, ribbons and slide-ins that open on their own, after a delay, on scroll or when a visitor is about to leave.
* Targeting rules for which pages, devices and visitors see each form.
* A/B tests, detailed reports and a full revision history.
* A visual editor for your own code, and AI help to design and refine forms.

= What changes when you connect =

* Your forms, leads and stats are copied to your Emblem Studio account. From then on, you manage them there.
* The Emblem Studio screens in your WordPress admin show your dashboard from emblemstudio.ai, so you never leave WordPress.
* Your site keeps its own copy of your forms, leads and stats, kept in step with your account.
* Your site's administrators and editors can work on your forms with their own WordPress login. Nobody has to share the account's password, and you do not need to invite them to the account.
* Editors can build and change forms, but they cannot see leads or survey answers, or change settings. Those stay with administrators.
* If you disconnect, the plugin goes back to working on its own. Your forms, leads and stats are copied back to your site first.

Connecting is never required. You can disconnect at any time from the plugin's settings.

== Installation ==

1. In your WordPress admin, go to Plugins, then Add New, and search for "Emblem Studio Lite".
2. Install and activate the plugin.
3. Open Emblem Studio in the admin menu and create your first form.
4. Copy the form's shortcode into any page, post or widget.

To connect an Emblem Studio account, open Emblem Studio and choose Connect. You will be asked to sign in or create an account at emblemstudio.ai.

== Frequently Asked Questions ==

= Do I need to know HTML and CSS? =

It helps. Emblem Studio is made for people who want full control over how their forms look. If you do not write code, you can ask your own AI tool to write the HTML and CSS, then paste it in.

= Where are my leads stored? =

In your WordPress database. Lite does not send leads anywhere unless you connect an Emblem Studio account, or FunnelKit Automations is active on the same site.

= Do I need an Emblem Studio account? =

No. Lite works without an account. An account is only needed for the connected features listed above.

= Will my theme change how my forms look? =

No. Each form renders inside a Shadow DOM, which keeps your theme's styles out and the form's styles in.

= How is the dashboard shown inside WordPress when I connect? =

The Emblem Studio admin screens show your dashboard from emblemstudio.ai in a frame. This lets your site's administrators and editors work on your forms with their own WordPress login, so nobody has to share a password for the account.

The frame is protected in four ways:

* Only your site's administrators and editors see it. Editors never see leads or settings.
* Your site's secret connection key never reaches the browser. WordPress asks emblemstudio.ai for a short-lived pass in the background, and that pass works for your site only.
* emblemstudio.ai can only be shown in a frame on sites that have connected to it. Any other site is refused.
* Your browser keeps the frame and your WordPress admin apart, so the dashboard cannot read your WordPress admin pages or use your WordPress login.

If your site is not connected, no frame is shown and nothing is loaded from emblemstudio.ai.

= Can I show a form only after cookie consent? =

In the WordPress admin, open Emblem Studio Lite, then Privacy & Cookies. After connecting, the menu uses your connected edition name. The "Show a form after cookie consent" section walks you through using an opt-in Complianz banner to show an inline form or click-popup button after the visitor accepts the placement's category. For visitor identifiers and campaign information, see the separate "Consent for statistics" section on that page.

= What does it store about my visitors? =

* For each form, it counts views, clicks and signups, with the page and browser information (the user agent). On a standalone site these counts do not store ordinary visitors' IP addresses. Rate-limit logs can retain a shortened IP address.
* On an unconnected site, a cookie called esf_visitor (a random number, kept for about 30 days) distinguishes new visitors from returning ones after a compatible consent banner grants statistics permission. With permission absent, refused or withdrawn, the form still counts toward totals without a visitor ID.
* With statistics permission on an unconnected site, browser session storage can keep the campaign tags, referrer site and first page until the tab closes. That information can accompany a form submission. The name of an advertising click marker may be recorded. Its value is discarded.
* A signup stores what the visitor entered in the form, the page and the time.
* Spam bots caught by the hidden field are stored with their IP address, so you can inspect them.

The plugin adds suggested text for your privacy policy under Settings, then Privacy.

== Screenshots ==

1. A landing page with an opt-in form written in plain HTML and CSS. Your theme cannot restyle it.
2. A click popup that books a free trial class, with a time picker and a consent checkbox.
3. A short quiz that moves to the next question as soon as you answer, with no script.
4. Every form with its views, signups and conversion rates.
5. The form editor: your HTML and CSS, with a live preview at any screen width.
6. Every lead is saved on your site, and you can export it as a CSV file.

== External services ==

Lite starts contacting the Emblem Studio service when an administrator opens the sign-in flow to connect the site. Forms you author can also reference external fonts or images, which visitors' browsers may request when displaying the forms.

When you connect, the plugin uses the Emblem Studio service at https://emblemstudio.ai. It is used to store, show and report on your forms from your Emblem Studio account.

What is sent, and when:

* **When you connect:** your site's address, name and time zone, and a one-time sign-in code, so the account can recognise your site. The initial import can copy existing forms, leads and statistics into the account.
* **When you disconnect:** your site requests a final copy of forms, leads and statistics and uses its site ID and connection token to close the connection. Copies already held in the service remain in the account.
* **When you open Emblem Studio in your WordPress admin:** your WordPress user ID, username, display name and roles, so the Emblem Studio dashboard can be shown inside your admin with the right permissions. The dashboard is then loaded from https://emblemstudio.ai in a frame on the Emblem Studio admin screens, for administrators and editors only.
* **When forms, settings, views, signups or leads change, and on a schedule while connected:** your forms (their HTML, CSS and settings), the views, clicks and signups your site counted, and the leads your forms collect (the fields your visitors filled in, the page they signed up on, and the time). Events can carry the random number from the esf_visitor cookie when a visitor ID is available. Events counted without an ID contribute to totals without identifying a returning browser. When a lead is deleted or erased on your site, the deletion is sent too.
* **When your site has folded older days into daily totals:** the totals for those days, per form and split by A/B version and device type. Where visitor IDs were available, totals can include hashed visitor identifiers.
* **On your site's public pages, while connected and at least one form or popup is switched on:** visitors' browsers load the Emblem Studio script from https://emblemstudio.ai/embed/embed.js, which shows your forms and sends views and signups to the service. The script receives the page address and the details a visitor types into a form. With each counted view, the service keeps a shortened IP address with the last part removed. Once your site has heard from the service that nothing is switched on, no script is loaded. Until it has heard (for example, just after you connect, or while the service cannot be reached), the script loads, so live forms keep showing.
* **When FunnelKit Automations is active and the service cannot reach your site directly:** your site fetches waiting leads from the service every two minutes and adds them to FunnelKit.
* **When WooCommerce is active and one of your forms uses shop features:** the prices and coupons that form shows, orders that followed a form (date, currency, total, refunds, status and a one-way reference), and recent orders (product names and links, the time paid, and a one-way reference). Customer names, emails and order numbers are never sent.

Emblem Studio terms of service: https://emblemstudio.ai/legal/terms
Emblem Studio privacy policy: https://emblemstudio.ai/legal/privacy

== Source code ==

The plugin's PHP, JavaScript and CSS are included as readable source. The [public source for this version](https://github.com/emblemstudio-ai/emblem-studio-lite/tree/source-1.4.25) includes build tools and instructions. See THIRD-PARTY-NOTICES.txt for the fonts and the cloud IP range data.

== Changelog ==

= 1.4.25 =

* First release on WordPress.org.
