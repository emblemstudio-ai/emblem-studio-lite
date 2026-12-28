<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Emblem_Studio_Klaviyo_Failed extends RuntimeException {
	public bool $retryable;
	public int $retry_after;
	public int $status;

	public function __construct( string $message, bool $retryable, int $retry_after = 0, int $status = 0 ) {
		parent::__construct( $message );
		$this->retryable   = $retryable;
		$this->retry_after = $retry_after;
		$this->status      = $status;
	}
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Queue state is stored in dedicated tables and must reflect current rows, atomic updates, and database locks across workers.
class Emblem_Studio_Klaviyo_Delivery {

	public const METRIC = 'Form Submitted';

	public const PLATFORM = 'Emblem Studio';

	public const SHELL_LABELS = [
		'inline'      => 'Inline form',
		'popup-click' => 'Click popup',
		'popup-auto'  => 'Popup',
		'ribbon'      => 'Ribbon',
		'slide-in'    => 'Slide-in',
	];

	public const PENDING = 'pending';
	public const SENT    = 'sent';
	public const FAILED  = 'failed';
	public const SKIPPED = 'skipped';
	public const WAITING = 'waiting';

	public const CRON_HOOK  = 'emblem_studio_klaviyo_deliver';
	public const SWEEP_HOOK = 'emblem_studio_klaviyo_sweep';

	private const BACKOFF = [ 60, 300, 900, 1800, 3600, 3600 ];

	private const PROFILE_TEXT_LIMIT = 1000;

	private const BLOCKING_SUPPRESSIONS = [ 'SPAM_COMPLAINT', 'HARD_BOUNCE', 'INVALID_EMAIL', 'USER_SUPPRESSED' ];

	public static function init(): void {
		add_action( self::CRON_HOOK, [ self::class, 'run_scheduled' ] );
		add_action( self::SWEEP_HOOK, [ self::class, 'sweep' ] );
		if ( ! wp_next_scheduled( self::SWEEP_HOOK ) ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'hourly', self::SWEEP_HOOK );
		}
	}

	public static function table(): string {
		return Emblem_Studio_Install::table( 'klaviyo_deliveries' );
	}

	public static function skip_reason( object $lead, ?object $form, array $settings, bool $check_start = true ): string {
		if ( ! $form ) {
			return __( 'The asset no longer exists.', 'emblem-studio-lite' );
		}
		if ( ! empty( $lead->is_bot ) ) {
			return __( 'Caught by the spam filter.', 'emblem-studio-lite' );
		}
		if ( trim( (string) ( $lead->email ?? '' ) ) === '' ) {
			return __( 'No email address, so there is no Klaviyo contact to create.', 'emblem-studio-lite' );
		}
		if ( empty( $settings['enabled'] ) ) {
			return __( 'Sending to Klaviyo is off for this asset.', 'emblem-studio-lite' );
		}
		if ( $check_start && $settings['enabled_at'] !== '' && (string) ( $lead->created_at ?? '' ) !== '' && strcmp( (string) $lead->created_at, (string) $settings['enabled_at'] ) < 0 ) {
			return __( 'Made before Klaviyo was switched on for this asset.', 'emblem-studio-lite' );
		}
		if ( Emblem_Studio_Klaviyo::key_unreadable() ) {
			return self::key_unreadable_reason();
		}
		if ( ! Emblem_Studio_Klaviyo::configured() ) {
			return self::not_connected_reason();
		}
		return '';
	}

	public static function not_connected_reason(): string {
		return __( 'Klaviyo is not connected on this site.', 'emblem-studio-lite' );
	}

	public static function waiting_note(): string {
		return __( 'Waiting for the Klaviyo key. This sign-up is sent by itself as soon as a key for the Klaviyo account its asset\'s settings belong to is saved.', 'emblem-studio-lite' );
	}

	public static function release_waiting(): int {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT lead_id FROM %i WHERE status = %s', self::table(), self::WAITING ) ) );
		foreach ( $ids as $lead_id ) {
			self::update( $lead_id, [ 'status' => self::PENDING, 'note' => null ] );
			if ( ! wp_next_scheduled( self::CRON_HOOK, [ $lead_id ] ) ) {
				wp_schedule_single_event( time(), self::CRON_HOOK, [ $lead_id ] );
			}
		}
		return count( $ids );
	}

	public static function key_unreadable_reason(): string {
		return __( 'The saved Klaviyo key can no longer be read, because this site\'s security keys changed. Paste the key again in Emblem Studio, Settings, then use "Send to Klaviyo again".', 'emblem-studio-lite' );
	}

	public static function queue( int $lead_id, array $where = [] ): void {
		$lead = self::lead( $lead_id );
		if ( ! $lead ) {
			return;
		}
		$form     = Emblem_Studio_Form_Repo::find( (int) $lead->form_id );
		$settings = Emblem_Studio_Klaviyo::settings_for( $form );
		$reason   = self::skip_reason( $lead, $form, $settings );
		if ( $reason === self::key_unreadable_reason() ) {
			global $wpdb;
			if ( ! self::row( $lead_id ) ) {
				$wpdb->insert( self::table(), [ 'lead_id' => $lead_id, 'status' => self::FAILED, 'attempts' => 0, 'error' => $reason, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ] );
			}
			return;
		}
		if ( $reason === self::not_connected_reason() ) {
			global $wpdb;
			if ( ! self::row( $lead_id ) ) {
				$where = array_filter(
					[
						'shell'    => isset( $where['shell'] ) && is_string( $where['shell'] ) ? $where['shell'] : '',
						'page_url' => isset( $where['page_url'] ) && is_string( $where['page_url'] ) ? mb_substr( $where['page_url'], 0, 500 ) : '',
					],
					static fn ( $v ): bool => $v !== ''
				);
				$wpdb->insert( self::table(), [ 'lead_id' => $lead_id, 'status' => self::WAITING, 'attempts' => 0, 'note' => self::waiting_note(), 'progress' => $where ? wp_json_encode( [ 'where' => $where ] ) : null, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ] );
			}
			return;
		}
		if ( $reason !== '' ) {
			return;
		}
		$row = self::row( $lead_id );
		if ( $row && $row->status === self::SENT ) {
			return;
		}
		if ( ! $row ) {
			global $wpdb;
			$where = array_filter(
				[
					'shell'    => isset( $where['shell'] ) && is_string( $where['shell'] ) ? $where['shell'] : '',
					'page_url' => isset( $where['page_url'] ) && is_string( $where['page_url'] ) ? mb_substr( $where['page_url'], 0, 500 ) : '',
				],
				static fn ( $v ): bool => $v !== ''
			);
			$wpdb->insert( self::table(), [
				'lead_id'    => $lead_id,
				'status'     => self::PENDING,
				'attempts'   => 0,
				'progress'   => $where ? wp_json_encode( [ 'where' => $where ] ) : null,
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			] );
		}
		if ( self::is_test( $lead ) ) {
			self::attempt( $lead_id );
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK, [ $lead_id ] ) ) {
			wp_schedule_single_event( time(), self::CRON_HOOK, [ $lead_id ] );
		}
	}

	public static function run_scheduled( int $lead_id ): void {
		self::attempt( $lead_id );
	}

	public static function attempt( int $lead_id ): string {
		global $wpdb;
		$lock = 'emblem_studio_klaviyo_' . get_current_blog_id() . '_' . $lead_id;
		if ( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) !== '1' ) {
			return 'busy';
		}
		try {
			return self::attempt_locked( $lead_id );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	private static function attempt_locked( int $lead_id ): string {
		$row  = self::row( $lead_id );
		$lead = self::lead( $lead_id );
		if ( ! $row || ! $lead || $row->status === self::SENT ) {
			return $row ? (string) $row->status : self::SKIPPED;
		}
		$form     = Emblem_Studio_Form_Repo::find( (int) $lead->form_id );
		$settings = Emblem_Studio_Klaviyo::settings_for( $form );
		$skip     = self::skip_reason( $lead, $form, $settings, false );
		if ( $skip === self::not_connected_reason() ) {
			self::update( $lead_id, [ 'status' => self::WAITING, 'note' => self::waiting_note(), 'error' => null ] );
			return self::WAITING;
		}
		if ( $skip !== '' ) {
			self::update( $lead_id, [ 'status' => self::SKIPPED, 'error' => $skip ] );
			return self::SKIPPED;
		}

		$attempts = (int) $row->attempts + 1;
		$progress = json_decode( (string) ( $row->progress ?? '' ), true );
		$progress = is_array( $progress ) ? $progress : [];
		$save     = static function ( array $p ) use ( $lead_id ): void {
			self::update( $lead_id, [ 'progress' => wp_json_encode( $p ) ] );
		};

		$answers = json_decode( (string) ( $lead->extra_fields ?? '' ), true );
		$source  = Emblem_Studio_Visit_Source::decode( $lead->source ?? null );
		try {
			$notes = self::run(
				(string) Emblem_Studio_Klaviyo::key(),
				$form,
				$settings,
				(string) $lead->email,
				is_array( $answers ) ? $answers : [],
				is_array( $source ) ? $source : [],
				$progress,
				$save,
				[
					'unique_id' => 'emblem-wp-lead-' . $lead_id . '-' . substr( md5( home_url() ), 0, 8 ),
					'time'      => get_gmt_from_date( (string) $lead->created_at, 'Y-m-d\TH:i:s\Z' ),
					'lead_id'   => $lead_id,
					'test'      => self::is_test( $lead ),
					'shell'     => (string) ( $progress['where']['shell'] ?? '' ),
					'page_url'  => (string) ( $progress['where']['page_url'] ?? '' ),
				]
			);
			self::update( $lead_id, [
				'status'   => self::SENT,
				'attempts' => $attempts,
				'error'    => null,
				'note'     => $notes ? mb_substr( implode( ' ', $notes ), 0, 500 ) : null,
				'sent_at'  => current_time( 'mysql' ),
			] );
			return self::SENT;
		} catch ( Emblem_Studio_Klaviyo_Failed $e ) {
			$again = $e->retryable && $attempts < count( self::BACKOFF ) + 1 && ! self::is_test( $lead );
			self::update( $lead_id, [
				'status'   => $again ? self::PENDING : self::FAILED,
				'attempts' => $attempts,
				'error'    => mb_substr( $e->getMessage(), 0, 1000 ),
			] );
			if ( $again ) {
				$wait = max( self::BACKOFF[ $attempts - 1 ] ?? 3600, $e->retry_after );
				wp_schedule_single_event( time() + $wait, self::CRON_HOOK, [ $lead_id ] );
			}
			return $again ? self::PENDING : self::FAILED;
		}
	}

	public static function retry( int $lead_id ): string {
		$lead = self::lead( $lead_id );
		if ( ! $lead ) {
			return self::SKIPPED;
		}
		$form     = Emblem_Studio_Form_Repo::find( (int) $lead->form_id );
		$settings = Emblem_Studio_Klaviyo::settings_for( $form );
		if ( self::skip_reason( $lead, $form, $settings, false ) !== '' ) {
			return self::SKIPPED;
		}
		global $wpdb;
		if ( ! self::row( $lead_id ) ) {
			$wpdb->insert( self::table(), [ 'lead_id' => $lead_id, 'status' => self::PENDING, 'attempts' => 0, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ] );
		} else {
			self::update( $lead_id, [ 'status' => self::PENDING, 'attempts' => 0 ] );
		}
		return self::attempt( $lead_id );
	}

	public const RETRY_ALL_BATCH = 100;

	public static function failed_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM %i d INNER JOIN %i l ON l.id = d.lead_id WHERE d.status = %s AND COALESCE(l.extra_fields, '') NOT LIKE %s",
			self::table(),
			Emblem_Studio_Install::table( 'leads' ),
			self::FAILED,
			'%' . $wpdb->esc_like( self::TEST_MARKER ) . '%'
		) );
	}

	private const TEST_MARKER = '"_es_test":1';

	private const RETRY_ALL_SPACING = 5;

	public static function retry_failed(): array {
		global $wpdb;
		if ( Emblem_Studio_Klaviyo::key_unreadable() || ! Emblem_Studio_Klaviyo::configured() ) {
			return [ 'queued' => 0, 'left' => self::failed_count() ];
		}
		$table = self::table();
		$ids   = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT d.lead_id FROM %i d INNER JOIN %i l ON l.id = d.lead_id WHERE d.status = %s AND COALESCE(l.extra_fields, '') NOT LIKE %s ORDER BY d.lead_id LIMIT %d",
			$table,
			Emblem_Studio_Install::table( 'leads' ),
			self::FAILED,
			'%' . $wpdb->esc_like( self::TEST_MARKER ) . '%',
			self::RETRY_ALL_BATCH
		) ) );
		$queued = 0;
		foreach ( $ids as $lead_id ) {
			$lead     = self::lead( $lead_id );
			$form     = $lead ? Emblem_Studio_Form_Repo::find( (int) $lead->form_id ) : null;
			$skip     = $lead ? self::skip_reason( $lead, $form, Emblem_Studio_Klaviyo::settings_for( $form ), false ) : '';
			if ( $skip !== '' ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, error = %s, updated_at = %s WHERE lead_id = %d AND status = %s', $table, self::SKIPPED, $skip, current_time( 'mysql' ), $lead_id, self::FAILED ) );
				continue;
			}
			$changed = $wpdb->query( $wpdb->prepare(
				'UPDATE %i SET status = %s, attempts = 0, updated_at = %s WHERE lead_id = %d AND status = %s',
				$table,
				self::PENDING,
				current_time( 'mysql' ),
				$lead_id,
				self::FAILED
			) );
			if ( ! $changed ) {
				continue;
			}
			wp_clear_scheduled_hook( self::CRON_HOOK, [ $lead_id ] );
			wp_schedule_single_event( time() + $queued * self::RETRY_ALL_SPACING, self::CRON_HOOK, [ $lead_id ] );
			++$queued;
		}
		return [ 'queued' => $queued, 'left' => self::failed_count() ];
	}

	public static function sweep(): void {
		global $wpdb;
		$table = self::table();
		$week  = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - WEEK_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Compared with current_time('mysql') values stored in site time.
		$hours = gmdate( 'Y-m-d H:i:s', (int) current_time( 'timestamp' ) - 3 * HOUR_IN_SECONDS ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- As above.
		$wpdb->query( $wpdb->prepare( 'DELETE d FROM %i d LEFT JOIN %i l ON l.id = d.lead_id WHERE l.id IS NULL', $table, Emblem_Studio_Install::table( 'leads' ) ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, error = %s WHERE status = %s AND updated_at < %s', $table, self::FAILED, __( 'Gave up after a week without an answer. Use "Send to Klaviyo again" to try once more.', 'emblem-studio-lite' ), self::PENDING, $week ) );
		$stuck = $wpdb->get_col( $wpdb->prepare( 'SELECT d.lead_id FROM %i d INNER JOIN %i l ON l.id = d.lead_id WHERE d.status = %s AND d.updated_at < %s LIMIT 50', $table, Emblem_Studio_Install::table( 'leads' ), self::PENDING, $hours ) );
		foreach ( (array) $stuck as $lead_id ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK, [ (int) $lead_id ] ) ) {
				wp_schedule_single_event( time(), self::CRON_HOOK, [ (int) $lead_id ] );
			}
		}
	}

	public static function run( string $key, object $form, array $settings, string $email, array $answers, array $source, array &$progress, callable $save, array $meta ): array {
		$mapped = self::map( $settings, $email, $answers );
		$notes  = $mapped['notes'];
		$signup = self::signup( $form, (string) ( $meta['shell'] ?? '' ), (string) ( $meta['page_url'] ?? '' ) );
		$contact_fields = array_filter(
			[
				self::PLATFORM . ' Signup Source'   => $signup['source'],
				self::PLATFORM . ' Form Name'       => $signup['form'],
				self::PLATFORM . ' Signup Page URL' => $signup['page_url'],
			],
			static fn ( $v ): bool => $v !== ''
		);
		if ( $contact_fields ) {
			$mapped['profile']['properties'] = array_merge( (array) ( $mapped['profile']['properties'] ?? [] ), $contact_fields );
		}
		$done   = static function ( string $step ) use ( &$progress, $save ): void {
			$steps   = (array) ( $progress['steps'] ?? [] );
			$steps[] = $step;
			$progress['steps'] = array_values( array_unique( $steps ) );
			$save( $progress );
		};
		$did = static fn ( string $step ): bool => in_array( $step, (array) ( $progress['steps'] ?? [] ), true );

		$profile_id = (string) ( $progress['profile_id'] ?? '' );
		if ( $profile_id === '' || ! $did( 'profile' ) ) {
			try {
				$res = self::send( $key, 'POST', '/profile-import', [ 'data' => [ 'type' => 'profile', 'attributes' => $mapped['profile'] ] ] );
			} catch ( Emblem_Studio_Klaviyo_Failed $e ) {
				if ( ! isset( $mapped['profile']['phone_number'] ) || ! in_array( $e->status, [ 400, 409 ], true ) ) {
					throw $e;
				}
				unset( $mapped['profile']['phone_number'] );
				$notes[] = __( 'The phone number was not sent: Klaviyo did not accept it.', 'emblem-studio-lite' );
				$res     = self::send( $key, 'POST', '/profile-import', [ 'data' => [ 'type' => 'profile', 'attributes' => $mapped['profile'] ] ] );
			}
			$sent_phone = $mapped['profile']['phone_number'] ?? null;
			if ( $sent_phone !== null && ( $res['json']['data']['attributes']['phone_number'] ?? null ) !== $sent_phone ) {
				/* translators: %s: phone number */
				$notes[] = sprintf( __( 'Klaviyo did not keep the phone number %s: it is not a valid number for its country.', 'emblem-studio-lite' ), $sent_phone );
			}
			$profile_id             = (string) ( $res['json']['data']['id'] ?? '' );
			$progress['profile_id'] = $profile_id;
			$done( 'profile' );
		}

		$subscribe   = self::wants_subscription( $settings, $answers );
		$box         = (string) $settings['consent_field'];
		$box_missing = $settings['mode'] === 'subscribed' && $box !== '' && ! self::form_has_field( (string) ( $form->html ?? '' ), $box );
		if ( $box_missing ) {
			$subscribe = false;
			/* translators: %s: checkbox field name */
			$notes[] = sprintf( __( 'Not subscribed: the "%s" checkbox chosen for consent is no longer in the form. Pick another one on the asset. Added to the lists without consent.', 'emblem-studio-lite' ), $box );
		} elseif ( $subscribe ) {
			$blocked = self::blocking_suppression( $key, $profile_id );
			if ( $blocked !== '' ) {
				$subscribe = false;
				/* translators: %s: reason, e.g. "spam complaint" */
				$notes[] = sprintf( __( 'Not subscribed: Klaviyo has this contact suppressed (%s). Added to the lists without consent.', 'emblem-studio-lite' ), $blocked );
			}
		} elseif ( $settings['mode'] === 'subscribed' && $box !== '' ) {
			/* translators: %s: checkbox field name */
			$notes[] = sprintf( __( 'Not subscribed: the "%s" box was not ticked. Added to the lists without consent.', 'emblem-studio-lite' ), $box );
		}

		$lists = (array) $settings['lists'];
		if ( $subscribe && $lists === [] && ! $did( 'subscribe' ) ) {
			self::send( $key, 'POST', '/profile-subscription-bulk-create-jobs', self::subscribe_body( $email, null, (string) ( $form->name ?? '' ) ) );
			$done( 'subscribe' );
		}
		foreach ( $lists as $list_id ) {
			$step = 'list:' . $list_id;
			if ( $did( $step ) ) {
				continue;
			}
			if ( $subscribe ) {
				self::send( $key, 'POST', '/profile-subscription-bulk-create-jobs', self::subscribe_body( $email, (string) $list_id, (string) ( $form->name ?? '' ) ), (string) $list_id );
			} else {
				self::send( $key, 'POST', '/lists/' . rawurlencode( (string) $list_id ) . '/relationships/profiles', [ 'data' => [ [ 'type' => 'profile', 'id' => $profile_id ] ] ], (string) $list_id );
			}
			$done( $step );
		}

		if ( ! $did( 'event' ) ) {
			$properties = array_merge(
				array_filter(
					[
						'Form Name'        => $signup['form'],
						'Form ID'          => (int) ( $form->id ?? 0 ),
						'Signup Source'    => $signup['source'],
						'Signup Page URL'  => $signup['page_url'],
						'Fields Submitted' => array_values( array_unique( array_merge( [ 'email' ], array_map( 'strval', array_keys( $mapped['event_answers'] ) ) ) ) ),
						'Platform'         => self::PLATFORM,
					],
					static fn ( $v ): bool => $v !== ''
				),
				isset( $meta['lead_id'] ) ? [ 'Lead ID' => $meta['lead_id'] ] : [],
				self::source_properties( $source ),
				$mapped['event_answers'],
				! empty( $meta['test'] ) ? [ 'Test' => true ] : []
			);
			$attributes = [
				'properties' => $properties,
				'unique_id'  => $meta['unique_id'],
				'metric'     => [ 'data' => [ 'type' => 'metric', 'attributes' => [ 'name' => self::METRIC ] ] ],
				'profile'    => [ 'data' => [ 'type' => 'profile', 'attributes' => [ 'email' => $email ] ] ],
			];
			if ( ! empty( $meta['time'] ) ) {
				$attributes['time'] = $meta['time'];
			}
			self::send( $key, 'POST', '/events', [ 'data' => [ 'type' => 'event', 'attributes' => $attributes ] ] );
			$done( 'event' );
		}

		return $notes;
	}

	public static function signup( object $form, string $shell, string $page_url ): array {
		return [
			'form'     => mb_substr( (string) ( $form->name ?? '' ), 0, 255 ),
			'source'   => self::SHELL_LABELS[ $shell ] ?? '',
			'page_url' => mb_substr( trim( $page_url ), 0, 500 ),
		];
	}

	public static function map( array $settings, string $email, array $answers ): array {
		$fields  = (array) $settings['fields'];
		$answers = self::with_name_setting( $fields, $answers );
		$profile = [ 'email' => $email ];
		$loc     = [];
		$props   = [];
		$event   = [];
		$notes   = [];

		foreach ( $answers as $field => $value ) {
			$field = (string) $field;
			$lower = strtolower( $field );
			if ( in_array( $lower, Emblem_Studio_Field_Matcher::EMAIL_NAME_VARIANTS, true ) || strpos( $lower, 'es_' ) === 0
				|| strpos( $lower, '_es_' ) === 0 || strpos( $field, '$' ) === 0 || $field === 'esf_hp' || $field === 'tags' ) {
				continue;
			}
			$setting = self::setting_for( $fields, $field );
			if ( ! $setting['send'] || self::blank( $value ) ) {
				continue;
			}
			$target = $setting['as'] !== '' ? $setting['as'] : self::detected( $field );

			if ( $target === Emblem_Studio_Klaviyo::SPLIT_NAME ) {
				$parts               = preg_split( '/\s+/', trim( self::text( $value ) ), 2 ) ?: [];
				$profile['first_name'] = (string) ( $parts[0] ?? '' );
				if ( ( $parts[1] ?? '' ) !== '' ) {
					$profile['last_name'] = (string) $parts[1];
				}
				$event[ $field ] = self::text( $value );
				continue;
			}
			if ( $target === 'phone_number' ) {
				$phone = preg_replace( '/[\s\-\.\(\)\/]/', '', trim( self::text( $value ) ) ) ?? '';
				if ( strpos( $phone, '00' ) === 0 ) {
					$phone = '+' . substr( $phone, 2 );
				}
				if ( preg_match( '/^\+[1-9]\d{6,14}$/', $phone ) ) {
					$profile['phone_number'] = $phone;
				} else {
					/* translators: %s: the phone number as typed */
					$notes[] = sprintf( __( 'The phone number "%s" has no country code, so it was not sent.', 'emblem-studio-lite' ), mb_substr( self::text( $value ), 0, 40 ) );
				}
				$event[ $field ] = self::text( $value );
				continue;
			}
			if ( strpos( $target, 'location.' ) === 0 ) {
				$loc[ substr( $target, 9 ) ] = mb_substr( self::text( $value ), 0, 255 );
			} elseif ( isset( Emblem_Studio_Klaviyo::STANDARD[ $target ] ) ) {
				$profile[ $target ] = mb_substr( self::text( $value ), 0, 255 );
			} else {
				$props[ $target ] = is_string( $value ) ? mb_substr( $value, 0, self::PROFILE_TEXT_LIMIT ) : $value;
			}
			$event[ $target ] = $value;
		}
		if ( $loc ) {
			$profile['location'] = $loc;
		}
		if ( $props ) {
			$profile['properties'] = $props;
		}
		return [ 'profile' => $profile, 'event_answers' => $event, 'notes' => $notes ];
	}

	private static function with_name_setting( array $fields, array $answers ): array {
		$cfg = null;
		foreach ( $fields as $name => $c ) {
			if ( strtolower( (string) $name ) === 'name' ) {
				$cfg = $c;
			}
		}
		if ( $cfg === null || array_key_exists( 'name', $answers ) ) {
			return $answers;
		}
		$full = trim( self::text( $answers['first_name'] ?? '' ) . ' ' . self::text( $answers['last_name'] ?? '' ) );
		if ( ! $cfg['send'] ) {
			unset( $answers['first_name'], $answers['last_name'] );
			return $answers;
		}
		if ( $cfg['as'] === '' || $cfg['as'] === Emblem_Studio_Klaviyo::SPLIT_NAME || $full === '' ) {
			return $answers;
		}
		unset( $answers['first_name'], $answers['last_name'] );
		return [ '__es_full_name' => $full ] + $answers;
	}

	private static function setting_for( array $fields, string $answer ): array {
		$aliases = [
			'first_name' => Emblem_Studio_Field_Matcher::FIRST_NAME_VARIANTS,
			'last_name'  => Emblem_Studio_Field_Matcher::LAST_NAME_VARIANTS,
			'phone'      => Emblem_Studio_Field_Matcher::PHONE_NAME_VARIANTS,
		];
		foreach ( $fields as $name => $cfg ) {
			$lower = strtolower( (string) $name );
			if ( $answer === '__es_full_name' ? $lower === 'name' : ( $lower !== 'name' && ( Emblem_Studio_Klaviyo::answer_key( (string) $name ) === $answer || ( isset( $aliases[ $answer ] ) && in_array( $lower, $aliases[ $answer ], true ) ) ) ) ) {
				return $cfg;
			}
		}
		return [ 'send' => true, 'as' => '' ];
	}

	private static function detected( string $field ): string {
		$lower = strtolower( $field );
		if ( in_array( $lower, Emblem_Studio_Field_Matcher::FIRST_NAME_VARIANTS, true ) ) {
			return 'first_name';
		}
		if ( in_array( $lower, Emblem_Studio_Field_Matcher::LAST_NAME_VARIANTS, true ) ) {
			return 'last_name';
		}
		if ( in_array( $lower, Emblem_Studio_Field_Matcher::PHONE_NAME_VARIANTS, true ) ) {
			return 'phone_number';
		}
		return $field;
	}

	public static function wants_subscription( array $settings, array $answers ): bool {
		if ( $settings['mode'] === 'not_subscribed' ) {
			return false;
		}
		$box = (string) $settings['consent_field'];
		if ( $box === '' ) {
			return true;
		}
		$value = $answers[ Emblem_Studio_Klaviyo::answer_key( $box ) ] ?? ( $answers[ $box ] ?? null );
		return Emblem_Studio_Ajax::checkbox_value_is_ticked( $value );
	}

	private static function form_has_field( string $html, string $field ): bool {
		foreach ( Emblem_Studio_Form_Parser::extract_fields( $html ) as $f ) {
			if ( (string) ( $f['name'] ?? '' ) === $field ) {
				return true;
			}
		}
		return false;
	}

	private static function blocking_suppression( string $key, string $profile_id ): string {
		$res = self::send( $key, 'GET', '/profiles/' . rawurlencode( $profile_id ) . '?additional-fields[profile]=subscriptions' );
		foreach ( (array) ( $res['json']['data']['attributes']['subscriptions']['email']['marketing']['suppression'] ?? [] ) as $s ) {
			$reason = strtoupper( (string) ( $s['reason'] ?? '' ) );
			if ( in_array( $reason, self::BLOCKING_SUPPRESSIONS, true ) ) {
				switch ( $reason ) {
					case 'SPAM_COMPLAINT':
						return __( 'spam complaint', 'emblem-studio-lite' );
					case 'HARD_BOUNCE':
						return __( 'hard bounce', 'emblem-studio-lite' );
					case 'INVALID_EMAIL':
						return __( 'invalid address', 'emblem-studio-lite' );
					default:
						return __( 'suppressed by the account', 'emblem-studio-lite' );
				}
			}
		}
		return '';
	}

	private static function subscribe_body( string $email, ?string $list_id, string $form_name ): array {
		$body = [ 'data' => [
			'type'       => 'profile-subscription-bulk-create-job',
			'attributes' => [
				'custom_source' => mb_substr( 'Emblem Studio: ' . $form_name, 0, 100 ),
				'profiles'      => [ 'data' => [ [ 'type' => 'profile', 'attributes' => [
					'email'         => $email,
					'subscriptions' => [ 'email' => [ 'marketing' => [ 'consent' => 'SUBSCRIBED' ] ] ],
				] ] ] ],
			],
		] ];
		if ( $list_id !== null ) {
			$body['data']['relationships'] = [ 'list' => [ 'data' => [ 'type' => 'list', 'id' => $list_id ] ] ];
		}
		return $body;
	}

	private static function source_properties( array $source ): array {
		$out = [];
		foreach ( [ 'utm_source' => 'UTM Source', 'utm_medium' => 'UTM Medium', 'utm_campaign' => 'UTM Campaign', 'utm_term' => 'UTM Term', 'utm_content' => 'UTM Content', 'landing' => 'Landing Page', 'referrer' => 'Referrer', 'channel' => 'Channel' ] as $k => $label ) {
			if ( isset( $source[ $k ] ) && is_scalar( $source[ $k ] ) && (string) $source[ $k ] !== '' ) {
				$out[ $label ] = (string) $source[ $k ];
			}
		}
		return $out;
	}

	private static function send( string $key, string $method, string $path, ?array $body = null, ?string $list_id = null ): array {
		$res = Emblem_Studio_Klaviyo::request( $key, $method, $path, $body );
		$st  = $res['status'];
		if ( $st >= 200 && $st < 300 ) {
			return $res;
		}
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- These exceptions are caught and stored as text. The admin view escapes the error at render time.
		if ( $st === 0 ) {
			throw new Emblem_Studio_Klaviyo_Failed( __( 'Could not reach Klaviyo. It will be tried again.', 'emblem-studio-lite' ), true );
		}
		$detail = trim( (string) ( $res['json']['errors'][0]['detail'] ?? '' ) );
		if ( $st === 429 || $st >= 500 ) {
			/* translators: %d: HTTP status */
			throw new Emblem_Studio_Klaviyo_Failed( sprintf( __( 'Klaviyo was busy or had a problem (%d). It will be tried again.', 'emblem-studio-lite' ), $st ), true, $res['retry_after'], $st );
		}
		if ( $st === 401 ) {
			throw new Emblem_Studio_Klaviyo_Failed( __( 'Klaviyo refused the API key. Reconnect Klaviyo under Emblem Studio, Settings.', 'emblem-studio-lite' ), false, 0, $st );
		}
		if ( $st === 403 ) {
			throw new Emblem_Studio_Klaviyo_Failed( __( 'The Klaviyo key is missing a permission: give it full access to Profiles, Lists, Subscriptions and Events.', 'emblem-studio-lite' ), false, 0, $st );
		}
		if ( $st === 404 && $list_id !== null ) {
			/* translators: %s: Klaviyo list id */
			throw new Emblem_Studio_Klaviyo_Failed( sprintf( __( 'The Klaviyo list %s no longer exists. Pick the lists again on the asset.', 'emblem-studio-lite' ), $list_id ), false, 0, $st );
		}
		/* translators: 1: HTTP status, 2: Klaviyo's message */
		throw new Emblem_Studio_Klaviyo_Failed( sprintf( __( 'Klaviyo refused the request (%1$d): %2$s', 'emblem-studio-lite' ), $st, $detail !== '' ? $detail : __( 'no reason given', 'emblem-studio-lite' ) ), false, 0, $st );
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
	}

	private static function blank( $value ): bool {
		if ( is_array( $value ) ) {
			return array_filter( $value, static fn ( $v ): bool => ! self::blank( $v ) ) === [];
		}
		return $value === null || ( is_string( $value ) && trim( $value ) === '' );
	}

	private static function text( $value ): string {
		return is_array( $value ) ? implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : (string) $value;
	}

	private static function is_test( object $lead ): bool {
		$x = json_decode( (string) ( $lead->extra_fields ?? '' ), true );
		return is_array( $x ) && ! empty( $x['_es_test'] );
	}

	private static function lead( int $lead_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Emblem_Studio_Install::table( 'leads' ), $lead_id ) );
		return $row ?: null;
	}

	public static function row( int $lead_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE lead_id = %d', self::table(), $lead_id ) );
		return $row ?: null;
	}

	public static function for_leads( array $lead_ids ): array {
		$lead_ids = array_values( array_filter( array_map( 'intval', $lead_ids ) ) );
		if ( ! $lead_ids ) {
			return [];
		}
		global $wpdb;
		$in   = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE lead_id IN ($in)", array_merge( [ self::table() ], $lead_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only %d placeholders.
		$out  = [];
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->lead_id ] = $r;
		}
		return $out;
	}

	public static function forget_lead( int $lead_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'lead_id' => $lead_id ], [ '%d' ] );
	}

	private static function update( int $lead_id, array $data ): void {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );
		$wpdb->update( self::table(), $data, [ 'lead_id' => $lead_id ] );
	}

	public static function label( string $status ): string {
		switch ( $status ) {
			case self::SENT:
				return __( 'Sent', 'emblem-studio-lite' );
			case self::FAILED:
				return __( 'Failed', 'emblem-studio-lite' );
			case self::SKIPPED:
				return __( 'Not sent', 'emblem-studio-lite' );
			case self::WAITING:
				return __( 'Waiting for the key', 'emblem-studio-lite' );
			default:
				return __( 'Waiting', 'emblem-studio-lite' );
		}
	}
}
