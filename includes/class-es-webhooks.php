<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Emblem_Studio_Webhooks {

	private const TIMEOUT_SECONDS = 5;
	private const USER_AGENT      = 'EmblemStudio-Webhook/1.0';

	public static function for_form( $form ): array {
		$raw = is_object( $form ) ? ( $form->webhooks ?? null ) : ( $form['webhooks'] ?? null );
		if ( ! $raw ) {
			return [];
		}
		$decoded = json_decode( (string) $raw, true );
		if ( ! is_array( $decoded ) ) {
			return [];
		}
		return self::within_limit( array_map( [ self::class, 'normalize' ], array_values( $decoded ) ) );
	}

	public static function within_limit( array $hooks, ?int $limit = null ): array {
		$limit = $limit ?? Emblem_Studio_Caps::limit( 'webhooks_per_asset' );

		return $limit > 0 ? array_slice( $hooks, 0, $limit ) : $hooks;
	}

	public static function normalize( $cfg ): array {
		if ( ! is_array( $cfg ) ) {
			return [ 'url' => '', 'secret' => '', 'headers' => '', 'active' => false ];
		}
		return [
			'url'     => isset( $cfg['url'] )     ? esc_url_raw( (string) $cfg['url'] )         : '',
			'secret'  => isset( $cfg['secret'] )  ? (string) $cfg['secret']                     : '',
			'headers' => isset( $cfg['headers'] ) ? (string) $cfg['headers']                    : '',
			'active'  => ! empty( $cfg['active'] ),
		];
	}

	public static function sanitize_array( array $raw ): array {
		$out = [];
		foreach ( $raw as $row ) {
			$norm = self::normalize( $row );
			if ( $norm['url'] === '' ) {
				continue;
			}
			$out[] = $norm;
		}
		return self::within_limit( $out );
	}

	public static function signature( string $payload, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $payload, $secret );
	}

	public static function send_for_form( $form, array $payload ): void {
		$hooks = self::for_form( $form );
		if ( ! $hooks ) {
			return;
		}
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( $json === false ) {
			Emblem_Studio_Logger::error( 'Webhook payload encoding failed', [ 'form_id' => $payload['form_id'] ?? null ] );
			return;
		}
		foreach ( $hooks as $hook ) {
			if ( ! $hook['active'] || $hook['url'] === '' ) {
				continue;
			}
			self::send_one( $hook, $json, [
				'form_id' => $payload['form_id'] ?? null,
				'email'   => $payload['email']   ?? null,
			] );
		}
	}

	private static function send_one( array $hook, string $json_payload, array $log_ctx ): void {
		$args = self::build_request_args( $hook, $json_payload );
		$args['blocking'] = false;
		$response = wp_remote_post( $hook['url'], $args );
		if ( is_wp_error( $response ) ) {
			Emblem_Studio_Logger::error( 'Webhook send failed', array_merge( $log_ctx, [
				'url'   => $hook['url'],
				'error' => $response->get_error_message(),
			] ) );
		}
	}

	public static function send_test( array $hook, array $payload ): array {
		$hook = self::normalize( $hook );
		if ( $hook['url'] === '' ) {
			return [ 'ok' => false, 'status' => 0, 'body' => '', 'error' => __( 'No URL configured.', 'emblem-studio-lite' ) ];
		}
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( $json === false ) {
			return [ 'ok' => false, 'status' => 0, 'body' => '', 'error' => __( 'Payload encoding failed.', 'emblem-studio-lite' ) ];
		}
		$args = self::build_request_args( $hook, $json );
		$args['blocking'] = true;
		$response = wp_remote_post( $hook['url'], $args );
		if ( is_wp_error( $response ) ) {
			return [ 'ok' => false, 'status' => 0, 'body' => '', 'error' => $response->get_error_message() ];
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		return [
			'ok'     => $status >= 200 && $status < 300,
			'status' => $status,
			'body'   => mb_substr( $body, 0, 600 ),
			'error'  => null,
		];
	}

	private static function build_request_args( array $hook, string $json_payload ): array {
		$headers = [
			'Content-Type' => 'application/json',
			'User-Agent'   => self::USER_AGENT,
			'Accept'       => 'application/json',
		];
		if ( $hook['secret'] !== '' ) {
			$headers['X-ES-Signature'] = self::signature( $json_payload, $hook['secret'] );
		}
		foreach ( self::parse_headers( $hook['headers'] ) as $k => $v ) {
			$headers[ $k ] = $v;
		}
		return [
			'method'  => 'POST',
			'timeout' => self::TIMEOUT_SECONDS,
			'headers' => $headers,
			'body'    => $json_payload,
		];
	}

	private static function parse_headers( string $blob ): array {
		$out = [];
		$lines = preg_split( "/\r\n|\r|\n/", $blob );
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( $line === '' || strpos( $line, ':' ) === false ) {
				continue;
			}
			[ $k, $v ] = array_map( 'trim', explode( ':', $line, 2 ) );
			if ( $k === '' ) {
				continue;
			}
			$out[ $k ] = $v;
		}
		return $out;
	}

	public static function build_payload(
		object $form,
		string $email,
		string $first_name,
		string $last_name,
		string $phone,
		array $custom_fields,
		$funnelkit_contact_id,
		?array $source = null
	): array {
		$referrer = '';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Optional metadata from the public signup, sanitized as a URL and never used for authorization.
		if ( isset( $_POST['_wp_http_referer'] ) ) {
			$referrer = esc_url_raw( wp_unslash( (string) $_POST['_wp_http_referer'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		} elseif ( isset( $_SERVER['HTTP_REFERER'] ) ) {
			$referrer = esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) );
		}
		return [
			'form_id'              => (int) $form->id,
			'form_slug'            => (string) $form->slug,
			'form_name'            => (string) $form->name,
			'email'                => $email,
			'first_name'           => $first_name,
			'last_name'            => $last_name,
			'phone'                => $phone,
			'custom_fields'        => (object) $custom_fields,
			'funnelkit_contact_id' => $funnelkit_contact_id ? (int) $funnelkit_contact_id : null,
			'submitted_at'         => current_time( 'mysql' ),
			'referrer'             => $referrer,
			'site_url'             => home_url(),
			'source'               => $source ? (object) $source : null,
		];
	}
}
