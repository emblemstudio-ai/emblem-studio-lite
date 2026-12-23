<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Queries the plugin's own custom tables; the object cache does not cover them.

class Emblem_Studio_Leads {

	public const PER_PAGE = 20;

	public static function parse_filters( array $request ): array {
		$form_id = isset( $request['form_id'] ) && (int) $request['form_id'] > 0 ? (int) $request['form_id'] : null;

		$from = isset( $request['from'] ) ? trim( (string) $request['from'] ) : '';
		$to   = isset( $request['to'] )   ? trim( (string) $request['to'] )   : '';
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : null;
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to )   ? $to   : null;

		$status_in = isset( $request['status'] ) ? sanitize_key( (string) $request['status'] ) : 'all';
		$status    = in_array( $status_in, [ 'synced', 'failed', 'pending' ], true ) ? $status_in : 'all';

		$email_raw = isset( $request['email'] ) ? trim( (string) $request['email'] ) : '';
		$email     = $email_raw !== '' ? sanitize_text_field( $email_raw ) : null;

		$kind_in = isset( $request['kind'] ) ? sanitize_key( (string) $request['kind'] ) : 'humans';
		$kind    = in_array( $kind_in, [ 'humans', 'bots', 'all' ], true ) ? $kind_in : 'humans';

		return [
			'form_id' => $form_id,
			'from'    => $from,
			'to'      => $to,
			'status'  => $status,
			'email'   => $email,
			'kind'    => $kind,
		];
	}

	private static function build_where( array $f ): array {
		$clauses = [];
		$args    = [];
		if ( ! empty( $f['form_id'] ) ) {
			$clauses[] = 'l.form_id = %d';
			$args[]    = (int) $f['form_id'];
		}
		if ( ! empty( $f['from'] ) ) {
			$clauses[] = 'l.created_at >= %s';
			$args[]    = $f['from'] . ' 00:00:00';
		}
		if ( ! empty( $f['to'] ) ) {
			$clauses[] = 'l.created_at <= %s';
			$args[]    = $f['to'] . ' 23:59:59';
		}
		if ( ! empty( $f['status'] ) ) {
			switch ( $f['status'] ) {
				case 'synced':
					$clauses[] = 'l.funnelkit_pushed = 1';
					break;
				case 'failed':
					$clauses[] = '(l.error IS NOT NULL AND l.error <> %s)';
					$args[]    = '';
					break;
				case 'pending':
					$forms     = Emblem_Studio_Install::table( 'forms' );
					$clauses[] = 'l.funnelkit_pushed = 0 AND (l.error IS NULL OR l.error = %s) AND (l.form_id IS NULL OR l.form_id NOT IN (SELECT id FROM %i WHERE funnelkit_enabled = 0))';
					$args[]    = '';
					$args[]    = $forms;
					break;
			}
		}
		if ( ! empty( $f['email'] ) ) {
			global $wpdb;
			$clauses[] = 'l.email LIKE %s';
			$args[]    = '%' . $wpdb->esc_like( strtolower( $f['email'] ) ) . '%';
		}
		$kind = $f['kind'] ?? 'humans';
		if ( $kind === 'humans' ) {
			$clauses[] = 'l.is_bot = 0';
		} elseif ( $kind === 'bots' ) {
			$clauses[] = 'l.is_bot = 1';
		}
		$sql = $clauses ? 'WHERE ' . implode( ' AND ', $clauses ) : '';
		return [ 'sql' => $sql, 'args' => $args ];
	}

	public static function counts_by_kind( array $filters ): array {
		global $wpdb;
		$leads = Emblem_Studio_Install::table( 'leads' );
		$f = $filters;
		$f['kind'] = 'all';
		$where = self::build_where( $f );
		$where_sql = $where['sql'];
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql is fixed fragments from build_where() with %d/%s placeholders; every value is in its args.
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT
			SUM(CASE WHEN l.is_bot = 0 THEN 1 ELSE 0 END) AS humans,
			SUM(CASE WHEN l.is_bot = 1 THEN 1 ELSE 0 END) AS bots,
			COUNT(*) AS total
			FROM %i l $where_sql",
			array_merge( [ $leads ], $where['args'] )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return [
			'humans' => (int) ( $row->humans ?? 0 ),
			'bots'   => (int) ( $row->bots ?? 0 ),
			'all'    => (int) ( $row->total ?? 0 ),
		];
	}

	public static function paginated( int $page = 1, $filters = null ): array {
		global $wpdb;
		$leads = Emblem_Studio_Install::table( 'leads' );
		$forms = Emblem_Studio_Install::table( 'forms' );

		$page   = max( 1, $page );
		$offset = ( $page - 1 ) * self::PER_PAGE;

		if ( is_int( $filters ) ) {
			$filters = [ 'form_id' => $filters ];
		}
		$filters = is_array( $filters ) ? $filters : [];

		$where = self::build_where( $filters );
		$where_sql = $where['sql'];

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_sql is fixed fragments from build_where() with %d/%s placeholders; every value is in its args. The args array matches them at runtime.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i l $where_sql", array_merge( [ $leads ], $where['args'] ) ) );

		$args = array_merge( [ $leads, $forms ], $where['args'], [ self::PER_PAGE, $offset ] );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT l.id, l.created_at, l.email, l.extra_fields,
				l.funnelkit_pushed, l.funnelkit_contact_id, l.error,
				l.is_bot, l.bot_signals, l.ip, l.source,
				f.id AS form_id, f.name AS form_name, f.slug AS form_slug,
				f.funnelkit_enabled AS form_fk_enabled
			FROM %i l
			LEFT JOIN %i f ON f.id = l.form_id
			$where_sql
			ORDER BY l.id DESC
			LIMIT %d OFFSET %d",
			$args
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return [ 'rows' => $rows ?: [], 'total' => $total ];
	}

	public static function lead_capable_forms( array $forms ): array {
		if ( ! $forms ) {
			return [];
		}

		global $wpdb;
		$ids = array_map( static fn( object $f ): int => (int) $f->id, $forms );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is one %d per id, built just above.
		$with_leads = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT form_id FROM %i WHERE form_id IN ($in)",
			array_merge( [ Emblem_Studio_Install::table( 'leads' ) ], $ids )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$with_leads = array_flip( array_map( 'intval', $with_leads ?: [] ) );

		return array_values( array_filter(
			$forms,
			static fn( object $f ): bool => isset( $with_leads[ (int) $f->id ] )
				|| Emblem_Studio_Form_Repo::primary_metric( (string) ( $f->html ?? '' ) ) === 'conversions'
		) );
	}

	public static function bot_signals( ?string $json ): array {
		if ( ! $json ) {
			return [];
		}
		$s = json_decode( $json, true );
		return ( is_array( $s ) && ! empty( $s['hp_filled'] ) ) ? $s : [];
	}

	public static function bot_confirmed( array $signals ): bool {
		return ! empty( $signals['ua_bot'] ) || ! empty( $signals['datacenter'] );
	}

	public static function bot_reason( array $signals, bool $is_bot ): string {
		if ( ! $signals ) {
			return '';
		}

		if ( empty( $signals['ts_received'] ) ) {
			$trap = __( 'The hidden trap came back filled, and the submission carried no valid time stamp, so it never ran our script.', 'emblem-studio-lite' );
		} elseif ( ! empty( $signals['clock_skew'] ) ) {
			$ahead = abs( round( ( (int) ( $signals['elapsed_ms'] ?? 0 ) ) / 1000, 1 ) );
			/* translators: %s: seconds this visitor's device clock runs ahead of the server's. */
			$trap  = sprintf( __( "The hidden trap came back filled, but this visitor's device clock runs about %ss ahead of ours, so the speed check had nothing readable to go on.", 'emblem-studio-lite' ), $ahead );
		} else {
			$seconds = round( ( (int) ( $signals['elapsed_ms'] ?? 0 ) ) / 1000, 1 );
			$trap = ( $signals['timing'] ?? null ) === 'stamp'
				/* translators: %s: seconds between the visitor starting on the form and the submission. */
				? sprintf( __( 'The hidden trap came back filled, and the form was sent %ss after the visitor started on it.', 'emblem-studio-lite' ), $seconds )
				/* translators: %s: seconds between the form appearing and the submission. */
				: sprintf( __( 'The hidden trap came back filled, and the form was sent %ss after it appeared.', 'emblem-studio-lite' ), $seconds );
		}

		$ua = (string) ( $signals['ua_bot'] ?? '' );
		$dc = (string) ( $signals['datacenter'] ?? '' );

		if ( $ua !== '' && $dc !== '' ) {
			/* translators: 1: bot name from the user agent, 2: cloud provider name. */
			$backing = sprintf( __( 'The browser called itself %1$s, from a %2$s address. That is a bot.', 'emblem-studio-lite' ), $ua, $dc );
		} elseif ( $ua !== '' ) {
			/* translators: %s: bot name from the user agent. */
			$backing = sprintf( __( 'The browser called itself %s. That is a bot.', 'emblem-studio-lite' ), $ua );
		} elseif ( $dc !== '' ) {
			/* translators: %s: cloud provider name. */
			$backing = sprintf( __( 'It came from a %s address, which is a server rather than a home or phone connection. That is a bot.', 'emblem-studio-lite' ), $dc );
		} elseif ( $is_bot ) {
			$backing = __( 'Nothing else backs that up: an ordinary browser, on an ordinary connection.', 'emblem-studio-lite' );
		} else {
			$backing = __( 'Nothing else identified a bot either, so it counted as a person.', 'emblem-studio-lite' );
		}

		return $trap . ' ' . $backing;
	}

	public static function display_name( ?string $extra_json ): string {
		if ( ! $extra_json ) {
			return '—';
		}
		$x = json_decode( $extra_json, true );
		if ( ! is_array( $x ) ) {
			return '—';
		}
		$text  = static function ( $v ): string {
			if ( is_array( $v ) ) {
				return implode( ', ', array_filter( array_map( 'strval', array_filter( $v, 'is_scalar' ) ), static fn ( string $s ): bool => $s !== '' ) );
			}
			return is_scalar( $v ) ? trim( (string) $v ) : '';
		};
		$parts = array_filter( [
			$text( $x['first_name'] ?? '' ),
			$text( $x['last_name'] ?? '' ),
		], fn( $v ) => $v !== '' );
		if ( ! $parts ) {
			$name = $text( $x['name'] ?? '' );
			return $name !== '' ? $name : '—';
		}
		return implode( ' ', $parts );
	}

	public static function delete( int $id ): bool {
		if ( ! Emblem_Studio_Measurement::storage_transactional() ) {
			global $wpdb;
			$lead = $wpdb->get_row( $wpdb->prepare( 'SELECT id, form_id FROM %i WHERE id = %d', Emblem_Studio_Install::table( 'leads' ), $id ) );
			$events = Emblem_Studio_Measurement::events_for_lead( $id );
			if ( ! $lead || is_wp_error( $events ) || $events !== [] || Emblem_Studio_Measurement::policy( [ 'form_id' => (int) $lead->form_id, 'event_type' => 'privacy', 'lead_id' => $id ] ) !== 'legacy' ) { return false; }
			$gone = $wpdb->delete( Emblem_Studio_Install::table( 'leads' ), [ 'id' => $id ], [ '%d' ] ) === 1;
			if ( $gone ) {
				self::forget_deliveries( $id );
			}
			return $gone;
		}
		return Emblem_Studio_Measurement_Transaction::run( static function () use ( $id ): bool {
			global $wpdb;
			$lead = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', Emblem_Studio_Install::table( 'leads' ), $id ) );
			if ( ! $lead || Emblem_Studio_Measurement::erase_for_lead( $id ) === false ) { return false; }
			$gone = $wpdb->delete( Emblem_Studio_Install::table( 'leads' ), [ 'id' => $id ], [ '%d' ] ) === 1;
			if ( $gone ) {
				self::forget_deliveries( $id );
			}
			return $gone;
		} ) === true;
	}

	private static function forget_deliveries( int $id ): void {
		if ( class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) {
			Emblem_Studio_Klaviyo_Delivery::forget_lead( $id );
		}
	}

	public static function delete_by_saas_id( int $saas_lead_id ): bool {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE saas_lead_id = %d', Emblem_Studio_Install::table( 'leads' ), $saas_lead_id ) );
		return $id ? self::delete( (int) $id ) : false;
	}

	public static function move_to_humans( int $lead_id, bool $push = true ): array {
		global $wpdb;
		$leads_table = Emblem_Studio_Install::table( 'leads' );

		$lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $leads_table, $lead_id ) );
		if ( ! $lead ) {
			return [ 'ok' => false, 'message' => __( 'Lead not found.', 'emblem-studio-lite' ) ];
		}
		if ( (int) $lead->is_bot !== 1 ) {
			return [ 'ok' => false, 'message' => __( 'Lead is already a human.', 'emblem-studio-lite' ) ];
		}

		$wpdb->update( $leads_table, [ 'is_bot' => 0 ], [ 'id' => $lead_id ] );

		$events_table = Emblem_Studio_Install::table( 'events' );
		$hp_event_id  = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM %i WHERE form_id = %d AND event_type = 'honeypot_blocked' AND created_at = %s LIMIT 1",
			$events_table,
			(int) $lead->form_id,
			$lead->created_at
		) );
		if ( $hp_event_id ) {
			$flip = static function () use ( $wpdb, $events_table, $hp_event_id ) {
				return $wpdb->update( $events_table, [ 'event_type' => 'conversion' ], [ 'id' => (int) $hp_event_id ] );
			};
			class_exists( 'Emblem_Studio_Stats_Summary' ) ? Emblem_Studio_Stats_Summary::change_event( (int) $hp_event_id, $flip ) : $flip();

			if ( class_exists( 'Emblem_Studio_AB' ) ) {
				Emblem_Studio_AB::auto_winner_check( (int) $lead->form_id );
			}
		}

		if ( ! $push ) {
			return [ 'ok' => true, 'message' => null ];
		}

		$pushed = self::push_to_connections( $lead );
		if ( class_exists( 'Emblem_Studio_Klaviyo_Delivery' ) ) {
			Emblem_Studio_Klaviyo_Delivery::queue( $lead_id );
		}
		return $pushed;
	}

	public static function retry_push( int $lead_id ): array {
		global $wpdb;
		$leads_table = Emblem_Studio_Install::table( 'leads' );

		$lead = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $leads_table, $lead_id ) );
		if ( ! $lead ) {
			return [ 'ok' => false, 'message' => __( 'Lead not found.', 'emblem-studio-lite' ) ];
		}
		if ( (int) $lead->is_bot === 1 ) {
			return [ 'ok' => false, 'message' => __( 'This lead is still flagged as a bot — move it to Humans first.', 'emblem-studio-lite' ) ];
		}
		if ( (int) $lead->funnelkit_pushed === 1 ) {
			return [ 'ok' => true, 'message' => __( 'Already synced.', 'emblem-studio-lite' ) ];
		}

		return self::push_to_connections( $lead );
	}

	public static function not_sent( object $row ): bool {
		return empty( $row->is_bot )
			&& empty( $row->funnelkit_pushed )
			&& empty( $row->error )
			&& isset( $row->form_fk_enabled )
			&& (string) $row->form_fk_enabled === '0';
	}

	public static function mapped_values( object $form, array $answers ): array {
		$out     = [ 'country' => '', 'state' => '', 'timezone' => '', 'slugs' => [] ];
		$mapping = json_decode( (string) ( $form->field_mapping ?? '' ), true );
		if ( ! is_array( $mapping ) ) {
			return $out;
		}
		$answer = static function ( string $name ) use ( $answers ) {
			$key = sanitize_key( (string) preg_replace( '/\[\]$/', '', $name ) );
			return $answers[ $key ] ?? '';
		};
		foreach ( [ 'country', 'state', 'timezone' ] as $col ) {
			$name = (string) ( $mapping[ 'col:' . $col ] ?? '' );
			if ( $name !== '' ) {
				$v           = $answer( $name );
				$out[ $col ] = is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : (string) $v;
			}
		}
		foreach ( $mapping as $fk_key => $name ) {
			if ( strpos( (string) $fk_key, 'slug:' ) === 0 && (string) $name !== '' ) {
				$v = $answer( (string) $name );
				if ( $v !== '' && $v !== [] ) {
					$out['slugs'][ substr( (string) $fk_key, 5 ) ] = $v;
				}
			}
		}
		return $out;
	}

	private static function push_to_connections( object $lead ): array {
		global $wpdb;
		$leads_table = Emblem_Studio_Install::table( 'leads' );

		$form = Emblem_Studio_Form_Repo::find( (int) $lead->form_id );
		if ( ! $form ) {
			return [ 'ok' => true, 'message' => __( 'Source form is gone — nothing was pushed.', 'emblem-studio-lite' ) ];
		}
		$extra = $lead->extra_fields ? json_decode( (string) $lead->extra_fields, true ) : [];
		$extra = is_array( $extra ) ? $extra : [];
		$first = (string) ( $extra['first_name'] ?? '' );
		$last  = (string) ( $extra['last_name']  ?? '' );
		$phone = (string) ( $extra['phone']      ?? '' );

		$fk_enabled = ! isset( $form->funnelkit_enabled ) || ! empty( $form->funnelkit_enabled );
		$lists = is_array( $form->funnelkit_lists ?? null )
			? $form->funnelkit_lists
			: json_decode( (string) ( $form->funnelkit_lists ?? '[]' ), true );
		$tags = is_array( $form->funnelkit_tags ?? null )
			? $form->funnelkit_tags
			: json_decode( (string) ( $form->funnelkit_tags ?? '[]' ), true );
		$asset_key = ! empty( $form->saas_form_id )
			? 'saas:' . (int) $form->saas_form_id
			: 'wp:' . (int) $form->id;
		$mapped = self::mapped_values( $form, $extra );
		$custom = array_filter(
			$extra,
			static fn( $k ): bool => ! in_array( $k, [ 'first_name', 'last_name', 'phone', 'tags' ], true ) && strpos( (string) $k, '_es_' ) !== 0,
			ARRAY_FILTER_USE_KEY
		);
		$push_res = Emblem_Studio_FunnelKit_Delivery::dispatch(
			$asset_key,
			array_merge( [ 'email' => (string) $lead->email ], $extra ),
			[
				'email'         => (string) $lead->email,
				'first_name'    => $first,
				'last_name'     => $last,
				'phone'         => $phone,
				'country'       => $mapped['country'],
				'state'         => $mapped['state'],
				'timezone'      => $mapped['timezone'],
				'slugs'         => $mapped['slugs'],
				'lists'         => is_array( $lists ) ? $lists : [],
				'tags'          => is_array( $tags ) ? $tags : [],
				'custom_fields' => $custom,
				'contact_status' => Emblem_Studio_FunnelKit_Upsert::contact_status( $form->funnelkit_contact_status ?? null ),
			],
			$fk_enabled
		);
		if ( ( $push_res['mode'] ?? '' ) !== 'disabled' ) {
			$wpdb->update( $leads_table, [
				'funnelkit_pushed'     => $push_res['ok'] ? 1 : 0,
				'funnelkit_contact_id' => $push_res['contact_id'] ?? null,
				'error'                => $push_res['ok'] ? null : ( $push_res['error'] ?? 'Unknown' ),
			], [ 'id' => (int) $lead->id ] );
		}

		if ( class_exists( 'Emblem_Studio_Webhooks' ) ) {
			$payload = Emblem_Studio_Webhooks::build_payload( $form, (string) $lead->email, $first, $last, $phone, $extra, $push_res['contact_id'] ?? null, Emblem_Studio_Visit_Source::decode( $lead->source ?? null ) );
			Emblem_Studio_Webhooks::send_for_form( $form, $payload );
		}

		if ( ( $push_res['mode'] ?? '' ) === 'disabled' ) {
			return [ 'ok' => false, 'off' => true, 'message' => __( 'FunnelKit is switched off for this asset, so there is nowhere to send this lead.', 'emblem-studio-lite' ) ];
		}

		return [ 'ok' => true, 'message' => null ];
	}

	public static function delete_by_email( string $email ): int {
		global $wpdb;
		$normalized = strtolower( trim( $email ) );
		$removed = 0;
		foreach ( self::find_by_email( $normalized ) as $lead ) {
			$removed += self::delete( (int) $lead->id ) ? 1 : 0;
		}
		return $removed;
	}

	public static function find_by_email( string $email ): array {
		global $wpdb;
		$t = Emblem_Studio_Install::table( 'leads' );
		$normalized = strtolower( trim( $email ) );
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id DESC', $t, $normalized ) );
	}

	public static function stream_csv( $filters = null ): void {
		global $wpdb;
		$leads = Emblem_Studio_Install::table( 'leads' );
		$forms = Emblem_Studio_Install::table( 'forms' );

		if ( is_int( $filters ) ) {
			$filters = [ 'form_id' => $filters ];
		}
		$filters = is_array( $filters ) ? $filters : [];

		$where = self::build_where( $filters );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::csv_filename( $filters ) . '"' );

		self::write_csv( fopen( 'php://output', 'w' ), $where );
		exit;
	}

	private const CSV_BATCH = 500;

	private static function csv_batch( array $where, string $columns, int $before_id ): array {
		global $wpdb;
		$leads = Emblem_Studio_Install::table( 'leads' );
		$forms = Emblem_Studio_Install::table( 'forms' );
		$sql   = $where['sql'] !== '' ? $where['sql'] . ' AND l.id < %d' : 'WHERE l.id < %d';
		$args  = array_merge( $where['args'], [ $before_id ] );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $columns is one of two fixed column lists in this class; $sql is fixed fragments from build_where() with placeholders, values in $args.
		return (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT $columns FROM %i l LEFT JOIN %i f ON f.id = l.form_id $sql ORDER BY l.id DESC LIMIT %d", array_merge( [ $leads, $forms ], $args, [ self::CSV_BATCH ] ) ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	public static function write_csv( $out, array $where ): void {
		$custom_keys = [];
		$before      = PHP_INT_MAX;
		do {
			$batch = self::csv_batch( $where, 'l.id, l.extra_fields', $before );
			foreach ( $batch as $r ) {
				$extra = $r['extra_fields'] ? json_decode( (string) $r['extra_fields'], true ) : [];
				$extra = is_array( $extra ) ? $extra : [];
				unset( $extra['first_name'], $extra['last_name'], $extra['phone'], $extra['tags'] );
				foreach ( array_keys( $extra ) as $key ) {
					$custom_keys[ $key ] = true;
				}
				$before = (int) $r['id'];
			}
		} while ( count( $batch ) === self::CSV_BATCH );
		$custom_keys = array_keys( $custom_keys );

		fputs( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputs -- streaming CSV download to php://output, not a file on disk.
		fputcsv( $out, array_merge(
			[ 'id', 'created_at', 'form', 'form_slug', 'email', 'first_name', 'last_name', 'phone', 'tags' ],
			array_map( [ self::class, 'humanize_custom_key' ], $custom_keys ),
			[ 'funnelkit_pushed', 'funnelkit_contact_id', 'error', 'consent', 'consent_wording' ],
			Emblem_Studio_Visit_Source::CSV_HEADERS
		), ',', '"', '\\' );

		$columns = 'l.id, l.created_at, l.email, l.extra_fields, l.funnelkit_pushed, l.funnelkit_contact_id, l.error, l.source, f.name AS form_name, f.slug AS form_slug';
		$before  = PHP_INT_MAX;
		do {
			$batch = self::csv_batch( $where, $columns, $before );
			$consent = Emblem_Studio_Consent_Log::for_leads( array_map( 'intval', wp_list_pluck( $batch, 'id' ) ) );
			foreach ( $batch as $r ) {
				$extra = $r['extra_fields'] ? json_decode( (string) $r['extra_fields'], true ) : [];
				$extra = is_array( $extra ) ? $extra : [];
				$first = $extra['first_name'] ?? '';
				$last  = $extra['last_name'] ?? '';
				$phone = $extra['phone'] ?? '';
				$tags  = isset( $extra['tags'] ) ? ( is_array( $extra['tags'] ) ? implode( '|', $extra['tags'] ) : (string) $extra['tags'] ) : '';

				$custom_cells = [];
				foreach ( $custom_keys as $key ) {
					$custom_cells[] = self::custom_field_display( $extra[ $key ] ?? '' );
				}

				$cs = $consent[ (int) $r['id'] ] ?? [];

				$row = array_merge(
					[ $r['id'], $r['created_at'], $r['form_name'] ?? __( 'Deleted asset', 'emblem-studio-lite' ), $r['form_slug'], $r['email'], $first, $last, $phone, $tags ],
					$custom_cells,
					[
						$r['funnelkit_pushed'],
						$r['funnelkit_contact_id'],
						$r['error'],
						implode( '; ', array_map( static fn( $c ) => $c['field'] . ': ' . ( $c['agreed'] ? 'yes' : 'no' ), $cs ) ),
						implode( ' | ', array_map( static fn( $c ) => $c['text'], array_filter( $cs, static fn( $c ) => '' !== $c['text'] ) ) ),
					],
					Emblem_Studio_Visit_Source::csv_cells( Emblem_Studio_Visit_Source::decode( $r['source'] ?? null ) )
				);
				fputcsv( $out, array_map( [ self::class, 'neutralize_formula' ], $row ), ',', '"', '\\' );
				$before = (int) $r['id'];
			}
		} while ( count( $batch ) === self::CSV_BATCH );
	}

	private static function humanize_custom_key( string $key ): string {
		$words = array_filter( preg_split( '/[_\-]+/', rtrim( $key, '[]' ) ) ?: [] );
		return $words ? implode( ' ', array_map( 'ucfirst', $words ) ) : $key;
	}

	private static function custom_field_display( $value ): string {
		if ( $value === null || $value === '' ) {
			return '';
		}
		return is_array( $value ) ? implode( '; ', array_map( 'strval', $value ) ) : (string) $value;
	}

	private static function csv_filename( array $filters ): string {
		$parts = [ 'emblem-studio-leads' ];
		if ( ! empty( $filters['form_id'] ) ) {
			$parts[] = 'form-' . (int) $filters['form_id'];
		}
		if ( ! empty( $filters['from'] ) ) {
			$parts[] = 'from-' . $filters['from'];
		}
		if ( ! empty( $filters['to'] ) ) {
			$parts[] = 'to-' . $filters['to'];
		}
		if ( ! empty( $filters['status'] ) && $filters['status'] !== 'all' ) {
			$parts[] = $filters['status'];
		}
		$parts[] = gmdate( 'Y-m-d' );
		return implode( '-', $parts ) . '.csv';
	}

	private static function neutralize_formula( $value ): string {
		$value = (string) $value;
		if ( $value === '' ) {
			return $value;
		}
		$first = $value[0];
		if ( $first === '=' || $first === '+' || $first === '-' || $first === '@' || $first === "\t" || $first === "\r" ) {
			return "'" . $value;
		}
		return $value;
	}

	public static function purge_bot_leads( int $days ): int {
		global $wpdb;
		$t       = Emblem_Studio_Install::table( 'leads' );
		$cutoff  = wp_date( 'Y-m-d H:i:s', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) );
		$deleted = 0;
		for ( $i = 0; $i < 50; $i++ ) {
			$n = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE is_bot = 1 AND created_at < %s LIMIT 5000', $t, $cutoff ) );
			$deleted += $n;
			if ( $n < 5000 ) {
				break;
			}
		}
		return $deleted;
	}
}
