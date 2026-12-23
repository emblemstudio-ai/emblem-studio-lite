<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.
/** @var object $f The form being edited (from the form-edit scope). */
/** @var bool $is_new Whether the form is not saved yet (from the form-edit scope). */

$es_k          = Emblem_Studio_Klaviyo::settings_for( $form ?? null );
$es_k_key      = Emblem_Studio_Klaviyo::configured() ? Emblem_Studio_Klaviyo::key() : null;
$es_k_waiting  = Emblem_Studio_Klaviyo::waiting_for();
$es_k_conn     = Emblem_Studio_Klaviyo::connection();
$es_k_lists    = $es_k_key ? Emblem_Studio_Klaviyo::lists( $es_k_key ) : [ 'lists' => [], 'complete' => false, 'error' => __( 'Klaviyo lists cannot be read right now. The chosen lists are kept.', 'emblem-studio-lite' ) ];
$es_k_existing = $es_k_key ? Emblem_Studio_Klaviyo::custom_fields( $es_k_key ) : [];
$es_k_html     = (string) $f->html;
$es_k_fields   = array_values( array_filter(
	Emblem_Studio_Form_Parser::extract_fields( $es_k_html ),
	static function ( array $x ): bool {
		$n = strtolower( (string) $x['name'] );
		return ! in_array( $n, Emblem_Studio_Field_Matcher::EMAIL_NAME_VARIANTS, true ) && ( $x['kind'] ?? '' ) !== 'email'
			&& $n !== 'esf_hp' && strpos( $n, 'es_' ) !== 0 && ( $x['kind'] ?? '' ) !== 'hidden';
	}
) );
$es_k_boxes = array_values( array_filter( $es_k_fields, static fn ( array $x ): bool => strpos( (string) ( $x['kind'] ?? '' ), 'checkbox' ) === 0 ) );
preg_match_all( '/<input\b[^>]*\bdata-esf-consent\b[^>]*>/i', $es_k_html, $es_k_m );
$es_k_consent = [];
foreach ( $es_k_m[0] as $es_k_tag ) {
	if ( preg_match( '/\bname\s*=\s*["\']?([^"\'\s>]+)/i', $es_k_tag, $es_k_nm ) ) {
		$es_k_consent[ $es_k_nm[1] ] = true;
	}
}
$es_k_who = $es_k['mode'] === 'not_subscribed' ? 'nobody' : ( $es_k['consent_field'] !== '' ? 'ticked' : 'everyone' );
if ( $es_k['enabled_at'] === '' && ! $es_k['enabled'] && count( $es_k_consent ) === 1 ) {
	$es_k_who                = 'ticked';
	$es_k['consent_field'] = (string) array_key_first( $es_k_consent );
}
$es_k_box_gone = $es_k['consent_field'] !== '' && ! in_array( $es_k['consent_field'], array_column( $es_k_boxes, 'name' ), true );
$es_k_tick_off = ! $es_k_boxes && $es_k_who !== 'ticked';
$es_k_by_id    = [];
foreach ( $es_k_lists['lists'] as $es_k_l ) {
	$es_k_by_id[ $es_k_l['id'] ] = $es_k_l;
}
$es_k_missing = $es_k_lists['complete'] ? array_values( array_diff( $es_k['lists'], array_keys( $es_k_by_id ) ) ) : [];
$es_k_double  = count( array_filter( $es_k['lists'], static fn ( string $id ): bool => ! empty( $es_k_by_id[ $id ]['double_opt_in'] ) ) );
$es_k_sorted = $es_k_lists['lists'];
usort( $es_k_sorted, static function ( array $a, array $b ) use ( $es_k ): int {
	$ca = in_array( $a['id'], $es_k['lists'], true ) ? 0 : 1;
	$cb = in_array( $b['id'], $es_k['lists'], true ) ? 0 : 1;
	return $ca <=> $cb ?: strcasecmp( $a['name'], $b['name'] );
} );
$es_k_acct = $es_k_conn['account'] ?? [];
$es_k_name = trim( (string) ( $es_k_acct['name'] ?? '' ) . ( ! empty( $es_k_acct['website'] ) ? ', ' . (string) $es_k_acct['website'] : '' ) );
?>
<div class="es-connect-card es-klaviyo-card <?php echo $es_k['enabled'] ? '' : 'is-destination-off'; ?>">
	<header class="es-connect-card-head">
		<?php if ( $es_k_conn && ! $is_new && ! $es_k_waiting ) : ?>
		<label class="es-connect-card-active">
			<input type="checkbox" class="es-toggle-input es-destination-toggle" name="klaviyo[enabled]" value="1" <?php checked( $es_k['enabled'] ); ?>>
			<span class="screen-reader-text"><?php esc_html_e( 'Send this asset\'s sign-ups to Klaviyo', 'emblem-studio-lite' ); ?></span>
		</label>
		<?php endif; ?>
		<div class="es-connect-card-titles">
			<h2 class="es-connect-card-title"><?php esc_html_e( 'Klaviyo', 'emblem-studio-lite' ); ?></h2>
			<span class="es-connect-card-tag"><?php esc_html_e( 'Direct integration', 'emblem-studio-lite' ); ?></span>
		</div>
	</header>
	<div class="es-connect-card-body">
	<?php if ( $es_k_waiting ) : ?>
		<p class="notice notice-warning inline" style="margin:0;padding:.4em .8em;">
		<?php
		echo esc_html(
			$es_k['enabled'] || $es_k['lists']
				/* translators: %s: Klaviyo account name and website */
				? sprintf( __( 'We found Klaviyo settings for this asset, made for the Klaviyo account %s. Save a key for that account in Settings to use them. Until then, nothing is sent to Klaviyo. Sign-ups made meanwhile are kept, and they go to Klaviyo as soon as the key is saved.', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_waiting ) )
				/* translators: %s: Klaviyo account name and website */
				: sprintf( __( 'Your assets have Klaviyo settings for the Klaviyo account %s. Save a key for that account in Settings before you choose lists here.', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo::account_label( $es_k_waiting ) )
		);
		?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio-settings#es-klaviyo' ) ); ?>"><?php esc_html_e( 'Open Settings', 'emblem-studio-lite' ); ?></a>
		</p>
	<?php elseif ( ! $es_k_conn ) : ?>
		<p><?php esc_html_e( 'Klaviyo is not connected on this site.', 'emblem-studio-lite' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio-settings#es-klaviyo' ) ); ?>"><?php esc_html_e( 'Connect it in Settings', 'emblem-studio-lite' ); ?></a></p>
	<?php elseif ( $is_new ) : ?>
		<p><em><?php esc_html_e( 'Save this asset first, then choose its Klaviyo lists and fields here.', 'emblem-studio-lite' ); ?></em></p>
	<?php else : ?>
		<?php if ( Emblem_Studio_Klaviyo::key_unreadable() ) : ?>
			<p class="notice notice-error inline" style="margin:0 0 1em;padding:.4em .8em;"><?php esc_html_e( 'The saved Klaviyo key can no longer be read. Paste it again in Settings; nothing is sent until then.', 'emblem-studio-lite' ); ?></p>
		<?php endif; ?>
		<input type="hidden" name="klaviyo[present]" value="1">
		<input type="hidden" name="klaviyo[who_stored]" value="<?php echo esc_attr( $es_k_who ); ?>">
		<input type="hidden" name="klaviyo[consent_stored]" value="<?php echo esc_attr( $es_k['consent_field'] ); ?>">
		<p class="description">
			<?php
			echo esc_html(
				$es_k_name !== ''
					/* translators: %s: Klaviyo account name and website */
					? sprintf( __( 'Sign-ups go to the Klaviyo account "%s". Only sign-ups made after you switch this on are sent.', 'emblem-studio-lite' ), $es_k_name )
					: __( 'Only sign-ups made after you switch this on are sent.', 'emblem-studio-lite' )
			);
			?>
		</p>

		<table class="form-table" role="presentation">
			<tr>
				<th><?php esc_html_e( 'Who gets subscribed to email?', 'emblem-studio-lite' ); ?></th>
				<td>
					<fieldset class="es-klaviyo-who">
						<label><input type="radio" name="klaviyo[who]" value="everyone" <?php checked( $es_k_who, 'everyone' ); ?>> <?php esc_html_e( 'Everyone who signs up', 'emblem-studio-lite' ); ?></label><br>
						<label>
							<input type="radio" name="klaviyo[who]" value="ticked" <?php checked( $es_k_who, 'ticked' ); ?> <?php disabled( $es_k_tick_off ); ?>>
							<?php esc_html_e( 'Only people who tick', 'emblem-studio-lite' ); ?>
							<select name="klaviyo[consent_field]" <?php disabled( $es_k_tick_off ); ?>>
								<?php foreach ( $es_k_boxes as $es_k_b ) : ?>
									<option value="<?php echo esc_attr( $es_k_b['name'] ); ?>" <?php selected( $es_k['consent_field'], $es_k_b['name'] ); ?>>
										<?php echo esc_html( $es_k_b['name'] . ( isset( $es_k_consent[ $es_k_b['name'] ] ) ? ' (' . __( 'consent', 'emblem-studio-lite' ) . ')' : '' ) ); ?>
									</option>
								<?php endforeach; ?>
								<?php if ( $es_k_box_gone ) : ?>
									<option value="<?php echo esc_attr( $es_k['consent_field'] ); ?>" selected><?php echo esc_html( $es_k['consent_field'] . ' (' . __( 'no longer in the form', 'emblem-studio-lite' ) . ')' ); ?></option>
								<?php endif; ?>
							</select>
						</label><br>
						<label><input type="radio" name="klaviyo[who]" value="nobody" <?php checked( $es_k_who, 'nobody' ); ?>> <?php esc_html_e( 'Nobody (add them to the lists without consent)', 'emblem-studio-lite' ); ?></label>
					</fieldset>
					<?php if ( $es_k_box_gone && $es_k_who === 'ticked' ) : ?>
						<p class="notice notice-warning inline" style="margin:.5em 0 0;padding:.4em .8em;"><?php esc_html_e( 'The chosen checkbox is no longer in the form, so nobody is subscribed. Pick another one.', 'emblem-studio-lite' ); ?></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Anyone not subscribed is still added to the lists, without email consent. A contact Klaviyo has suppressed is never subscribed again.', 'emblem-studio-lite' ); ?></p>
					<p class="description"><strong><?php esc_html_e( 'Klaviyo can still email people who never agreed.', 'emblem-studio-lite' ); ?></strong> <?php esc_html_e( 'Before an automation on these lists or on "Form Submitted" sends marketing, add the filter "Person can receive email marketing", "because person subscribed".', 'emblem-studio-lite' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Add to lists', 'emblem-studio-lite' ); ?></th>
				<td>
					<?php if ( $es_k_lists['error'] !== '' ) : ?>
						<p class="notice notice-warning inline" style="margin:0;padding:.4em .8em;"><?php echo esc_html( $es_k_lists['error'] ); ?></p>
						<?php foreach ( $es_k['lists'] as $es_k_id ) : ?>
							<input type="hidden" name="klaviyo[lists][]" value="<?php echo esc_attr( $es_k_id ); ?>">
						<?php endforeach; ?>
					<?php else : ?>
						<input type="search" class="es-klaviyo-list-search regular-text" placeholder="<?php esc_attr_e( 'Search lists…', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'Search lists', 'emblem-studio-lite' ); ?>">
						<div class="es-klaviyo-lists" style="max-height:260px;overflow:auto;border:1px solid #dcdcde;border-radius:6px;padding:6px 10px;margin-top:6px;">
							<?php foreach ( $es_k_sorted as $es_k_l ) : ?>
								<label class="es-klaviyo-list" data-name="<?php echo esc_attr( strtolower( $es_k_l['name'] . ' ' . implode( ' ', $es_k_l['tags'] ) ) ); ?>" style="display:block;padding:4px 0;">
									<input type="checkbox" name="klaviyo[lists][]" value="<?php echo esc_attr( $es_k_l['id'] ); ?>" <?php checked( in_array( $es_k_l['id'], $es_k['lists'], true ) ); ?>>
									<?php echo esc_html( $es_k_l['name'] ); ?>
									<span class="description" style="margin-left:6px;"><?php echo esc_html( $es_k_l['double_opt_in'] ? __( 'Confirms by email', 'emblem-studio-lite' ) : __( 'Adds at once', 'emblem-studio-lite' ) ); ?></span>
									<?php foreach ( $es_k_l['tags'] as $es_k_t ) : ?>
										<span class="es-connect-card-tag" style="margin-left:4px;"><?php echo esc_html( $es_k_t ); ?></span>
									<?php endforeach; ?>
								</label>
							<?php endforeach; ?>
							<?php foreach ( $es_k_missing as $es_k_id ) : ?>
								<label class="es-klaviyo-list" data-name="" style="display:block;padding:4px 0;color:#b32d2e;">
									<input type="checkbox" name="klaviyo[lists][]" value="<?php echo esc_attr( $es_k_id ); ?>" checked>
									<?php /* translators: %s: Klaviyo list id */ echo esc_html( sprintf( __( 'List %s no longer exists in Klaviyo. Untick it.', 'emblem-studio-lite' ), $es_k_id ) ); ?>
								</label>
							<?php endforeach; ?>
						</div>
						<?php if ( $es_k_double > 1 ) : ?>
							<p class="description"><?php esc_html_e( 'More than one chosen list confirms by email, so a new subscriber may get more than one confirmation email.', 'emblem-studio-lite' ); ?></p>
						<?php endif; ?>
						<p class="description"><?php esc_html_e( 'Leave all unticked to create the contact without joining a list.', 'emblem-studio-lite' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Fields', 'emblem-studio-lite' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Every field is sent to Klaviyo, on the contact and on the "Form Submitted" event. Untick a field to leave it out of both, or send it under another name. This list is read from the saved HTML: save the asset to refresh it.', 'emblem-studio-lite' ); ?></p>
		<table class="widefat striped" style="max-width:760px;">
			<thead><tr><th style="width:60px;"><?php esc_html_e( 'Send', 'emblem-studio-lite' ); ?></th><th><?php esc_html_e( 'Form field', 'emblem-studio-lite' ); ?></th><th><?php esc_html_e( 'In Klaviyo', 'emblem-studio-lite' ); ?></th></tr></thead>
			<tbody>
				<tr>
					<td><input type="checkbox" checked disabled></td>
					<td><code>email</code></td>
					<td><?php esc_html_e( 'Email (always sent: it identifies the contact)', 'emblem-studio-lite' ); ?></td>
				</tr>
				<?php foreach ( $es_k_fields as $es_k_i => $es_k_fl ) :
					$es_k_fn   = (string) preg_replace( '/\[\]$/', '', (string) $es_k_fl['name'] );
					$es_k_cfg  = $es_k['fields'][ $es_k_fn ] ?? [ 'send' => true, 'as' => '' ];
					$es_k_as   = $es_k_cfg['as'];
					$es_k_open = $es_k_as !== '' && $es_k_as !== Emblem_Studio_Klaviyo::SPLIT_NAME && ! isset( Emblem_Studio_Klaviyo::STANDARD[ $es_k_as ] ) && ! in_array( $es_k_as, $es_k_existing, true );
					$es_k_base = 'klaviyo[fields][' . rawurlencode( $es_k_fn ) . ']';
				?>
				<tr class="es-klaviyo-field">
					<td>
						<input type="hidden" name="<?php echo esc_attr( $es_k_base . '[send]' ); ?>" value="0">
						<input type="checkbox" name="<?php echo esc_attr( $es_k_base . '[send]' ); ?>" value="1" <?php checked( $es_k_cfg['send'] ); ?> aria-label="<?php /* translators: %s: field name */ echo esc_attr( sprintf( __( 'Send %s', 'emblem-studio-lite' ), $es_k_fn ) ); ?>">
					</td>
					<td><code><?php echo esc_html( $es_k_fn ); ?></code></td>
					<td>
						<select class="es-klaviyo-as" name="<?php echo esc_attr( $es_k_base . '[as]' ); ?>">
							<option value="" <?php selected( $es_k_as, '' ); ?>><?php esc_html_e( 'Detected automatically', 'emblem-studio-lite' ); ?></option>
							<optgroup label="<?php esc_attr_e( 'Klaviyo fields', 'emblem-studio-lite' ); ?>">
								<?php foreach ( Emblem_Studio_Klaviyo::STANDARD as $es_k_sk => $es_k_sl ) : ?>
									<option value="<?php echo esc_attr( $es_k_sk ); ?>" <?php selected( $es_k_as, $es_k_sk ); ?>><?php echo esc_html( $es_k_sl ); ?></option>
								<?php endforeach; ?>
								<option value="<?php echo esc_attr( Emblem_Studio_Klaviyo::SPLIT_NAME ); ?>" <?php selected( $es_k_as, Emblem_Studio_Klaviyo::SPLIT_NAME ); ?>><?php esc_html_e( 'Full name (split into first and last)', 'emblem-studio-lite' ); ?></option>
							</optgroup>
							<?php if ( $es_k_existing ) : ?>
							<optgroup label="<?php esc_attr_e( 'Already in your Klaviyo', 'emblem-studio-lite' ); ?>">
								<?php foreach ( $es_k_existing as $es_k_ex ) : ?>
									<option value="<?php echo esc_attr( $es_k_ex ); ?>" <?php selected( $es_k_as, $es_k_ex ); ?>><?php echo esc_html( $es_k_ex ); ?></option>
								<?php endforeach; ?>
							</optgroup>
							<?php endif; ?>
							<optgroup label="<?php esc_attr_e( 'New field', 'emblem-studio-lite' ); ?>">
								<option value="__custom" <?php selected( $es_k_open ); ?>><?php esc_html_e( 'Type a name…', 'emblem-studio-lite' ); ?></option>
							</optgroup>
						</select>
						<input type="text" class="es-klaviyo-as-custom" name="<?php echo esc_attr( $es_k_base . '[as_custom]' ); ?>" value="<?php echo esc_attr( $es_k_open ? $es_k_as : '' ); ?>" placeholder="<?php esc_attr_e( 'Name in Klaviyo', 'emblem-studio-lite' ); ?>" <?php echo $es_k_open ? '' : 'hidden'; ?> maxlength="191">
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<script>
		( function () {
			var card = document.currentScript.closest( '.es-klaviyo-card' );
			if ( ! card ) { return; }
			var search = card.querySelector( '.es-klaviyo-list-search' );
			if ( search ) {
				search.addEventListener( 'input', function () {
					var q = search.value.trim().toLowerCase();
					card.querySelectorAll( '.es-klaviyo-list' ).forEach( function ( row ) {
						var hit = ! q || ( row.getAttribute( 'data-name' ) || '' ).indexOf( q ) !== -1 || row.querySelector( 'input' ).checked;
						row.style.display = hit ? 'block' : 'none';
					} );
				} );
			}
			card.querySelectorAll( '.es-klaviyo-as' ).forEach( function ( sel ) {
				var input = sel.parentNode.querySelector( '.es-klaviyo-as-custom' );
				sel.addEventListener( 'change', function () {
					input.hidden = sel.value !== '__custom';
					if ( ! input.hidden ) { input.focus(); }
				} );
			} );
		} )();
		</script>
	<?php endif; ?>
	</div>
</div>
