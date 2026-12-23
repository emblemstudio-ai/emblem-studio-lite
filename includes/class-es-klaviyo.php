<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Emblem_Studio_Klaviyo {

	public const BASE     = 'https://a.klaviyo.com/api';
	public const REVISION = '2026-10-15';
	public const OPTION   = 'emblem_studio_klaviyo';

	public const SETTINGS_ACCOUNT_OPTION = 'emblem_studio_klaviyo_settings_account';

	public const MODES = [ 'subscribed', 'not_subscribed' ];

	public const SPLIT_NAME = '$split_name';

	public const STANDARD = [
		'first_name'       => 'First name',
		'last_name'        => 'Last name',
		'phone_number'     => 'Phone number',
		'organization'     => 'Organization',
		'title'            => 'Job title',
		'location.city'    => 'City',
		'location.region'  => 'Region',
		'location.country' => 'Country',
		'location.zip'     => 'Postal code',
	];

	private const MAX_LIST_PAGES     = 50;
	private const LIST_TIME_BUDGET   = 20;
	private const FIELD_SAMPLE_PAGES = 5;
	private const LIST_CACHE_SECONDS = 300;

	public static $transport = null;

	public static function connection(): ?array {
		$c = get_option( self::OPTION, null );
		return is_array( $c ) && ! empty( $c['api_key'] ) ? $c : null;
	}

	public static function key_unreadable(): bool {
		return self::connection() !== null && self::key() === null;
	}

	public static function configured(): bool {
		return self::key() !== null && self::waiting_for() === null;
	}

	public static function clean_account( $account ): ?array {
		if ( ! is_array( $account ) ) {
			return null;
		}
		$id = is_scalar( $account['id'] ?? null ) ? trim( (string) $account['id'] ) : '';
		if ( $id === '' || strlen( $id ) > 64 ) {
			return null;
		}
		return [
			'id'      => $id,
			'name'    => mb_substr( is_scalar( $account['name'] ?? null ) ? trim( (string) $account['name'] ) : '', 0, 191 ),
			'website' => mb_substr( is_scalar( $account['website'] ?? null ) ? trim( (string) $account['website'] ) : '', 0, 255 ),
		];
	}

	public static function settings_account(): ?array {
		$remembered = self::clean_account( get_option( self::SETTINGS_ACCOUNT_OPTION, null ) );
		if ( $remembered ) {
			return $remembered;
		}
		$c = self::connection();
		return $c ? self::clean_account( $c['account'] ) : null;
	}

	public static function remember_settings_account( $account ): void {
		$account = self::clean_account( $account );
		if ( $account ) {
			update_option( self::SETTINGS_ACCOUNT_OPTION, $account, false );
		}
	}

	public static function has_asset_settings(): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'emblemstudio_forms';
		$rows  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT klaviyo FROM %i WHERE klaviyo IS NOT NULL AND klaviyo <> ''", $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $raw ) {
			$s = self::settings_for( [ 'klaviyo' => (string) $raw ] );
			if ( $s['enabled'] || $s['lists'] ) {
				return true;
			}
		}
		return false;
	}

	public static function waiting_for(): ?array {
		$remembered = self::clean_account( get_option( self::SETTINGS_ACCOUNT_OPTION, null ) );
		if ( ! $remembered ) {
			return null;
		}
		$c = self::connection();
		if ( $c && (string) $c['account']['id'] === $remembered['id'] ) {
			return null;
		}
		return self::has_asset_settings() ? $remembered : null;
	}

	public static function conflict_with( array $account ): ?array {
		$current = self::settings_account();
		if ( ! $current || $current['id'] === (string) ( $account['id'] ?? '' ) ) {
			return null;
		}
		return self::has_asset_settings() ? $current : null;
	}

	public static function clear_asset_settings(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET klaviyo = NULL', $wpdb->prefix . 'emblemstudio_forms' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function account_label( $account ): string {
		$account = self::clean_account( $account );
		if ( ! $account ) {
			return __( 'another Klaviyo account', 'emblem-studio-lite' );
		}
		$web = trim( (string) preg_replace( '#^https?://(www\.)?#i', '', $account['website'] ), '/ ' );
		if ( $account['name'] === '' ) {
			/* translators: %s: a Klaviyo account ID */
			return $web !== '' ? $web : sprintf( __( 'Klaviyo account %s', 'emblem-studio-lite' ), $account['id'] );
		}
		return $web !== '' ? $account['name'] . ' (' . $web . ')' : $account['name'];
	}

	public static function key(): ?string {
		$c = self::connection();
		if ( ! $c ) {
			return null;
		}
		$key = self::decrypt( (string) $c['api_key'] );
		return $key !== null && $key !== '' ? $key : null;
	}

	public static function store( string $key, array $account ): void {
		self::remember_settings_account( $account );
		update_option(
			self::OPTION,
			[
				'api_key'      => self::encrypt( $key ),
				'key_hint'     => self::hint( $key ),
				'account'      => [
					'id'      => (string) ( $account['id'] ?? '' ),
					'name'    => (string) ( $account['name'] ?? '' ),
					'website' => (string) ( $account['website'] ?? '' ),
				],
				'connected_at' => gmdate( 'c' ),
			],
			false
		);
		if ( self::configured() && class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) {
			Emblem_Studio_Klaviyo_Delivery::release_waiting();
		}
	}

	public static function forget(): void {
		$c = self::connection();
		self::remember_settings_account( $c['account'] ?? null );
		delete_option( self::OPTION );
	}

	public static function hint( string $key ): string {
		return 'pk_…' . substr( $key, -4 );
	}

	public static function looks_like_private_key( string $key ): bool {
		return (bool) preg_match( '/^pk_[A-Za-z0-9_]{20,}$/', $key );
	}

	private static function secret(): string {
		if ( function_exists( 'wp_salt' ) ) {
			return hash( 'sha256', wp_salt( 'auth' ) . '|emblem-studio-klaviyo', true );
		}
		$salt = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : 'emblem-studio';
		return hash( 'sha256', $salt . '|emblem-studio-klaviyo', true );
	}

	public static function encrypt( string $plain ): string {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'b64:' . base64_encode( $plain ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Fallback storage format when OpenSSL is missing, not obfuscation.
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $plain, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
		return 'v1:' . base64_encode( $iv . $tag . (string) $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext to text.
	}

	public static function decrypt( string $stored ): ?string {
		if ( strpos( $stored, 'b64:' ) === 0 ) {
			$out = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See encrypt().
			return $out === false ? null : $out;
		}
		if ( strpos( $stored, 'v1:' ) !== 0 || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See encrypt().
		if ( $raw === false || strlen( $raw ) < 29 ) {
			return null;
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return $plain === false ? null : $plain;
	}

	public static function request( string $key, string $method, string $path_or_url, ?array $body = null, int $timeout = 10 ): array {
		$url  = strpos( $path_or_url, 'https://' ) === 0 ? $path_or_url : self::BASE . $path_or_url;
		$args = [
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => [
				'Authorization' => 'Klaviyo-API-Key ' . $key,
				'revision'      => self::REVISION,
				'Accept'        => 'application/vnd.api+json',
				'Content-Type'  => 'application/vnd.api+json',
			],
		];
		if ( $body !== null ) {
			$args['body'] = (string) wp_json_encode( $body );
		}
		$res = self::$transport ? ( self::$transport )( $method, $url, $args ) : wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return [ 'status' => 0, 'json' => [], 'retry_after' => 0, 'error' => $res->get_error_message() ];
		}
		$status = (int) ( $res['response']['code'] ?? 0 );
		$json   = json_decode( (string) ( $res['body'] ?? '' ), true );
		$after  = $res['headers']['retry-after'] ?? ( $res['headers']['Retry-After'] ?? 0 );
		return [
			'status'      => $status,
			'json'        => is_array( $json ) ? $json : [],
			'retry_after' => is_numeric( $after ) ? (int) $after : 0,
			'error'       => '',
		];
	}

	public static function check( string $key ): array {
		$fail = static fn ( string $e ): array => [ 'ok' => false, 'error' => $e, 'account' => null, 'can_read_lists' => false, 'can_read_tags' => false ];

		$acc = self::request( $key, 'GET', '/accounts' );
		if ( $acc['status'] === 401 ) {
			return $fail( __( 'Klaviyo did not accept this key. Copy a private API key from Klaviyo: Settings, API keys.', 'emblem-studio-lite' ) );
		}
		if ( $acc['status'] === 403 ) {
			return $fail( __( 'This key cannot read the account. Give it read access to Accounts.', 'emblem-studio-lite' ) );
		}
		if ( $acc['status'] < 200 || $acc['status'] >= 300 ) {
			return $fail( $acc['error'] !== '' ? $acc['error'] : __( 'Klaviyo could not be reached. Try again in a minute.', 'emblem-studio-lite' ) );
		}
		$a       = $acc['json']['data'][0] ?? [];
		$contact = $a['attributes']['contact_information'] ?? [];
		$account = [
			'id'      => (string) ( $a['id'] ?? '' ),
			'name'    => (string) ( $contact['organization_name'] ?? ( $contact['default_sender_name'] ?? '' ) ),
			'website' => (string) ( $contact['website_url'] ?? '' ),
		];

		$lists = self::request( $key, 'GET', '/lists' );
		$tags  = self::request( $key, 'GET', '/tags' );
		$can_lists = $lists['status'] >= 200 && $lists['status'] < 300;

		return [
			'ok'             => $can_lists,
			'error'          => $can_lists ? '' : __( 'This key cannot read lists. Give it read access to Lists, and full access to Profiles, Lists, Subscriptions and Events.', 'emblem-studio-lite' ),
			'account'        => $account,
			'can_read_lists' => $can_lists,
			'can_read_tags'  => $tags['status'] >= 200 && $tags['status'] < 300,
		];
	}

	public static function lists( string $key, bool $fresh = false ): array {
		$cache = 'emblem_studio_klaviyo_lists_' . substr( hash( 'sha256', $key ), 0, 16 );
		if ( ! $fresh ) {
			$hit = get_transient( $cache );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}
		$with_tags = true;
		$url       = '/lists?include=tags&fields[list]=name,opt_in_process';
		$out       = [];
		$complete  = true;
		$started   = time();
		for ( $page = 0; $page < self::MAX_LIST_PAGES; $page++ ) {
			$res = self::request( $key, 'GET', $url );
			if ( $res['status'] === 403 && $with_tags && $page === 0 ) {
				$with_tags = false;
				$url       = '/lists?fields[list]=name,opt_in_process';
				$res       = self::request( $key, 'GET', $url );
			}
			if ( $res['status'] < 200 || $res['status'] >= 300 ) {
				return [ 'lists' => [], 'complete' => false, 'error' => __( 'Klaviyo lists could not be read right now.', 'emblem-studio-lite' ) ];
			}
			$tag_names = [];
			foreach ( (array) ( $res['json']['included'] ?? [] ) as $inc ) {
				if ( ( $inc['type'] ?? '' ) === 'tag' ) {
					$tag_names[ (string) $inc['id'] ] = (string) ( $inc['attributes']['name'] ?? '' );
				}
			}
			foreach ( (array) ( $res['json']['data'] ?? [] ) as $l ) {
				$tags = [];
				foreach ( (array) ( $l['relationships']['tags']['data'] ?? [] ) as $t ) {
					if ( isset( $tag_names[ (string) ( $t['id'] ?? '' ) ] ) ) {
						$tags[] = $tag_names[ (string) $t['id'] ];
					}
				}
				$out[] = [
					'id'            => (string) ( $l['id'] ?? '' ),
					'name'          => (string) ( $l['attributes']['name'] ?? '' ),
					'double_opt_in' => ( $l['attributes']['opt_in_process'] ?? '' ) === 'double_opt_in',
					'tags'          => $tags,
				];
			}
			$next = (string) ( $res['json']['links']['next'] ?? '' );
			if ( $next === '' ) {
				break;
			}
			if ( strpos( $next, self::BASE . '/' ) !== 0 || time() - $started > self::LIST_TIME_BUDGET || $page === self::MAX_LIST_PAGES - 1 ) {
				$complete = false;
				break;
			}
			$url = $next;
		}
		usort( $out, static fn ( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );
		$result = [ 'lists' => $out, 'complete' => $complete, 'error' => '' ];
		set_transient( $cache, $result, self::LIST_CACHE_SECONDS );
		return $result;
	}

	public static function custom_fields( string $key ): array {
		$cache = 'emblem_studio_klaviyo_fields_' . substr( hash( 'sha256', $key ), 0, 16 );
		$hit   = get_transient( $cache );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$names = [];
		$url   = '/profiles?fields[profile]=properties&sort=-updated&page[size]=100';
		for ( $page = 0; $page < self::FIELD_SAMPLE_PAGES; $page++ ) {
			$res = self::request( $key, 'GET', $url );
			if ( $res['status'] < 200 || $res['status'] >= 300 ) {
				break;
			}
			foreach ( (array) ( $res['json']['data'] ?? [] ) as $p ) {
				foreach ( array_keys( (array) ( $p['attributes']['properties'] ?? [] ) ) as $name ) {
					$name = (string) $name;
					if ( ! self::reserved_name( $name ) ) {
						$names[ $name ] = true;
					}
				}
			}
			$next = (string) ( $res['json']['links']['next'] ?? '' );
			if ( $next === '' || strpos( $next, self::BASE . '/' ) !== 0 ) {
				break;
			}
			$url = $next;
		}
		$list = array_keys( $names );
		natcasesort( $list );
		$list = array_values( $list );
		set_transient( $cache, $list, 600 );
		return $list;
	}

	public static function reserved_name( string $name ): bool {
		$lower = strtolower( $name );
		return $lower === 'email'
			|| strpos( $name, '$' ) === 0
			|| strpos( $lower, 'es_' ) === 0
			|| isset( self::STANDARD[ $lower ] );
	}

	public static function settings_for( $form ): array {
		$raw = is_object( $form ) ? ( $form->klaviyo ?? null ) : ( is_array( $form ) ? ( $form['klaviyo'] ?? null ) : null );
		$dec = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$dec = is_array( $dec ) ? $dec : [];
		return [
			'enabled'       => ! empty( $dec['enabled'] ),
			'enabled_at'    => is_string( $dec['enabled_at'] ?? null ) ? (string) $dec['enabled_at'] : '',
			'mode'          => self::mode( $dec['mode'] ?? null ),
			'lists'         => self::clean_lists( $dec['lists'] ?? [] ),
			'fields'        => self::clean_fields( $dec['fields'] ?? [] ),
			'consent_field' => self::clean_consent_field( $dec['consent_field'] ?? '' ),
		];
	}

	public static function sanitize( array $raw, array $previous ): array {
		$enabled    = ! empty( $raw['enabled'] );
		$enabled_at = (string) ( $previous['enabled_at'] ?? '' );
		if ( $enabled && empty( $previous['enabled'] ) ) {
			$enabled_at = current_time( 'mysql' );
		}
		$fields = $raw['fields'] ?? [];
		if ( is_string( $fields ) ) {
			$fields = json_decode( $fields, true );
		}
		return [
			'enabled'       => $enabled,
			'enabled_at'    => $enabled_at,
			'mode'          => self::mode( $raw['mode'] ?? null ),
			'lists'         => self::clean_lists( $raw['lists'] ?? [] ),
			'fields'        => self::clean_fields( is_array( $fields ) ? $fields : [] ),
			'consent_field' => self::clean_consent_field( $raw['consent_field'] ?? '' ),
		];
	}

	public static function mode( $mode ): string {
		return in_array( $mode, self::MODES, true ) ? (string) $mode : 'subscribed';
	}

	public static function clean_lists( $lists ): array {
		$out = [];
		foreach ( is_array( $lists ) ? $lists : [] as $id ) {
			if ( is_scalar( $id ) && preg_match( '/^[A-Za-z0-9]{1,32}$/', (string) $id ) && ! in_array( (string) $id, $out, true ) ) {
				$out[] = (string) $id;
			}
			if ( count( $out ) >= 25 ) {
				break;
			}
		}
		return $out;
	}

	public static function clean_fields( $fields ): array {
		$out = [];
		foreach ( is_array( $fields ) ? $fields : [] as $name => $cfg ) {
			$name  = (string) $name;
			$lower = strtolower( $name );
			if ( $name === '' || strpos( $name, '$' ) === 0 || strpos( $lower, 'es_' ) === 0 || ! is_array( $cfg ) ) {
				continue;
			}
			$as = $cfg['as'] ?? '';
			$as = is_scalar( $as ) ? trim( sanitize_text_field( (string) $as ) ) : '';
			if ( $as !== '' && $as !== self::SPLIT_NAME && ! isset( self::STANDARD[ $as ] ) && self::reserved_name( $as ) ) {
				$as = '';
			}
			$out[ mb_substr( $name, 0, 191 ) ] = [ 'send' => ! array_key_exists( 'send', $cfg ) || ! empty( $cfg['send'] ), 'as' => mb_substr( $as, 0, 191 ) ];
			if ( count( $out ) >= 200 ) {
				break;
			}
		}
		return $out;
	}

	public static function clean_consent_field( $field ): string {
		$field = is_scalar( $field ) ? trim( (string) $field ) : '';
		return preg_match( '/^[A-Za-z0-9_\-\[\]]{1,191}$/', $field ) ? $field : '';
	}

	public static function answer_key( string $field ): string {
		return sanitize_key( preg_replace( '/\[\]$/', '', $field ) ?? $field );
	}
}
