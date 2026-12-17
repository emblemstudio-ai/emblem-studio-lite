<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.
?>
<div class="wrap emblem-studio-wrap">
	<div class="es-page-header">
		<div class="es-page-header-main">
			<span class="es-eyebrow"><span class="es-eyebrow-dot" aria-hidden="true"></span><?php esc_html_e( 'Privacy', 'emblem-studio-lite' ); ?></span>
			<h1 class="es-page-title"><?php esc_html_e( 'Privacy & Cookies', 'emblem-studio-lite' ); ?></h1>
			<p class="es-page-subtitle"><?php esc_html_e( 'One cookie worth mentioning in your cookie banner — here\'s exactly what to say.', 'emblem-studio-lite' ); ?></p>
		</div>
	</div>
	<hr class="es-horizon" aria-hidden="true">

	<?php
	if ( ! class_exists( 'Emblem_Studio_SaaS_Connector' ) || ! Emblem_Studio_SaaS_Connector::is_connected() ) {
		Emblem_Studio_Consent_Check::render_panel();
	}
	?>

	<h2><?php esc_html_e( 'The cookie in question', 'emblem-studio-lite' ); ?></h2>
	<p>
		<?php esc_html_e( 'Your forms and popups set one cookie worth mentioning: esf_visitor. It\'s a random, anonymous id — no name, no email, no IP — that just tells your stats a new visitor from a returning one. It is set only after a visitor accepts statistics in your cookie banner. It stays on your site, unless the site is connected to an Emblem Studio account: then it goes there with your stats (see below).', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( '"Already subscribed" memory and our spam trap only start after a visitor has already acted (submitting a form), so neither needs mentioning.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( 'One exception: if you\'re running an A/B test on a form, we also set a cookie (esf_ab_<form id>) on page load, before any choice, to keep a visitor seeing the same version. Worth listing alongside it in your cookie policy if you use A/B testing.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( 'Not a cookie, but worth listing too: es_src. It is kept in the browser\'s session storage, for this tab only, and is gone when the tab closes. It notes where the visit came from: the kind of source (ad, email, social, search, AI assistant, other site, tagged link, direct), the link\'s campaign tags, the referring site and the first page. It is kept only after a visitor accepts; until then it is used on the current page and then forgotten. It decides which popups show, and it is saved with a sign-up. It holds the name of an ad click marker (such as gclid), never its value.', 'emblem-studio-lite' ); ?>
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
	<p>
		<?php esc_html_e( 'Most WordPress banners already speak a shared standard (the WP Consent API). If yours does, or if you use GDPR Cookie Compliance, this is handled automatically, nothing else to do.', 'emblem-studio-lite' ); ?>
	</p>
	<p>
		<?php esc_html_e( 'If not, paste this one line into your banner\'s "on accept" script instead:', 'emblem-studio-lite' ); ?>
	</p>
	<?php $es_copybox( 'EmblemStudio.setAnalyticsConsent(true);' ); ?>
	<p>
		<?php esc_html_e( 'And this one where the banner runs a script for someone who says no or changes their mind:', 'emblem-studio-lite' ); ?>
	</p>
	<?php $es_copybox( 'EmblemStudio.setAnalyticsConsent(false);' ); ?>

	<h2><?php esc_html_e( 'What is kept, and what leaves your site', 'emblem-studio-lite' ); ?></h2>
	<ul class="ul-disc">
		<li><?php esc_html_e( 'Stats keep the visitor id above and the browser name (the user agent), to tell phones from computers. They keep no IP address for real visitors.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'A sign-up keeps the email address and the answers given in the form.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'Blocked bot visits and blocked spam sign-ups keep the full IP address, so you can check them. They are deleted after 90 days.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'When someone sends too many sign-ups too fast, a shortened IP address (the last part removed) is written to the error log. The log is cleared after 30 days.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'If this site is connected to an Emblem Studio account, your stats and sign-ups are copied there and kept in sync, including everything above. While any form or popup is switched on, your pages load the Emblem Studio script, and the service keeps a shortened IP address (the last part removed) with each counted view.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'While connected, opening Emblem Studio here also sends your WordPress user name, display name and role, so the dashboard knows who you are. It sends the names of the user roles on this site too, for display rules.', 'emblem-studio-lite' ); ?></li>
		<li><?php esc_html_e( 'If you send sign-ups to FunnelKit or a webhook, they go wherever you pointed them.', 'emblem-studio-lite' ); ?></li>
	</ul>

	<h2><?php esc_html_e( 'No banner yet?', 'emblem-studio-lite' ); ?></h2>
	<p>
		<?php esc_html_e( 'Then visitors are not counted, because nobody can say yes. Views and sign-ups are still counted. To count visitors, add a cookie banner that asks about statistics.', 'emblem-studio-lite' ); ?>
	</p>
</div>
