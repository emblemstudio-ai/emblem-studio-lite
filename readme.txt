=== Emblem Studio Lite ===
Contributors: emblemstudio
Tags: lead capture, popup, opt-in form, newsletter, lead generation
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.4.42-beta
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Design your own opt-in forms and popups. Save leads on your site and send them to FunnelKit Automations, Klaviyo or a webhook.

== Description ==

Emblem Studio Lite helps you turn visitors into subscribers with opt-in forms and popups that look exactly like the rest of your site.

Everyone gives you a builder. We give you control.

You write the form in plain HTML and CSS, by hand or with help from your own AI tool. Emblem Studio handles the rest: placing it on the page, keeping your theme's styles away from it, saving each signup, and counting how it performs.

= What you get in Lite =

* **Inline opt-in forms.** Put a form anywhere with a shortcode.
* **Click popups.** Open a form in a popup when a visitor clicks a link or button.
* **Your own HTML and CSS.** Each form renders inside a Shadow DOM, so your theme cannot restyle it and its styles cannot leak into your theme.
* **Leads saved on your site first.** Every signup is stored in your WordPress database. You can export it as a CSV file at any time.
* **FunnelKit Automations.** When FunnelKit Automations is active on the same site, new leads are added to it as contacts, with your tags and lists.
* **Klaviyo.** Paste a Klaviyo private API key, and each form can add new leads to the Klaviyo lists you pick, with their consent.
* **One webhook per form.** Send each signup to an address of your choice, signed with a secret if you want.
* **Bot filtering.** Known crawlers, AI scrapers and headless browsers are not counted as visitors, and spam signups are caught by a hidden field.
* **Views and signups per form.** See how often each form was shown and how many people signed up.
* **Nothing loads where nothing shows.** Pages without a form do not load the plugin's scripts or styles.

= Connect a free Emblem Studio account (optional) =

Lite works on its own. If you want more, you can connect your site to a free Emblem Studio account at emblemstudio.ai. Connecting adds:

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

To connect a free Emblem Studio account, open Emblem Studio and choose Connect. You will be asked to sign in or create an account at emblemstudio.ai.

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

= What does it store about my visitors? =

* For each form, it counts views, clicks and signups, with the page and the type of browser (such as mobile or desktop). It does not store your visitors' IP addresses.
* A cookie called esf_visitor (a random number, kept for about 30 days) tells new visitors from returning ones. It is set only after a visitor accepts statistics in your cookie banner. Banners that support the WP Consent API work on their own, and so does GDPR Cookie Compliance. Without a banner, or when a visitor says no, the cookie is not set and the visit is only counted in anonymous totals.
* A signup stores what the visitor entered in the form, the page and the time.
* Spam bots caught by the hidden field are stored with their IP address, so you can inspect them.

The plugin adds suggested text for your privacy policy under Settings, then Privacy.

= Does it work with caching and speed plugins? =

Yes. The plugin asks common speed plugins not to delay its script, so forms appear as soon as the page loads.

== Screenshots ==

1. A landing page with an opt-in form written in plain HTML and CSS. Your theme cannot restyle it.
2. A click popup that books a free trial class, with a time picker and a consent checkbox.
3. A short quiz that moves to the next question as soon as you answer, with no script.
4. Every form with its views, signups and conversion rates.
5. The form editor: your HTML and CSS, with a live preview at any screen width.
6. Every lead is saved on your site, and you can export it as a CSV file.

== External services ==

Lite does not contact any outside service on its own. It only does so when you turn on one of the services below.

= Klaviyo =

Klaviyo is optional. When an administrator submits a private API key or checks a saved connection, the plugin sends the key to https://a.klaviyo.com to authenticate. It reads account details, lists and available tags, and samples existing profile properties to suggest fields for mapping. These setup requests can happen before delivery is enabled on any form.

When you enable Klaviyo on an asset, eligible signups can be sent in the background. The plugin sends the visitor's email address and mapped answers, which can include their name, phone number or other form fields. It creates or updates a profile and sends a "Form Submitted" event with those mapped answers, the signup time, form and lead IDs, form name, signup page and available visit attribution, such as campaign tags, landing page or referrer. A preview submitted using "Submit for real" sends data too and marks the event as a test.

