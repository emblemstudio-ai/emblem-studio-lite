<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters and post-redirect notice flags; this template changes nothing.

$forms   = Emblem_Studio_Leads::lead_capable_forms( Emblem_Studio_Form_Repo::all() );
$filters = Emblem_Studio_Leads::parse_filters( wp_unslash( $_GET ) );
$paged   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;

$result = Emblem_Studio_Leads::paginated( $paged, $filters );
$rows   = $result['rows'];
$total  = $result['total'];
$pages  = max( 1, (int) ceil( $total / Emblem_Studio_Leads::PER_PAGE ) );

$consents = Emblem_Studio_Consent_Log::for_leads( array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) ) );
$es_klaviyo_rows = [];
$es_delete_note  = __( 'Delete this lead from Emblem Studio? The record of what they agreed to is kept. If this person asked to have their data deleted, use Tools > Erase Personal Data instead. The FunnelKit contact is not affected.', 'emblem-studio-lite' );
if ( class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) {
	$es_klaviyo_rows = Emblem_Studio_Klaviyo_Delivery::for_leads( array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) ) );
	if ( Emblem_Studio_Klaviyo::configured() ) {
		$es_delete_note = __( 'Delete this lead from Emblem Studio? The record of what they agreed to is kept. If this person asked to have their data deleted, use Tools > Erase Personal Data instead. The FunnelKit and Klaviyo contacts are not affected.', 'emblem-studio-lite' );
	}
}

$counts = Emblem_Studio_Leads::counts_by_kind( $filters );

$has_active_filter = $filters['form_id'] || $filters['from'] || $filters['to'] || $filters['email'] || ( $filters['status'] && $filters['status'] !== 'all' );

$base_url = admin_url( 'admin.php?page=emblem-studio-leads' );

$filter_qs = array_filter( [
	'form_id' => $filters['form_id'],
	'from'    => $filters['from'],
	'to'      => $filters['to'],
	'status'  => $filters['status'] !== 'all' ? $filters['status'] : null,
	'email'   => $filters['email'],
	'kind'    => $filters['kind'] !== 'humans' ? $filters['kind'] : null,
], fn( $v ) => $v !== null && $v !== '' );
$filter_url = add_query_arg( $filter_qs, $base_url );

$export_args = array_merge( [ 'action' => 'es_export_leads' ], $filter_qs );
$export_url  = wp_nonce_url( add_query_arg( $export_args, admin_url( 'admin-post.php' ) ), 'es_export_leads' );

