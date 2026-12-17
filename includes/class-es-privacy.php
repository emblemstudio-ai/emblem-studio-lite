<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exports and erases rows in the plugin's own leads tables; the object cache does not cover them.

class Emblem_Studio_Privacy {

	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers',   [ $this, 'register_eraser' ] );
		add_action( 'admin_init', [ $this, 'add_policy_text' ] );
	}

	public function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$connected = class_exists( 'Emblem_Studio_SaaS_Connector' ) && Emblem_Studio_SaaS_Connector::is_connected();
		$p         = static fn( string $text ): string => '<p>' . $text . '</p>';

		$html  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the part of your policy about forms and popups. Edit it to match what your forms ask for and what you do with the answers. The part about statistics holds whether or not you have a cookie banner: without one, no visitor cookie is set.', 'emblem-studio-lite' ) . '</p>';
		$html .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'emblem-studio-lite' ) . ' </strong>' . esc_html__( 'This site shows forms and popups with Emblem Studio.', 'emblem-studio-lite' ) . '</p>';
		$html .= $p( esc_html__( 'When you fill in a form, we keep what you enter (such as your email address), the page you were on and the time.', 'emblem-studio-lite' ) );
		if ( class_exists( 'BWFCRM_Contact' ) ) {
			$html .= $p( esc_html__( 'Your details may also be added to our email list, which runs on this site.', 'emblem-studio-lite' ) );
		}
		$html .= $p(
			$connected
				? esc_html__( 'We count how often each form is shown, clicked and filled in. These counts note the page and the type of browser you use, such as mobile or desktop.', 'emblem-studio-lite' )
				: esc_html__( 'We count how often each form is shown, clicked and filled in. These counts note the page and the type of browser you use, such as mobile or desktop. Your IP address is not stored with them.', 'emblem-studio-lite' )
		);
		$html .= $p( esc_html__( 'If you allow statistics, a cookie called esf_visitor (a random number, kept for about 30 days) tells new visitors from returning ones, and your browser notes where this visit came from, such as a search engine or a campaign link, until you close the tab. If you do not allow statistics, no cookie is set and your visit is only counted in anonymous totals.', 'emblem-studio-lite' ) );
		$html .= $p( esc_html__( 'After you sign up or close a popup, your browser remembers it, so the same popup is not shown to you again.', 'emblem-studio-lite' ) );
		if ( class_exists( 'Emblem_Studio_Caps' ) && Emblem_Studio_Caps::has( 'ab' ) ) {
			$html .= $p( esc_html__( 'When we test two versions of a form, a cookie called esf_ab followed by the form number keeps showing you the same version.', 'emblem-studio-lite' ) );
		}

		if ( $connected ) {
			$html .= $p( esc_html__( 'Our forms are run by the Emblem Studio service at emblemstudio.ai. Your browser loads its script on our pages, and what you enter in a form is sent to it. With each counted visit, the service keeps a shortened IP address with the last part removed.', 'emblem-studio-lite' ) );
			$html .= $p(
				sprintf(
					/* translators: 1: link to the Emblem Studio privacy policy. */
					esc_html__( 'Emblem Studio privacy policy: %1$s', 'emblem-studio-lite' ),
					'<a href="' . esc_url( 'https://emblemstudio.ai/legal/privacy' ) . '">https://emblemstudio.ai/legal/privacy</a>'
				)
			);
		}

		wp_add_privacy_policy_content( 'Emblem Studio', wp_kses_post( $html ) );
	}

	public function register_exporter( array $exporters ): array {
		$exporters['emblem-studio'] = [
			'exporter_friendly_name' => __( 'Emblem Studio Leads', 'emblem-studio-lite' ),
			'callback'               => [ $this, 'wp_exporter' ],
		];
		return $exporters;
	}

	public function register_eraser( array $erasers ): array {
		$erasers['emblem-studio'] = [
			'eraser_friendly_name' => __( 'Emblem Studio Leads', 'emblem-studio-lite' ),
			'callback'             => [ $this, 'wp_eraser' ],
		];
		return $erasers;
	}

	public function wp_exporter( string $email, int $page = 1 ) {
		$result = $this->exporter( $email, $page );
		if ( ! empty( $result['done'] ) ) {
			return $result;
		}
		return new WP_Error(
			'emblem_studio_export_failed',
			__( 'Emblem Studio could not read the records for this person just now, so nothing was exported. Please try again in a moment.', 'emblem-studio-lite' )
		);
	}

	public function wp_eraser( string $email, int $page = 1 ) {
		$result = $this->eraser( $email, $page );
		if ( ! empty( $result['done'] ) ) {
			return $result;
		}
		$why = array_filter( array_map( 'strval', (array) ( $result['messages'] ?? [] ) ) );
		return new WP_Error(
			'emblem_studio_erase_failed',
			$why ? implode( ' ', $why ) : __( 'Emblem Studio could not finish erasing this person, so their records were kept. Please try again in a moment.', 'emblem-studio-lite' )
		);
	}

	public function exporter( string $email, int $page = 1 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id', Emblem_Studio_Install::table( 'leads' ), strtolower( trim( $email ) ) ) );
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' ) {
			return [ 'data' => [], 'done' => false, 'measurement_complete' => false, 'error' => 'es_measurement_capture_unavailable' ];
		}
		$data = [];
		$measurement_complete = true;

		foreach ( $rows as $r ) {
			$extra = $r->extra_fields ? json_decode( $r->extra_fields, true ) : [];
			$extra = is_array( $extra ) ? $extra : [];

			$item_data = [
				[ 'name' => __( 'Email', 'emblem-studio-lite' ),       'value' => $r->email ],
				[ 'name' => __( 'First name', 'emblem-studio-lite' ),  'value' => $extra['first_name'] ?? '' ],
				[ 'name' => __( 'Last name', 'emblem-studio-lite' ),   'value' => $extra['last_name']  ?? '' ],
				[ 'name' => __( 'Phone', 'emblem-studio-lite' ),       'value' => $extra['phone']      ?? '' ],
				[ 'name' => __( 'Submitted at', 'emblem-studio-lite' ), 'value' => $r->created_at ],
			];
			$status = Emblem_Studio_Measurement::association_status( (int) $r->form_id );
			if ( $status['unassociated'] === null ) {
				return [ 'data' => [], 'done' => false, 'measurement_complete' => false, 'error' => 'es_measurement_read_failed' ];
			}
			if ( ! $status['complete'] ) {
				$measurement_complete = false;
				$item_data[] = [ 'name' => __( 'Measurement export limitation', 'emblem-studio-lite' ), 'value' => __( 'Legacy or malformed measurement cannot be deterministically associated. Only exactly associated events are included; measurement completeness cannot be confirmed.', 'emblem-studio-lite' ) ];
			}

			if ( class_exists( 'Emblem_Studio_Purchases' ) ) {
				$purchases = Emblem_Studio_Purchases::for_lead( (int) $r->id );
				if ( is_wp_error( $purchases ) ) {
					return [ 'data' => [], 'done' => false, 'measurement_complete' => false, 'error' => $purchases->get_error_code() ];
				}
				foreach ( $purchases as $i => $purchase ) {
					$item_data[] = [
						/* translators: %d: the number of this purchase in the list */
						'name'  => sprintf( __( 'Purchase %d after signing up', 'emblem-studio-lite' ), $i + 1 ),
						'value' => sprintf( '%s %s, order #%d, %s', $purchase['total'], $purchase['currency'], $purchase['order_id'], $purchase['ordered_at'] ),
					];
				}
			}

			$data[] = [
				'group_id'    => 'emblem-studio-leads',
				'group_label' => __( 'Emblem Studio Form Submissions', 'emblem-studio-lite' ),
				'item_id'     => 'emblem-studio-lead-' . (int) $r->id,
				'data'        => $item_data,
			];
			$events = Emblem_Studio_Measurement::events_for_lead( (int) $r->id );
			if ( is_wp_error( $events ) ) {
				return [ 'data' => [], 'done' => false, 'error' => $events->get_error_code() ];
			}
			foreach ( $events as $event ) {
				$item = [];
				foreach ( [ 'form_id', 'event_type', 'type', 'post_id', 'variant', 'visitor', 'ua', 'created_at' ] as $key ) {
					if ( isset( $event->$key ) ) {
						$item[] = [ 'name' => $key, 'value' => (string) $event->$key ];
					}
				}
				$data[] = [
					'group_id' => 'emblem-studio-measurement',
					'group_label' => __( 'Emblem Studio Measurement', 'emblem-studio-lite' ),
					'item_id' => 'emblem-studio-event-' . (int) $event->id,
					'data' => $item,
				];
			}
		}

		return [ 'data' => $data, 'done' => true, 'measurement_complete' => $measurement_complete ];
	}

	public function eraser( string $email, int $page = 1 ): array {
		global $wpdb;
		$leads = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Emblem_Studio_Install::table( 'leads' ), strtolower( trim( $email ) ) ) );
		if ( ! is_array( $leads ) || $wpdb->last_error !== '' ) {
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [], 'done' => false ];
		}
		$protected = false;
		foreach ( $leads as $lead ) {
			$context = [ 'form_id' => (int) $lead->form_id, 'event_type' => 'privacy', 'lead_id' => (int) $lead->id ];
			$events = Emblem_Studio_Measurement::events_for_lead( (int) $lead->id );
			if ( is_wp_error( $events ) ) {
				return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [ $events->get_error_message() ], 'done' => false ];
			}
			$protected = $protected || Emblem_Studio_Measurement::policy( $context ) === 'strict' || $events !== [];
		}
		$external = ( class_exists( 'Emblem_Studio_SaaS_Connector' ) && Emblem_Studio_SaaS_Connector::is_connected() )
			|| has_action( 'emblem_studio_erasure_ready' ) !== false
			|| ( class_exists( 'Emblem_Studio_Purchases' ) && has_action( Emblem_Studio_Purchases::HOOK_READY ) !== false );
		if ( $external && $protected ) {
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [ __( 'Connected or external erasure cannot be committed atomically by this measurement API. No capture was erased and no external callback was dispatched.', 'emblem-studio-lite' ) ], 'done' => false, 'atomic_scope' => false ];
		}
		if ( $external ) {
			$result = $this->eraser_locked( $email, false );
			$result['atomic_scope'] = false;
			return $result;
		}
		$tables = [ Emblem_Studio_Install::table( 'leads' ), Emblem_Studio_Install::table( 'events' ), Emblem_Studio_Install::table( 'lead_consents' ) ];
		if ( class_exists( 'Emblem_Studio_Purchases' ) ) { $tables[] = Emblem_Studio_Install::table( 'purchases' ); }
		if ( ! Emblem_Studio_Measurement_Transaction::tables_transactional( $tables ) ) {
			if ( ! $protected ) {
				$result = $this->eraser_locked( $email, false );
				$result['atomic_scope'] = false;
				return $result;
			}
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [ __( 'Atomic erasure requires verified InnoDB native tables. No capture was erased.', 'emblem-studio-lite' ) ], 'done' => false ];
		}
		$result = null;
		$ok = Emblem_Studio_Measurement_Transaction::run( function () use ( $email, &$result ) {
			$result = $this->eraser_locked( $email );
			return $result['done'] ? $result : false;
		} );
		return is_array( $ok ) ? $ok : [ 'items_removed' => false, 'items_retained' => true, 'messages' => [ __( 'Erasure could not be completed atomically. The capture was retained for retry.', 'emblem-studio-lite' ) ], 'done' => false ];
	}

	private function eraser_locked( string $email, bool $atomic = true ): array {
		global $wpdb;
		$leads = $atomic
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s FOR UPDATE', Emblem_Studio_Install::table( 'leads' ), strtolower( trim( $email ) ) ) )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', Emblem_Studio_Install::table( 'leads' ), strtolower( trim( $email ) ) ) );
		if ( ! is_array( $leads ) || $wpdb->last_error !== '' ) {
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [], 'done' => false ];
		}
		if ( ! $atomic ) {
			foreach ( $leads as $lead ) {
				$events = Emblem_Studio_Measurement::events_for_lead( (int) $lead->id );
				$context = [ 'form_id' => (int) $lead->form_id, 'event_type' => 'privacy', 'lead_id' => (int) $lead->id ];
				if ( is_wp_error( $events ) || $events !== [] || Emblem_Studio_Measurement::policy( $context ) !== 'legacy' ) {
					return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [ __( 'The mutable capture snapshot requires protected erasure. Legacy external dispatch was refused.', 'emblem-studio-lite' ) ], 'done' => false ];
				}
			}
		}
		$lead_ids = array_map( static fn ( $lead ) => (int) $lead->id, $leads );
		$measurement_retained = false;
		$measurement_removed = 0;
		foreach ( $leads as $lead ) {
			$status = Emblem_Studio_Measurement::association_status( (int) $lead->form_id );
			if ( $status['unassociated'] === null ) {
				return [ 'items_removed' => $measurement_removed > 0, 'items_retained' => true, 'messages' => [ __( 'Measurement completeness could not be read. The capture was retained for retry.', 'emblem-studio-lite' ) ], 'done' => false ];
			}
			$measurement_retained = $measurement_retained || ! $status['complete'];
			$count = $atomic ? Emblem_Studio_Measurement::erase_for_lead( (int) $lead->id ) : 0;
			if ( $count === false ) {
				return [ 'items_removed' => $measurement_removed > 0, 'items_retained' => true, 'messages' => [ __( 'Associated measurement could not be erased. The capture was retained for retry.', 'emblem-studio-lite' ) ], 'done' => false ];
			}
			$measurement_removed += $count;
		}

		if ( class_exists( 'Emblem_Studio_Purchases' ) ) {
			foreach ( $lead_ids as $lead_id ) {
				if ( Emblem_Studio_Purchases::forget_lead( $lead_id, ! $atomic ) === false ) {
					return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [], 'done' => false ];
				}
			}
		}

		$consents = Emblem_Studio_Consent_Log::erase( $email, $lead_ids );
		if ( $consents === false || Emblem_Studio_Measurement_Transaction::query_failed() ) {
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [], 'done' => false ];
		}

		$removed = 0;
		foreach ( $lead_ids as $id ) { $removed += Emblem_Studio_Leads::delete( $id ) ? 1 : 0; }
		if ( $removed !== count( $lead_ids ) ) {
			return [ 'items_removed' => false, 'items_retained' => true, 'messages' => [], 'done' => false ];
		}

		$messages = [];
		if ( $measurement_retained ) {
			$messages[] = __( 'Legacy measurement has no deterministic capture association. Those records were not attributed to this person or erased; measurement erasure completeness cannot be confirmed.', 'emblem-studio-lite' );
		}
		if ( class_exists( 'Emblem_Studio_SaaS_Connector' ) && Emblem_Studio_SaaS_Connector::is_connected() ) {
			self::queue_saas_erasure( $email );
			do_action( 'emblem_studio_erasure_ready' );
			$messages[] = in_array( strtolower( trim( $email ) ), self::queued_saas_erasures(), true )
				? __( 'Emblem Studio will also erase this person from your connected dashboard the next time this site syncs.', 'emblem-studio-lite' )
				: __( 'Emblem Studio also erased this person from your connected dashboard.', 'emblem-studio-lite' );
		}

		if ( $removed ) {
			/* translators: %d: number of leads */
			$messages[] = sprintf( _n( '%d Emblem Studio lead removed.', '%d Emblem Studio leads removed.', $removed, 'emblem-studio-lite' ), $removed );
		}
		if ( $consents ) {
			/* translators: %d: number of consent records */
			$messages[] = sprintf( _n( '%d Emblem Studio consent record removed.', '%d Emblem Studio consent records removed.', $consents, 'emblem-studio-lite' ), $consents );
		}

		return [
			'items_removed'  => ( $removed + $consents + $measurement_removed ) > 0,
			'items_retained' => $measurement_retained,
			'messages'       => $messages,
			'done'           => true,
		];
	}

	public const SAAS_ERASE_OPTION = 'emblem_studio_saas_erasures';

	public static function queue_saas_erasure( string $email ): void {
		$email = strtolower( trim( $email ) );
		if ( $email === '' ) {
			return;
		}
		$queue = self::queued_saas_erasures();
		if ( ! in_array( $email, $queue, true ) ) {
			$queue[] = $email;
			update_option( self::SAAS_ERASE_OPTION, $queue, false );
		}
	}

	public static function queued_saas_erasures(): array {
		return array_values( array_filter( array_map( 'strval', (array) get_option( self::SAAS_ERASE_OPTION, [] ) ) ) );
	}

	public static function clear_saas_erasures( array $done ): void {
		$left = array_values( array_diff( self::queued_saas_erasures(), array_map( 'strval', $done ) ) );
		if ( $left === [] ) {
			delete_option( self::SAAS_ERASE_OPTION );
			return;
		}
		update_option( self::SAAS_ERASE_OPTION, $left, false );
	}
}
