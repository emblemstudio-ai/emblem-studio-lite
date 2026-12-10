<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.
$es_is_lite = Emblem_Studio_Caps::edition() === 'lite';
?>
<div class="wrap emblem-studio-wrap">
	<div class="es-page-header">
		<div class="es-page-header-main">
			<span class="es-eyebrow"><span class="es-eyebrow-dot" aria-hidden="true"></span><?php esc_html_e( 'Privacy', 'emblem-studio-lite' ); ?></span>
			<h1 class="es-page-title"><?php esc_html_e( 'Privacy & Cookies', 'emblem-studio-lite' ); ?></h1>
			<p class="es-page-subtitle"><?php
			if ( $es_is_lite ) {
				esc_html_e( 'Choose when a form appears and when Emblem Studio can recognise a returning browser.', 'emblem-studio-lite' );
			} else {
				esc_html_e( 'One cookie worth mentioning in your cookie banner — here\'s exactly what to say.', 'emblem-studio-lite' );
			}
			?></p>
		</div>
	</div>
	<hr class="es-horizon" aria-hidden="true">

	<?php if ( $es_is_lite ) : ?>
		<h2 id="es-consent-display"><?php esc_html_e( 'Show a form after cookie consent', 'emblem-studio-lite' ); ?></h2>
		<p><?php esc_html_e( 'Use a Complianz Consent Area around an inline form or a click-popup button that you place on a WordPress page. The banner controls that placement. Forms outside the Consent Area can still work before visitors choose.', 'emblem-studio-lite' ); ?></p>
		<ol>
			<li><?php esc_html_e( 'In WordPress, install and activate Complianz and WP Consent API. In the Complianz Wizard, finish and enable an opt-in banner for your site. Keep the cookie blocker enabled. Under Complianz → Consent Banner → General, set Manage consent display options to Show everywhere. Check that the banner offers Accept and Deny.', 'emblem-studio-lite' ); ?></li>
			<li><?php esc_html_e( 'Without an account, open Emblem Studio Lite → Forms & Assets and copy the shortcode from the Shortcode column. With a connected account, open the asset’s Shells tab in the Emblem Studio editor and copy the WordPress shortcode under Inline or Click popup.', 'emblem-studio-lite' ); ?></li>
			<li><?php esc_html_e( 'For a shortcode placement, use a WordPress Shortcode block. Paste the opening line, your form or popup shortcode, then the closing line. This example uses the Marketing category for display. Match the placeholder to the category you use and explain its purpose in your banner.', 'emblem-studio-lite' ); ?>
				<pre><code>[cmplz-consent-area category="marketing" text="<?php esc_html_e( 'Allow marketing cookies to see this form.', 'emblem-studio-lite' ); ?>"]
