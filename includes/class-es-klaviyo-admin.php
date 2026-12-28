<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Emblem_Studio_Klaviyo_Admin {

	public static function init(): void {
		add_action( 'admin_post_es_klaviyo_connect', [ self::class, 'handle_connect' ] );
		add_action( 'admin_post_es_klaviyo_check', [ self::class, 'handle_check' ] );
		add_action( 'admin_post_es_klaviyo_disconnect', [ self::class, 'handle_disconnect' ] );
		add_action( 'admin_post_es_klaviyo_keep_key', [ self::class, 'handle_keep_key' ] );
		add_action( 'admin_post_es_klaviyo_retry', [ self::class, 'handle_retry' ] );
		add_action( 'admin_post_es_klaviyo_retry_all', [ self::class, 'handle_retry_all' ] );
	}

	private static function require_manage_options(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'emblem-studio-lite' ), '', [ 'response' => 403 ] );
		}
	}

	private static function notice( string $type, string $message ): void {
		set_transient( 'emblem_studio_klaviyo_notice_' . get_current_user_id(), [ 'type' => $type, 'message' => $message ], 300 );
	}

	public static function take_notice(): ?array {
		$key = 'emblem_studio_klaviyo_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		delete_transient( $key );
		return is_array( $n ) ? $n : null;
	}

	private static function back(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=emblem-studio-settings#es-klaviyo' ) );
		exit;
	}

	public static function handle_connect(): void {
		self::require_manage_options();
		check_admin_referer( 'es_klaviyo_connect' );
		$key = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['klaviyo_key'] ?? '' ) ) ) );
		if ( ! Emblem_Studio_Klaviyo::looks_like_private_key( $key ) ) {
			self::notice( 'error', __( 'That is not a Klaviyo private API key. It starts with pk_. Copy it from Klaviyo: Settings, API keys.', 'emblem-studio-lite' ) );
			self::back();
		}
		$check = Emblem_Studio_Klaviyo::check( $key );
		if ( ! $check['ok'] || ! $check['account'] ) {
			self::notice( 'error', $check['error'] );
			self::back();
		}
		$other = Emblem_Studio_Klaviyo::conflict_with( $check['account'] );
		if ( $other && empty( $_POST['klaviyo_switch'] ) ) {
			self::notice(
				'error',
				sprintf(
					/* translators: 1: the key's Klaviyo account, 2: the account the asset settings belong to */
					__( 'Nothing was changed. This key belongs to the Klaviyo account %1$s. Your assets\' Klaviyo settings belong to %2$s. To keep those settings, paste a key for %2$s. To use this key instead, tick "I want to use a different Klaviyo account" and save again.', 'emblem-studio-lite' ),
					Emblem_Studio_Klaviyo::account_label( $check['account'] ),
					Emblem_Studio_Klaviyo::account_label( $other )
				)
			);
			self::back();
		}
		if ( $other ) {
			Emblem_Studio_Klaviyo::clear_asset_settings();
		}
		Emblem_Studio_Klaviyo::store( $key, $check['account'] );
		if ( $other ) {
			self::notice( 'success', __( 'Klaviyo is connected. Your assets\' Klaviyo settings belonged to a different account, so they were deleted. Klaviyo is now off on every asset, until you set it up again on each one.', 'emblem-studio-lite' ) );
			self::back();
		}
		self::notice(
			'success',
			$check['can_read_tags']
				? __( 'Klaviyo is connected. Choose lists and fields on each asset, in its Connect tab.', 'emblem-studio-lite' )
				: __( 'Klaviyo is connected. This key cannot read tags, so lists show without them.', 'emblem-studio-lite' )
		);
		self::back();
	}

	public static function handle_check(): void {
		self::require_manage_options();
		check_admin_referer( 'es_klaviyo_check' );
		$key = Emblem_Studio_Klaviyo::key();
		if ( $key === null ) {
			self::notice( 'error', __( 'Klaviyo is not connected.', 'emblem-studio-lite' ) );
			self::back();
		}
		$check = Emblem_Studio_Klaviyo::check( (string) $key );
		if ( $check['ok'] && $check['account'] ) {
			Emblem_Studio_Klaviyo::store( (string) $key, $check['account'] );
			Emblem_Studio_Klaviyo::lists( (string) $key, true );
			self::notice( 'success', __( 'The connection works. Lists were read again.', 'emblem-studio-lite' ) );
		} else {
			self::notice( 'error', $check['error'] );
		}
		self::back();
	}

	public static function handle_keep_key(): void {
		self::require_manage_options();
		check_admin_referer( 'es_klaviyo_keep_key' );
		$c = Emblem_Studio_Klaviyo::connection();
		if ( $c && Emblem_Studio_Klaviyo::waiting_for() ) {
			Emblem_Studio_Klaviyo::clear_asset_settings();
			Emblem_Studio_Klaviyo::remember_settings_account( $c['account'] );
			Emblem_Studio_Klaviyo_Delivery::release_waiting();
			self::notice( 'success', __( 'Klaviyo now uses the saved key. Every asset\'s Klaviyo settings were deleted, so Klaviyo is off on every asset until you set it up again on each one.', 'emblem-studio-lite' ) );
		}
		self::back();
	}

	public static function handle_disconnect(): void {
		self::require_manage_options();
		check_admin_referer( 'es_klaviyo_disconnect' );
		Emblem_Studio_Klaviyo::forget();
		self::notice( 'success', __( 'Klaviyo is disconnected. Assets stop sending to it. Their Klaviyo settings are kept.', 'emblem-studio-lite' ) );
		self::back();
	}

	public static function handle_retry(): void {
		self::require_manage_options();
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read the lead ID only to construct the nonce action, checked before retrying.
		check_admin_referer( 'es_klaviyo_retry_' . $id );
		$outcome = $id ? Emblem_Studio_Klaviyo_Delivery::retry( $id ) : Emblem_Studio_Klaviyo_Delivery::SKIPPED;
		$back    = wp_get_referer() ?: admin_url( 'admin.php?page=emblem-studio-leads' );
		wp_safe_redirect( add_query_arg( 'klaviyo_retried', rawurlencode( $outcome ), remove_query_arg( [ 'klaviyo_retried' ], $back ) ) );
		exit;
	}

	public static function handle_retry_all(): void {
		self::require_manage_options();
		check_admin_referer( 'es_klaviyo_retry_all' );
		$back = remove_query_arg( [ 'klaviyo_retried', 'klaviyo_all', 'klaviyo_left', 'klaviyo_off' ], wp_get_referer() ?: admin_url( 'admin.php?page=emblem-studio-leads' ) );
		if ( ! Emblem_Studio_Klaviyo::configured() ) {
			wp_safe_redirect( add_query_arg( 'klaviyo_off', '1', $back ) );
			exit;
		}
		$r = Emblem_Studio_Klaviyo_Delivery::retry_failed();
		wp_safe_redirect( add_query_arg( [ 'klaviyo_all' => $r['queued'], 'klaviyo_left' => $r['left'] ], $back ) );
		exit;
	}

	public static function from_post(): ?array {
		if ( ! isset( $_POST['klaviyo'] ) || ! is_array( $_POST['klaviyo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read inside handle_save(), which checks the nonce first.
			return null;
		}
		$raw    = wp_unslash( $_POST['klaviyo'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- As above; every value is cleaned by Emblem_Studio_Klaviyo::sanitize().
		$who = (string) ( $raw['who'] ?? ( $raw['who_stored'] ?? 'nobody' ) );
		$who = in_array( $who, [ 'everyone', 'ticked', 'nobody' ], true ) ? $who : 'nobody';
		$box = (string) ( $raw['consent_field'] ?? '' );
		if ( $who === 'ticked' && $box === '' ) {
			$box = (string) ( $raw['consent_stored'] ?? '' );
		}
		if ( $who === 'ticked' && $box === '' ) {
			$who = 'nobody';
		}
		$fields = [];
		foreach ( (array) ( $raw['fields'] ?? [] ) as $name => $cfg ) {
			$name = rawurldecode( (string) $name );
			if ( ! is_array( $cfg ) ) {
				continue;
			}
			$as = (string) ( $cfg['as'] ?? '' );
			if ( $as === '__custom' ) {
				$as = (string) ( $cfg['as_custom'] ?? '' );
			}
			$fields[ (string) $name ] = [ 'send' => ! empty( $cfg['send'] ), 'as' => $as ];
		}
		return [
			'enabled'       => ! empty( $raw['enabled'] ),
			'mode'          => $who === 'nobody' ? 'not_subscribed' : 'subscribed',
			'consent_field' => $who === 'ticked' ? $box : '',
			'lists'         => (array) ( $raw['lists'] ?? [] ),
			'fields'        => $fields,
		];
	}
}
