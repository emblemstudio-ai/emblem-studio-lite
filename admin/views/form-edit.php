<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method; these variables are local to it.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters and post-redirect notice flags; this template changes nothing.
/** @var ?object $form */
$is_new = empty( $form );
$es_trashed = ! $is_new && ! empty( $form->trashed_at );
$f = (object) [
	'id'                   => $form->id ?? 0,
	'name'                 => $form->name ?? '',
	'slug'                 => $form->slug ?? '',
	'html'                 => $form->html ?? "<form>\n  <label>Email\n    <input type=\"email\" name=\"email\" required>\n  </label>\n  <button type=\"submit\">Subscribe</button>\n  <div data-esf-thankyou hidden>Thanks! You're subscribed.</div>\n</form>",
	'css'                  => $form->css ?? "form { display: grid; gap: .5rem; max-width: 320px; }\nbutton { padding: .5rem 1rem; }",
	'status'               => $form->status ?? 'inactive',
	'success_mode'         => $form->success_mode ?? 'inline_state',
	'success_message'      => $form->success_message ?? '',
	'success_redirect_url' => $form->success_redirect_url ?? '',
	'funnelkit_list_id'    => $form->funnelkit_list_id ?? '',
	'funnelkit_lists'      => isset( $form->funnelkit_lists ) ? ( json_decode( (string) $form->funnelkit_lists, true ) ?: [] ) : [],
	'funnelkit_tags'       => isset( $form->funnelkit_tags )  ? ( json_decode( (string) $form->funnelkit_tags,  true ) ?: [] ) : [],
	'field_mapping'        => isset( $form->field_mapping )   ? ( json_decode( (string) $form->field_mapping,   true ) ?: [] ) : [],
	'form_types'           => isset( $form ) ? Emblem_Studio_Form_Repo::types_for( $form ) : [ 'inline' ],
	'auto_trigger_config'  => isset( $form ) ? Emblem_Studio_Form_Repo::get_auto_trigger_config( $form ) : [],
	'use_shadow_dom'       => isset( $form ) ? ! empty( $form->use_shadow_dom ) : false,
	'use_design_system'    => isset( $form ) ? ! empty( $form->use_design_system ) : true,
	'popup_max_width'      => isset( $form ) ? (int) ( $form->popup_max_width ?? 720 ) : 720,
	'popup_fullscreen'     => isset( $form ) ? ! empty( $form->popup_fullscreen ) : false,
	'popup_close_theme'    => isset( $form ) ? Emblem_Studio_Form_Repo::close_theme( $form->popup_close_theme ?? 'light' ) : 'auto',
	'track_clicks'         => isset( $form ) ? ! empty( $form->track_clicks ) : true,
	'track_purchases'      => isset( $form ) ? ! empty( $form->track_purchases ) : false,
	'devices'              => Emblem_Studio_Form_Repo::devices_of( isset( $form ) ? ( $form->devices ?? null ) : null ),
	'funnelkit_enabled'    => isset( $form ) ? ! empty( $form->funnelkit_enabled ) : false,
	'funnelkit_contact_status' => Emblem_Studio_FunnelKit_Upsert::contact_status( $form->funnelkit_contact_status ?? null ),
	'active_from'          => isset( $form ) ? (string) ( $form->active_from  ?? '' ) : '',
	'active_until'         => isset( $form ) ? (string) ( $form->active_until ?? '' ) : '',
	'archived_at'          => $form->archived_at ?? null,
	'saas_form_id'         => $form->saas_form_id ?? null,
];

$dtl_from  = $f->active_from  !== '' ? substr( str_replace( ' ', 'T', $f->active_from  ), 0, 16 ) : '';
$dtl_until = $f->active_until !== '' ? substr( str_replace( ' ', 'T', $f->active_until ), 0, 16 ) : '';
$dr_special_labels = [
	'front_page' => __( 'Front page',     'emblem-studio-lite' ),
	'blog'       => __( 'Blog index',     'emblem-studio-lite' ),
	'404'        => __( '404 page',       'emblem-studio-lite' ),
	'search'     => __( 'Search results', 'emblem-studio-lite' ),
	'archive'    => __( 'Archives',       'emblem-studio-lite' ),
];
$dr_post_types = get_post_types( [ 'public' => true ], 'objects' );
unset( $dr_post_types['attachment'] );
$dr_presets = class_exists( 'Emblem_Studio_Preset_Repo' ) ? Emblem_Studio_Preset_Repo::all() : [];
$dr_lookup_titles = function ( string $post_type, array $ids ): array {
	$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
	if ( empty( $ids ) ) {
		return [];
	}
	$posts = get_posts( [
		'post_type'      => $post_type,
		'post__in'       => $ids,
		'posts_per_page' => count( $ids ),
		'orderby'        => 'post__in',
		'post_status'    => [ 'publish', 'private', 'draft', 'pending' ],
		'no_found_rows'  => true,
	] );
	$out = [];
	foreach ( $posts as $p ) {
		$out[ (int) $p->ID ] = $p->post_title !== '' ? $p->post_title : __( '(no title)', 'emblem-studio-lite' );
	}
	foreach ( $ids as $id ) {
		if ( ! isset( $out[ $id ] ) ) {
			/* translators: %d: ID of a selected post that no longer exists */
			$out[ $id ] = sprintf( __( '#%d (not found)', 'emblem-studio-lite' ), $id );
		}
	}
	return $out;
};
$dr_lookup_term_names = function ( string $taxonomy, array $ids ): array {
	$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
	if ( empty( $ids ) ) {
		return [];
	}
	$terms = get_terms( [
		'taxonomy'   => $taxonomy,
		'include'    => $ids,
		'hide_empty' => false,
		'orderby'    => 'include',
	] );
	$out = [];
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$out[ (int) $term->term_id ] = $term->name;
		}
	}
	foreach ( $ids as $id ) {
		if ( ! isset( $out[ $id ] ) ) {
			/* translators: %d: ID of a selected term that no longer exists */
			$out[ $id ] = sprintf( __( '#%d (not found)', 'emblem-studio-lite' ), $id );
		}
	}
	return $out;
};
$dr_presets_json = class_exists( 'Emblem_Studio_Preset_Repo' )
	? wp_json_encode( array_map( [ 'Emblem_Studio_Preset_Repo', 'to_admin_payload' ], $dr_presets ) )
	: '[]';

$dr_summarize = function ( array $filters ) use ( $dr_special_labels, $dr_post_types ): string {
	$parts = [];
	$specials = (array) ( $filters['specials'] ?? [] );
	if ( count( $specials ) === 1 ) {
		$parts[] = $dr_special_labels[ $specials[0] ] ?? $specials[0];
	} elseif ( count( $specials ) > 1 ) {
		/* translators: %d: number of special pages selected */
		$parts[] = sprintf( __( '%d special pages', 'emblem-studio-lite' ), count( $specials ) );
	}
	$pts = (array) ( $filters['post_types'] ?? [] );
	if ( count( $pts ) === 1 ) {
		$pt   = $pts[0];
		$name = isset( $dr_post_types[ $pt ] ) ? $dr_post_types[ $pt ]->labels->name : $pt;
		$parts[] = $name;
	} elseif ( count( $pts ) > 1 ) {
		/* translators: %d: number of post types selected */
		$parts[] = sprintf( __( '%d post types', 'emblem-studio-lite' ), count( $pts ) );
	}
	$ncat = count( (array) ( $filters['categories'] ?? [] ) );
	if ( $ncat > 0 ) {
		/* translators: %d: number of categories selected */
		$parts[] = sprintf( _n( '%d category', '%d categories', $ncat, 'emblem-studio-lite' ), $ncat );
	}
	$ntag = count( (array) ( $filters['tags'] ?? [] ) );
	if ( $ntag > 0 ) {
		/* translators: %d: number of tags selected */
		$parts[] = sprintf( _n( '%d tag', '%d tags', $ntag, 'emblem-studio-lite' ), $ntag );
	}
	$npost = count( (array) ( $filters['posts'] ?? [] ) );
	if ( $npost > 0 ) {
		/* translators: %d: number of posts selected */
		$parts[] = sprintf( _n( '%d post', '%d posts', $npost, 'emblem-studio-lite' ), $npost );
	}
	$npage = count( (array) ( $filters['pages'] ?? [] ) );
	if ( $npage > 0 ) {
		/* translators: %d: number of pages selected */
		$parts[] = sprintf( _n( '%d page', '%d pages', $npage, 'emblem-studio-lite' ), $npage );
	}
	$nurl = count( (array) ( $filters['urls'] ?? [] ) );
	if ( $nurl > 0 ) {
		/* translators: %d: number of URL patterns */
		$parts[] = sprintf( _n( '%d URL pattern', '%d URL patterns', $nurl, 'emblem-studio-lite' ), $nurl );
	}
	$nwc = count( (array) ( $filters['wc_pages'] ?? [] ) );
	if ( $nwc > 0 ) {
		/* translators: %d: number of WooCommerce pages selected */
		$parts[] = sprintf( _n( '%d WC page', '%d WC pages', $nwc, 'emblem-studio-lite' ), $nwc );
	}
	return implode( ', ', $parts );
};
$dr_summary_html_for = function ( array $rules ) use ( $dr_summarize ): string {
	$show_mode    = $rules['show_mode']    ?? 'all';
	$show_summary = $dr_summarize( $rules['show_filters'] ?? [] );
	$hide_summary = $dr_summarize( $rules['hide_filters'] ?? [] );
	if ( $show_mode === 'all' && $hide_summary === '' ) {
		return '<span class="es-dr-summary is-default">' . esc_html__( 'default: everywhere', 'emblem-studio-lite' ) . '</span>';
	}
	if ( $show_mode === 'all' ) {
		return '<span class="es-dr-summary is-custom">' . esc_html__( 'everywhere, except', 'emblem-studio-lite' ) . ' ' . esc_html( $hide_summary ) . '</span>';
	}
	if ( $show_mode === 'selected' && $show_summary === '' ) {
		return '<span class="es-dr-summary is-warning">' . esc_html__( 'nowhere (Show is set to Selected but no filters are picked)', 'emblem-studio-lite' ) . '</span>';
	}
	$html = '<span class="es-dr-summary is-custom">' . esc_html__( 'only', 'emblem-studio-lite' ) . ' ' . esc_html( $show_summary );
	if ( $hide_summary !== '' ) {
		$html .= ' &middot; ' . esc_html__( 'except', 'emblem-studio-lite' ) . ' ' . esc_html( $hide_summary );
	}
	$html .= '</span>';
	return $html;
};

$shell_data = [];
foreach ( Emblem_Studio_Form_Repo::auto_shells() as $shell ) {
	$cfg   = isset( $form ) ? Emblem_Studio_Form_Repo::get_shell_trigger_config( $form, $shell ) : Emblem_Studio_Form_Repo::sanitize_auto_trigger_config( [] );
	$rules = isset( $form ) ? Emblem_Studio_Display_Rules::get_for_form_shell( $form, $shell ) : Emblem_Studio_Display_Rules::defaults();
	$show  = $rules['show_filters'] ?? [];
	$hide  = $rules['hide_filters'] ?? [];
	$shell_data[ $shell ] = [
		'cfg'          => $cfg,
		'rules'        => $rules,
		'summary_html' => $dr_summary_html_for( $rules ),
		'titles'       => [
			'show' => [
				'posts' => $dr_lookup_titles( 'post', (array) ( $show['posts']      ?? [] ) ),
				'pages' => $dr_lookup_titles( 'page', (array) ( $show['pages']      ?? [] ) ),
				'cats'  => $dr_lookup_term_names( 'category', (array) ( $show['categories'] ?? [] ) ),
				'tags'  => $dr_lookup_term_names( 'post_tag', (array) ( $show['tags']       ?? [] ) ),
			],
			'hide' => [
				'posts' => $dr_lookup_titles( 'post', (array) ( $hide['posts']      ?? [] ) ),
				'pages' => $dr_lookup_titles( 'page', (array) ( $hide['pages']      ?? [] ) ),
				'cats'  => $dr_lookup_term_names( 'category', (array) ( $hide['categories'] ?? [] ) ),
				'tags'  => $dr_lookup_term_names( 'post_tag', (array) ( $hide['tags']       ?? [] ) ),
			],
		],
	];
}
if ( empty( $f->funnelkit_lists ) && ! empty( $f->funnelkit_list_id ) ) {
	$f->funnelkit_lists = [ (int) $f->funnelkit_list_id ];
}

if ( Emblem_Studio_Caps::has( 'ab' ) && ! $is_new ) {
	$ab_test     = Emblem_Studio_AB::running_test_for_form( (int) $f->id );
	$ab_variants = $ab_test ? Emblem_Studio_AB::live_variants_for_form( (int) $f->id ) : [];
	$ab_archived = Emblem_Studio_AB::archived_variants_for_form( (int) $f->id );
} else {
	$ab_test     = null;
	$ab_variants = [];
	$ab_archived = [];
}
$ab_running    = $ab_test && isset( $ab_variants['A'], $ab_variants['B'] );
$ab_day        = $ab_running ? Emblem_Studio_AB::test_day_for( $ab_test ) : 0;
$ab_archive_ct = count( $ab_archived );