$status_labels = [
	'all'     => __( 'All',     'emblem-studio-lite' ),
	'synced'  => __( 'Synced',  'emblem-studio-lite' ),
	'failed'  => __( 'Failed',  'emblem-studio-lite' ),
	'pending' => __( 'Pending', 'emblem-studio-lite' ),
];
?>
<div class="wrap emblem-studio-wrap">
	<div class="es-page-header">
		<div class="es-page-header-main">
			<span class="es-eyebrow"><span class="es-eyebrow-dot" aria-hidden="true"></span><?php esc_html_e( 'Leads', 'emblem-studio-lite' ); ?></span>
			<h1 class="es-page-title"><?php esc_html_e( 'Emblem Studio — Leads', 'emblem-studio-lite' ); ?></h1>
			<p class="es-page-subtitle"><?php esc_html_e( 'Every submission captured on your site — humans, bots, and where each one went.', 'emblem-studio-lite' ); ?></p>
		</div>
		<div class="es-page-header-actions">
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action es-action-primary">
				<?php echo $has_active_filter ? esc_html__( 'Export filtered as CSV', 'emblem-studio-lite' ) : esc_html__( 'Export all as CSV', 'emblem-studio-lite' ); ?>
			</a>
		</div>
	</div>
	<hr class="es-horizon" aria-hidden="true">

	<?php
	$tab_kinds = [
		'humans' => __( 'Humans', 'emblem-studio-lite' ),
		'bots'   => __( 'Bots',   'emblem-studio-lite' ),
		'all'    => __( 'All',    'emblem-studio-lite' ),
	];
	?>
	<ul class="subsubsub es-filter-pills es-leads-tabs">
		<?php foreach ( $tab_kinds as $k => $label ) :
			$kind_qs = array_filter( [
				'form_id' => $filters['form_id'],
				'from'    => $filters['from'],
				'to'      => $filters['to'],
				'status'  => $filters['status'] !== 'all' ? $filters['status'] : null,
				'email'   => $filters['email'],
				'kind'    => $k !== 'humans' ? $k : null,
			], fn( $v ) => $v !== null && $v !== '' );
			$tab_url = add_query_arg( $kind_qs, $base_url );
			$is_current = $filters['kind'] === $k;
			$count = $counts[ $k ] ?? 0;
		?>
			<li>
				<a href="<?php echo esc_url( $tab_url ); ?>"<?php echo $is_current ? ' class="current" aria-current="page"' : ''; ?>>
					<?php echo esc_html( $label ); ?>
					<span class="count"><?php echo (int) $count; ?></span>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
	<div style="clear:both;"></div>

	<form method="get" class="es-leads-filter">
		<input type="hidden" name="page" value="emblem-studio-leads">
		<?php if ( $filters['kind'] !== 'humans' ) : ?>
			<input type="hidden" name="kind" value="<?php echo esc_attr( $filters['kind'] ); ?>">
		<?php endif; ?>

		<div class="es-leads-filter-grid">
			<div class="es-leads-filter-field">
				<label for="es-leads-form"><?php esc_html_e( 'Form', 'emblem-studio-lite' ); ?></label>
				<select id="es-leads-form" name="form_id">
					<option value=""><?php esc_html_e( 'All forms', 'emblem-studio-lite' ); ?></option>
					<?php foreach ( $forms as $f ) : ?>
						<option value="<?php echo (int) $f->id; ?>" <?php selected( (int) $filters['form_id'], (int) $f->id ); ?>><?php echo esc_html( $f->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="es-leads-filter-field">
				<label for="es-leads-from"><?php esc_html_e( 'From', 'emblem-studio-lite' ); ?></label>
				<input type="date" id="es-leads-from" name="from" value="<?php echo esc_attr( (string) $filters['from'] ); ?>">
			</div>

			<div class="es-leads-filter-field">
				<label for="es-leads-to"><?php esc_html_e( 'To', 'emblem-studio-lite' ); ?></label>
				<input type="date" id="es-leads-to" name="to" value="<?php echo esc_attr( (string) $filters['to'] ); ?>">
			</div>

			<div class="es-leads-filter-field">
				<label for="es-leads-status"><?php esc_html_e( 'FunnelKit status', 'emblem-studio-lite' ); ?></label>
				<select id="es-leads-status" name="status">
					<?php foreach ( $status_labels as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="es-leads-filter-field es-leads-filter-email">
				<label for="es-leads-email"><?php esc_html_e( 'Email contains', 'emblem-studio-lite' ); ?></label>
				<input type="search" id="es-leads-email" name="email" value="<?php echo esc_attr( (string) $filters['email'] ); ?>" placeholder="<?php esc_attr_e( 'partial match', 'emblem-studio-lite' ); ?>">
			</div>

			<div class="es-leads-filter-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'emblem-studio-lite' ); ?></button>
				<?php if ( $has_active_filter ) : ?>
					<a class="button" href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'Clear', 'emblem-studio-lite' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<p class="es-leads-filter-count description">
			<?php
			if ( $has_active_filter ) {
				printf(
					/* translators: %d: filtered count */
					esc_html__( '%d matching lead(s) — export reflects the active filter.', 'emblem-studio-lite' ),
					(int) $total
				);
			} else {
				printf(
					/* translators: %d: total leads count */
					esc_html__( '%d total lead(s).', 'emblem-studio-lite' ),
					(int) $total
				);
			}
			?>
		</p>
	</form>

	<?php if ( isset( $_GET['lead_deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead deleted.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['lead_moved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead moved to Humans.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['lead_move_failed'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not move lead. It may have been deleted.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['lead_retried'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Retried — check the Status column for the result.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['lead_retry_off'] ) ) : ?>
		<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'FunnelKit is switched off for this asset, so there is nowhere to send this lead. Turn it on in the settings for this asset first.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['klaviyo_retried'] ) && class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) :
		$es_k_out = sanitize_key( wp_unslash( (string) $_GET['klaviyo_retried'] ) );
		$es_k_msg = [
			'sent'    => __( 'Sent to Klaviyo.', 'emblem-studio-lite' ),
			'pending' => __( 'Klaviyo could not take it right now. It will be tried again by itself.', 'emblem-studio-lite' ),
			'busy'    => __( 'This lead is being sent to Klaviyo right now. Check again in a moment.', 'emblem-studio-lite' ),
			'failed'  => __( 'Klaviyo refused this lead. Open the lead to see why.', 'emblem-studio-lite' ),
		][ $es_k_out ] ?? __( 'This lead is not sent to Klaviyo. Open the lead to see why.', 'emblem-studio-lite' );
	?>
		<div class="notice <?php echo $es_k_out === 'sent' ? 'notice-success' : 'notice-warning'; ?> is-dismissible"><p><?php echo esc_html( $es_k_msg ); ?></p></div>
	<?php endif; ?>
	<?php if ( class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) :
		$es_k_note = '';
		if ( isset( $_GET['klaviyo_off'] ) ) {
			$es_k_note = __( 'Klaviyo is not connected on this site. Connect it in Emblem Studio, Settings, first.', 'emblem-studio-lite' );
		} elseif ( isset( $_GET['klaviyo_all'] ) ) {
			$es_k_queued = absint( $_GET['klaviyo_all'] );
			$es_k_left   = absint( $_GET['klaviyo_left'] ?? 0 );
			$es_k_note = $es_k_queued === 0
				? __( 'None of these could be sent again. Open a lead to see why.', 'emblem-studio-lite' )
				/* translators: %d: number of leads */
				: sprintf( _n( 'Sending %d lead to Klaviyo again. Its status updates within ten minutes.', 'Sending %d leads to Klaviyo again. Their status updates within ten minutes.', $es_k_queued, 'emblem-studio-lite' ), $es_k_queued );
			if ( $es_k_left > 0 ) {
				/* translators: %d: number of leads still waiting */
				$es_k_note .= ' ' . sprintf( _n( '%d more is waiting: press again once these are done.', '%d more are waiting: press again once these are done.', $es_k_left, 'emblem-studio-lite' ), $es_k_left );
			}
		}
		$es_k_failed = Emblem_Studio_Klaviyo_Delivery::failed_count();
		if ( $es_k_failed > 0 || $es_k_note !== '' ) :
	?>
		<div class="notice notice-warning es-klaviyo-failed" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
			<p><?php
				if ( $es_k_note !== '' ) {
					echo esc_html( $es_k_note );
				} else {
					/* translators: %d: number of leads */
					echo esc_html( sprintf( _n( '%d lead did not reach Klaviyo.', '%d leads did not reach Klaviyo.', $es_k_failed, 'emblem-studio-lite' ), $es_k_failed ) );
				}
			?></p>
			<?php if ( $es_k_failed > 0 && current_user_can( 'manage_options' ) ) : ?>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_klaviyo_retry_all' ), 'es_klaviyo_retry_all' ) ); ?>"><?php esc_html_e( 'Send them all again', 'emblem-studio-lite' ); ?></a></p>
			<?php endif; ?>
		</div>
	<?php endif; endif; ?>
	<?php if ( isset( $_GET['lead_retry_failed'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not retry lead. It may have been deleted.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>

	<table class="wp-list-table widefat fixed striped es-data-table">
		<thead>
			<tr>
				<th style="width:18%"><?php esc_html_e( 'Name', 'emblem-studio-lite' ); ?></th>
				<th style="width:22%"><?php esc_html_e( 'Email', 'emblem-studio-lite' ); ?></th>
				<th style="width:18%"><?php esc_html_e( 'Form', 'emblem-studio-lite' ); ?></th>
				<th style="width:11%"><?php esc_html_e( 'Status', 'emblem-studio-lite' ); ?></th>
				<th style="width:17%"><?php esc_html_e( 'Optin date', 'emblem-studio-lite' ); ?></th>
				<th style="width:8%"></th>
			</tr>
		</thead>
		<tbody>
		<?php if ( empty( $rows ) ) : ?>
			<tr><td colspan="6"><em><?php esc_html_e( 'No leads match the current filter.', 'emblem-studio-lite' ); ?></em></td></tr>
		<?php else : ?>
			<?php foreach ( $rows as $r ) :
				$is_bot_row = ! empty( $r->is_bot );
				if ( $is_bot_row ) {
					$status_class = 'es-lead-bot';
					$status_text  = __( 'Bot — blocked', 'emblem-studio-lite' );
				} elseif ( $r->funnelkit_pushed ) {
					$status_class = 'es-lead-synced';
					$status_text  = __( 'Synced', 'emblem-studio-lite' );
				} elseif ( ! empty( $r->error ) ) {
					$status_class = 'es-lead-failed';
					$status_text  = __( 'Failed', 'emblem-studio-lite' );
				} elseif ( Emblem_Studio_Leads::not_sent( $r ) ) {
					$status_class = 'es-lead-not-sent';
					$status_text  = __( 'Not sent', 'emblem-studio-lite' );
				} else {
					$status_class = 'es-lead-pending';
					$status_text  = __( 'Pending', 'emblem-studio-lite' );
				}
				$row_class = $is_bot_row ? 'es-lead-row-bot' : '';
				$row_title = $r->error
					? (string) $r->error
					: ( $is_bot_row
						? __( 'Honeypot field was filled — submission blocked. Not sent to FunnelKit or webhooks.', 'emblem-studio-lite' )
						: ( Emblem_Studio_Leads::not_sent( $r ) ? __( 'FunnelKit is switched off for this asset, so this lead was not sent to it.', 'emblem-studio-lite' ) : '' ) );
			?>
				<tr<?php echo $row_class ? ' class="' . esc_attr( $row_class ) . '"' : ''; ?><?php echo $row_title ? ' title="' . esc_attr( $row_title ) . '"' : ''; ?>>
					<?php $display_name = Emblem_Studio_Leads::display_name( $r->extra_fields ); ?>
					<td class="es-leads-col-name" title="<?php echo esc_attr( $display_name ); ?>">
						<?php if ( $is_bot_row ) : ?><span class="es-bot-tag" aria-label="<?php esc_attr_e( 'Bot lead', 'emblem-studio-lite' ); ?>" title="<?php esc_attr_e( 'Caught by the hidden honeypot field — not sent to your CRM.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'BOT', 'emblem-studio-lite' ); ?></span> <?php endif; ?>
						<?php echo esc_html( $display_name ); ?>
					</td>
					<td class="es-leads-col-email" title="<?php echo esc_attr( (string) $r->email ); ?>"><?php echo esc_html( $r->email ); ?></td>
					<td class="es-leads-col-form">
						<?php if ( $r->form_id ) : ?>
							<a href="<?php echo esc_url( add_query_arg( 'form_id', (int) $r->form_id, $base_url ) ); ?>"><?php echo esc_html( $r->form_name ); ?></a>
						<?php else : ?>
							<em><?php esc_html_e( '— deleted —', 'emblem-studio-lite' ); ?></em>
						<?php endif; ?>
					</td>
					<td>
						<span class="es-lead-status-pill <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></span>
						<?php if ( $is_bot_row ) : ?>
							<div class="es-lead-bot-note"><?php esc_html_e( 'Not sent to CRM', 'emblem-studio-lite' ); ?><?php if ( ! empty( $r->ip ) ) : ?> · <code><?php echo esc_html( (string) $r->ip ); ?></code><?php endif; ?></div>
						<?php endif; ?>
						<?php if ( isset( $es_klaviyo_rows[ (int) $r->id ] ) ) :
							$es_kr = $es_klaviyo_rows[ (int) $r->id ];
						?>
							<div class="es-lead-bot-note" title="<?php echo esc_attr( (string) ( $es_kr->error ?: $es_kr->note ) ); ?>">
								<?php /* translators: %s: Klaviyo status, e.g. Sent */ echo esc_html( sprintf( __( 'Klaviyo: %s', 'emblem-studio-lite' ), Emblem_Studio_Klaviyo_Delivery::label( (string) $es_kr->status ) ) ); ?>
							</div>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $r->created_at ) ); ?></td>
					<td>
						<?php if ( $is_bot_row ) :
							$move_with_push    = wp_nonce_url( admin_url( 'admin-post.php?action=es_move_lead_to_humans&id=' . (int) $r->id . '&push=1' ), 'es_move_lead_to_humans_' . (int) $r->id );
							$move_without_push = wp_nonce_url( admin_url( 'admin-post.php?action=es_move_lead_to_humans&id=' . (int) $r->id . '&push=0' ), 'es_move_lead_to_humans_' . (int) $r->id );
						?>
							<a href="<?php echo esc_url( $move_with_push ); ?>"
							   onclick="return confirm('<?php esc_attr_e( 'Move this lead to Humans AND push to FunnelKit/webhooks now?', 'emblem-studio-lite' ); ?>');"
							   title="<?php esc_attr_e( 'Move to Humans and trigger your CRM/webhooks (e.g. to deliver a missed freebie).', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Move + push', 'emblem-studio-lite' ); ?></a>
							<br>
							<a href="<?php echo esc_url( $move_without_push ); ?>"
							   onclick="return confirm('<?php esc_attr_e( 'Move this lead to Humans without pushing to FunnelKit/webhooks?', 'emblem-studio-lite' ); ?>');"
							   style="color:#666;font-size:11px;"><?php esc_html_e( 'Move only', 'emblem-studio-lite' ); ?></a>
							<br>
						<?php elseif ( ! $r->funnelkit_pushed && ! Emblem_Studio_Leads::not_sent( $r ) ) :
							$retry_url = wp_nonce_url( admin_url( 'admin-post.php?action=es_retry_lead&id=' . (int) $r->id ), 'es_retry_lead_' . (int) $r->id );
						?>
							<a href="<?php echo esc_url( $retry_url ); ?>"
							   title="<?php esc_attr_e( 'Try sending this lead to FunnelKit/webhooks again.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Retry', 'emblem-studio-lite' ); ?></a>
							<br>
						<?php endif; ?>
						<button type="button" class="es-lead-toggle" aria-expanded="false" aria-controls="es-lead-detail-<?php echo (int) $r->id; ?>"><?php esc_html_e( 'View', 'emblem-studio-lite' ); ?></button>
						<br>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_delete_lead&id=' . (int) $r->id ), 'es_delete_lead_' . (int) $r->id ) ); ?>"
						   onclick="return confirm('<?php echo esc_js( $es_delete_note ); ?>');"
						   style="color:var(--es-danger,#b32d2e);"><?php esc_html_e( 'Delete', 'emblem-studio-lite' ); ?></a>
					</td>
				</tr>
				<?php
				$detail_extra = $r->extra_fields ? json_decode( $r->extra_fields, true ) : [];
				$detail_extra = is_array( $detail_extra ) ? $detail_extra : [];
				$detail_consent = $consents[ (int) $r->id ] ?? [];
				?>
				<tr id="es-lead-detail-<?php echo (int) $r->id; ?>" class="es-lead-detail" hidden>
					<td colspan="6">
						<div class="es-lead-detail-grid">
							<div>
								<h4><?php esc_html_e( 'Submitted fields', 'emblem-studio-lite' ); ?></h4>
								<?php if ( $detail_extra ) : ?>
									<dl class="es-lead-fields">
										<?php foreach ( $detail_extra as $key => $value ) : ?>
											<dt><?php echo esc_html( ucwords( str_replace( [ '_', '-' ], ' ', (string) $key ) ) ); ?></dt>
											<dd><?php echo esc_html( is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value ); ?></dd>
										<?php endforeach; ?>
									</dl>
								<?php else : ?>
									<p class="es-lead-detail-none"><?php esc_html_e( 'Only an email address was captured.', 'emblem-studio-lite' ); ?></p>
								<?php endif; ?>
							</div>

							<div>
								<h4><?php esc_html_e( 'Delivery', 'emblem-studio-lite' ); ?></h4>
								<dl class="es-lead-fields">
									<dt><?php esc_html_e( 'FunnelKit', 'emblem-studio-lite' ); ?></dt>
									<dd>
										<?php
										if ( $r->funnelkit_pushed ) {
											echo esc_html(
												$r->funnelkit_contact_id
													/* translators: %d: FunnelKit contact id. */
													? sprintf( __( 'Synced (contact #%d)', 'emblem-studio-lite' ), (int) $r->funnelkit_contact_id )
													: __( 'Synced', 'emblem-studio-lite' )
											);
										} else {
											echo esc_html(
												$r->error
													? $r->error
													: ( Emblem_Studio_Leads::not_sent( $r )
														? __( 'Not sent: FunnelKit is switched off for this asset.', 'emblem-studio-lite' )
														: __( 'Pending', 'emblem-studio-lite' ) )
											);
										}
										?>
									</dd>
									<?php if ( class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) && ( isset( $es_klaviyo_rows[ (int) $r->id ] ) || Emblem_Studio_Klaviyo::configured() ) && ! $is_bot_row ) :
										$es_kr = $es_klaviyo_rows[ (int) $r->id ] ?? null;
									?>
										<dt><?php esc_html_e( 'Klaviyo', 'emblem-studio-lite' ); ?></dt>
										<dd>
											<?php echo esc_html( $es_kr ? Emblem_Studio_Klaviyo_Delivery::label( (string) $es_kr->status ) : __( 'Not sent', 'emblem-studio-lite' ) ); ?>
											<?php if ( $es_kr && ! empty( $es_kr->error ) ) : ?><br><?php echo esc_html( (string) $es_kr->error ); ?><?php endif; ?>
											<?php if ( $es_kr && ! empty( $es_kr->note ) ) : ?><br><em><?php echo esc_html( (string) $es_kr->note ); ?></em><?php endif; ?>
											<?php if ( ! $es_kr || ! in_array( $es_kr->status, [ Emblem_Studio_Klaviyo_Delivery::SENT, Emblem_Studio_Klaviyo_Delivery::WAITING ], true ) ) : ?>
												<br><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_klaviyo_retry&id=' . (int) $r->id ), 'es_klaviyo_retry_' . (int) $r->id ) ); ?>"><?php esc_html_e( 'Send to Klaviyo again', 'emblem-studio-lite' ); ?></a>
											<?php endif; ?>
										</dd>
									<?php endif; ?>
									<?php if ( ! empty( $r->ip ) ) : ?>
										<dt><?php esc_html_e( 'IP', 'emblem-studio-lite' ); ?></dt>
										<dd><code><?php echo esc_html( (string) $r->ip ); ?></code></dd>
									<?php endif; ?>
									<?php
									$detail_source = Emblem_Studio_Visit_Source::decode( $r->source ?? null );
									?>
									<dt><?php esc_html_e( 'Came from', 'emblem-studio-lite' ); ?></dt>
									<dd><?php echo esc_html( Emblem_Studio_Visit_Source::label( $detail_source ) ?: '—' ); ?></dd>
									<?php if ( ! empty( $detail_source['landing'] ) && is_string( $detail_source['landing'] ) ) : ?>
										<dt><?php esc_html_e( 'First page', 'emblem-studio-lite' ); ?></dt>
										<dd><code><?php echo esc_html( $detail_source['landing'] ); ?></code></dd>
									<?php endif; ?>
								</dl>

								<?php
								$detail_signals   = Emblem_Studio_Leads::bot_signals( $r->bot_signals ?? null );
								$detail_reason    = Emblem_Studio_Leads::bot_reason( $detail_signals, ! empty( $r->is_bot ) );
								$detail_confirmed = Emblem_Studio_Leads::bot_confirmed( $detail_signals );
								?>
								<?php if ( $detail_reason ) : ?>
									<h4>
										<?php esc_html_e( 'Bot check', 'emblem-studio-lite' ); ?>
										<span class="es-lead-bot-verdict <?php echo $detail_confirmed ? 'is-confirmed' : 'is-unconfirmed'; ?>">
											<?php
											echo $detail_confirmed
												? esc_html__( 'Confirmed bot', 'emblem-studio-lite' )
												: esc_html__( 'Not confirmed', 'emblem-studio-lite' );
											?>
										</span>
									</h4>
									<p class="es-lead-detail-none"><?php echo esc_html( $detail_reason ); ?></p>
								<?php endif; ?>

								<h4><?php esc_html_e( 'Consent', 'emblem-studio-lite' ); ?></h4>
								<?php if ( ! $detail_consent ) : ?>
									<p class="es-lead-detail-none"><?php esc_html_e( 'This form had no consent checkbox, so there is nothing recorded. That is not the same as someone declining.', 'emblem-studio-lite' ); ?></p>
								<?php else : ?>
									<?php
									foreach ( $detail_consent as $ci => $c ) :
										?>
										<p class="es-lead-consent-state <?php echo $c['agreed'] ? 'is-agreed' : 'is-declined'; ?>">
											<?php echo esc_html( ucwords( str_replace( [ '_', '-' ], ' ', $c['field'] ) ) ); ?>:
											<?php echo esc_html( $c['agreed'] ? __( 'agreed', 'emblem-studio-lite' ) : __( 'not ticked', 'emblem-studio-lite' ) ); ?>
											<?php if ( '' !== $c['text'] ) : ?>
												<button type="button" class="es-lead-toggle es-consent-toggle" aria-expanded="false" aria-controls="es-consent-<?php echo (int) $r->id; ?>-<?php echo (int) $ci; ?>"><?php esc_html_e( 'View wording', 'emblem-studio-lite' ); ?></button>
											<?php endif; ?>
										</p>
										<?php if ( '' !== $c['text'] ) : ?>
											<blockquote id="es-consent-<?php echo (int) $r->id; ?>-<?php echo (int) $ci; ?>" class="es-lead-consent-text" hidden><?php echo esc_html( $c['text'] ); ?></blockquote>
										<?php endif; ?>
									<?php endforeach; ?>
									<p class="es-lead-detail-none"><?php esc_html_e( 'This is the exact wording shown when they submitted, kept unchanged even if the form was edited since.', 'emblem-studio-lite' ); ?></p>
								<?php endif; ?>
							</div>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num"><?php /* translators: %1$d: current page number, %2$d: total number of pages */ printf( esc_html__( 'Page %1$d of %2$d', 'emblem-studio-lite' ), (int) $paged, (int) $pages ); ?></span>
				<span class="pagination-links">
					<?php
					$prev  = $paged > 1 ? add_query_arg( 'paged', $paged - 1, $filter_url ) : '#';
					$next  = $paged < $pages ? add_query_arg( 'paged', $paged + 1, $filter_url ) : '#';
					$first = add_query_arg( 'paged', 1, $filter_url );
					$last  = add_query_arg( 'paged', $pages, $filter_url );
					?>
					<a class="button <?php echo $paged <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url( $first ); ?>">«</a>
					<a class="button <?php echo $paged <= 1 ? 'disabled' : ''; ?>" href="<?php echo esc_url( $prev ); ?>">‹</a>
					<a class="button <?php echo $paged >= $pages ? 'disabled' : ''; ?>" href="<?php echo esc_url( $next ); ?>">›</a>
					<a class="button <?php echo $paged >= $pages ? 'disabled' : ''; ?>" href="<?php echo esc_url( $last ); ?>">»</a>
				</span>
			</div>
		</div>
	<?php endif; ?>
</div>