[emblem-studio asset="123"]
[/cmplz-consent-area]</code></pre>
			</li>
			<li><?php esc_html_e( 'Exclude this page from full-page caching in WordPress and at your host or CDN. Use one consent area per page with this setup. Remove other placements of the same form that visitors could still reach.', 'emblem-studio-lite' ); ?></li>
			<li><?php esc_html_e( 'Open the published page in a private window. Before choosing and after selecting Deny, you should see the placeholder. Reopen Manage consent and select Accept. The page reloads and shows the form or popup button. Reopen Manage consent and select Deny again. After the page reloads, the placeholder should return. Reload once more to confirm that the choice persists.', 'emblem-studio-lite' ); ?></li>
		</ol>
		<p><?php esc_html_e( 'This setup covers placements you add to the page. Connected automatic popups, ribbons and slide-ins place themselves through their own display rules. Gating those by cookie consent would require a separate integration.', 'emblem-studio-lite' ); ?></p>

		<h2 id="es-consent-statistics"><?php esc_html_e( 'Consent for statistics', 'emblem-studio-lite' ); ?></h2>
		<p><?php esc_html_e( 'Use the opt-in banner’s Statistics category with WP Consent API. In the Complianz Wizard, open Consent → Statistics. If Emblem Studio is your only statistics tool, choose “Yes, but not with any of the above services”. If Statistics configuration asks whether to request consent for statistics, choose Yes. Check that the banner offers Statistics.', 'emblem-studio-lite' ); ?></p>
		<p><?php esc_html_e( 'On a test form outside the Consent Area, check that the form stays available after Deny and that the browser has no esf_visitor cookie. Accept Statistics, reload the page and submit a test entry or use a tracked link in the form. Look for esf_visitor in your browser’s cookie inspector. Withdraw Statistics in Manage consent and repeat the check after reloading.', 'emblem-studio-lite' ); ?></p>
		<p><?php esc_html_e( 'Without an account, WordPress counts activity locally. With an account, the connected script sends activity to Emblem Studio. Activity without Statistics permission can still count toward totals without a persistent browser ID. Choosing a display category for a placement is a separate choice from allowing the Statistics category.', 'emblem-studio-lite' ); ?></p>
	<?php endif; ?>

	<h2><?php esc_html_e( 'The cookie in question', 'emblem-studio-lite' ); ?></h2>
	<p>
		<?php esc_html_e( 'The esf_visitor cookie is a random identifier used to distinguish new visitors from returning ones. When the site is connected to an Emblem Studio account, the account can receive the identifier with statistics.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( '"Already subscribed" memory and our spam trap only start after a visitor has already acted (submitting a form), so neither needs mentioning.', 'emblem-studio-lite' ); ?>
	</p>
	<?php if ( ! $es_is_lite ) : ?><p>
		<?php esc_html_e( 'One exception: if you\'re running an A/B test on a form, we also set a cookie (esf_ab_<form id>) on page load — same timing as esf_visitor above — to keep a visitor seeing the same version. Worth listing alongside it in your cookie policy if you use A/B testing.', 'emblem-studio-lite' ); ?>
	</p><?php endif; ?>
	<p>
		<?php esc_html_e( 'Not a cookie, but worth listing too: es_src. It is kept in the browser\'s session storage, for this tab only, and is gone when the tab closes. It notes where the visit came from: the kind of source (ad, email, social, search, AI assistant, other site, tagged link, direct), the link\'s campaign tags, the referring site and the first page. It decides which popups show, and it is saved with a sign-up. It holds the name of an ad click marker (such as gclid), never its value.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( 'It\'s your site and your banner, so the call is yours. We just make sure our code follows whatever your visitors decide.', 'emblem-studio-lite' ); ?>
	</p>

	<h2><?php esc_html_e( 'Already have a cookie banner?', 'emblem-studio-lite' ); ?></h2>
	<p>
		<?php esc_html_e( 'Paste this into whichever category covers analytics or performance:', 'emblem-studio-lite' ); ?>
	</p>
	<?php
	$es_copybox = static function ( string $text ): void {
		?>
		<button type="button" class="es-copybox es-copy" data-es-copy="<?php echo esc_attr( $text ); ?>" title="<?php esc_attr_e( 'Click to copy', 'emblem-studio-lite' ); ?>">
			<code class="es-copybox-text"><?php echo esc_html( $text ); ?></code>
			<span class="es-copybox-btn"><?php esc_html_e( 'Copy', 'emblem-studio-lite' ); ?></span>
		</button>
		<?php
	};
	$es_copybox( __( 'esf_visitor — an anonymous, first-party cookie (about 30 days) that lets us count unique visitors and tell new visitors from returning ones. It holds no name, email or IP address.', 'emblem-studio-lite' ) );
	$es_copybox( __( 'es_src — session storage for this tab only, gone when the tab closes. Notes where the visit came from (campaign tags, the referring site, the first page) to choose which forms show and to keep with a sign-up. Never an ad click ID\'s value.', 'emblem-studio-lite' ) );
	?>
	<?php if ( ! $es_is_lite ) : ?><p>
		<?php esc_html_e( 'Most WordPress banners already speak a shared standard (the WP Consent API) — if yours does, this is handled automatically, nothing else to do.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( 'If not, paste this one line into your banner\'s "on accept" script instead:', 'emblem-studio-lite' ); ?>
	</p>
	<?php $es_copybox( 'EmblemStudio.setAnalyticsConsent(true);' ); ?>
	<p><?php esc_html_e( 'In your banner’s withdrawal callback, use this line to withdraw statistics permission:', 'emblem-studio-lite' ); ?></p>
	<?php $es_copybox( 'EmblemStudio.setAnalyticsConsent(false);' ); ?>
	<?php endif; ?>

	<h2><?php esc_html_e( 'What is kept, and what leaves your site', 'emblem-studio-lite' ); ?></h2>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'Statistics can include a visitor identifier when one is available, and the browser type to distinguish phones from computers. They keep no IP address for real visitors on the standalone site.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'A sign-up keeps the email address and the answers given in the form.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'Blocked bot visits and blocked spam sign-ups keep the full IP address, so you can check them. They are deleted after 90 days.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'When someone sends too many sign-ups too fast, a shortened IP address (the last part removed) is written to the error log. The log is cleared after 30 days.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'If this site is connected to an Emblem Studio account, your stats and sign-ups are copied there and kept in sync, including everything above. While any form or popup is switched on, your pages load the Emblem Studio script, and the service keeps a shortened IP address (the last part removed) with each counted view.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'While connected, opening Emblem Studio here also sends your WordPress user name, display name and role, so the dashboard knows who you are. It sends the names of the user roles on this site too, for display rules.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'If you send sign-ups to FunnelKit or a webhook, they go wherever you pointed them.', 'emblem-studio-lite' ); ?></li>
	</ul>

	<h2><?php esc_html_e( 'No banner yet?', 'emblem-studio-lite' ); ?></h2>
	<p>
		<?php
		if ( Emblem_Studio_Caps::edition() === 'lite' && ( ! class_exists( 'Emblem_Studio_SaaS_Connector' ) || ! Emblem_Studio_SaaS_Connector::is_connected() ) ) {
			esc_html_e( 'On a standalone Lite site, statistics totals are available without a banner. A banner that grants statistics permission is required for visitor identifiers and campaign attribution.', 'emblem-studio-lite' );
		} else {
			esc_html_e( 'Use a consent banner to let visitors choose their statistics preferences.', 'emblem-studio-lite' );
		}
		?>
	</p>
</div>