$check_items = [];
if ( class_exists( 'Emblem_Studio_Asset_Checks' ) && ! $is_new ) {
	if ( $ab_running ) {
		$check_items = Emblem_Studio_Asset_Checks::run( (string) $ab_variants['A']->html, (string) $ab_variants['A']->css );
	} else {
		$check_items = Emblem_Studio_Asset_Checks::run( (string) $f->html, (string) $f->css );
	}
}
$check_groups = [
	'error'   => __( 'Will break', 'emblem-studio-lite' ),
	'warning' => __( 'Worth fixing', 'emblem-studio-lite' ),
];
?>
<div class="wrap emblem-studio-wrap">
	<script type="application/json" id="es-presets-data"><?php echo $dr_presets_json; // phpcs:ignore WordPress.Security.EscapeOutput -- wp_json_encode output, safe inside a script tag ?></script>
	<p class="es-back-link"><a href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio' ) ); ?>"><?php esc_html_e( '← Forms & Assets', 'emblem-studio-lite' ); ?></a></p>
	<h1><?php echo $is_new ? esc_html__( 'Add Form', 'emblem-studio-lite' ) : esc_html__( 'Edit Form', 'emblem-studio-lite' ); ?></h1>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="es-toast" role="status" aria-live="polite"><?php
			$check_count = count( $check_items );
			if ( $check_count > 0 ) {
				echo esc_html( sprintf(
					/* translators: %d: how many problems the Checks list found */
					_n( 'Asset saved, with %d problem', 'Asset saved, with %d problems', $check_count, 'emblem-studio-lite' ),
					$check_count
				) );
			} else {
				esc_html_e( 'Asset saved', 'emblem-studio-lite' );
			}
		?></div>
	<?php endif; ?>
	<?php if ( $es_trashed ) : ?>
		<div class="notice notice-error es-trashed-notice">
			<p>
				<strong><?php esc_html_e( 'In the trash.', 'emblem-studio-lite' ); ?></strong>
				<?php esc_html_e( 'You can look at everything here, but not save changes. Restore it to edit. It comes back switched off.', 'emblem-studio-lite' ); ?>
				<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_restore_form&back=edit&id=' . (int) $form->id ), 'es_restore_form_' . (int) $form->id ) ); ?>"><?php esc_html_e( 'Restore', 'emblem-studio-lite' ); ?></a>
			</p>
		</div>
	<?php endif; ?>
	<?php if ( isset( $_GET['untrashed'] ) && ! $es_trashed ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Restored from the trash. It is switched off. Turn it on when you are ready.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['stats_reset'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Stats for this form have been reset.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['duplicated'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Form duplicated. You\'re now editing the copy. Status is set to Inactive — flip it to Active when ready.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['restored_as_new'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Restored from a revision as a new form. The original form is untouched. Status is set to Inactive — flip it to Active when ready.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['periods_error'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['periods_error'] ) ) ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['test_started'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'A/B test started. Variants A and B are seeded with the current design — switch to variant B in the Design tab to edit it.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['test_ended'] ) ) :
		$ended = Emblem_Studio_AB::normalize_slot( sanitize_key( (string) wp_unslash( $_GET['test_ended'] ) ) );
		$msg = null !== $ended
			/* translators: %s: letter of the winning variant (A or B) */
			? sprintf( __( 'A/B test ended. Variant %s won and is now the live design. The other variant is archived.', 'emblem-studio-lite' ), $ended )
			: __( 'A/B test ended without a winner. Both variants are archived; the form has reverted to its pre-test design.', 'emblem-studio-lite' );
	?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['variant_restored'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Archived variant restored. A new A/B test is running — current design is slot A, restored variant is slot B.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['variant_restore_failed'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Could not restore: a test is already running, or the archived variant is missing.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['variant_deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Archived variant deleted.', 'emblem-studio-lite' ); ?></p></div>
	<?php endif; ?>

	<?php
	if ( ! $is_new && isset( $lock_nonce ) ) :
		$es_lock_token = isset( $lock_holder_token ) ? (string) $lock_holder_token : '';
		$es_lock_name  = isset( $lock_holder_name ) ? (string) $lock_holder_name : '';
		$es_lock_isme  = ! empty( $lock_holder_is_me );
	?>
		<script>
		window.EmblemStudioLock = {
			formId: <?php echo (int) $f->id; ?>,
			nonce: <?php echo wp_json_encode( $lock_nonce ); ?>,
			ajaxUrl: <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>,
			holderToken: <?php echo wp_json_encode( $es_lock_token ); ?>,
			holderName: <?php echo wp_json_encode( $es_lock_name ); ?>,
			holderIsMe: <?php echo $es_lock_isme ? 'true' : 'false'; ?>,
			formsUrl: <?php echo wp_json_encode( admin_url( 'admin.php?page=emblem-studio' ) ); ?>
		};
		</script>
		<div class="es-lock-modal" id="es-lock-modal" hidden>
			<div class="es-lock-card">
				<p class="es-lock-title"><?php esc_html_e( 'This asset is already being edited', 'emblem-studio-lite' ); ?></p>
				<p class="es-lock-text"><span class="es-lock-who"></span> <span class="es-lock-text-rest"><?php esc_html_e( 'has it open. If you take over, that session is locked out and loses unsaved changes.', 'emblem-studio-lite' ); ?></span></p>
				<div class="es-lock-actions">
					<button type="button" class="button es-lock-cancel"><?php esc_html_e( 'Cancel', 'emblem-studio-lite' ); ?></button>
					<button type="button" class="button es-lock-viewonly"><?php esc_html_e( 'View only', 'emblem-studio-lite' ); ?></button>
					<button type="button" class="button button-primary es-lock-takeover"><?php esc_html_e( 'Take over', 'emblem-studio-lite' ); ?></button>
				</div>
			</div>
		</div>
		<div class="es-lock-banner" id="es-lock-banner" hidden>
			<span class="es-lock-banner-text"></span>
			<button type="button" class="button button-small es-lock-takeback"><?php esc_html_e( 'Take editing back', 'emblem-studio-lite' ); ?></button>
			<button type="button" class="button button-small es-lock-reload"><?php esc_html_e( 'Reload', 'emblem-studio-lite' ); ?></button>
		</div>
		<div class="es-lock-modal" id="es-lock-boot-modal" hidden>
			<div class="es-lock-card">
				<p class="es-lock-title"><?php esc_html_e( 'Editing taken over', 'emblem-studio-lite' ); ?></p>
				<p class="es-lock-text es-lock-boot-text"></p>
				<div class="es-lock-actions">
					<button type="button" class="button es-lock-boot-dismiss"><?php esc_html_e( 'Continue read-only', 'emblem-studio-lite' ); ?></button>
					<button type="button" class="button button-primary es-lock-boot-takeback"><?php esc_html_e( 'Take editing back', 'emblem-studio-lite' ); ?></button>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="es-form-editor">
		<?php wp_nonce_field( 'es_save_form' ); ?>
		<input type="hidden" name="action" value="es_save_form">
		<input type="hidden" name="id" value="<?php echo (int) $f->id; ?>">
		<input type="hidden" name="lock_token" id="es-lock-token" value="">


		<div class="es-form-header" data-status="<?php echo esc_attr( $f->status ); ?>"<?php echo $ab_running ? ' data-test="running"' : ''; ?>>
			<div class="es-form-header-bar">
				<div class="es-form-header-left">
					<label for="es-name" class="es-form-header-name-label"><?php esc_html_e( 'Name', 'emblem-studio-lite' ); ?></label>
					<?php $es_name_ph_id = $f->id ?: Emblem_Studio_Form_Repo::next_id(); ?>
					<input id="es-name" name="name" type="text" class="es-form-header-name" value="<?php echo esc_attr( $f->name ); ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %d: asset id */ __( 'Asset %d', 'emblem-studio-lite' ), $es_name_ph_id ) ); ?>">
				</div>
				<div class="es-form-header-right">
					<?php if ( $ab_running ) : ?>
						<span class="es-test-pill" title="<?php esc_attr_e( 'A/B test is running. Both variants are live; visitors are bucketed 50/50.', 'emblem-studio-lite' ); ?>">
							<span class="es-test-pill-dot" aria-hidden="true"></span>
							<?php
							/* translators: %d: day number, starting at 1 */
							printf( esc_html__( 'TEST · day %d', 'emblem-studio-lite' ), (int) $ab_day );
							?>
						</span>
					<?php endif; ?>
					<?php $is_active = ( $f->status === 'active' ); ?>
					<span class="es-status-toggle">
						<input type="hidden" id="es-status" name="status" value="<?php echo $is_active ? 'active' : 'inactive'; ?>">
						<button type="button" class="es-status-switch" role="switch"
							aria-checked="<?php echo $is_active ? 'true' : 'false'; ?>"
							aria-label="<?php esc_attr_e( 'Active', 'emblem-studio-lite' ); ?>"></button>
						<span class="es-status-text"><?php echo $is_active ? esc_html__( 'Active', 'emblem-studio-lite' ) : esc_html__( 'Inactive', 'emblem-studio-lite' ); ?></span>
					</span>
					<?php if ( ! empty( $f->archived_at ) ) : ?>
						<span class="es-status-pill es-status-archived" title="<?php esc_attr_e( 'Archived — hidden from the normal lists and never renders, until restored. See Asset status below.', 'emblem-studio-lite' ); ?>">
							<?php esc_html_e( 'Archived', 'emblem-studio-lite' ); ?>
						</span>
					<?php endif; ?>
					<?php
					$eff_state = Emblem_Studio_Form_Repo::effective_state( $f );
					if ( in_array( $eff_state, array( 'active', 'scheduled', 'expired', 'ending' ), true ) ) :
						$hdr_fmt = get_option( 'date_format' ) . ' g:i A';
						$hdr_short = 'M j';
						if ( 'scheduled' === $eff_state ) {
							/* translators: %s: short date the schedule starts */
							$hdr_label = sprintf( __( 'Starts %s', 'emblem-studio-lite' ), mysql2date( $hdr_short, (string) $f->active_from ) );
							/* translators: %s: date and time the schedule starts */
							$hdr_title = sprintf( __( 'Active, but its schedule starts %s — not showing yet.', 'emblem-studio-lite' ), mysql2date( $hdr_fmt, (string) $f->active_from ) );
						} elseif ( 'expired' === $eff_state ) {
							/* translators: %s: short date the schedule ended */
							$hdr_label = sprintf( __( 'Ended %s', 'emblem-studio-lite' ), mysql2date( $hdr_short, (string) $f->active_until ) );
							/* translators: %s: date and time the schedule ended */
							$hdr_title = sprintf( __( 'Active, but its schedule ended %s — no longer showing.', 'emblem-studio-lite' ), mysql2date( $hdr_fmt, (string) $f->active_until ) );
						} elseif ( 'ending' === $eff_state ) {
							/* translators: %s: short date the schedule ends */
							$hdr_label = sprintf( __( 'Ends %s', 'emblem-studio-lite' ), mysql2date( $hdr_short, (string) $f->active_until ) );
							/* translators: %s: date and time the schedule ends */
							$hdr_title = sprintf( __( 'Showing now, but scheduled to end %s.', 'emblem-studio-lite' ), mysql2date( $hdr_fmt, (string) $f->active_until ) );
						} else {
							$hdr_label = __( 'Active', 'emblem-studio-lite' );
							$hdr_title = __( 'Active and showing now.', 'emblem-studio-lite' );
						}
					?>
						<span class="es-status-pill es-status-<?php echo esc_attr( $eff_state ); ?>" title="<?php echo esc_attr( $hdr_title ); ?>"><?php echo esc_html( $hdr_label ); ?></span>
					<?php endif; ?>
					<span class="es-save-group">
						<button type="submit" class="button button-primary" name="submit"<?php disabled( $es_trashed ); ?><?php echo $es_trashed ? ' title="' . esc_attr__( 'In the trash. Restore it to edit.', 'emblem-studio-lite' ) . '"' : ''; ?>><?php echo $is_new ? esc_html__( 'Create form', 'emblem-studio-lite' ) : esc_html__( 'Save', 'emblem-studio-lite' ); ?></button>
						<span class="es-dirty-flag" aria-live="polite"><?php esc_html_e( 'Unsaved', 'emblem-studio-lite' ); ?></span>
					</span>
				</div>
			</div>
			<style>
				/* The instant tooltip comes from the global [data-es-tip] handler
				   (admin.js) — no extra CSS bubble here. */
				.es-tab-locked { opacity: .6; }
				.es-tab-locked .es-tab-lock { font-size: 11px; }
				.es-revisions-upsell { text-align: center; padding: 2.5em 1em; }
				.es-revisions-upsell .button-primary { margin-top: .4em; }
			</style>
			<nav class="es-tabs" role="tablist">
				<a href="#design"   class="es-tab is-active" data-tab="design"   role="tab"><?php esc_html_e( 'Design',   'emblem-studio-lite' ); ?></a>
				<a href="#shells"   class="es-tab"           data-tab="shells"   role="tab"><?php esc_html_e( 'Shells',   'emblem-studio-lite' ); ?></a>
				<a href="#connect"  class="es-tab"           data-tab="connect"  role="tab"><?php esc_html_e( 'Connect',  'emblem-studio-lite' ); ?></a>
				<?php if ( Emblem_Studio_Caps::has( 'linked_forms' ) ) : ?>
				<a href="#linked"   class="es-tab"           data-tab="linked"   role="tab"><?php esc_html_e( 'Linked forms', 'emblem-studio-lite' ); ?></a>
				<?php endif; ?>
				<a href="#stats"     class="es-tab"           data-tab="stats"     role="tab"><?php esc_html_e( 'Stats',     'emblem-studio-lite' ); ?></a>
				<?php if ( Emblem_Studio_Caps::has( 'revisions' ) ) : ?>
				<a href="#revisions" class="es-tab"           data-tab="revisions" role="tab"><?php esc_html_e( 'Revisions', 'emblem-studio-lite' ); ?></a>
				<?php else : ?>
				<a href="#revisions" class="es-tab es-tab-locked" data-tab="revisions" role="tab" data-es-tip="<?php esc_attr_e( 'Connect a free account to unlock revision history.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Revisions', 'emblem-studio-lite' ); ?> <span class="es-tab-lock" aria-hidden="true">🔒</span></a>
				<?php endif; ?>
				<a href="#settings"  class="es-tab"           data-tab="settings"  role="tab"><?php esc_html_e( 'Settings',  'emblem-studio-lite' ); ?></a>
			</nav>
		</div>

		<section id="es-tab-design" class="es-tab-panel is-active" data-panel="design">
			<?php if ( $ab_running ) :
				$aw_status = Emblem_Studio_AB::auto_winner_status( (int) $f->id );
				$ab_test_obj = $ab_test;
				$ab_primary_cfg = ! empty( $ab_test->primary_metric ) ? (string) $ab_test->primary_metric : 'conversions';
				$ab_labels      = Emblem_Studio_AB::metric_labels( $ab_primary_cfg );
			?>
				<details class="es-ab-config" open>
					<summary>
						<span class="es-ab-config-summary-icon" aria-hidden="true">⚙</span>
						<span class="es-ab-config-summary-title"><?php esc_html_e( 'Test settings', 'emblem-studio-lite' ); ?></span>
						<span class="es-ab-config-summary-hint description"><?php esc_html_e( 'Traffic split + auto-declare thresholds', 'emblem-studio-lite' ); ?></span>
						<span class="es-ab-primary-metric-badge" title="<?php esc_attr_e( 'Auto-detected at test start based on whether the form has a <form> tag. Locks for the duration of the test.', 'emblem-studio-lite' ); ?>">
							<?php
							if ( $ab_primary_cfg === 'clicks' ) {
								esc_html_e( 'Optimizes for: Clicks', 'emblem-studio-lite' );
							} else {
								esc_html_e( 'Optimizes for: Conversions', 'emblem-studio-lite' );
							}
							?>
						</span>
					</summary>
					<div class="es-ab-config-body">
						<div class="es-ab-config-row">
							<label class="es-ab-config-label" for="es-ab-traffic-a"><?php esc_html_e( 'Traffic split', 'emblem-studio-lite' ); ?></label>
							<div class="es-ab-traffic-fields">
								<span class="es-ab-traffic-slot">A</span>
								<input type="number" id="es-ab-traffic-a" name="test_config[traffic_a]" class="small-text es-ab-traffic-input" data-side="A" min="1" max="99" value="<?php echo (int) $ab_variants['A']->traffic_weight; ?>">
								<span class="es-ab-traffic-unit">%</span>
								<span class="es-ab-traffic-sep">/</span>
								<span class="es-ab-traffic-slot">B</span>
								<input type="number" id="es-ab-traffic-b" class="small-text es-ab-traffic-input" data-side="B" min="1" max="99" value="<?php echo (int) $ab_variants['B']->traffic_weight; ?>">
								<span class="es-ab-traffic-unit">%</span>
								<span class="es-ab-traffic-note description"><?php esc_html_e( '(sum is locked to 100)', 'emblem-studio-lite' ); ?></span>
							</div>
						</div>

						<div class="es-ab-config-row">
							<label class="es-ab-config-label">
								<input type="checkbox" class="es-toggle-input" name="test_config[auto_declare]" value="1" <?php checked( ! empty( $ab_test_obj->auto_declare ) ); ?>>
								<?php esc_html_e( 'Auto-declare winner when all enabled conditions are met', 'emblem-studio-lite' ); ?>
							</label>
						</div>

						<?php
						$conditions = [
							'min_runtime_days' => [
								'label'    => __( 'Minimum runtime (days)', 'emblem-studio-lite' ),
								'value'    => $ab_test_obj->min_runtime_days,
								'step'     => 1,
								'min'      => 1,
								'max'      => 365,
								'status'   => $aw_status['runtime']     ?? null,
							],
							'min_conversions_per_variant' => [
								'label'    => $ab_labels['min_count_label'],
								'value'    => $ab_test_obj->min_conversions_per_variant,
								'step'     => 1,
								'min'      => 1,
								'max'      => 100000,
								'status'   => $aw_status['conversions'] ?? null,
							],
							'min_cr_gap_percent' => [
								'label'    => $ab_labels['gap_label'],
								'value'    => $ab_test_obj->min_cr_gap_percent,
								'step'     => 0.1,
								'min'      => 0,
								'max'      => 999.99,
								'status'   => $aw_status['gap']         ?? null,
							],
							'min_confidence_percent' => [
								'label'    => __( 'Min Bayesian confidence (%)', 'emblem-studio-lite' ),
								'value'    => $ab_test_obj->min_confidence_percent,
								'step'     => 0.1,
								'min'      => 50,
								'max'      => 99.99,
								'status'   => $aw_status['confidence']  ?? null,
							],
						];
						?>
						<div class="es-ab-conditions-grid">
							<?php foreach ( $conditions as $col => $cond ) :
								$enabled = $cond['value'] !== null;
								$status_met = $cond['status']['met'] ?? null;
							?>
								<div class="es-ab-condition<?php echo $status_met === true ? ' is-met' : ''; ?>">
									<label class="es-ab-condition-toggle">
										<input type="checkbox" class="es-toggle-input es-ab-condition-enable" name="test_config[enable_<?php echo esc_attr( $col ); ?>]" value="1" <?php checked( $enabled ); ?>>
										<span class="es-ab-condition-label"><?php echo esc_html( $cond['label'] ); ?></span>
									</label>
									<div class="es-ab-condition-input">
										<input type="number"
											name="test_config[<?php echo esc_attr( $col ); ?>]"
											value="<?php echo esc_attr( $cond['value'] !== null ? (string) $cond['value'] : '' ); ?>"
											step="<?php echo esc_attr( (string) $cond['step'] ); ?>"
											min="<?php echo esc_attr( (string) $cond['min'] ); ?>"
											max="<?php echo esc_attr( (string) $cond['max'] ); ?>"
											class="small-text">
									</div>
									<?php if ( $cond['status'] ) : ?>
										<span class="es-ab-condition-status <?php echo $status_met ? 'is-met' : 'is-not-met'; ?>">
											<span class="es-ab-condition-status-icon" aria-hidden="true"><?php echo $status_met ? '✓' : '·'; ?></span>
											<?php echo esc_html( $cond['status']['label'] ); ?>
										</span>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</details>
				<div class="es-ab-strip es-ab-strip--running">
					<div class="es-ab-tabs" role="tablist" aria-label="<?php esc_attr_e( 'A/B variants', 'emblem-studio-lite' ); ?>">
						<button type="button" class="es-ab-tab is-active" data-variant-slot="A" role="tab" aria-selected="true">
							<span class="es-ab-tab-slot">A</span>
							<span class="es-ab-tab-traffic"><?php echo (int) $ab_variants['A']->traffic_weight; ?>%</span>
						</button>
						<button type="button" class="es-ab-tab" data-variant-slot="B" role="tab" aria-selected="false">
							<span class="es-ab-tab-slot">B</span>
							<span class="es-ab-tab-traffic"><?php echo (int) $ab_variants['B']->traffic_weight; ?>%</span>
						</button>
					</div>
					<div class="es-ab-strip-meta">
						<span class="es-ab-strip-day">
							<?php
							/* translators: %d: day number */
							printf( esc_html__( 'Day %d', 'emblem-studio-lite' ), (int) $ab_day );
							?>
						</span>
						<span class="es-ab-strip-hint description"><?php esc_html_e( 'Editing variant ', 'emblem-studio-lite' ); ?><strong class="es-ab-strip-active-slot">A</strong></span>
						<?php if ( $ab_archive_ct > 0 ) : ?>
							<button type="button" class="button button-link es-ab-archive-toggle" aria-expanded="false" aria-controls="es-ab-archive-panel">
								<span class="dashicons dashicons-archive" aria-hidden="true"></span>
								<?php /* translators: %d: count */
								printf( esc_html__( 'Archive (%d)', 'emblem-studio-lite' ), (int) $ab_archive_ct ); ?>
							</button>
						<?php endif; ?>
						<?php
						$ab_design_end_url = function ( string $winner ) use ( $f ) {
							$path = 'admin-post.php?action=es_end_test&form_id=' . (int) $f->id;
							if ( $winner !== '' ) { $path .= '&winner=' . rawurlencode( $winner ); }
							return wp_nonce_url( admin_url( $path ), 'es_end_test_' . (int) $f->id );
						};
						?>
						<span class="es-ab-strip-declare">
							<span class="es-ab-strip-declare-label description"><?php esc_html_e( 'Declare winner:', 'emblem-studio-lite' ); ?></span>
							<a class="button button-small button-primary es-ab-declare-winner" data-winner="A" href="<?php echo esc_url( $ab_design_end_url( 'A' ) ); ?>">A</a>
							<a class="button button-small button-primary es-ab-declare-winner" data-winner="B" href="<?php echo esc_url( $ab_design_end_url( 'B' ) ); ?>">B</a>
							<a class="button button-small button-link-delete es-ab-declare-winner" data-winner="" href="<?php echo esc_url( $ab_design_end_url( '' ) ); ?>"><?php esc_html_e( 'End', 'emblem-studio-lite' ); ?></a>
						</span>
					</div>
				</div>
				<input type="hidden" name="ab_test_running" value="1">
			<?php elseif ( ! $is_new && Emblem_Studio_Caps::has( 'ab' ) ) : ?>
				<div class="es-ab-strip es-ab-strip--idle">
					<div class="es-ab-strip-meta">
						<strong><?php esc_html_e( 'No A/B test running.', 'emblem-studio-lite' ); ?></strong>
						<span class="description"><?php esc_html_e( 'Start a test to compare a variant against the current design. Stats will reset so the comparison runs apples-to-apples.', 'emblem-studio-lite' ); ?></span>
					</div>
					<div class="es-ab-strip-actions">
						<?php if ( $ab_archive_ct > 0 ) : ?>
							<button type="button" class="button button-link es-ab-archive-toggle" aria-expanded="false" aria-controls="es-ab-archive-panel">
								<span class="dashicons dashicons-archive" aria-hidden="true"></span>
								<?php /* translators: %d: count */
								printf( esc_html__( 'Archive (%d)', 'emblem-studio-lite' ), (int) $ab_archive_ct ); ?>
							</button>
						<?php endif; ?>
						<button type="button" class="button button-secondary es-ab-start-open">
							<?php esc_html_e( 'Start A/B test', 'emblem-studio-lite' ); ?>
						</button>
					</div>
				</div>

				<?php
				$ab_start_metric = Emblem_Studio_AB::detect_primary_metric( (string) $f->html );
				?>
				<div class="es-modal es-ab-start-modal" id="es-modal-ab-start" hidden>
					<div class="es-modal-backdrop es-ab-start-dismiss"></div>
					<div class="es-modal-dialog" role="dialog" aria-labelledby="es-ab-start-title" aria-modal="true">
						<button type="button" class="es-modal-close es-ab-start-dismiss" aria-label="<?php esc_attr_e( 'Close', 'emblem-studio-lite' ); ?>">&times;</button>
						<div class="es-ab-start-graphic" aria-hidden="true">
							<div class="es-ab-mini es-ab-mini--a">
								<span class="es-ab-mini-badge">A</span>
								<span class="es-ab-mini-h"></span><span class="es-ab-mini-l"></span><span class="es-ab-mini-l is-short"></span>
								<span class="es-ab-mini-btn"></span>
							</div>
							<div class="es-ab-start-split">
								<svg class="es-ab-start-split-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<path d="M12 3v5" /><path d="M12 8c0 3-6 3-6 7v3" /><path d="M12 8c0 3 6 3 6 7v3" />
								</svg>
								<span class="es-ab-start-split-label"><?php esc_html_e( 'Split traffic', 'emblem-studio-lite' ); ?></span>
							</div>
							<div class="es-ab-mini es-ab-mini--b">
								<span class="es-ab-mini-badge">B</span>
								<span class="es-ab-mini-h"></span><span class="es-ab-mini-l"></span><span class="es-ab-mini-l is-short"></span>
								<span class="es-ab-mini-btn"></span>
							</div>
						</div>
						<h3 id="es-ab-start-title"><?php esc_html_e( 'Start an A/B test?', 'emblem-studio-lite' ); ?></h3>
						<p class="es-ab-start-text">
							<?php
							if ( $ab_start_metric === 'clicks' ) {
								esc_html_e( 'Your current design is copied into Variant A and Variant B. Traffic is split between them (50/50 to start — adjustable while it runs) and the winner is decided by click-through rate. You can edit either variant and tune the rules once the test is running.', 'emblem-studio-lite' );
							} else {
								esc_html_e( 'Your current design is copied into Variant A and Variant B. Traffic is split between them (50/50 to start — adjustable while it runs) and the winner is decided by conversion rate. You can edit either variant and tune the rules once the test is running.', 'emblem-studio-lite' );
							}
							?>
						</p>
						<div class="es-ab-start-warning">
							<span class="dashicons dashicons-warning" aria-hidden="true"></span>
							<span><?php esc_html_e( 'Starting permanently resets this asset’s stats to zero so the comparison runs clean — this can’t be undone. Your captured leads are kept.', 'emblem-studio-lite' ); ?></span>
						</div>
						<div class="es-modal-actions es-ab-start-actions">
							<button type="button" class="button es-ab-start-dismiss"><?php esc_html_e( 'Cancel', 'emblem-studio-lite' ); ?></button>
							<button type="submit" class="button button-primary es-ab-start-confirm" name="ab_action" value="start"><?php esc_html_e( 'Start A/B test', 'emblem-studio-lite' ); ?></button>
						</div>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_new && $ab_archive_ct > 0 ) :
				$restore_url = function ( int $variant_id ) use ( $f ) {
					return wp_nonce_url(
						admin_url( 'admin-post.php?action=es_restore_variant&variant_id=' . $variant_id . '&form_id=' . (int) $f->id ),
						'es_restore_variant_' . $variant_id
					);
				};
				$delete_url = function ( int $variant_id ) use ( $f ) {
					return wp_nonce_url(
						admin_url( 'admin-post.php?action=es_delete_variant&variant_id=' . $variant_id . '&form_id=' . (int) $f->id ),
						'es_delete_variant_' . $variant_id
					);
				};
			?>
				<div id="es-ab-archive-panel" class="es-ab-archive-panel" hidden>
					<h4 class="es-ab-archive-title">
						<?php esc_html_e( 'Archived variants', 'emblem-studio-lite' ); ?>
						<span class="description"><?php esc_html_e( 'Restore an old design to test it against the current one. Restoring starts a new A/B test.', 'emblem-studio-lite' ); ?></span>
					</h4>
					<table class="es-ab-archive-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Variant', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'CR at archive', 'emblem-studio-lite' ); ?></th>
								<th><?php esc_html_e( 'Archived', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Actions', 'emblem-studio-lite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $ab_archived as $v ) :
								$archived_ts = ! empty( $v->archived_at ) ? strtotime( $v->archived_at ) : 0;
								$archived_label = $archived_ts ? wp_date( get_option( 'date_format', 'Y-m-d' ), $archived_ts ) : '—';
								$cr = $v->archive_conv_rate !== null ? number_format_i18n( (float) $v->archive_conv_rate, 1 ) . '%' : '—';
							?>
								<tr>
									<td>
										<span class="es-ab-archive-id">#<?php echo (int) $v->id; ?></span>
										<?php if ( $v->name ) : ?>
											<strong><?php echo esc_html( $v->name ); ?></strong>
										<?php endif; ?>
									</td>
									<td class="num"><?php echo esc_html( $cr ); ?></td>
									<td><?php echo esc_html( $archived_label ); ?></td>
									<td class="num">
										<?php if ( $ab_running ) : ?>
											<span class="description" title="<?php esc_attr_e( 'End the current test before restoring an archived variant.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Test running', 'emblem-studio-lite' ); ?></span>
										<?php else : ?>
											<a class="button button-small es-ab-archive-restore" href="<?php echo esc_url( $restore_url( (int) $v->id ) ); ?>"><?php esc_html_e( 'Restore', 'emblem-studio-lite' ); ?></a>
										<?php endif; ?>
										<a class="button button-small button-link-delete es-ab-archive-delete" href="<?php echo esc_url( $delete_url( (int) $v->id ) ); ?>"><?php esc_html_e( 'Delete', 'emblem-studio-lite' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>

			<div class="es-checks" id="es-checks" aria-live="polite"<?php echo $check_items ? '' : ' hidden'; ?>>
				<p class="es-checks-title"><?php esc_html_e( 'Checks', 'emblem-studio-lite' ); ?></p>
				<div class="es-checks-body">
					<?php foreach ( $check_groups as $check_level => $check_label ) :
						$level_items = array_values( array_filter( $check_items, static function ( $item ) use ( $check_level ) {
							return $item['level'] === $check_level;
						} ) );
						if ( ! $level_items ) {
							continue;
						}
					?>
						<div class="es-checks-group is-<?php echo esc_attr( $check_level ); ?>">
							<p class="es-checks-group-title"><?php echo esc_html( $check_label ); ?></p>
							<ul class="es-checks-list">
								<?php foreach ( $level_items as $check_item ) : ?>
									<li class="es-checks-item" data-check-id="<?php echo esc_attr( $check_item['id'] ); ?>">
										<span class="es-checks-message"><?php echo esc_html( $check_item['message'] ); ?></span>
										<span class="es-checks-fix"><?php echo esc_html( $check_item['fix'] ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="es-authoring-help">
				<p class="es-authoring-help-intro"><?php esc_html_e( 'Authoring this form by hand, or with an outside AI?', 'emblem-studio-lite' ); ?></p>
				<p class="description"><?php esc_html_e( 'Copy the specification to see exactly what an Emblem Studio form supports. To build it in your own ChatGPT, Claude or anything else, copy the AI prompt and paste it there. It points your AI at the current rules, so it never works from a stale copy.', 'emblem-studio-lite' ); ?></p>
				<p class="es-authoring-help-actions">
					<button type="button" class="es-copy es-authoring-link" data-es-copy="<?php echo esc_attr( Emblem_Studio_Authoring::human_spec() ); ?>"><?php esc_html_e( 'Copy form specifications', 'emblem-studio-lite' ); ?></button>
					<span class="es-authoring-help-sep" aria-hidden="true">·</span>
					<button type="button" class="es-copy es-authoring-link" data-es-copy="<?php echo esc_attr( Emblem_Studio_Authoring::ai_preprompt() ); ?>"><?php esc_html_e( 'Copy AI prompt', 'emblem-studio-lite' ); ?></button>
					<span class="es-authoring-help-sep" aria-hidden="true">·</span>
					<a class="es-authoring-link" href="<?php echo esc_url( Emblem_Studio_Authoring::prompt_page_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About the prompt', 'emblem-studio-lite' ); ?></a>
				</p>
			</div>

			<?php
			$design_width_html = '<div class="es-design-width" role="group" aria-label="' . esc_attr__( 'Preview width', 'emblem-studio-lite' ) . '">'
				. '<button type="button" data-w="320">320</button>'
				. '<button type="button" data-w="480">480</button>'
				. '<button type="button" data-w="768">768</button>'
				. '<button type="button" data-w="1024">1024</button>'
				. '<button type="button" data-w="fluid" class="is-active">' . esc_html__( 'Fluid', 'emblem-studio-lite' ) . '</button>'
				. '<input type="range" class="es-design-width-slider" min="280" max="2560" step="10" aria-label="' . esc_attr__( 'Custom width', 'emblem-studio-lite' ) . '">'
				. '<span class="es-design-width-label">' . esc_html__( 'Fluid', 'emblem-studio-lite' ) . '</span>'
				. '</div>';

			$design_test_html = '<div class="es-design-test" role="group" aria-label="' . esc_attr__( 'Preview testing', 'emblem-studio-lite' ) . '">'
				. '<label class="es-design-test-opt" title="' . esc_attr__( 'Make required fields block submission, like the live form.', 'emblem-studio-lite' ) . '"><input type="checkbox" class="es-design-validate"> ' . esc_html__( 'Enforce required', 'emblem-studio-lite' ) . '</label>'
				. '<label class="es-design-test-opt" title="' . esc_attr__( 'Actually create a lead and send it to your CRM.', 'emblem-studio-lite' ) . '"><input type="checkbox" class="es-design-send"> ' . esc_html__( 'Submit for real', 'emblem-studio-lite' ) . '</label>'
				. '</div>';

			$design_controls_kses = [
				'div'    => [ 'class' => true, 'role' => true, 'aria-label' => true ],
				'button' => [ 'type' => true, 'class' => true, 'data-w' => true ],
				'input'  => [ 'type' => true, 'class' => true, 'min' => true, 'max' => true, 'step' => true, 'aria-label' => true ],
				'span'   => [ 'class' => true ],
				'label'  => [ 'class' => true, 'title' => true ],
			];
			?>

			<?php if ( $ab_running ) :
				foreach ( [ 'A', 'B' ] as $slot ) :
					$v          = $ab_variants[ $slot ];
					$pane_class = 'es-ab-pane' . ( $slot === 'A' ? ' is-active' : '' );
			?>
				<div class="<?php echo esc_attr( $pane_class ); ?>" data-es-variant-pane="<?php echo esc_attr( $slot ); ?>">
					<textarea id="es-html-<?php echo esc_attr( $slot ); ?>" name="variants[<?php echo esc_attr( $slot ); ?>][html]" hidden><?php echo esc_textarea( (string) $v->html ); ?></textarea>
					<textarea id="es-css-<?php echo esc_attr( $slot ); ?>" name="variants[<?php echo esc_attr( $slot ); ?>][css]" hidden><?php echo esc_textarea( (string) $v->css ); ?></textarea>
				</div>
			<?php endforeach;
			$design_shells = Emblem_Studio_Form_Repo::types_for( $f );
			if ( empty( $design_shells ) ) { $design_shells = [ 'inline' ]; }
			$shell_label_map = [ 'inline' => __( 'Inline', 'emblem-studio-lite' ), 'popup-click' => __( 'Click popup', 'emblem-studio-lite' ), 'popup-auto' => __( 'Auto popup', 'emblem-studio-lite' ), 'ribbon' => __( 'Ribbon', 'emblem-studio-lite' ), 'slide-in' => __( 'Slide-in', 'emblem-studio-lite' ) ];
			?>
				<div class="es-design-preview" data-preview-url="<?php echo esc_url( Emblem_Studio_Preview::url_for( (int) $f->id ) ); ?>" data-is-new="0" data-ab="1">
					<div class="es-design-preview-bar">
						<span class="es-design-preview-tag" aria-hidden="true"><?php esc_html_e( 'Preview', 'emblem-studio-lite' ); ?></span>
						<div class="es-design-shells" role="group" aria-label="<?php esc_attr_e( 'Preview shell', 'emblem-studio-lite' ); ?>">
							<?php $first = true; foreach ( $design_shells as $sk ) : ?>
								<button type="button" class="es-design-shell<?php echo $first ? ' is-active' : ''; ?>" data-shell="<?php echo esc_attr( $sk ); ?>"><?php echo esc_html( $shell_label_map[ $sk ] ?? $sk ); ?></button>
							<?php $first = false; endforeach; ?>
						</div>
						<?php echo wp_kses( $design_width_html, $design_controls_kses ); ?>
						<?php echo wp_kses( $design_test_html, $design_controls_kses ); ?>
						<span class="es-design-preview-spacer"></span>
						<button type="button" class="button es-design-replay" id="es-design-replay" data-es-tip="<?php esc_attr_e( 'Replay entry animations', 'emblem-studio-lite' ); ?>"><span aria-hidden="true">↻</span> <?php esc_html_e( 'Replay', 'emblem-studio-lite' ); ?></button>
						<button type="button" class="button button-primary es-inspector-open" id="es-inspector-open"><?php esc_html_e( 'Open editor', 'emblem-studio-lite' ); ?> <span aria-hidden="true">⤢</span></button>
					</div>
					<div class="es-design-preview-stage">
						<iframe name="es-inline-preview-iframe" id="es-inline-preview-iframe" class="es-design-preview-frame" src="about:blank" title="<?php esc_attr_e( 'Asset preview', 'emblem-studio-lite' ); ?>"></iframe>
						<div class="es-design-placeholder" hidden></div>
						<div class="es-design-shell-hint" hidden></div>
						<div class="es-design-loader"><span class="es-design-spinner" aria-hidden="true"></span></div>
					</div>
				</div>
			<?php else : ?>
				<?php
				$design_shells = Emblem_Studio_Form_Repo::types_for( $f );
				if ( empty( $design_shells ) ) { $design_shells = [ 'inline' ]; }
				$shell_label_map = [ 'inline' => __( 'Inline', 'emblem-studio-lite' ), 'popup-click' => __( 'Click popup', 'emblem-studio-lite' ), 'popup-auto' => __( 'Auto popup', 'emblem-studio-lite' ), 'ribbon' => __( 'Ribbon', 'emblem-studio-lite' ), 'slide-in' => __( 'Slide-in', 'emblem-studio-lite' ) ];
				$design_empty = ( trim( (string) $f->html ) === '' );
				?>
				<textarea id="es-html" name="html" hidden><?php echo esc_textarea( (string) $f->html ); ?></textarea>
				<textarea id="es-css" name="css" hidden><?php echo esc_textarea( (string) $f->css ); ?></textarea>
				<div class="es-design-preview" data-preview-url="<?php echo $is_new ? '' : esc_url( Emblem_Studio_Preview::url_for( (int) $f->id ) ); ?>" data-is-new="<?php echo $is_new ? '1' : '0'; ?>" data-empty="<?php echo $design_empty ? '1' : '0'; ?>">
					<div class="es-design-preview-bar">
						<span class="es-design-preview-tag" aria-hidden="true"><?php esc_html_e( 'Preview', 'emblem-studio-lite' ); ?></span>
						<div class="es-design-shells" role="group" aria-label="<?php esc_attr_e( 'Preview shell', 'emblem-studio-lite' ); ?>">
							<?php $first = true; foreach ( $design_shells as $sk ) : ?>
								<button type="button" class="es-design-shell<?php echo $first ? ' is-active' : ''; ?>" data-shell="<?php echo esc_attr( $sk ); ?>"><?php echo esc_html( $shell_label_map[ $sk ] ?? $sk ); ?></button>
							<?php $first = false; endforeach; ?>
						</div>
						<?php echo wp_kses( $design_width_html, $design_controls_kses ); ?>
						<?php echo wp_kses( $design_test_html, $design_controls_kses ); ?>
						<span class="es-design-preview-spacer"></span>
						<button type="button" class="button es-design-replay" id="es-design-replay" data-es-tip="<?php esc_attr_e( 'Replay entry animations', 'emblem-studio-lite' ); ?>"><span aria-hidden="true">↻</span> <?php esc_html_e( 'Replay', 'emblem-studio-lite' ); ?></button>
						<?php if ( $is_new ) : ?>
							<button type="button" class="button button-primary es-design-create-edit"><?php esc_html_e( 'Open editor', 'emblem-studio-lite' ); ?> <span aria-hidden="true">⤢</span></button>
						<?php else : ?>
							<button type="button" class="button button-primary es-inspector-open" id="es-inspector-open"><?php esc_html_e( 'Open editor', 'emblem-studio-lite' ); ?> <span aria-hidden="true">⤢</span></button>
						<?php endif; ?>
					</div>
					<div class="es-design-preview-stage">
						<iframe name="es-inline-preview-iframe" id="es-inline-preview-iframe" class="es-design-preview-frame" src="about:blank" title="<?php esc_attr_e( 'Asset preview', 'emblem-studio-lite' ); ?>"></iframe>
						<div class="es-design-placeholder" hidden></div>
						<div class="es-design-shell-hint" hidden></div>
						<div class="es-design-loader"><span class="es-design-spinner" aria-hidden="true"></span></div>
					</div>
				</div>
			<?php endif; ?>
		</section>

		<section id="es-tab-shells" class="es-tab-panel" data-panel="shells">
			<p class="description es-shells-intro">
				<?php esc_html_e( 'Pick where this form can be embedded. Each enabled shell gets its own shortcode and its own stats.', 'emblem-studio-lite' ); ?>
			</p>

			<?php
			$popup_options_html = ( function () use ( $f ) {
				ob_start();
				?>
				<div class="es-popup-options">
					<div class="es-popup-option-label">
						<span class="es-dr-label"><?php esc_html_e( 'Popup max width', 'emblem-studio-lite' ); ?></span>
						<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Applies to click popup, auto popup, and slide-in. Capped at 92% of the viewport on small screens. Default: 720. Ignored when Full-screen is on.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
					</div>
					<div class="es-popup-option-label">
						<span class="es-dr-label"><?php esc_html_e( 'Full-screen popup', 'emblem-studio-lite' ); ?></span>
						<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'When on, the modal drops its max-width cap, padding, and rounded corners; your form HTML/CSS controls the full layout. The close button still overlays at the top-right.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
					</div>
					<div class="es-popup-option-field">
						<input type="number" name="popup_max_width" class="es-formlevel-sync es-popup-max-width" min="100" max="2000" step="10" value="<?php echo esc_attr( (string) $f->popup_max_width ); ?>" <?php disabled( $f->popup_fullscreen ); ?>> <span class="es-popup-unit">px</span>
					</div>
					<div class="es-popup-option-field">
						<label class="es-popup-toggle-label">
							<input type="checkbox" class="es-toggle-input es-popup-fullscreen" name="popup_fullscreen" value="1" <?php checked( $f->popup_fullscreen ); ?>>
							<span><?php esc_html_e( 'Fill the viewport', 'emblem-studio-lite' ); ?></span>
						</label>
					</div>
				</div>
				<?php
				return ob_get_clean();
			} )();

			if ( Emblem_Studio_Caps::has( 'auto_shells' ) ) {
				include EMBLEM_STUDIO_PATH . 'admin/views/_partials/shells-auto-selector.php';
			}
			/** @var array<string,array<string,string>> $shell_meta   Defined in the partial above (auto_shells only). */
			/** @var \Closure $render_shell_selector */
			/** @var \Closure $render_shell_settings */
			?>

			<div class="es-shells-list">

				<div class="es-shells-col es-shells-col-main">
					<div class="es-shells-col-head">
						<strong><?php esc_html_e( 'Can be combined', 'emblem-studio-lite' ); ?></strong>
						<span><?php esc_html_e( 'Pick any mix — these can all run on the same form.', 'emblem-studio-lite' ); ?></span>
					</div>

					<div class="es-shell-card" data-shell="inline" data-enabled="<?php echo in_array( 'inline', $f->form_types, true ) ? 'true' : 'false'; ?>">
						<label class="es-shell-card-header">
							<input type="checkbox" class="es-shell-toggle" name="form_types[]" value="inline" <?php checked( in_array( 'inline', $f->form_types, true ) ); ?>>
							<div class="es-shell-card-title">
								<strong><?php esc_html_e( 'Inline', 'emblem-studio-lite' ); ?></strong>
								<span class="es-shell-tagline"><?php esc_html_e( 'Paste anywhere in your content.', 'emblem-studio-lite' ); ?></span>
							</div>
						</label>
						<div class="es-shell-card-body">
							<?php if ( $is_new ) : ?>
								<em class="description"><?php esc_html_e( 'Shortcode appears here after you save the form.', 'emblem-studio-lite' ); ?></em>
							<?php else : $sc_inline = '[es-inline-' . (int) $f->id . ']'; ?>
								<code class="es-copy" data-es-copy="<?php echo esc_attr( $sc_inline ); ?>" title="<?php esc_attr_e( 'Click to copy', 'emblem-studio-lite' ); ?>"><?php echo esc_html( $sc_inline ); ?></code>
							<?php endif; ?>
						</div>
					</div>

					<div class="es-shell-card" data-shell="popup-click" data-enabled="<?php echo in_array( 'popup-click', $f->form_types, true ) ? 'true' : 'false'; ?>">
						<label class="es-shell-card-header">
							<input type="checkbox" class="es-shell-toggle" name="form_types[]" value="popup-click" id="es-form-type-popup-click" <?php checked( in_array( 'popup-click', $f->form_types, true ) ); ?>>
							<div class="es-shell-card-title">
								<strong><?php esc_html_e( 'Click popup', 'emblem-studio-lite' ); ?></strong>
								<span class="es-shell-tagline"><?php esc_html_e( 'Wrap a button, link, or text; clicking opens the form in a modal.', 'emblem-studio-lite' ); ?></span>
							</div>
						</label>
						<div class="es-shell-card-body">
							<?php if ( $is_new ) : ?>
								<em class="description"><?php esc_html_e( 'Shortcode appears here after you save the form.', 'emblem-studio-lite' ); ?></em>
							<?php else : $sc_popup = '[es-popup-' . (int) $f->id . ']Click here[/es-popup-' . (int) $f->id . ']'; ?>
								<code class="es-copy" data-es-copy="<?php echo esc_attr( $sc_popup ); ?>" title="<?php esc_attr_e( 'Click to copy', 'emblem-studio-lite' ); ?>"><?php echo esc_html( $sc_popup ); ?></code>
							<?php endif; ?>
							<div class="es-shell-card-options">
								<?php echo $popup_options_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<div class="es-close-theme-row es-close-theme-row--bare">
									<label class="es-dr-label" for="es-close-theme-popup-click" style="margin-bottom:4px;">
										<?php esc_html_e( 'Close button style', 'emblem-studio-lite' ); ?>
										<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Auto takes its color from whatever is behind the button, and keeps up if that changes. Light = white-on-dark glass, for dark forms. Dark = dark-on-light glass, for light forms. Applies to every close button this form renders.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
									</label>
									<select id="es-close-theme-popup-click" name="popup_close_theme" class="es-formlevel-sync es-close-theme-select">
										<option value="auto"  <?php selected( $f->popup_close_theme ?? 'light', 'auto'  ); ?>><?php esc_html_e( 'Auto (follows the background)', 'emblem-studio-lite' ); ?></option>
										<option value="light" <?php selected( $f->popup_close_theme ?? 'light', 'light' ); ?>><?php esc_html_e( 'Light (for dark form backgrounds)', 'emblem-studio-lite' ); ?></option>
										<option value="dark"  <?php selected( $f->popup_close_theme ?? 'light', 'dark'  ); ?>><?php esc_html_e( 'Dark (for light form backgrounds)', 'emblem-studio-lite' ); ?></option>
									</select>
									<p class="es-close-theme-auto-note"><?php esc_html_e( 'Inverts against whatever is behind it, and keeps up if that changes. Pick Light or Dark instead when the corner sits on a mid grey or on a busy photo.', 'emblem-studio-lite' ); ?></p>
								</div>
							</div>
						</div>
					</div>

					<?php if ( Emblem_Studio_Caps::has( 'auto_shells' ) ) { $render_shell_selector( 'popup-auto', $shell_meta['popup-auto'] ); } ?>
				</div>

				<?php if ( Emblem_Studio_Caps::has( 'auto_shells' ) ) : ?>
				<div class="es-shells-col es-shells-col-side">
					<div class="es-shells-col-head">
						<strong><?php esc_html_e( 'Pick one', 'emblem-studio-lite' ); ?></strong>
						<span><?php esc_html_e( 'Choosing one of these turns every other shell off.', 'emblem-studio-lite' ); ?></span>
					</div>

					<?php
					$render_shell_selector( 'ribbon', $shell_meta['ribbon'] );
					$render_shell_selector( 'slide-in', $shell_meta['slide-in'] );
					?>
				</div>
				<?php else : ?>
				<div class="es-shells-col es-shells-col-side">
					<div class="es-lite-upsell">
						<span class="es-lite-upsell-eyebrow"><?php esc_html_e( 'Free with an account', 'emblem-studio-lite' ); ?></span>
						<strong><?php esc_html_e( 'Auto popup, ribbon &amp; slide-in', 'emblem-studio-lite' ); ?></strong>
						<p><?php esc_html_e( 'Show a form automatically — on a delay, on scroll, or on exit-intent — as a popup, a sticky ribbon, or a slide-in. Unlocks free when you connect an Emblem Studio account.', 'emblem-studio-lite' ); ?></p>
					</div>
				</div>
				<?php endif; ?>

			</div>

			<?php if ( Emblem_Studio_Caps::has( 'auto_shells' ) ) : ?>
			<div class="es-shell-settings-wrap" id="es-shell-settings-wrap">
				<?php
				foreach ( $shell_meta as $shell => $meta ) {
					$render_shell_settings( $shell, $meta );
				}
				?>
			</div>
			<?php endif; ?>

			<svg class="es-shell-connector" id="es-shell-connector" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
				<path class="es-connector-path" fill="none"></path>
				<circle class="es-connector-dot" r="4.5"></circle>
				<polygon class="es-connector-arrow"></polygon>
			</svg>
		</section>

	<section id="es-tab-connect" class="es-tab-panel" data-panel="connect">
		<p class="description" style="max-width:680px;"><?php esc_html_e( 'Pick which destinations receive this form\'s leads. Each destination has its own active toggle — enable any combination. When FunnelKit is active, it pushes first and its contact ID is included in any webhook payload that fires after.', 'emblem-studio-lite' ); ?></p>

		<?php
		$fk_enabled    = ! empty( $f->funnelkit_enabled );
		$fk_asset_key  = ! empty( $f->saas_form_id ) ? 'saas:' . (int) $f->saas_form_id : 'wp:' . (int) ( $f->id ?? 0 );
		$fk_feed_state = class_exists( 'Emblem_Studio_FunnelKit_Form_Feed' )
			? Emblem_Studio_FunnelKit_Form_Feed::status( $fk_asset_key )
			: [ 'available' => false, 'managed' => false, 'feeds' => [] ];
		$fk_managed    = ! empty( $fk_feed_state['managed'] );
		$fk_pro        = defined( 'BWFAN_PRO_VERSION' ) || class_exists( 'BWFAN_Pro' );
		?>
		<div class="es-connect-card <?php echo ! $fk_managed && ! $fk_enabled ? 'is-destination-off' : ''; ?>">
			<header class="es-connect-card-head">
				<?php if ( ! $fk_managed ) : ?>
				<label class="es-connect-card-active">
					<input type="checkbox" class="es-toggle-input es-destination-toggle" name="funnelkit_enabled" value="1" <?php checked( $fk_enabled ); ?>>
					<span class="screen-reader-text"><?php esc_html_e( 'FunnelKit Automations active', 'emblem-studio-lite' ); ?></span>
				</label>
				<?php endif; ?>
				<div class="es-connect-card-titles">
					<h2 class="es-connect-card-title"><?php esc_html_e( 'FunnelKit Automations', 'emblem-studio-lite' ); ?></h2>
					<span class="es-connect-card-tag"><?php echo esc_html( $fk_managed ? __( 'Managed by FunnelKit Forms', 'emblem-studio-lite' ) : __( 'Direct integration', 'emblem-studio-lite' ) ); ?></span>
				</div>
			</header>
			<div class="es-connect-card-body">
		<?php if ( $fk_managed ) : ?>
			<?php if ( $fk_enabled ) : ?><input type="hidden" name="funnelkit_enabled" value="1"><?php endif; ?>
			<input type="hidden" name="funnelkit_contact_status" value="<?php echo esc_attr( $f->funnelkit_contact_status ); ?>">
			<?php foreach ( (array) $f->funnelkit_lists as $preserved_list_id ) : ?>
				<input type="hidden" name="funnelkit_lists[]" value="<?php echo (int) $preserved_list_id; ?>">
			<?php endforeach; ?>
			<input type="hidden" name="funnelkit_tags_csv" value="<?php echo esc_attr( implode( ',', (array) $f->funnelkit_tags ) ); ?>">
			<input type="hidden" name="field_mapping_json" value="<?php echo esc_attr( wp_json_encode( (object) $f->field_mapping ) ); ?>">
			<div class="notice notice-info inline" style="margin:0;">
				<p><strong><?php esc_html_e( 'This asset is managed by FunnelKit Forms.', 'emblem-studio-lite' ); ?></strong></p>
				<p><?php esc_html_e( 'FunnelKit owns its field mapping, contact status, lists and tags, automations, and any confirmation email. The direct settings are preserved and return if every matching feed is deactivated.', 'emblem-studio-lite' ); ?></p>
				<?php foreach ( (array) ( $fk_feed_state['feeds'] ?? [] ) as $feed ) : ?>
					<?php if ( ! empty( $feed['edit_url'] ) ) : ?>
						<p><a class="button button-secondary" href="<?php echo esc_url( $feed['edit_url'] ); ?>"><?php /* translators: %s: FunnelKit form feed title */ echo esc_html( sprintf( __( 'Edit %s in FunnelKit', 'emblem-studio-lite' ), $feed['title'] ?? __( 'Form Feed', 'emblem-studio-lite' ) ) ); ?></a></p>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<div class="notice inline <?php echo Emblem_Studio_FunnelKit::is_active() ? 'notice-success' : 'notice-warning'; ?>" style="margin:0 0 16px;">
				<p><strong><?php echo esc_html( Emblem_Studio_FunnelKit::is_active() ? __( 'Direct integration', 'emblem-studio-lite' ) : __( 'FunnelKit not connected', 'emblem-studio-lite' ) ); ?></strong></p>
				<p><?php esc_html_e( 'Emblem Studio creates, updates, and subscribes eligible contacts directly on this WordPress site.', 'emblem-studio-lite' ); ?></p>
			</div>
			<?php if ( $fk_pro ) : ?>
				<div class="notice notice-warning inline" style="margin:0 0 16px;"><p><?php esc_html_e( 'FunnelKit Pro is available, but no active Form Feed manages this asset. Direct sync still works. Use FunnelKit Automations > Forms when you want FunnelKit-owned double opt-in.', 'emblem-studio-lite' ); ?></p></div>
			<?php endif; ?>
		<?php
		$fk_lists = Emblem_Studio_FunnelKit::get_lists();
		$fk_tags  = Emblem_Studio_FunnelKit::get_tags();
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th><?php esc_html_e( 'Add new contacts as', 'emblem-studio-lite' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Add new contacts as', 'emblem-studio-lite' ); ?></legend>
						<label><input type="radio" name="funnelkit_contact_status" value="subscribed" <?php checked( $f->funnelkit_contact_status, 'subscribed' ); ?>> <?php esc_html_e( 'Subscribed', 'emblem-studio-lite' ); ?></label><br>
						<label><input type="radio" name="funnelkit_contact_status" value="unsubscribed" <?php checked( $f->funnelkit_contact_status, 'unsubscribed' ); ?>> <?php esc_html_e( 'Unsubscribed', 'emblem-studio-lite' ); ?></label>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Existing contacts keep their status.', 'emblem-studio-lite' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="es-fk-lists"><?php esc_html_e( 'Add to lists', 'emblem-studio-lite' ); ?></label></th>
				<td>
					<?php if ( empty( $fk_lists ) ) : ?>
						<p><em><?php esc_html_e( 'No FunnelKit lists detected. Create some in FunnelKit → Contacts → Lists.', 'emblem-studio-lite' ); ?></em></p>
					<?php else : ?>
						<div class="es-checkbox-group" id="es-fk-lists">
							<?php foreach ( $fk_lists as $l ) :
								$lid = (int) $l['id'];
								$lch = in_array( $lid, (array) $f->funnelkit_lists, true );
							?>
								<label class="es-checkbox-pill<?php echo $lch ? ' is-checked' : ''; ?>">
									<input type="checkbox" name="funnelkit_lists[]" value="<?php echo (int) $lid; ?>" <?php checked( $lch ); ?>>
									<span><?php echo esc_html( $l['name'] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Tick every list this form should add contacts to. Leave all unchecked to create the contact without joining a list.', 'emblem-studio-lite' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><label for="es-fk-tags-typer"><?php esc_html_e( 'Add tags', 'emblem-studio-lite' ); ?></label></th>
				<td>
					<?php
					$es_fk_known   = array_map( [ 'Emblem_Studio_Form_Repo', 'tag_key' ], array_column( $fk_tags, 'name' ) );
					$es_fk_pending = array_values( array_filter(
						Emblem_Studio_Form_Repo::all_funnelkit_tags(),
						static fn ( string $name ): bool => ! in_array( Emblem_Studio_Form_Repo::tag_key( $name ), $es_fk_known, true )
					) );
					?>
					<div class="es-tag-input"
						data-suggestions="<?php echo esc_attr( wp_json_encode( array_column( $fk_tags, 'name' ) ) ); ?>"
						data-pending="<?php echo esc_attr( wp_json_encode( $es_fk_pending ) ); ?>"
						data-value="<?php echo esc_attr( wp_json_encode( array_values( (array) $f->funnelkit_tags ) ) ); ?>">
						<div class="es-tag-chips"></div>
						<input id="es-fk-tags-typer" type="text" class="es-tag-typer"
							placeholder="<?php esc_attr_e( 'Type a tag…', 'emblem-studio-lite' ); ?>"
							autocomplete="off">
						<div class="es-tag-suggestions" style="display:none;"></div>
						<input type="hidden" name="funnelkit_tags_csv" value="<?php echo esc_attr( implode( ',', (array) $f->funnelkit_tags ) ); ?>">
					</div>
					<p class="description">
						<?php esc_html_e( 'Type to search. Enter, comma, or Tab adds. Backspace on empty removes. A tag is created in FunnelKit on the first signup that carries it, so tags used on your other assets are offered here before that, marked "not created yet". Tags are what FunnelKit automations listen for as triggers.', 'emblem-studio-lite' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<h2>
			<?php esc_html_e( 'Field mapping', 'emblem-studio-lite' ); ?>
			<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Click a form input on the right to select it, then click an empty FunnelKit slot on the left to assign it. Click ✕ to unmap. Auto-detection by name still applies when no mapping is set.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
		</h2>
		<?php
		$fk_grouped     = Emblem_Studio_FunnelKit::get_all_fields_grouped();
		$initial_fields = Emblem_Studio_Form_Parser::extract_fields( (string) $f->html );
		?>
		<div class="es-mapper"
			data-fk-groups="<?php echo esc_attr( wp_json_encode( $fk_grouped ) ); ?>"
			data-initial-fields="<?php echo esc_attr( wp_json_encode( $initial_fields ) ); ?>"
			data-mapping="<?php echo esc_attr( wp_json_encode( (object) $f->field_mapping ) ); ?>"
			data-html-source="#es-html">
			<div class="es-mapper-cols">
				<div class="es-mapper-fk"></div>
				<div class="es-mapper-form"></div>
			</div>
			<input type="hidden" name="field_mapping_json" value="<?php echo esc_attr( wp_json_encode( (object) $f->field_mapping ) ); ?>">
			</div>
			<?php endif; ?>
			</div>

		</div>

		<?php if ( class_exists( 'Emblem_Studio_Klaviyo_Admin' ) ) { require EMBLEM_STUDIO_PATH . 'admin/views/_partials/klaviyo-connect.php'; } ?>

		<?php
		$webhook_rows  = Emblem_Studio_Webhooks::for_form( $f );
		$webhook_limit = Emblem_Studio_Caps::limit( 'webhooks_per_asset' );
		$test_nonce    = wp_create_nonce( 'es_test_webhook' );
		?>
		<div class="es-connect-card">
			<header class="es-connect-card-head">
				<div class="es-connect-card-titles">
					<h2 class="es-connect-card-title"><?php esc_html_e( 'Webhooks', 'emblem-studio-lite' ); ?></h2>
					<span class="es-connect-card-tag"><?php esc_html_e( 'Sends each sign-up to an address you choose', 'emblem-studio-lite' ); ?></span>
				</div>
			</header>
			<?php if ( $webhook_limit === 1 ) : ?>
			<p class="description" style="margin-top:0;"><?php esc_html_e( 'Each sign-up is sent to the address below, right after it is saved. The address must start with https. If you add a secret, each request is signed with it, so the receiving side can check it came from this site (HMAC-SHA256, in the X-ES-Signature header). Lite sends to one address. Connect a free Emblem Studio account to send to as many as you need.', 'emblem-studio-lite' ); ?></p>
			<?php else : ?>
			<p class="description" style="margin-top:0;"><?php esc_html_e( 'Each sign-up is sent to every address below, right after it is saved. Add as many as you need. Each address must start with https. If you add a secret, each request is signed with it, so the receiving side can check it came from this site (HMAC-SHA256, in the X-ES-Signature header).', 'emblem-studio-lite' ); ?></p>
			<?php endif; ?>

			<div class="es-webhook-list" data-test-nonce="<?php echo esc_attr( $test_nonce ); ?>" data-limit="<?php echo (int) $webhook_limit; ?>">
				<?php foreach ( $webhook_rows as $i => $row ) : ?>
					<div class="es-webhook-row">
						<div class="es-webhook-row-head">
							<label class="es-webhook-active">
								<input type="checkbox" class="es-toggle-input" name="webhooks[<?php echo (int) $i; ?>][active]" value="1" <?php checked( ! empty( $row['active'] ) ); ?>>
								<span><?php esc_html_e( 'Active', 'emblem-studio-lite' ); ?></span>
							</label>
							<button type="button" class="button button-link-delete es-webhook-remove" title="<?php esc_attr_e( 'Remove this webhook', 'emblem-studio-lite' ); ?>">×</button>
						</div>
						<div class="es-webhook-grid">
							<div class="es-webhook-field es-webhook-field-url">
								<label><?php esc_html_e( 'URL', 'emblem-studio-lite' ); ?></label>
								<input type="url" name="webhooks[<?php echo (int) $i; ?>][url]" value="<?php echo esc_attr( $row['url'] ); ?>" placeholder="https://hooks.example.com/abc">
							</div>
							<div class="es-webhook-field es-webhook-field-secret">
								<label><?php esc_html_e( 'Signing secret', 'emblem-studio-lite' ); ?> <span class="es-webhook-opt">(<?php esc_html_e( 'optional', 'emblem-studio-lite' ); ?>)</span></label>
								<input type="text" name="webhooks[<?php echo (int) $i; ?>][secret]" value="<?php echo esc_attr( $row['secret'] ); ?>" placeholder="<?php esc_attr_e( 'any string; leave blank to skip HMAC', 'emblem-studio-lite' ); ?>">
							</div>
						</div>
						<div class="es-webhook-field">
							<label><?php esc_html_e( 'Custom headers', 'emblem-studio-lite' ); ?> <span class="es-webhook-opt">(<?php esc_html_e( 'one per line, "Key: value"', 'emblem-studio-lite' ); ?>)</span></label>
							<textarea name="webhooks[<?php echo (int) $i; ?>][headers]" rows="2" placeholder="Authorization: Bearer xxxxx&#10;X-Custom-Header: foo"><?php echo esc_textarea( $row['headers'] ); ?></textarea>
						</div>
						<div class="es-webhook-actions">
							<button type="button" class="button es-webhook-test"><?php esc_html_e( 'Send test', 'emblem-studio-lite' ); ?></button>
							<span class="es-webhook-test-result"></span>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<button type="button" class="button es-webhook-add"<?php echo ( $webhook_limit > 0 && count( $webhook_rows ) >= $webhook_limit ) ? ' hidden' : ''; ?>>+ <?php esc_html_e( 'Add webhook', 'emblem-studio-lite' ); ?></button>

			<template class="es-webhook-template">
				<div class="es-webhook-row">
					<div class="es-webhook-row-head">
						<label class="es-webhook-active">
							<input type="checkbox" class="es-toggle-input" name="webhooks[__INDEX__][active]" value="1" checked>
							<span><?php esc_html_e( 'Active', 'emblem-studio-lite' ); ?></span>
						</label>
						<button type="button" class="button button-link-delete es-webhook-remove" title="<?php esc_attr_e( 'Remove this webhook', 'emblem-studio-lite' ); ?>">×</button>
					</div>
					<div class="es-webhook-grid">
						<div class="es-webhook-field es-webhook-field-url">
							<label><?php esc_html_e( 'URL', 'emblem-studio-lite' ); ?></label>
							<input type="url" name="webhooks[__INDEX__][url]" placeholder="https://hooks.example.com/abc">
						</div>
						<div class="es-webhook-field es-webhook-field-secret">
							<label><?php esc_html_e( 'Signing secret', 'emblem-studio-lite' ); ?> <span class="es-webhook-opt">(<?php esc_html_e( 'optional', 'emblem-studio-lite' ); ?>)</span></label>
							<input type="text" name="webhooks[__INDEX__][secret]" placeholder="<?php esc_attr_e( 'any string; leave blank to skip HMAC', 'emblem-studio-lite' ); ?>">
						</div>
					</div>
					<div class="es-webhook-field">
						<label><?php esc_html_e( 'Custom headers', 'emblem-studio-lite' ); ?> <span class="es-webhook-opt">(<?php esc_html_e( 'one per line, "Key: value"', 'emblem-studio-lite' ); ?>)</span></label>
						<textarea name="webhooks[__INDEX__][headers]" rows="2" placeholder="Authorization: Bearer xxxxx&#10;X-Custom-Header: foo"></textarea>
					</div>
					<div class="es-webhook-actions">
						<button type="button" class="button es-webhook-test"><?php esc_html_e( 'Send test', 'emblem-studio-lite' ); ?></button>
						<span class="es-webhook-test-result"></span>
					</div>
				</div>
			</template>
		</div>
		</section>


		<section id="es-tab-stats" class="es-tab-panel" data-panel="stats">
			<?php if ( $is_new ) : ?>
				<div class="es-tab-empty">
					<p><em><?php esc_html_e( 'Save the form first, then come back here.', 'emblem-studio-lite' ); ?></em></p>
				</div>
			<?php else :
				$stats_enabled_types = $f->form_types;
				$stats_data_types    = Emblem_Studio_Reports::shells_with_data( (int) $f->id );
				$stats_render_types  = array_values( array_unique( array_merge( $stats_enabled_types, $stats_data_types ) ) );
				usort( $stats_render_types, function ( $a, $b ) {
					$order = [ 'inline' => 0, 'popup-click' => 1, 'popup-auto' => 2, 'ribbon' => 3, 'slide-in' => 4 ];
					return ( $order[ $a ] ?? 99 ) <=> ( $order[ $b ] ?? 99 );
				} );
				$stats_shell_labels = [
					'inline'      => __( 'Inline', 'emblem-studio-lite' ),
					'popup-click' => __( 'Click popup', 'emblem-studio-lite' ),
					'popup-auto'  => __( 'Auto popup', 'emblem-studio-lite' ),
					'ribbon'      => __( 'Ribbon', 'emblem-studio-lite' ),
					'slide-in'    => __( 'Slide-in', 'emblem-studio-lite' ),
				];
			?>
				<?php if ( $ab_running ) :
					$ab_totals      = Emblem_Studio_AB::variant_stats_for_form( (int) $f->id );
					$ab_leader      = Emblem_Studio_AB::leader_for_form( (int) $f->id );
					$ab_primary     = ! empty( $ab_test->primary_metric ) ? (string) $ab_test->primary_metric : 'conversions';
					$ab_label_count = $ab_primary === 'clicks' ? __( 'Clicks', 'emblem-studio-lite' ) : __( 'Conv', 'emblem-studio-lite' );
					$end_url = function ( string $winner ) use ( $f ) {
						$path = 'admin-post.php?action=es_end_test&form_id=' . (int) $f->id;
						if ( $winner !== '' ) { $path .= '&winner=' . rawurlencode( $winner ); }
						return wp_nonce_url( admin_url( $path ), 'es_end_test_' . (int) $f->id );
					};
				?>
					<div class="es-ab-banner">
						<div class="es-ab-banner-head">
							<span class="es-test-pill">
								<span class="es-test-pill-dot" aria-hidden="true"></span>
								<?php /* translators: %d: day number */
								printf( esc_html__( 'TEST · day %d', 'emblem-studio-lite' ), (int) $ab_day ); ?>
							</span>
							<h3 class="es-ab-banner-title"><?php esc_html_e( 'A/B test running', 'emblem-studio-lite' ); ?></h3>
						</div>
						<div class="es-ab-banner-variants">
							<?php foreach ( [ 'A', 'B' ] as $slot ) :
								$kv = $ab_totals[ $slot ];
								$is_leader = $ab_leader && $ab_leader['slot'] === $slot;
							?>
								<div class="es-ab-variant-card<?php echo $is_leader ? ' is-leader' : ''; ?>">
									<div class="es-ab-variant-card-head">
										<span class="es-ab-variant-letter"><?php echo esc_html( $slot ); ?></span>
										<?php if ( $is_leader ) : ?>
											<span class="es-ab-leader-tag">
												<?php /* translators: %s: lift percent */
												printf( esc_html__( 'Leader · +%s%%', 'emblem-studio-lite' ), esc_html( number_format_i18n( (float) $ab_leader['lift'], 2 ) ) ); ?>
											</span>
										<?php endif; ?>
									</div>
									<div class="es-ab-variant-card-stats">
										<div class="es-ab-stat">
											<span class="es-ab-stat-label"><?php echo esc_html( $ab_label_count ); ?></span>
											<span class="es-ab-stat-value"><?php echo (int) Emblem_Studio_AB::effective_successes( (array) $kv, $ab_primary ); ?></span>
										</div>
										<div class="es-ab-stat">
											<span class="es-ab-stat-label"><?php esc_html_e( 'Views', 'emblem-studio-lite' ); ?></span>
											<span class="es-ab-stat-value"><?php echo (int) $kv['views']; ?></span>
										</div>
										<div class="es-ab-stat">
											<span class="es-ab-stat-label"><?php esc_html_e( 'Rate', 'emblem-studio-lite' ); ?></span>
											<span class="es-ab-stat-value"><?php echo esc_html( number_format_i18n( Emblem_Studio_AB::effective_rate( (array) $kv, $ab_primary ), 1 ) ); ?>%</span>
										</div>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
						<div class="es-ab-banner-actions">
							<a class="button button-primary es-ab-declare-winner" data-winner="A" href="<?php echo esc_url( $end_url( 'A' ) ); ?>">
								<?php esc_html_e( 'Declare A winner', 'emblem-studio-lite' ); ?>
							</a>
							<a class="button button-primary es-ab-declare-winner" data-winner="B" href="<?php echo esc_url( $end_url( 'B' ) ); ?>">
								<?php esc_html_e( 'Declare B winner', 'emblem-studio-lite' ); ?>
							</a>
							<a class="button button-link-delete es-ab-declare-winner" data-winner="" href="<?php echo esc_url( $end_url( '' ) ); ?>">
								<?php esc_html_e( 'End without a winner', 'emblem-studio-lite' ); ?>
							</a>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( empty( $stats_render_types ) ) : ?>
					<div class="es-tab-empty">
						<p><?php esc_html_e( 'No shells enabled yet and no historical data. Enable a shell on the Shells tab to start collecting stats.', 'emblem-studio-lite' ); ?></p>
					</div>
				<?php else : ?>
					<?php
					$has_form       = Emblem_Studio_Form_Repo::primary_metric( (string) $f->html ) === 'conversions';
					$clicks_tracked = ! empty( $f->track_clicks );
					$vis            = Emblem_Studio_Reports::asset_visitors( (int) $f->id );
					?>
					<h3 class="es-stats-section-heading"><?php esc_html_e( 'Per shell', 'emblem-studio-lite' ); ?></h3>
						<?php if ( $ab_running ) : ?>
						<p style="margin:0 0 8px; font-size:12px; color:#0369a1;"><?php /* translators: %s: the words "whole asset", in bold */ printf( esc_html__( 'An A/B test is running across the %s — the A+B split appears under each shell that has traffic.', 'emblem-studio-lite' ), '<strong>' . esc_html__( 'whole asset', 'emblem-studio-lite' ) . '</strong>' ); ?></p>
						<?php endif; ?>
						<p style="margin:0 0 10px; font-size:12px; color:#6c7180;"><?php esc_html_e( 'Visitors (whole asset):', 'emblem-studio-lite' ); ?>
							<strong style="color:#353a52;"><?php echo esc_html( number_format_i18n( (int) $vis['unique_visitors'] ) ); ?></strong> <?php esc_html_e( 'unique', 'emblem-studio-lite' ); ?> ·
							<strong style="color:#353a52;"><?php echo esc_html( number_format_i18n( (int) $vis['new_visitors'] ) ); ?></strong> <?php esc_html_e( 'new', 'emblem-studio-lite' ); ?> ·
							<strong style="color:#353a52;"><?php echo esc_html( number_format_i18n( (int) $vis['returning_visitors'] ) ); ?></strong> <?php esc_html_e( 'returning', 'emblem-studio-lite' ); ?> ·
							<strong style="color:#353a52;"><?php echo esc_html( number_format_i18n( (int) $vis['unknown_views'] ) ); ?></strong> <?php esc_html_e( 'unknown', 'emblem-studio-lite' ); ?>
							<span style="color:#9aa0b0;">· <?php esc_html_e( 'anonymous, no IP · builds up from now · ~7-day estimate', 'emblem-studio-lite' ); ?></span></p>
					<table class="es-stats-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Shell', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Page views', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Trigger views', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Asset views', 'emblem-studio-lite' ); ?></th>
								<th class="num" title="<?php esc_attr_e( 'Distinct people who saw it (anonymous tag, no IP). Builds up from now on; ~7-day estimate.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Unique', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-conv"><?php esc_html_e( 'Form conv.', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-conv"><?php esc_html_e( 'Conv. rate', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-conv" title="<?php esc_attr_e( 'Sign-ups per person who signed up. Above ×1.00 means some people signed up more than once.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Per person', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-conv" title="<?php esc_attr_e( 'Visitors who started filling in the form (typed or picked an option) but never submitted. Count, then the share of engaged visitors who dropped off.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Drop-offs', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-conv" title="<?php esc_attr_e( 'Drop-offs vs asset views / vs unique visitors', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Drop-off rate', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-click"><?php esc_html_e( 'Clicks', 'emblem-studio-lite' ); ?></th>
								<th class="num es-col-click"><?php esc_html_e( 'Click rate', 'emblem-studio-lite' ); ?></th>
								<th class="num" title="<?php esc_attr_e( 'Bot user-agents dropped from view counts.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Bot Views', 'emblem-studio-lite' ); ?></th>
								<th class="num" title="<?php esc_attr_e( 'Submissions caught by the hidden honeypot field. Not sent to FunnelKit / webhooks.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Blocked Subs.', 'emblem-studio-lite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $stats_render_types as $shell ) :
								$k = Emblem_Studio_Reports::all_time( (int) $f->id, $shell );
							?>
								<tr>
									<td><span class="es-shell-pill es-shell-<?php echo esc_attr( $shell ); ?>"><?php echo esc_html( $stats_shell_labels[ $shell ] ?? $shell ); ?></span></td>
									<td class="num"><?php echo (int) $k['page_views']; ?></td>
									<td class="num"><?php echo $shell === 'popup-click' ? (int) $k['trigger_views'] : '<span class="dim">—</span>'; ?></td>
									<td class="num"><?php echo (int) $k['views']; ?></td>
									<td class="num"><?php echo (int) ( $k['unique_visitors'] ?? 0 ); ?></td>
									<td class="num es-col-conv"><?php echo $has_form ? (int) $k['conversions'] : '<span class="dim">—</span>'; ?></td>
									<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::rate_pair_html( (float) $k['conv_rate'], (float) $k['unique_conv_rate'], __( 'Conversion rate vs asset views — of the times shown, the share that converted', 'emblem-studio-lite' ), __( 'Conversion rate vs unique visitors — the share of people who signed up, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
									<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::per_person_html( (float) ( $k['conversions_per_person'] ?? 0 ) ) : '<span class="dim">—</span>' ); ?></td>
									<td class="num es-col-conv"><?php echo $has_form ? (int) $k['dropoffs'] : '<span class="dim">—</span>'; ?></td>
									<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::rate_pair_html( (float) $k['dropoff_rate_views'], (float) $k['dropoff_rate_unique'], __( 'Drop-off rate vs asset views — of the times shown, the share that started then left', 'emblem-studio-lite' ), __( 'Drop-off rate vs unique visitors — the share of people who started then left, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
									<td class="num es-col-click"><?php echo $clicks_tracked ? (int) $k['meaningful_clicks'] : '<span class="dim">—</span>'; ?></td>
									<td class="num es-col-click"><?php echo wp_kses_post( $clicks_tracked ? Emblem_Studio_Reports::rate_pair_html( (float) $k['click_rate'], (float) $k['click_rate_unique'], __( 'Click rate vs asset views — engaged clicks per time shown', 'emblem-studio-lite' ), __( 'Click rate vs unique visitors — the share of people who clicked, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
									<td class="num"><?php
										$bf_n = (int) ( $k['bot_filtered'] ?? 0 );
										if ( $bf_n > 0 ) {
											$bot_url = add_query_arg(
												[ 'page' => 'emblem-studio-reports', 'form_id' => (int) $f->id, 'range' => 'all' ],
												admin_url( 'admin.php' )
											) . '#bots';
											printf(
												'<a href="%s" title="%s">%s</a>',
												esc_url( $bot_url ),
												esc_attr__( 'See which bots — opens the breakdown filtered to this asset', 'emblem-studio-lite' ),
												esc_html( number_format_i18n( $bf_n ) )
											);
										} else {
											echo '<span class="dim">—</span>';
										}
									?></td>
									<td class="num"><?php
										if ( ! $has_form ) {
											echo '<span class="dim">—</span>';
										} else {
											$hp_n = (int) ( $k['honeypot_blocked'] ?? 0 );
											echo $hp_n > 0 ? esc_html( number_format_i18n( $hp_n ) ) : '<span class="dim">—</span>';
										}
									?></td>
								</tr>
								<?php if ( $ab_running ) :
									foreach ( [ 'A', 'B' ] as $slot ) :
										$kv = Emblem_Studio_Reports::all_time( (int) $f->id, $shell, $slot );
								?>
									<tr class="es-stats-variant-row">
										<td class="es-stats-variant-label">
											<span class="es-stats-variant-arrow" aria-hidden="true">↪</span>
											<span class="es-ab-variant-letter es-ab-variant-letter--inline"><?php echo esc_html( $slot ); ?></span>
										</td>
										<td class="num"><?php echo (int) $kv['page_views']; ?></td>
										<td class="num"><?php echo $shell === 'popup-click' ? (int) $kv['trigger_views'] : '<span class="dim">—</span>'; ?></td>
										<td class="num"><?php echo (int) $kv['views']; ?></td>
										<td class="num"><?php echo (int) ( $kv['unique_visitors'] ?? 0 ); ?></td>
										<td class="num es-col-conv"><?php echo $has_form ? (int) $kv['conversions'] : '<span class="dim">—</span>'; ?></td>
										<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::rate_pair_html( (float) $kv['conv_rate'], (float) $kv['unique_conv_rate'], __( 'Conversion rate vs asset views — of the times shown, the share that converted', 'emblem-studio-lite' ), __( 'Conversion rate vs unique visitors — the share of people who signed up, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
										<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::per_person_html( (float) ( $kv['conversions_per_person'] ?? 0 ) ) : '<span class="dim">—</span>' ); ?></td>
										<td class="num es-col-conv"><?php echo $has_form ? (int) $kv['dropoffs'] : '<span class="dim">—</span>'; ?></td>
										<td class="num es-col-conv"><?php echo wp_kses_post( $has_form ? Emblem_Studio_Reports::rate_pair_html( (float) $kv['dropoff_rate_views'], (float) $kv['dropoff_rate_unique'], __( 'Drop-off rate vs asset views — of the times shown, the share that started then left', 'emblem-studio-lite' ), __( 'Drop-off rate vs unique visitors — the share of people who started then left, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
										<td class="num es-col-click"><?php echo $clicks_tracked ? (int) $kv['meaningful_clicks'] : '<span class="dim">—</span>'; ?></td>
										<td class="num es-col-click"><?php echo wp_kses_post( $clicks_tracked ? Emblem_Studio_Reports::rate_pair_html( (float) $kv['click_rate'], (float) $kv['click_rate_unique'], __( 'Click rate vs asset views — engaged clicks per time shown', 'emblem-studio-lite' ), __( 'Click rate vs unique visitors — the share of people who clicked, counting each person once', 'emblem-studio-lite' ) ) : '<span class="dim">—</span>' ); ?></td>
										<td class="num"><span class="dim">—</span></td>
										<td class="num"><span class="dim">—</span></td>
									</tr>
								<?php endforeach; endif; ?>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio-reports&form_id=' . (int) $f->id ) ); ?>">
							<?php esc_html_e( 'Time series + filters in Reports', 'emblem-studio-lite' ); ?> <span aria-hidden="true">→</span>
						</a>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio-reports&form_id=' . (int) $f->id . '&range=all' ) . '#bots' ); ?>">
							<?php esc_html_e( 'Bot traffic breakdown', 'emblem-studio-lite' ); ?> <span aria-hidden="true">→</span>
						</a>
					</p>
				<?php endif; ?>

				<?php
				$clicks = Emblem_Studio_Reports::clicks_for_form( (int) $f->id );
				$total_clicks   = 0;
				$tagged_count   = 0;
				$untagged_count = 0;
				foreach ( $clicks as $r ) {
					$total_clicks += (int) $r['clicks'];
					$t = $r['target'];
					if ( $t === '__close__' || $t === '__backdrop__' ) {
						continue;
					}
					if ( $t === '__untagged__' ) {
						$untagged_count += (int) $r['clicks'];
					} else {
						$tagged_count += (int) $r['clicks'];
					}
				}
				$named_total = $tagged_count + $untagged_count;
				$untag_pct   = $named_total > 0 ? round( $untagged_count / $named_total * 100 ) : 0;
				$clicks_have_variants = false;
				foreach ( $clicks as $r ) {
					if ( (int) ( $r['clicks_a'] ?? 0 ) > 0 || (int) ( $r['clicks_b'] ?? 0 ) > 0 ) {
						$clicks_have_variants = true;
						break;
					}
				}
				$dropoff_steps = Emblem_Studio_Reports::dropoff_steps( $f );
				$step_variants = false;
				foreach ( $dropoff_steps['steps'] as $r ) {
					if ( $r['dropoffs_a'] > 0 || $r['dropoffs_b'] > 0 ) {
						$step_variants = true;
						break;
					}
				}
				?>
				<?php if ( ! empty( $dropoff_steps['steps'] ) ) :
					$top_step = $dropoff_steps['steps'][0];
					foreach ( $dropoff_steps['steps'] as $r ) {
						if ( $r['dropoffs'] > $top_step['dropoffs'] ) {
							$top_step = $r;
						}
					}
					$unmarked_share = $dropoff_steps['total'] > 0 ? round( $dropoff_steps['unmarked'] / $dropoff_steps['total'] * 100, 2 ) : 0;
					?>
					<h3 class="es-stats-section-heading"><?php esc_html_e( 'Where people left', 'emblem-studio-lite' ); ?></h3>
					<p class="es-clicks-summary">
						<?php esc_html_e( 'The step most people left on was', 'emblem-studio-lite' ); ?>
						<strong><?php echo esc_html( $top_step['step'] ); ?></strong>:
						<strong><?php echo esc_html( number_format_i18n( $top_step['dropoffs'] ) ); ?></strong>
						<?php
						/* translators: %s: total number of drop-offs */
						echo esc_html( sprintf( _n( 'of %s drop-off.', 'of %s drop-offs.', $dropoff_steps['total'], 'emblem-studio-lite' ), number_format_i18n( $dropoff_steps['total'] ) ) );
						?>
					</p>
					<table class="es-stats-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Step', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Left here', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Share of drop-offs', 'emblem-studio-lite' ); ?></th>
								<?php if ( $step_variants ) : ?>
									<th class="num" title="<?php esc_attr_e( 'Drop-offs while the visitor was seeing variant A.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'A', 'emblem-studio-lite' ); ?></th>
									<th class="num" title="<?php esc_attr_e( 'Drop-offs while the visitor was seeing variant B.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'B', 'emblem-studio-lite' ); ?></th>
								<?php endif; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $dropoff_steps['steps'] as $r ) : ?>
								<tr>
									<td><?php echo esc_html( $r['step'] ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( $r['dropoffs'] ) ); ?></td>
									<td class="num"><?php echo esc_html( (string) $r['share'] ); ?>%</td>
									<?php if ( $step_variants ) : ?>
										<td class="num"><?php echo esc_html( number_format_i18n( $r['dropoffs_a'] ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( $r['dropoffs_b'] ) ); ?></td>
									<?php endif; ?>
								</tr>
							<?php endforeach; ?>
							<?php if ( $dropoff_steps['unmarked'] > 0 ) : ?>
								<tr class="es-click-row-untagged">
									<td><?php esc_html_e( 'No step recorded', 'emblem-studio-lite' ); ?></td>
									<td class="num"><?php echo esc_html( number_format_i18n( $dropoff_steps['unmarked'] ) ); ?></td>
									<td class="num"><?php echo esc_html( (string) $unmarked_share ); ?>%</td>
									<?php if ( $step_variants ) : ?>
										<td></td><td></td>
									<?php endif; ?>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
					<p class="description">
						<?php esc_html_e( 'A drop-off is someone who started filling it in and left without sending. The step is the one on screen when they left, named by the data-es-step markers in the asset.', 'emblem-studio-lite' ); ?>
						<?php if ( $dropoff_steps['unmarked'] > 0 ) : ?>
							<?php esc_html_e( '"No step recorded" counts drop-offs from before the markers were added, or on a screen without one.', 'emblem-studio-lite' ); ?>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<h3 class="es-stats-section-heading"><?php esc_html_e( 'Clicks', 'emblem-studio-lite' ); ?></h3>
				<div class="es-clicks-toggle-row">
					<label class="es-clicks-toggle">
						<input type="checkbox" class="es-toggle-input" name="track_clicks" value="1" <?php checked( $f->track_clicks ); ?>>
						<?php esc_html_e( 'Track clicks on this form', 'emblem-studio-lite' ); ?>
					</label>
					<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Click tracking is for non-form assets — links and buttons that aren\'t part of a form. Those (plus the shell close button) are tracked automatically. The form itself — its submit button, fields and labels — is not tracked, because submitting and filling it in are already measured as conversions and engagement. To track a specific in-form element anyway, add a data-es-track=&quot;my-label&quot; attribute to it: that opts it in and names it in the table below. On auto-tracked elements the attribute just sets the name; without it, the visible text or element id is used.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
				</div>
				<?php if ( empty( $f->track_clicks ) ) : ?>
					<p><em><?php esc_html_e( 'Click tracking is off for this form. Turn it on above to start collecting.', 'emblem-studio-lite' ); ?></em></p>
				<?php elseif ( empty( $clicks ) ) : ?>
					<p><em><?php esc_html_e( 'No clicks recorded yet.', 'emblem-studio-lite' ); ?></em></p>
				<?php else : ?>
					<p class="es-clicks-summary">
						<strong><?php echo esc_html( number_format_i18n( $total_clicks ) ); ?></strong>
						<?php echo esc_html( _n( 'click', 'clicks', $total_clicks, 'emblem-studio-lite' ) ); ?>
						<span class="es-clicks-summary-sep">·</span>
						<strong><?php echo esc_html( number_format_i18n( $tagged_count ) ); ?></strong>
						<?php esc_html_e( 'on tagged elements', 'emblem-studio-lite' ); ?>
						<?php if ( $untagged_count > 0 ) : ?>
							<span class="es-clicks-summary-sep">·</span>
							<strong><?php echo esc_html( (string) $untag_pct ); ?>%</strong>
							<?php esc_html_e( 'untagged', 'emblem-studio-lite' ); ?>
							<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Clicks on elements that don\'t have a data-es-track attribute and that the auto-labeller couldn\'t name from visible text or id. Add data-es-track=&quot;my-label&quot; to those elements to bring them out of the untagged bucket.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s untagged?', 'emblem-studio-lite' ); ?>">?</button>
						<?php endif; ?>
					</p>
					<table class="es-stats-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Element', 'emblem-studio-lite' ); ?></th>
								<th><?php esc_html_e( 'Shell', 'emblem-studio-lite' ); ?></th>
								<th class="num"><?php esc_html_e( 'Clicks', 'emblem-studio-lite' ); ?></th>
								<?php if ( $clicks_have_variants ) : ?>
									<th class="num" title="<?php esc_attr_e( 'Clicks recorded while the visitor was seeing variant A.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'A', 'emblem-studio-lite' ); ?></th>
									<th class="num" title="<?php esc_attr_e( 'Clicks recorded while the visitor was seeing variant B.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'B', 'emblem-studio-lite' ); ?></th>
								<?php endif; ?>
								<th><?php esc_html_e( 'Last seen', 'emblem-studio-lite' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $clicks as $row ) :
								$target      = $row['target'];
								$is_close    = $target === '__close__';
								$is_back     = $target === '__backdrop__';
								$is_untag    = $target === '__untagged__';
								$is_excluded = $is_close || $is_back;
								$classes     = [];
								if ( $is_untag )    { $classes[] = 'es-click-row-untagged'; }
								if ( $is_excluded ) { $classes[] = 'es-click-row-excluded'; }
								$row_class   = $classes ? ' class="' . esc_attr( implode( ' ', $classes ) ) . '"' : '';
								if ( $is_close ) {
									$label = '<span class="dashicons dashicons-no-alt" style="font-size:1em; width:1em; height:1em;"></span> ' . esc_html__( 'Close button', 'emblem-studio-lite' );
								} elseif ( $is_back ) {
									$label = esc_html__( 'Backdrop (click outside)', 'emblem-studio-lite' );
								} elseif ( $is_untag ) {
									$label = esc_html__( '(untagged element)', 'emblem-studio-lite' );
								} else {
									$label = esc_html( $target );
								}
								if ( $is_excluded ) {
									$label .= ' <span class="es-click-excluded-tag" title="' . esc_attr__( 'A dismissal, not engagement — left out of the Clicks number on the Stats tab and the Forms & Assets list.', 'emblem-studio-lite' ) . '">' . esc_html__( 'not in Clicks total', 'emblem-studio-lite' ) . '</span>';
								}
							?>
								<tr<?php echo $row_class; // phpcs:ignore WordPress.Security.EscapeOutput ?>>
									<td><?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
									<td><span class="es-shell-pill es-shell-<?php echo esc_attr( $row['shell'] ); ?>"><?php echo esc_html( $stats_shell_labels[ $row['shell'] ] ?? $row['shell'] ); ?></span></td>
									<td class="num"><?php echo esc_html( number_format_i18n( $row['clicks'] ) ); ?></td>
									<?php if ( $clicks_have_variants ) : ?>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $row['clicks_a'] ?? 0 ) ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) ( $row['clicks_b'] ?? 0 ) ) ); ?></td>
									<?php endif; ?>
									<td><?php echo esc_html( mysql2date( strlen( (string) $row['last_at'] ) > 10 ? get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) : get_option( 'date_format' ), $row['last_at'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p class="es-clicks-legend">
						<?php esc_html_e( 'Rows marked “not in Clicks total” (the close button and clicking the backdrop) are dismissals. They’re listed here for reference but are deliberately left out of the Clicks numbers shown on the Stats tab and the Forms & Assets list.', 'emblem-studio-lite' ); ?>
						<?php if ( $clicks_have_variants ) : ?>
							<?php esc_html_e( 'A and B count the clicks that happened while the visitor was seeing that variant. They can add up to less than the total, because clicks from before the test started belong to neither.', 'emblem-studio-lite' ); ?>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</section>

		<section id="es-tab-revisions" class="es-tab-panel" data-panel="revisions">
			<?php if ( ! Emblem_Studio_Caps::has( 'revisions' ) ) : ?>
				<div class="es-tab-empty es-revisions-upsell">
					<p><strong><?php esc_html_e( 'Revision history is a free-account feature', 'emblem-studio-lite' ); ?></strong></p>
					<p><?php esc_html_e( 'Every save that changes your design can keep a snapshot you can compare against the current version and restore with one click.', 'emblem-studio-lite' ); ?></p>
					<p><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=emblem-studio-account' ) ); ?>"><?php esc_html_e( 'Connect a free account', 'emblem-studio-lite' ); ?></a></p>
					<p class="description"><?php esc_html_e( 'Good news: your revisions are already being saved quietly in the background — they’ll be waiting here the moment you connect.', 'emblem-studio-lite' ); ?></p>
				</div>
			<?php elseif ( $is_new ) : ?>
				<div class="es-tab-empty">
					<p><em><?php esc_html_e( 'Save the form once and your revision history starts here.', 'emblem-studio-lite' ); ?></em></p>
				</div>
			<?php else :
				$revisions = Emblem_Studio_Form_Revisions::list_for_form( (int) $f->id );

				$scheduled     = class_exists( 'Emblem_Studio_Form_Scheduled_Revisions' ) ? Emblem_Studio_Form_Scheduled_Revisions::list_for_form( (int) $f->id ) : [];
				$sched_queued  = array_values( array_filter( $scheduled, static fn( $s ) => Emblem_Studio_Form_Scheduled_Revisions::QUEUED === $s->status ) );
				$sched_history = array_values( array_filter( $scheduled, static fn( $s ) => Emblem_Studio_Form_Scheduled_Revisions::QUEUED !== $s->status ) );
				$sched_half    = ( ! empty( $sched_queued ) || isset( $_GET['es_sched'] ) ) ? 'scheduled' : 'past';
				$sched_result  = isset( $_GET['es_sched'] ) ? sanitize_text_field( wp_unslash( $_GET['es_sched'] ) ) : '';
				$sched_ab      = class_exists( 'Emblem_Studio_AB' ) && Emblem_Studio_AB::running_test_for_form( (int) $f->id );
				$date_fmt      = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
				if ( isset( $_GET['restored'] ) ) :
			?>
				<div class="notice notice-success inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'Revision restored. The previous current version is preserved at the top of the list.', 'emblem-studio-lite' ); ?></p></div>
			<?php endif; ?>

			<div class="es-sched-tabs" style="margin:0 0 1.2em;">
				<button type="button" class="button es-sched-tab<?php echo 'past' === $sched_half ? ' button-primary' : ''; ?>" data-half="past"><?php esc_html_e( 'Past revisions', 'emblem-studio-lite' ); ?></button>
				<button type="button" class="button es-sched-tab<?php echo 'scheduled' === $sched_half ? ' button-primary' : ''; ?>" data-half="scheduled">
					<?php esc_html_e( 'Scheduled revisions', 'emblem-studio-lite' ); ?><?php echo ! empty( $sched_queued ) ? ' (' . count( $sched_queued ) . ')' : ''; ?>
				</button>
			</div>

			<div class="es-sched-half" data-half="scheduled"<?php echo 'scheduled' === $sched_half ? '' : ' hidden'; ?>>
				<?php if ( 'queued' === $sched_result ) : ?>
					<div class="notice notice-success inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'Queued. Nothing on the live form has changed yet.', 'emblem-studio-lite' ); ?></p></div>
				<?php elseif ( 'applied' === $sched_result ) : ?>
					<div class="notice notice-success inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'Applied. The version it replaced is in Past revisions, so you can undo it.', 'emblem-studio-lite' ); ?></p></div>
				<?php elseif ( 'cancelled' === $sched_result ) : ?>
					<div class="notice notice-info inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'Cancelled. That change will not run.', 'emblem-studio-lite' ); ?></p></div>
				<?php elseif ( 'badtime' === $sched_result ) : ?>
					<div class="notice notice-error inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'That time has already passed, or was not a date and time. Pick a moment in the future.', 'emblem-studio-lite' ); ?></p></div>
				<?php elseif ( 'ab' === $sched_result || 'skipped' === $sched_result ) : ?>
					<div class="notice notice-error inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'An A/B test is running on this form. While it runs, visitors are shown variants rather than the form’s own content, so a change to it would be applied to something nobody sees.', 'emblem-studio-lite' ); ?></p></div>
				<?php endif; ?>

				<?php if ( $sched_ab ) : ?>
					<div class="notice notice-warning inline" style="margin:0 0 1em;"><p><?php esc_html_e( 'An A/B test is running. New changes cannot be scheduled, and anything already queued will be skipped rather than applied when its time comes.', 'emblem-studio-lite' ); ?></p></div>
				<?php endif; ?>

				<p class="description">
					<?php esc_html_e( 'Times are on this site’s clock. A change runs on the first page load after its time, so on a quiet site it may run a few minutes late. It runs late rather than not at all.', 'emblem-studio-lite' ); ?>
				</p>

				<?php
				$es_subforms = $es_subforms ?? [];
				?>
				<?php if ( ! $sched_ab ) :
					$es_sf         = 'es-sched-new-form';
					$es_subforms[] = $es_sf;
				?>
				<div class="es-sched-new" style="margin:1em 0; padding:1em; border:1px solid #dcdcde; background:#fff;">
					<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="action" value="es_schedule_change">
					<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="form_id" value="<?php echo (int) $f->id; ?>">
					<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'es_schedule_change_' . (int) $f->id ) ); ?>">
					<p style="margin:0 0 .6em;"><strong><?php esc_html_e( 'Schedule the form’s current content for a date', 'emblem-studio-lite' ); ?></strong></p>
					<p class="description" style="margin:0 0 .8em;"><?php esc_html_e( 'Save your edits first, then queue them here. The live form keeps what it has until the date you pick.', 'emblem-studio-lite' ); ?></p>
					<label style="margin-right:1em;">
						<?php esc_html_e( 'When', 'emblem-studio-lite' ); ?>
						<input type="datetime-local" form="<?php echo esc_attr( $es_sf ); ?>" name="apply_at" required>
					</label>
					<label style="margin-right:1em;">
						<?php esc_html_e( 'Name', 'emblem-studio-lite' ); ?>
						<input type="text" form="<?php echo esc_attr( $es_sf ); ?>" name="change_name" maxlength="191" placeholder="<?php esc_attr_e( 'Plain thank-you, no sale', 'emblem-studio-lite' ); ?>">
					</label>
					<button type="submit" form="<?php echo esc_attr( $es_sf ); ?>" class="button button-primary"><?php esc_html_e( 'Schedule revision', 'emblem-studio-lite' ); ?></button>
				</div>
				<?php endif; ?>

				<?php if ( empty( $scheduled ) ) : ?>
					<div class="es-tab-empty"><p><?php esc_html_e( 'Nothing scheduled yet.', 'emblem-studio-lite' ); ?></p></div>
				<?php else : ?>
					<?php foreach ( $sched_queued as $s ) :
						$moved  = Emblem_Studio_Form_Scheduled_Revisions::has_moved_on( $s );
						$cancel = wp_nonce_url(
							admin_url( 'admin-post.php?action=es_cancel_scheduled_change&form_id=' . (int) $f->id . '&change_id=' . (int) $s->id ),
							'es_cancel_scheduled_change_' . (int) $f->id . '_' . (int) $s->id
						);
						$apply = wp_nonce_url(
							admin_url( 'admin-post.php?action=es_apply_scheduled_change&form_id=' . (int) $f->id . '&change_id=' . (int) $s->id ),
							'es_apply_scheduled_change_' . (int) $f->id . '_' . (int) $s->id
						);
					?>
						<div style="margin:0 0 .8em; padding:.9em 1em; border:1px solid #dcdcde; background:#fff;">
							<p style="margin:0 0 .4em;">
								<strong><?php echo esc_html( mysql2date( $date_fmt, $s->apply_at ) ); ?></strong>
								&mdash; <?php echo esc_html( $s->name ? $s->name : __( 'Untitled change', 'emblem-studio-lite' ) ); ?>
							</p>
							<?php if ( true === $moved ) : ?>
								<p class="description" style="color:#8a6100;">
									<?php esc_html_e( 'Built before your latest save. Applying it will undo whatever you changed since. Cancel it and schedule a fresh one if that is not what you want.', 'emblem-studio-lite' ); ?>
								</p>
							<?php elseif ( null === $moved ) : ?>
								<p class="description">
									<?php esc_html_e( 'Cannot tell whether the form has changed since this was built.', 'emblem-studio-lite' ); ?>
								</p>
							<?php endif; ?>
							<div class="es-revision-previews es-sched-previews" data-preview-url="<?php echo esc_attr( Emblem_Studio_Preview::url_for( (int) $f->id ) ); ?>" data-change-id="<?php echo (int) $s->id; ?>" style="margin-top:.8em;">
								<div class="es-revision-preview-col">
									<div class="es-revision-pane-label">
										<strong><?php esc_html_e( 'How it looks now', 'emblem-studio-lite' ); ?></strong>
									</div>
									<iframe name="es-sched-now-<?php echo (int) $s->id; ?>" class="es-revision-preview-current" title="<?php esc_attr_e( 'How the form looks now', 'emblem-studio-lite' ); ?>" loading="lazy"></iframe>
								</div>
								<div class="es-revision-preview-col">
									<div class="es-revision-pane-label es-revision-pane-label-new">
										<strong><?php esc_html_e( 'After this change', 'emblem-studio-lite' ); ?></strong>
									</div>
									<iframe name="es-sched-after-<?php echo (int) $s->id; ?>" class="es-revision-preview-old" title="<?php esc_attr_e( 'How the form looks after this change', 'emblem-studio-lite' ); ?>" loading="lazy"></iframe>
								</div>
								<textarea class="es-sched-data-html" hidden aria-hidden="true"><?php echo esc_textarea( (string) $s->html ); ?></textarea>
								<textarea class="es-sched-data-css" hidden aria-hidden="true"><?php echo esc_textarea( (string) $s->css ); ?></textarea>
							</div>
							<p class="description" style="margin:0;"><?php esc_html_e( 'Press the button in either preview to see its thank-you state. Nothing is sent.', 'emblem-studio-lite' ); ?></p>
							<p style="margin:.5em 0 0;">
								<a href="<?php echo esc_url( $apply ); ?>" class="button" onclick="return confirm('<?php esc_attr_e( 'Apply this change to the live form now, instead of waiting for its date?', 'emblem-studio-lite' ); ?>');"><?php esc_html_e( 'Apply now', 'emblem-studio-lite' ); ?></a>
								<a href="<?php echo esc_url( $cancel ); ?>" class="button" onclick="return confirm('<?php esc_attr_e( 'Call this change off? It will not be applied.', 'emblem-studio-lite' ); ?>');"><?php esc_html_e( 'Cancel this change', 'emblem-studio-lite' ); ?></a>
							</p>
						</div>
					<?php endforeach; ?>

					<?php if ( ! empty( $sched_history ) ) : ?>
						<p class="description" style="margin-top:1.4em;"><strong><?php esc_html_e( 'Already run', 'emblem-studio-lite' ); ?></strong></p>
						<?php foreach ( $sched_history as $s ) : ?>
							<div style="margin:0 0 .5em; padding:.7em 1em; border:1px solid #f0f0f1; background:#fafafa;">
								<p style="margin:0;">
									<strong><?php echo esc_html( ucfirst( (string) $s->status ) ); ?></strong>
									&mdash; <?php echo esc_html( $s->name ? $s->name : __( 'Untitled change', 'emblem-studio-lite' ) ); ?>
									<span class="description"><?php /* translators: %s: date and time the change is due */ echo esc_html( sprintf( __( 'due %s', 'emblem-studio-lite' ), mysql2date( $date_fmt, $s->apply_at ) ) ); ?></span>
								</p>
								<?php if ( ! empty( $s->reason ) ) : ?>
									<p class="description" style="margin:.3em 0 0;"><?php echo esc_html( (string) $s->reason ); ?></p>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="es-sched-half" data-half="past"<?php echo 'past' === $sched_half ? '' : ' hidden'; ?>>
				<?php if ( empty( $revisions ) ) : ?>
					<div class="es-tab-empty">
						<p><?php esc_html_e( 'No revisions yet. The first one will appear here after your next save that changes HTML or CSS.', 'emblem-studio-lite' ); ?></p>
					</div>
				<?php else :
					$preview_url = Emblem_Studio_Preview::url_for( (int) $f->id );
				?>
					<p class="description es-revisions-intro">
						<?php
						printf(
							/* translators: %d = number of past revisions */
							esc_html( _n( '%d past version. Click to compare it against the current saved version.', '%d past versions. Click any to compare it against the current saved version.', count( $revisions ), 'emblem-studio-lite' ) ),
							count( $revisions )
						);
						?>
					</p>
					<textarea class="es-revisions-current-html" hidden aria-hidden="true"><?php echo esc_textarea( (string) $f->html ); ?></textarea>
					<textarea class="es-revisions-current-css" hidden aria-hidden="true"><?php echo esc_textarea( (string) $f->css ); ?></textarea>
					<ul class="es-revisions-list" data-preview-url="<?php echo esc_attr( $preview_url ); ?>" data-form-id="<?php echo (int) $f->id; ?>">
						<?php
						foreach ( $revisions as $rev ) :
							$author = $rev->created_by ? get_userdata( (int) $rev->created_by ) : null;
							$author_name = $author && $author->display_name ? $author->display_name : __( 'system', 'emblem-studio-lite' );
							$when = mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $rev->created_at );
							$restore_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=es_restore_revision&form_id=' . (int) $f->id . '&revision_id=' . (int) $rev->id ),
								'es_restore_revision_' . (int) $f->id . '_' . (int) $rev->id
							);
							$restore_as_new_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=es_restore_revision_as_new&form_id=' . (int) $f->id . '&revision_id=' . (int) $rev->id ),
								'es_restore_revision_as_new_' . (int) $f->id . '_' . (int) $rev->id
							);
							$export_revision_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=es_export_revision&form_id=' . (int) $f->id . '&revision_id=' . (int) $rev->id ),
								'es_export_revision_' . (int) $f->id . '_' . (int) $rev->id
							);
							$restore_as_variant_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=es_restore_revision_as_variant&form_id=' . (int) $f->id . '&revision_id=' . (int) $rev->id ),
								'es_restore_revision_as_variant_' . (int) $f->id . '_' . (int) $rev->id
							);
							$note_nonce = wp_create_nonce( 'es_revision_note_' . (int) $rev->id );
						?>
							<li class="es-revision" data-revision-id="<?php echo (int) $rev->id; ?>">
								<button type="button" class="es-revision-summary">
									<span class="es-revision-when"><?php echo esc_html( $when ); ?></span>
									<span class="es-revision-by"><?php
										/* translators: %s = author display name */
										printf( esc_html__( 'by %s', 'emblem-studio-lite' ), esc_html( $author_name ) );
									?></span>
									<?php if ( $rev->note ) : ?>
										<span class="es-revision-note-display">&ldquo;<?php echo esc_html( $rev->note ); ?>&rdquo;</span>
									<?php endif; ?>
									<span class="es-revision-chevron" aria-hidden="true">▾</span>
								</button>
								<div class="es-revision-body" hidden>
									<div class="es-revision-diff-block">
										<div class="es-revision-diff-section-label"><?php esc_html_e( 'HTML', 'emblem-studio-lite' ); ?></div>
										<div class="es-revision-pane-labels">
											<div class="es-revision-pane-label es-revision-pane-label-old">
												<strong><?php esc_html_e( 'Previous version', 'emblem-studio-lite' ); ?></strong>
												<span class="es-revision-pane-sub"><?php echo esc_html( $when ); ?></span>
											</div>
											<div class="es-revision-pane-label es-revision-pane-label-new">
												<strong><?php esc_html_e( 'Current version', 'emblem-studio-lite' ); ?></strong>
											</div>
										</div>
										<div class="es-revision-diff-scroll">
											<div class="es-revision-diff-grid" data-which="html"></div>
										</div>
									</div>
									<div class="es-revision-diff-block">
										<div class="es-revision-diff-section-label"><?php esc_html_e( 'CSS', 'emblem-studio-lite' ); ?></div>
										<div class="es-revision-pane-labels">
											<div class="es-revision-pane-label es-revision-pane-label-old">
												<strong><?php esc_html_e( 'Previous version', 'emblem-studio-lite' ); ?></strong>
												<span class="es-revision-pane-sub"><?php echo esc_html( $when ); ?></span>
											</div>
											<div class="es-revision-pane-label es-revision-pane-label-new">
												<strong><?php esc_html_e( 'Current version', 'emblem-studio-lite' ); ?></strong>
											</div>
										</div>
										<div class="es-revision-diff-scroll">
											<div class="es-revision-diff-grid" data-which="css"></div>
										</div>
									</div>
									<div class="es-revision-previews">
										<div class="es-revision-preview-col">
											<div class="es-revision-pane-label es-revision-pane-label-old">
												<strong><?php esc_html_e( 'Previous version', 'emblem-studio-lite' ); ?></strong>
												<span class="es-revision-pane-sub"><?php echo esc_html( $when ); ?></span>
											</div>
											<iframe name="es-rev-old-<?php echo (int) $rev->id; ?>" class="es-revision-preview-old" data-revision-id="<?php echo (int) $rev->id; ?>" title="<?php esc_attr_e( 'Previous version preview', 'emblem-studio-lite' ); ?>" loading="lazy"></iframe>
										</div>
										<div class="es-revision-preview-col">
											<div class="es-revision-pane-label es-revision-pane-label-new">
												<strong><?php esc_html_e( 'Current version', 'emblem-studio-lite' ); ?></strong>
												<span class="es-revision-pane-sub"><?php esc_html_e( 'what your form looks like right now', 'emblem-studio-lite' ); ?></span>
											</div>
											<iframe name="es-rev-cur-<?php echo (int) $rev->id; ?>" class="es-revision-preview-current" data-revision-id="<?php echo (int) $rev->id; ?>" title="<?php esc_attr_e( 'Current version preview', 'emblem-studio-lite' ); ?>" loading="lazy"></iframe>
										</div>
									</div>
									<p class="description" style="margin:.4em 0 0;">
										<?php esc_html_e( 'Press the button in either preview to see its thank-you state. Nothing is sent.', 'emblem-studio-lite' ); ?>
									</p>
									<div class="es-revision-actions">
										<a href="<?php echo esc_url( $restore_url ); ?>" class="button button-primary" onclick="return confirm('<?php esc_attr_e( 'Replace the current HTML/CSS with this revision? The version you have now will be saved as a new revision at the top of the list, so you can undo this.', 'emblem-studio-lite' ); ?>');"><?php esc_html_e( 'Replace current with this', 'emblem-studio-lite' ); ?></a>
										<a href="<?php echo esc_url( $restore_as_new_url ); ?>" class="button" title="<?php esc_attr_e( 'Create a new form using this revision\'s HTML/CSS combined with the source form\'s current settings. The original form is untouched.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Restore as new form', 'emblem-studio-lite' ); ?></a>
										<?php if ( ! $ab_running ) : ?>
											<a href="<?php echo esc_url( $restore_as_variant_url ); ?>" class="button es-revision-restore-as-variant" title="<?php esc_attr_e( 'Start a new A/B test using this revision as variant B; the current design becomes variant A.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Restore as variant', 'emblem-studio-lite' ); ?></a>
										<?php endif; ?>
										<?php if ( ! $sched_ab ) :
											$es_sf         = 'es-sched-rev-' . (int) $rev->id;
											$es_subforms[] = $es_sf;
										?>
											<span class="es-revision-schedule" style="display:inline-flex; align-items:center; gap:.3em;">
												<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="action" value="es_schedule_change">
												<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="form_id" value="<?php echo (int) $f->id; ?>">
												<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="revision_id" value="<?php echo (int) $rev->id; ?>">
												<input type="hidden" form="<?php echo esc_attr( $es_sf ); ?>" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'es_schedule_change_' . (int) $f->id ) ); ?>">
												<input type="datetime-local" form="<?php echo esc_attr( $es_sf ); ?>" name="apply_at" required aria-label="<?php esc_attr_e( 'Put this version back at', 'emblem-studio-lite' ); ?>">
												<button type="submit" form="<?php echo esc_attr( $es_sf ); ?>" class="button" title="<?php esc_attr_e( 'Put this version back on a date you choose, instead of now.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Schedule this version', 'emblem-studio-lite' ); ?></button>
											</span>
										<?php endif; ?>
										<a href="<?php echo esc_url( $export_revision_url ); ?>" class="button" title="<?php esc_attr_e( 'Download this revision as a JSON file. Uses the revision\'s HTML/CSS plus the form\'s current settings.', 'emblem-studio-lite' ); ?>"><?php esc_html_e( 'Export', 'emblem-studio-lite' ); ?></a>
										<button type="button" class="button es-revision-copy" data-copy-source="html" data-revision-id="<?php echo (int) $rev->id; ?>"><?php esc_html_e( 'Copy HTML', 'emblem-studio-lite' ); ?></button>
										<button type="button" class="button es-revision-copy" data-copy-source="css"  data-revision-id="<?php echo (int) $rev->id; ?>"><?php esc_html_e( 'Copy CSS',  'emblem-studio-lite' ); ?></button>
										<span class="es-revision-note-edit">
											<input type="text" class="es-revision-note-input" value="<?php echo esc_attr( $rev->note ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Add a note (optional)', 'emblem-studio-lite' ); ?>" data-revision-id="<?php echo (int) $rev->id; ?>" data-nonce="<?php echo esc_attr( $note_nonce ); ?>" maxlength="191">
										</span>
									</div>
									<textarea class="es-revision-data-html" data-revision-id="<?php echo (int) $rev->id; ?>" hidden aria-hidden="true"><?php echo esc_textarea( (string) $rev->html ); ?></textarea>
									<textarea class="es-revision-data-css" data-revision-id="<?php echo (int) $rev->id; ?>" hidden aria-hidden="true"><?php echo esc_textarea( (string) $rev->css ); ?></textarea>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
			<script>
			/* The two halves of the Revisions tab. Plain show/hide: the data for
			   both is already on the page, so switching is instant and there is
			   nothing to fetch. */
			( function () {
				var tabs = document.querySelectorAll( '.es-sched-tab' );
				var halves = document.querySelectorAll( '.es-sched-half' );
				tabs.forEach( function ( t ) {
					t.addEventListener( 'click', function () {
						var want = t.getAttribute( 'data-half' );
						tabs.forEach( function ( x ) { x.classList.toggle( 'button-primary', x === t ); } );
						halves.forEach( function ( h ) { h.hidden = h.getAttribute( 'data-half' ) !== want; } );
					} );
				} );
			} )();
			</script>
			<?php endif; ?>
		</section>

		<section id="es-tab-settings" class="es-tab-panel" data-panel="settings">
			<table class="form-table" role="presentation">
				<tr>
					<th>
						<label for="es-use-shadow-dom"><?php esc_html_e( 'Shadow DOM', 'emblem-studio-lite' ); ?></label>
						<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Off (default): the form inherits theme typography and button styles; your form CSS can also leak out to the page. On: complete style isolation — theme CSS can\'t reach in and your form CSS stays contained.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
					</th>
					<td>
						<label style="display:inline-flex; align-items:center; gap:0.5rem;">
							<input type="checkbox" class="es-toggle-input" id="es-use-shadow-dom" name="use_shadow_dom" value="1" <?php checked( $f->use_shadow_dom ); ?>>
							<?php esc_html_e( 'Isolate this form from theme styles', 'emblem-studio-lite' ); ?>
						</label>
					</td>
				</tr>
				<?php if ( Emblem_Studio_Caps::has( 'design_system' ) ) : ?>
				<tr>
					<th>
						<label for="es-use-design-system"><?php esc_html_e( 'Design System', 'emblem-studio-lite' ); ?></label>
						<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'On (default): this form inherits the shared Design System CSS (buttons, containers, backgrounds) edited under Emblem Studio → Design System. Off: style this form entirely on its own.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
					</th>
					<td>
						<label style="display:inline-flex; align-items:center; gap:0.5rem;">
							<input type="checkbox" class="es-toggle-input" id="es-use-design-system" name="use_design_system" value="1" <?php checked( $f->use_design_system ); ?>>
							<?php esc_html_e( 'Inherit the shared Design System CSS', 'emblem-studio-lite' ); ?>
						</label>
					</td>
				</tr>
				<?php endif; ?>
				<tr>
					<th>
						<?php esc_html_e( 'Devices', 'emblem-studio-lite' ); ?>
						<button type="button" class="es-help" data-tip="<?php esc_attr_e( 'Which devices this asset shows on. All three by default. The device is read from the visitor\'s browser, the same way the stats sort views by device. The preview always shows the asset.', 'emblem-studio-lite' ); ?>" aria-label="<?php esc_attr_e( 'What\'s this?', 'emblem-studio-lite' ); ?>">?</button>
					</th>
					<td>
						<input type="hidden" name="devices_present" value="1">
						<?php
						$es_device_labels = [
							'desktop' => __( 'Desktop', 'emblem-studio-lite' ),
							'tablet'  => __( 'Tablet', 'emblem-studio-lite' ),
							'mobile'  => __( 'Mobile', 'emblem-studio-lite' ),
						];
						foreach ( $es_device_labels as $es_device => $es_device_label ) :
							?>
							<label style="display:inline-flex; align-items:center; gap:0.5rem; margin-right:1.25rem;">
								<input type="checkbox" class="es-toggle-input" name="devices[]" value="<?php echo esc_attr( $es_device ); ?>" <?php checked( in_array( $es_device, $f->devices, true ) ); ?>>
								<?php echo esc_html( $es_device_label ); ?>
							</label>
						<?php endforeach; ?>
						<?php if ( empty( $f->devices ) ) : ?>
							<p class="description"><?php esc_html_e( 'Switched off on every device, so no visitor sees this asset.', 'emblem-studio-lite' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<?php if ( Emblem_Studio_Caps::has( 'schedule_window' ) ) : ?>
			<?php
			include EMBLEM_STUDIO_PATH . 'admin/views/_partials/schedule-periods.php';
			?>
			<?php include EMBLEM_STUDIO_PATH . 'admin/views/_partials/schedule-window.php'; ?>
			<?php else : ?>
			<h2><?php esc_html_e( 'Schedule', 'emblem-studio-lite' ); ?></h2>
			<div class="es-lite-upsell" style="max-width:520px;">
				<span class="es-lite-upsell-eyebrow"><?php esc_html_e( 'Free with an account', 'emblem-studio-lite' ); ?></span>
				<strong><?php esc_html_e( 'Schedule when a form shows', 'emblem-studio-lite' ); ?></strong>
				<p><?php esc_html_e( 'Set a start and end date so a form appears and disappears on its own. Unlocks free when you connect an Emblem Studio account.', 'emblem-studio-lite' ); ?></p>
			</div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'After submit', 'emblem-studio-lite' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th><?php esc_html_e( 'Thank-you behavior', 'emblem-studio-lite' ); ?></th>
					<td>
						<label><input type="radio" name="success_mode" value="inline_state"   <?php checked( $f->success_mode, 'inline_state' );   ?> data-es-success-mode> <?php esc_html_e( 'Show the form\'s inline thank-you state (element with data-esf-thankyou)', 'emblem-studio-lite' ); ?></label><br>
						<label><input type="radio" name="success_mode" value="redirect"       <?php checked( $f->success_mode, 'redirect' );       ?> data-es-success-mode> <?php esc_html_e( 'Redirect to a URL', 'emblem-studio-lite' ); ?></label>
					</td>
				</tr>
				<tr class="es-success-field es-success-field-redirect">
					<th><label for="es-success-redirect-url"><?php esc_html_e( 'Redirect URL', 'emblem-studio-lite' ); ?></label></th>
					<td><input id="es-success-redirect-url" name="success_redirect_url" type="url" class="regular-text" value="<?php echo esc_attr( $f->success_redirect_url ); ?>" placeholder="https://"></td>
				</tr>
			</table>

			<?php if ( ! $is_new ) : ?>
				<h2><?php esc_html_e( 'Export this form', 'emblem-studio-lite' ); ?></h2>
				<p class="description" style="margin:0 0 10px;"><?php esc_html_e( 'Download the form\'s HTML, CSS, and every per-form setting as a JSON file. Import it on another site (or this one) to recreate the form. Stats and leads are not included.', 'emblem-studio-lite' ); ?></p>
				<p>
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_export_form&id=' . (int) $f->id ), 'es_export_form_' . (int) $f->id ) ); ?>">
						<?php esc_html_e( 'Download JSON', 'emblem-studio-lite' ); ?> <span aria-hidden="true">↓</span>
					</a>
				</p>
			<?php endif; ?>

			<?php if ( ! $is_new && ! $es_trashed ) : ?>
				<div class="es-danger-zone es-archive-zone">
					<h2><?php esc_html_e( 'Asset status', 'emblem-studio-lite' ); ?></h2>
					<?php if ( ! empty( $f->archived_at ) ) : ?>
						<p class="description"><?php esc_html_e( 'This asset is archived — hidden from the normal lists, kept for history and comparison against newer assets. It never renders on your site while archived.', 'emblem-studio-lite' ); ?></p>
						<p>
							<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_unarchive_form&id=' . (int) $f->id ), 'es_unarchive_form_' . (int) $f->id ) ); ?>">
								<?php esc_html_e( 'Restore from Archive', 'emblem-studio-lite' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Archiving hides this asset from the normal lists and stops it rendering, without deleting it — kept for history and comparison against newer assets. Restore it any time.', 'emblem-studio-lite' ); ?></p>
						<p>
							<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_archive_form&id=' . (int) $f->id ), 'es_archive_form_' . (int) $f->id ) ); ?>">
								<?php esc_html_e( 'Archive this asset', 'emblem-studio-lite' ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! $is_new && ! $es_trashed ) :
				$danger_shells_with_data = Emblem_Studio_Reports::shells_with_data( (int) $f->id );
				$danger_shell_labels = [
					'inline'      => __( 'Inline', 'emblem-studio-lite' ),
					'popup-click' => __( 'Click popup', 'emblem-studio-lite' ),
				];
			?>
				<div class="es-danger-zone">
					<h2><?php esc_html_e( 'Danger zone', 'emblem-studio-lite' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Wipes page-view, view, and conversion counts. Leads are kept.', 'emblem-studio-lite' ); ?></p>
					<p>
						<button type="button" class="button button-secondary es-danger-open">
							<?php esc_html_e( 'Reset stats…', 'emblem-studio-lite' ); ?>
						</button>
					</p>
				</div>

				<div class="es-modal" id="es-modal-danger" hidden>
					<div class="es-modal-backdrop" data-es-modal-close></div>
					<div class="es-modal-dialog" role="dialog" aria-labelledby="es-modal-danger-title" aria-modal="true">
						<button type="button" class="es-modal-close" data-es-modal-close aria-label="<?php esc_attr_e( 'Close', 'emblem-studio-lite' ); ?>">&times;</button>
						<h3 id="es-modal-danger-title"><?php esc_html_e( 'Reset stats', 'emblem-studio-lite' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Pick what to wipe. Leads are always kept.', 'emblem-studio-lite' ); ?></p>
						<div class="es-modal-actions">
							<?php foreach ( $danger_shells_with_data as $danger_shell ) :
								$danger_label = $danger_shell_labels[ $danger_shell ] ?? $danger_shell;
								$danger_url = wp_nonce_url(
									admin_url( 'admin-post.php?action=es_reset_stats&form_id=' . (int) $f->id . '&shell=' . rawurlencode( $danger_shell ) ),
									'es_reset_stats_' . (int) $f->id . '_' . $danger_shell
								);
							?>
								<a href="<?php echo esc_url( $danger_url ); ?>"
								   class="button"
								   onclick="return confirm('<?php /* translators: %s: shell name, e.g. Inline or Ribbon */ echo esc_attr( sprintf( __( 'Reset %s stats for this form? Leads will NOT be deleted.', 'emblem-studio-lite' ), $danger_label ) ); ?>');">
									<?php /* translators: %s: shell name, e.g. Inline or Ribbon */ echo esc_html( sprintf( __( 'Reset %s stats', 'emblem-studio-lite' ), $danger_label ) ); ?>
								</a>
							<?php endforeach; ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=es_reset_stats&form_id=' . (int) $f->id ), 'es_reset_stats_' . (int) $f->id ) ); ?>"
							   class="button es-button-danger"
							   onclick="return confirm('<?php esc_attr_e( 'Reset ALL stats for this form? Leads will NOT be deleted.', 'emblem-studio-lite' ); ?>');">
								<?php esc_html_e( 'Reset all stats for this form', 'emblem-studio-lite' ); ?>
							</a>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</section>
	</form>
	<?php
	foreach ( $es_subforms ?? [] as $es_sf ) :
		?>
		<form id="<?php echo esc_attr( $es_sf ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden></form>
		<?php
	endforeach;
	?>
</div>
