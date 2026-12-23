<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.

$es_k_conn   = Emblem_Studio_Klaviyo::connection();
$es_k_notice = Emblem_Studio_Klaviyo_Admin::take_notice();
$es_k_acct   = $es_k_conn['account'] ?? [ 'name' => '', 'website' => '' ];
$es_k_label  = trim( $es_k_acct['name'] . ( $es_k_acct['website'] !== '' ? ', ' . $es_k_acct['website'] : '' ) );
?>
<h2 id="es-klaviyo"><?php esc_html_e( 'Klaviyo connection', 'emblem-studio-lite' ); ?></h2>
<?php if ( $es_k_notice ) : ?>
	<div class="notice notice-<?php echo $es_k_notice['type'] === 'success' ? 'success' : 'error'; ?> inline"><p><?php echo esc_html( $es_k_notice['message'] ); ?></p></div>
<?php endif; ?>
<?php
$es_k_broken  = Emblem_Studio_Klaviyo::key_unreadable();
$es_k_waiting = Emblem_Studio_Klaviyo::waiting_for();
$es_k_owner = Emblem_Studio_Klaviyo::has_asset_settings() ? Emblem_Studio_Klaviyo::settings_account() : null;
?>
<?php if ( $es_k_waiting ) : ?>
	<div class="notice notice-warning inline"><p><strong>
	<?php
	/* translators: %s: Klaviyo account name and website */
	echo esc_html( sprintf( __( 'Your assets have Klaviyo settings for %s.', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_waiting ) ) );
	?>
	</strong> <?php esc_html_e( 'Paste a private key for that Klaviyo account below to use them. Until then, nothing is sent to Klaviyo. Sign-ups made meanwhile are kept, and they go to Klaviyo as soon as you save the key.', 'emblem-studio-lite' ); ?></p></div>
<?php endif; ?>
<?php if ( $es_k_broken ) : ?>
	<div class="notice notice-error inline"><p><strong><?php esc_html_e( 'Klaviyo needs its key again.', 'emblem-studio-lite' ); ?></strong> <?php esc_html_e( 'The saved key can no longer be read, because this site\'s security keys changed. Nothing is sent to Klaviyo until you paste the key again below. Sign-ups made meanwhile are marked "Failed" on the Leads screen; use "Send to Klaviyo again" on each.', 'emblem-studio-lite' ); ?></p></div>
<?php endif; ?>
<div class="es-connect-card" style="max-width:700px;">
	<div class="es-connect-card-body">
	<?php if ( $es_k_conn && $es_k_waiting ) : ?>
		<p>
			<strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: the saved key's Klaviyo account, 2: the account the asset settings belong to */
					__( 'The saved key belongs to the Klaviyo account %1$s. Your assets\' Klaviyo settings belong to %2$s, so nothing is sent with this key.', 'emblem-studio-lite' ),
					Emblem_Studio_Klaviyo::account_label( $es_k_conn['account'] ),
					Emblem_Studio_Klaviyo::account_label( $es_k_waiting )
				)
			);
			?>
			</strong>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_klaviyo_keep_key' ), 'es_klaviyo_keep_key' ) ); ?>"
				onclick="return confirm('<?php echo esc_js( sprintf( /* translators: %s: Klaviyo account name and website */ __( 'Use %s from now on, and delete every asset\'s Klaviyo settings? Klaviyo is then off on every asset, until you set it up again on each one. This cannot be undone.', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_conn['account'] ) ) ); ?>');"><?php /* translators: %s: Klaviyo account name and website */ echo esc_html( sprintf( __( 'Switch to %s and delete the old settings', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_conn['account'] ) ) ); ?></a>
		</p>
		<details open>
			<summary><?php /* translators: %s: Klaviyo account name and website */ echo esc_html( sprintf( __( 'Or paste a key for %s', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_waiting ) ) ); ?></summary>
	<?php elseif ( $es_k_conn ) : ?>
		<p>
			<strong>
			<?php
			echo esc_html(
				$es_k_label !== ''
					/* translators: %s: Klaviyo account name and website */
					? sprintf( __( 'Leads go to the Klaviyo account "%s".', 'emblem-studio-lite' ), $es_k_label )
					: __( 'Leads go to the connected Klaviyo account.', 'emblem-studio-lite' )
			);
			?>
			</strong>
		</p>
		<p class="description">
			<?php
			/* translators: %s: the last characters of the API key, e.g. pk_…ab12 */
			echo esc_html( sprintf( __( 'Private API key %s.', 'emblem-studio-lite' ), $es_k_conn['key_hint'] ) );
			?>
			<?php esc_html_e( 'Each asset chooses its Klaviyo lists and fields in its Connect tab. Sending is off until you switch it on there.', 'emblem-studio-lite' ); ?>
		</p>
		<p>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_klaviyo_check' ), 'es_klaviyo_check' ) ); ?>"><?php esc_html_e( 'Check connection', 'emblem-studio-lite' ); ?></a>
			<a class="button-link" style="color:var(--es-danger,#b32d2e);margin-left:12px;"
				href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_klaviyo_disconnect' ), 'es_klaviyo_disconnect' ) ); ?>"
				onclick="return confirm('<?php echo esc_js( __( 'Disconnect Klaviyo? Assets stop sending to it. Their Klaviyo settings are kept.', 'emblem-studio-lite' ) ); ?>');"><?php esc_html_e( 'Disconnect', 'emblem-studio-lite' ); ?></a>
		</p>
		<details <?php echo $es_k_broken ? 'open' : ''; ?>>
			<summary><?php esc_html_e( 'Replace the key', 'emblem-studio-lite' ); ?></summary>
	<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'es_klaviyo_connect' ); ?>
			<input type="hidden" name="action" value="es_klaviyo_connect">
			<p>
				<label for="es-klaviyo-key"><strong><?php esc_html_e( 'Klaviyo private API key', 'emblem-studio-lite' ); ?></strong></label><br>
				<input id="es-klaviyo-key" type="password" name="klaviyo_key" class="regular-text" autocomplete="new-password" placeholder="pk_…" required>
			</p>
			<?php if ( $es_k_owner ) : ?>
			<p>
				<label><input type="checkbox" name="klaviyo_switch" value="1">
				<?php
				/* translators: %s: Klaviyo account name and website */
				echo esc_html( sprintf( __( 'I want to use a different Klaviyo account than %s. Delete every asset\'s Klaviyo settings, and switch Klaviyo off on every asset. This cannot be undone.', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_owner ) ) );
				?>
				</label>
			</p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'To make a key, open Klaviyo, go to Settings, then API keys, and choose Create private API key. Give it full access to Profiles, Lists, Subscriptions and Events, and read access to Accounts and Tags. Saving the key only reads from Klaviyo. It changes nothing there.', 'emblem-studio-lite' ); ?></p>
			<p><button type="submit" class="button button-primary"><?php echo esc_html( $es_k_waiting ? __( 'Save key', 'emblem-studio-lite' ) : ( $es_k_conn ? __( 'Replace key', 'emblem-studio-lite' ) : __( 'Connect Klaviyo', 'emblem-studio-lite' ) ) ); ?></button></p>
		</form>
	<?php if ( $es_k_conn ) : ?>
		</details>
	<?php endif; ?>
	</div>
</div>