The asset's email consent setting controls subscription. The plugin can still create a profile, add it to selected lists and send the event without subscribing that person to email marketing. Review any Klaviyo flows that are triggered by list additions or events. Pending signups may be delivered when the matching connection is restored. Deleting a lead in WordPress does not delete the data already sent to Klaviyo.

Klaviyo terms of service: https://www.klaviyo.com/legal/terms-of-service
Klaviyo privacy policy: https://www.klaviyo.com/legal/privacy-notice

= Webhooks =

Lite supports one webhook per asset. If you enable it, the plugin sends each signup to the address you configure. The request includes the visitor's contact details and other submitted fields, the form ID, slug and name, your site's address, the signup time, the referring page and any available visit attribution. It includes a FunnelKit contact ID if one was created. Configured custom headers and an optional signature are sent with the request.

The "Send test" button contacts the same address with sample submission data. The destination is operated by the provider you choose, and that provider's terms and privacy policy apply.

= Emblem Studio service =

Nothing in this section happens until you choose to connect your site to an Emblem Studio account.

When you connect, the plugin uses the Emblem Studio service at https://emblemstudio.ai. It is used to store, show and report on your forms from your Emblem Studio account.

What is sent, and when:

* **When you connect or disconnect:** your site's name and time zone, and a one-time sign-in code, so the account can recognise your site.
* **When you open Emblem Studio in your WordPress admin:** your WordPress user ID, username, display name and roles, so the Emblem Studio dashboard can be shown inside your admin with the right permissions. The dashboard is then loaded from https://emblemstudio.ai in a frame on the Emblem Studio admin screens, for administrators and editors only.
* **When forms, settings, views, signups or leads change, and on a schedule while connected:** your forms (their HTML, CSS and settings), the views, clicks and signups your site counted, and the leads your forms collect (the fields your visitors filled in, the page they signed up on, and the time). Each counted view, click or signup carries the random number from the esf_visitor cookie, so the account can tell new visitors from returning ones. This keeps your site and your account in step. When a lead is deleted or erased on your site, the deletion is sent too.
* **When your site has folded older days into daily totals:** the totals for those days, per form and split by A/B version and device type. They include a one-way scrambled copy of each visitor's random number, which cannot be turned back into the number itself.
* **On your site's public pages, while connected and at least one form or popup is switched on:** visitors' browsers load the Emblem Studio script from https://emblemstudio.ai/embed/embed.js, which shows your forms and sends views and signups to the service. The script receives the page address and the details a visitor types into a form. With each counted view, the service keeps a shortened IP address with the last part removed. Once your site has heard from the service that nothing is switched on, no script is loaded. Until it has heard (for example, just after you connect, or while the service cannot be reached), the script loads, so live forms keep showing.
* **When FunnelKit Automations is active and the service cannot reach your site directly:** your site fetches waiting leads from the service every two minutes and adds them to FunnelKit.
* **When WooCommerce is active and one of your forms uses shop features:** the prices and coupons that form shows, orders that followed a form (date, currency, total, refunds, status and a one-way reference), and recent orders (product names and links, the time paid, and a one-way reference). Customer names, emails and order numbers are never sent.

Emblem Studio terms of service: https://emblemstudio.ai/legal/terms
Emblem Studio privacy policy: https://emblemstudio.ai/legal/privacy

== Source code ==

The minified phone validation script, assets/phone.js, is built from assets/src/phone.js, included in this plugin. THIRD-PARTY-NOTICES.txt lists the dependency version and build commands. The bundle includes libphonenumber-js (MIT) and Google libphonenumber metadata (Apache 2.0). Both license texts are in assets/licenses.

Dependency source: https://github.com/catamphetamine/libphonenumber-js
Phone metadata source: https://github.com/google/libphonenumber

== Changelog ==

= 1.4.42-beta =

* First release on WordPress.org.
