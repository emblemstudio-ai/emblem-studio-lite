<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Emblem_Studio_Consent_Check {

	private const PARAM = 'es-consent-check';

	public static function maybe_enqueue( Emblem_Studio_Shortcode $shortcode ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides whether a public script loads, for an admin.
		if ( isset( $_GET[ self::PARAM ] ) && current_user_can( 'manage_options' ) ) {
			$shortcode->enqueue_assets();
		}
	}

	public static function render_warning(): void {
		if ( Emblem_Studio_Form_Repo::counts_by_filter()['active'] > 0 ) {
			self::render( add_query_arg( self::PARAM, '1', home_url( '/' ) ), true );
		}
	}

	public static function render_panel(): void {
		self::render( Emblem_Studio_Form_Repo::counts_by_filter()['active'] > 0 ? add_query_arg( self::PARAM, '1', home_url( '/' ) ) : null );
	}

	public static function render( ?string $home, bool $quiet = false ): void {
		$privacy = admin_url( 'admin.php?page=emblem-studio-privacy' );
		?>
		<div class="es-consent-check" <?php echo $quiet ? 'hidden' : ''; ?>>
			<?php if ( ! $quiet ) : ?>
				<h2><?php esc_html_e( 'Visitor counting', 'emblem-studio-lite' ); ?></h2>
			<?php endif; ?>
			<?php if ( $home === null ) : ?>
				<p><?php esc_html_e( 'This check needs at least one form or popup switched on.', 'emblem-studio-lite' ); ?></p>
			<?php else : ?>
				<div role="status"><p></p></div>
				<?php if ( $quiet ) : ?>
					<p><a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'How to fix this', 'emblem-studio-lite' ); ?></a></p>
				<?php else : ?>
					<button type="button" class="button"><?php esc_html_e( 'Check again', 'emblem-studio-lite' ); ?></button>
				<?php endif; ?>
				<script>
				(function () {
					var panel = document.currentScript.parentNode;
					var status = panel.querySelector('[role="status"]');
					var button = panel.querySelector('button');
					var home = <?php echo wp_json_encode( $home, JSON_HEX_TAG ); ?>;
					var quiet = <?php echo $quiet ? 'true' : 'false'; ?>;
					var messages = <?php echo wp_json_encode( [
						'checking'        => __( 'Checking your home page for a cookie banner.', 'emblem-studio-lite' ),
						'unavailable'     => __( 'We could not check your home page. Make sure it opens inside this dashboard, clear your page cache, then check again.', 'emblem-studio-lite' ),
						'ready'           => __( 'We can read your cookie banner. People who accept statistics are counted as visitors.', 'emblem-studio-lite' ),
						'missing'         => __( 'Visitors are not being counted, because we found no cookie banner we can read. We only count people who accept statistics. Add a cookie banner to your site, or connect the one you have. Views and sign-ups are still counted.', 'emblem-studio-lite' ),
						'moove-mapping'   => __( 'Visitors are not being counted. In GDPR Cookie Compliance, switch on Third Party Cookies and use it for analytics, then check again. Views and sign-ups are still counted.', 'emblem-studio-lite' ),
						'moove-wordpress' => __( 'Visitors are not being counted. GDPR Cookie Compliance is set to use the WP Consent API plugin, but that plugin is not answering. Check that WP Consent API is active, then check again. Views and sign-ups are still counted.', 'emblem-studio-lite' ),
					], JSON_HEX_TAG ); ?>;

					function show(result) {
						var warning = result === 'missing' || result === 'moove-mapping' || result === 'moove-wordpress';
						if (quiet) panel.hidden = !warning;
						(quiet ? panel : status).classList.toggle('notice', warning);
						(quiet ? panel : status).classList.toggle('notice-warning', warning);
						(quiet ? panel : status).classList.toggle('inline', warning);
						status.querySelector('p').textContent = messages[result];
					}

					function check() {
						show('checking');
						if (new URL(home).origin !== window.location.origin) {
							show('unavailable');
							return;
						}
						if (button) button.disabled = true;
						var frame = document.createElement('iframe');
						frame.hidden = true;
						frame.title = <?php echo wp_json_encode( __( 'Cookie banner check', 'emblem-studio-lite' ), JSON_HEX_TAG ); ?>;
						frame.setAttribute('data-es-consent-check', '');
						frame.src = home;

						function finish(result) {
							window.clearTimeout(timeout);
							frame.remove();
							if (button) button.disabled = false;
							show(result);
						}

						var timeout = window.setTimeout(function () { finish('unavailable'); }, 8000);
						frame.addEventListener('load', function () {
							var result;
							try {
								result = frame.contentWindow.EmblemStudio?.getAnalyticsConsentConnection?.();
							} catch (e) { /* redirected off origin or unavailable */ }
							finish(Object.hasOwn(messages, result) ? result : 'unavailable');
						}, { once: true });
						document.body.appendChild(frame);
					}

					if (button) button.addEventListener('click', check);
					if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', check, { once: true });
					else check();
				}());
				</script>
			<?php endif; ?>
		</div>
		<?php
	}
}
