<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Queries the plugin's own custom tables; the object cache does not cover them.

final class Emblem_Studio_Stats_Summary {

	public const KINDS = [ 'viewers' => 'view', 'signups' => 'conversion', 'clickers' => 'click', 'leavers' => 'dropoff' ];

	public const KEEP_DAYS = 14;

	public const CRON_HOOK = 'emblem_studio_stats_summary';

	public const ORIGIN = "(CASE WHEN saas_event_id IS NULL THEN 'wp' ELSE 'saas' END)";

	public const PRUNE_OPTION = 'emblem_studio_raw_prune';

	public static function table( string $name ): string {
		return Emblem_Studio_Install::table( $name );
	}

	public static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c        = $wpdb->get_charset_collate();
		$stats    = self::table( 'daily_stats' );
		$people   = self::table( 'daily_people' );
		$visitors = self::table( 'daily_visitors' );
		$prog     = self::table( 'summary_progress' );
		dbDelta( "CREATE TABLE {$stats} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			form_id BIGINT(20) UNSIGNED NOT NULL,
			day DATE NOT NULL,
			origin VARCHAR(4) NOT NULL DEFAULT 'wp',
			breakdown VARCHAR(8) NOT NULL,
			event_type VARCHAR(20) NOT NULL,
			shell VARCHAR(20) NOT NULL DEFAULT '',
			variant VARCHAR(8) NOT NULL DEFAULT '',
			post_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			click_target VARCHAR(191) NOT NULL DEFAULT '',
			step VARCHAR(64) NOT NULL DEFAULT '',
			device VARCHAR(10) NOT NULL DEFAULT '',
			source VARCHAR(12) NOT NULL DEFAULT '',
			labelled TINYINT(1) NOT NULL DEFAULT 0,
			dims CHAR(40) NOT NULL,
			events INT(10) UNSIGNED NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY form_day_origin_dims (form_id, day, origin, dims),
			KEY form_breakdown_day (form_id, breakdown, day),
			KEY form_event_day (form_id, event_type, day)
		) $c;" );
		dbDelta( "CREATE TABLE {$people} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			form_id BIGINT(20) UNSIGNED NOT NULL,
			day DATE NOT NULL,
			origin VARCHAR(4) NOT NULL DEFAULT 'wp',
			kind VARCHAR(12) NOT NULL,
			shell VARCHAR(20) NOT NULL DEFAULT '',
			variant VARCHAR(8) NOT NULL DEFAULT '',
			device VARCHAR(10) NOT NULL DEFAULT '',
			people INT(10) UNSIGNED NOT NULL,
			sketch MEDIUMTEXT NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY person_group (form_id, day, kind, shell, variant, device, origin),
			KEY form_kind_day (form_id, kind, day)
		) $c;" );
		dbDelta( "CREATE TABLE {$visitors} (
			form_id BIGINT(20) UNSIGNED NOT NULL,
			day DATE NOT NULL,
			kind VARCHAR(12) NOT NULL,
			shell VARCHAR(20) NOT NULL DEFAULT '',
			variant VARCHAR(8) NOT NULL DEFAULT '',
			device VARCHAR(10) NOT NULL DEFAULT '',
			origin VARCHAR(4) NOT NULL DEFAULT 'wp',
			visitor BIGINT(20) NOT NULL,
			n INT(10) UNSIGNED NOT NULL DEFAULT 1,
			PRIMARY KEY  (form_id, day, kind, shell, variant, device, origin, visitor),
			KEY form_kind_visitor (form_id, kind, visitor)
		) $c;" );
		dbDelta( "CREATE TABLE {$prog} (
			form_id BIGINT(20) UNSIGNED NOT NULL,
			through_day DATE NOT NULL,
			raw_deleted_through DATE NULL,
			saas_through DATE NULL,
			updated_at DATETIME NULL,
			PRIMARY KEY  (form_id)
		) $c;" );
	}

	public static function ready(): bool {
		global $wpdb;
		foreach ( [ 'daily_stats', 'daily_people', 'daily_visitors', 'summary_progress' ] as $name ) {
			$t = self::table( $name );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) !== $t ) {
				return false;
			}
		}
		return true;
	}

	public static function reads_enabled(): bool {
		static $ready = null;
		if ( $ready === null ) {
			$ready = self::ready();
		}
		return $ready && (bool) apply_filters( 'emblem_studio_summary_reads', true );
	}

	public static function cover_until( int $form_id ): ?string {
		$p = self::progress( $form_id );
		if ( ! $p || ( ! self::reads_enabled() && empty( $p->raw_deleted_through ) ) ) {
			return null;
		}
		return ( new DateTimeImmutable( substr( (string) $p->through_day, 0, 10 ) ) )->modify( '+1 day' )->format( 'Y-m-d 00:00:00' );
	}

	public static function progress( int $form_id ): ?object {
		global $wpdb;
		if ( ! self::ready() ) {
			return null;
		}
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d', self::table( 'summary_progress' ), $form_id ) );
		return $p ?: null;
	}

	public static function sums( int $form_id, string $breakdown, string $until, ?string $shell = null, ?string $variant = null, array $group = [] ): array {
		global $wpdb;
		$t      = self::table( 'daily_stats' );
		$where  = 'form_id = %d AND breakdown = %s AND day < %s';
		$params = [ $form_id, $breakdown, substr( $until, 0, 10 ) ];
		if ( $shell ) {
			$where   .= ' AND shell = %s';
			$params[] = $shell;
		}
		if ( $variant !== null && in_array( $variant, [ 'A', 'B' ], true ) ) {
			$where   .= ' AND variant = %s';
			$params[] = $variant;
		}
		$cols = implode( ', ', array_merge( [ 'event_type' ], $group ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $t is this plugin's table name, $cols are column names from this class, $where is fixed fragments with %d/%s placeholders matched by $params.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT $cols, SUM(events) AS n FROM $t WHERE $where GROUP BY $cols", $params ) );
	}

	public static function people( int $form_id, string $kind, string $until, ?string $shell = null, ?string $variant = null, iterable $raw_visitors = [] ): Emblem_Studio_Hll {
		global $wpdb;
		$t      = self::table( 'daily_people' );
		$where  = 'form_id = %d AND kind = %s AND day < %s';
		$params = [ $form_id, $kind, substr( $until, 0, 10 ) ];
		if ( $shell ) {
			$where   .= ' AND shell = %s';
			$params[] = $shell;
		}
		if ( $variant !== null && in_array( $variant, [ 'A', 'B' ], true ) ) {
			$where   .= ' AND variant = %s';
			$params[] = $variant;
		}
		$h = new Emblem_Studio_Hll();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $t is this plugin's table name; $where is fixed fragments with %d/%s placeholders matched by $params.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT sketch FROM $t WHERE $where", $params ) ) as $sketch ) {
			$h->merge( Emblem_Studio_Hll::decode( (string) $sketch ) );
		}
		foreach ( $raw_visitors as $v ) {
			$h->add( (string) $v );
		}
		return $h;
	}

	public static function bounds( string $date ): array {
		$d = new DateTimeImmutable( $date . ' 00:00:00' );
		return [ $d->format( 'Y-m-d H:i:s' ), $d->modify( '+1 day' )->format( 'Y-m-d H:i:s' ) ];
	}

	public static function due_through( ?DateTimeImmutable $now = null ): string {
		$now = $now ?? new DateTimeImmutable( current_time( 'mysql' ) );
		return $now->setTime( 0, 0 )->modify( '-' . self::KEEP_DAYS . ' days' )->format( 'Y-m-d' );
	}

	public static function through( int $form_id ): ?string {
		$p = self::progress( $form_id );
		return $p ? substr( (string) $p->through_day, 0, 10 ) : null;
	}

	public static function gone_through( int $form_id ): ?string {
		$p = self::progress( $form_id );
		return $p && ! empty( $p->raw_deleted_through ) ? substr( (string) $p->raw_deleted_through, 0, 10 ) : null;
	}

	public static function dims( array $row ): string {
		return sha1( implode( "\x1f", [
			$row['breakdown'], $row['event_type'], $row['shell'], $row['variant'], '',
			(string) $row['post_id'], $row['click_target'], $row['step'], $row['device'], $row['source'],
			empty( $row['labelled'] ) ? '0' : '1',
		] ) );
	}

	public static function visitor_key( string $visitor ): int {
		$u = unpack( 'q', hash( 'xxh64', $visitor, true ) );
		return (int) $u[1];
	}

	public static function day( int $form_id, string $date, ?array $only = null ): array {
		global $wpdb;
		$events   = self::table( 'events' );
		[ $from, $to ] = self::bounds( $date );
		$device   = '(' . Emblem_Studio_Reports::device_bucket_sql() . ')';
		$labelled = "(CASE WHEN visitor IS NOT NULL AND visitor <> '' THEN 1 ELSE 0 END)";
		$origin   = self::ORIGIN;
		$ids_sql  = $only === null ? '' : ' AND id IN (' . implode( ',', array_map( 'intval', $only ?: [ 0 ] ) ) . ')';

		$breakdowns = [
			'base'   => [ 'type', 'variant', "$labelled AS labelled" ],
			'page'   => [ 'type', 'variant', 'post_id' ],
			'item'   => [ 'type', 'variant', "$device AS device", 'click_target' ],
			'device' => [ 'type', 'variant', "$device AS device", "$labelled AS labelled" ],
			'step'   => [ 'type', 'variant', 'step' ],
			'source' => [ 'type', 'variant', 'source' ],
		];
		$stats = [];
		foreach ( $breakdowns as $breakdown => $cols ) {
			$where = 'form_id = %d AND created_at >= %s AND created_at < %s' . $ids_sql;
			if ( $breakdown === 'item' ) {
				$where .= " AND click_target IS NOT NULL AND click_target <> ''";
			}
			if ( $breakdown === 'step' ) {
				$where .= " AND event_type = 'dropoff'";
			}
			$select = implode( ', ', $cols );
			$group  = implode( ', ', array_map( static function ( string $c ): string {
				return (string) preg_replace( '/ AS \w+$/', '', $c );
			}, $cols ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $events is this plugin's table name; columns and SQL fragments are constants above; $ids_sql is integers only; values go through %d/%s.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT event_type, $origin AS origin, $select, COUNT(*) AS n FROM $events WHERE $where GROUP BY event_type, $origin, $group", $form_id, $from, $to ) );
			foreach ( (array) $rows as $r ) {
				$row = [
					'form_id'      => $form_id,
					'day'          => $date,
					'origin'       => (string) $r->origin,
					'breakdown'    => $breakdown,
					'event_type'   => (string) $r->event_type,
					'shell'        => (string) ( $r->type ?? '' ),
					'variant'      => (string) ( $r->variant ?? '' ),
					'post_id'      => (int) ( $r->post_id ?? 0 ),
					'click_target' => (string) ( $r->click_target ?? '' ),
					'step'         => (string) ( $r->step ?? '' ),
					'device'       => (string) ( $r->device ?? '' ),
					'source'       => (string) ( $r->source ?? '' ),
					'labelled'     => (int) ( $r->labelled ?? 0 ) ? 1 : 0,
				];
				$dims = self::dims( $row );
				$at   = $row['origin'] . '|' . $dims;
				if ( isset( $stats[ $at ] ) ) {
					$stats[ $at ]['events'] += (int) $r->n;
					continue;
				}
				$row['dims']   = $dims;
				$row['events'] = (int) $r->n;
				$stats[ $at ]  = $row;
			}
		}

		$people   = [];
		$visitors = [];
		foreach ( self::KINDS as $kind => $type ) {
			$where = "form_id = %d AND event_type = %s AND created_at >= %s AND created_at < %s AND visitor IS NOT NULL AND visitor <> ''" . $ids_sql;
			if ( $type === 'click' ) {
				$where .= " AND (click_target IS NULL OR click_target NOT IN ('__close__', '__backdrop__'))";
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $events is this plugin's table name; $device, $origin and $where are fixed SQL fragments from this class; $ids_sql is integers only; values go through %d/%s.
			$seen = (array) $wpdb->get_results( $wpdb->prepare( "SELECT visitor, type, variant, $device AS device, $origin AS origin, COUNT(*) AS n FROM $events WHERE $where GROUP BY visitor, type, variant, $device, $origin", $form_id, $type, $from, $to ) );

			foreach ( $seen as $v ) {
				$key = self::visitor_key( (string) $v->visitor );
				$id  = implode( "\x1f", [ (string) $v->type, (string) $v->variant, (string) $v->device, (string) $v->origin, (string) $key ] );
				if ( isset( $visitors[ $kind . $id ] ) ) {
					$visitors[ $kind . $id ]['n'] += (int) $v->n;
					continue;
				}
				$visitors[ $kind . $id ] = [
					'form_id' => $form_id, 'day' => $date, 'kind' => $kind, 'shell' => (string) ( $v->type ?? '' ),
					'variant' => (string) ( $v->variant ?? '' ), 'device' => (string) ( $v->device ?? '' ),
					'origin'  => (string) $v->origin, 'visitor' => $key, 'n' => (int) $v->n,
				];
			}

			$returned = [];
			if ( $kind === 'viewers' && $seen ) {
				foreach ( $seen as $v ) {
					$returned[ $v->visitor ] = ( $returned[ $v->visitor ] ?? 0 ) + (int) $v->n;
				}
				$until = ( new DateTimeImmutable( $to ) )->modify( '+' . self::KEEP_DAYS . ' days' )->format( 'Y-m-d H:i:s' );
				$ids   = array_values( array_unique( array_map( static function ( $v ) {
					return (string) $v->visitor;
				}, $seen ) ) );
				foreach ( array_chunk( $ids, 500 ) as $chunk ) {
					$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $events is this plugin's table name; $in is one %s per visitor id in the chunk, matched by the args array.
					$later = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT visitor FROM $events WHERE form_id = %d AND event_type = 'view' AND created_at >= %s AND created_at < %s AND visitor IN ($in)", array_merge( [ $form_id, $to, $until ], $chunk ) ) );
					foreach ( (array) $later as $l ) {
						$returned[ $l ] = ( $returned[ $l ] ?? 0 ) + 2;
					}
				}
			}
			foreach ( $seen as $v ) {
				$back  = ( $returned[ $v->visitor ] ?? 0 ) >= 2;
				$kinds = $kind === 'viewers' && $back ? [ $kind, 'returners' ] : [ $kind ];
				foreach ( $kinds as $k ) {
					$key = $k . '|' . ( $v->type ?? '' ) . '|' . ( $v->variant ?? '' ) . '|' . ( $v->device ?? '' ) . '|' . $v->origin;
					if ( ! isset( $people[ $key ] ) ) {
						$people[ $key ] = [
							'row' => [
								'form_id' => $form_id, 'day' => $date, 'kind' => $k, 'origin' => (string) $v->origin,
								'shell' => (string) ( $v->type ?? '' ), 'variant' => (string) ( $v->variant ?? '' ),
								'device' => (string) ( $v->device ?? '' ), 'people' => 0,
							],
							'hll' => new Emblem_Studio_Hll(),
							'ids' => [],
						];
					}
					if ( ! isset( $people[ $key ]['ids'][ $v->visitor ] ) ) {
						$people[ $key ]['ids'][ $v->visitor ] = true;
						$people[ $key ]['row']['people']++;
						$people[ $key ]['hll']->add( (string) $v->visitor );
					}
				}
			}
		}
		$out = [];
		foreach ( $people as $p ) {
			$out[] = [ 'row' => $p['row'], 'hll' => $p['hll'] ];
		}
		return [ 'stats' => array_values( $stats ), 'people' => $out, 'visitors' => array_values( $visitors ) ];
	}

	public static function write( int $form_id, string $date, array $built, bool $advance = false ): bool {
		global $wpdb;
		$p       = self::progress( $form_id );
		$sent    = $p && ! empty( $p->saas_through ) && $date <= substr( (string) $p->saas_through, 0, 10 );
		$origins = $sent ? [ 'wp' ] : [ 'wp', 'saas' ];
		$keep    = static function ( array $r ) use ( $origins ): bool {
			return in_array( $r['origin'] ?? 'wp', $origins, true );
		};
		$in = "'" . implode( "','", $origins ) . "'";

		$wpdb->query( 'START TRANSACTION' );
		$ok = true;
		foreach ( [ 'daily_stats', 'daily_people', 'daily_visitors' ] as $name ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $in is built from the two fixed origins 'wp' and 'saas'.
			$ok = $ok && false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE form_id = %d AND day = %s AND origin IN ($in)", self::table( $name ), $form_id, $date ) );
		}
		foreach ( array_filter( $built['stats'], $keep ) as $row ) {
			$ok = $ok && false !== $wpdb->insert( self::table( 'daily_stats' ), $row );
		}
		foreach ( $built['people'] as $pp ) {
			if ( $keep( $pp['row'] ) ) {
				$ok = $ok && false !== $wpdb->insert( self::table( 'daily_people' ), $pp['row'] + [ 'sketch' => $pp['hll']->encode() ] );
			}
		}
		foreach ( array_filter( $built['visitors'] ?? [], $keep ) as $v ) {
			$ok = $ok && false !== $wpdb->insert( self::table( 'daily_visitors' ), $v );
		}
		if ( $ok && $advance ) {
			$ok = self::set_through( $form_id, $date );
		}
		if ( $ok ) {
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		return $ok;
	}

	private static function set_through( int $form_id, string $date ): bool {
		global $wpdb;
		$t = self::table( 'summary_progress' );
		return false !== $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (form_id, through_day, updated_at) VALUES (%d, %s, %s) ON DUPLICATE KEY UPDATE through_day = VALUES(through_day), updated_at = VALUES(updated_at)',
			$t, $form_id, $date, current_time( 'mysql' )
		) );
	}

	public static function merge( int $form_id, string $date, array $built, int $sign = 1 ): void {
		global $wpdb;
		$st = self::table( 'daily_stats' );
		$vt = self::table( 'daily_visitors' );
		$pt = self::table( 'daily_people' );
		$wpdb->query( 'START TRANSACTION' );
		foreach ( $built['stats'] as $r ) {
			$n   = $sign * (int) $r['events'];
			$hit = $wpdb->get_row( $wpdb->prepare( 'SELECT id, events FROM %i WHERE form_id = %d AND day = %s AND origin = %s AND dims = %s', $st, $form_id, $date, $r['origin'], $r['dims'] ) );
			if ( $hit ) {
				$left = (int) $hit->events + $n;
				$left > 0 ? $wpdb->update( $st, [ 'events' => $left ], [ 'id' => (int) $hit->id ] ) : $wpdb->delete( $st, [ 'id' => (int) $hit->id ] );
			} elseif ( $n > 0 ) {
				$wpdb->insert( $st, array_merge( $r, [ 'events' => $n ] ) );
			}
		}
		$fresh = [];
		foreach ( $built['visitors'] ?? [] as $v ) {
			$where = [ 'form_id' => $form_id, 'day' => $date, 'kind' => $v['kind'], 'shell' => $v['shell'], 'variant' => $v['variant'], 'device' => $v['device'], 'origin' => $v['origin'], 'visitor' => $v['visitor'] ];
			$was   = $wpdb->get_var( $wpdb->prepare(
				'SELECT n FROM %i WHERE form_id = %d AND day = %s AND kind = %s AND shell = %s AND variant = %s AND device = %s AND origin = %s AND visitor = %d',
				$vt, $form_id, $date, $v['kind'], $v['shell'], $v['variant'], $v['device'], $v['origin'], $v['visitor']
			) );
			$now   = (int) ( $was ?? 0 ) + $sign * (int) $v['n'];
			if ( $was === null ) {
				if ( $now > 0 ) {
					$wpdb->insert( $vt, array_merge( $v, [ 'n' => $now ] ) );
				}
				if ( $sign > 0 ) {
					$k           = $v['kind'] . '|' . $v['shell'] . '|' . $v['variant'] . '|' . $v['device'] . '|' . $v['origin'];
					$fresh[ $k ] = ( $fresh[ $k ] ?? 0 ) + 1;
				}
			} elseif ( $now > 0 ) {
				$wpdb->update( $vt, [ 'n' => $now ], $where );
			} else {
				$wpdb->delete( $vt, $where );
			}
		}
		if ( $sign > 0 ) {
			foreach ( $built['people'] as $pp ) {
				$row = $pp['row'];
				$k   = $row['kind'] . '|' . $row['shell'] . '|' . $row['variant'] . '|' . $row['device'] . '|' . $row['origin'];
				$old = $wpdb->get_row( $wpdb->prepare(
					'SELECT id, people, sketch FROM %i WHERE form_id = %d AND day = %s AND kind = %s AND shell = %s AND variant = %s AND device = %s AND origin = %s',
					$pt, $form_id, $date, $row['kind'], $row['shell'], $row['variant'], $row['device'], $row['origin']
				) );
				if ( ! $old ) {
					$wpdb->insert( $pt, $row + [ 'sketch' => $pp['hll']->encode() ] );
					continue;
				}
				$hll = Emblem_Studio_Hll::decode( (string) $old->sketch );
				$hll->merge( $pp['hll'] );
				$more = $row['kind'] === 'returners' ? (int) $row['people'] : ( $fresh[ $k ] ?? 0 );
				$wpdb->update( $pt, [ 'people' => (int) $old->people + $more, 'sketch' => $hll->encode() ], [ 'id' => (int) $old->id ] );
			}
		}
		$wpdb->query( 'COMMIT' );
	}

	public static function add_events( array $event_ids ): int {
		global $wpdb;
		if ( ! self::ready() || ! $event_ids ) {
			return 0;
		}
		$changed = 0;
		foreach ( array_chunk( array_map( 'intval', $event_ids ), 500 ) as $chunk ) {
			// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %d per id in the chunk, built from count( $chunk ).
			$rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, form_id, created_at FROM %i WHERE created_at IS NOT NULL AND id IN (' . implode( ',', array_fill( 0, count( $chunk ), '%d' ) ) . ')',
					self::table( 'events' ),
					...$chunk
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$by_day = [];
			foreach ( $rows as $r ) {
				$by_day[ (int) $r->form_id ][ substr( (string) $r->created_at, 0, 10 ) ][] = (int) $r->id;
			}
			foreach ( $by_day as $form_id => $days ) {
				$p = self::progress( $form_id );
				if ( ! $p ) {
					continue;
				}
				$done = substr( (string) $p->through_day, 0, 10 );
				$sent = ! empty( $p->saas_through ) ? substr( (string) $p->saas_through, 0, 10 ) : '';
				foreach ( $days as $date => $ids ) {
					if ( $date > $done || ( $sent !== '' && $date <= $sent ) ) {
						continue;
					}
					self::merge( $form_id, $date, self::day( $form_id, $date, $ids ) );
					++$changed;
				}
			}
		}
		return $changed;
	}

	public static function change_event( int $event_id, callable $change ): mixed {
		global $wpdb;
		$e    = $wpdb->get_row( $wpdb->prepare( 'SELECT form_id, created_at FROM %i WHERE id = %d', self::table( 'events' ), $event_id ) );
		$date = $e && $e->created_at ? substr( (string) $e->created_at, 0, 10 ) : null;
		$done = $e ? self::through( (int) $e->form_id ) : null;
		if ( $date === null || $done === null || $date > $done ) {
			return $change();
		}
		self::merge( (int) $e->form_id, $date, self::day( (int) $e->form_id, $date, [ $event_id ] ), -1 );
		$out = $change();
		self::merge( (int) $e->form_id, $date, self::day( (int) $e->form_id, $date, [ $event_id ] ) );
		return $out;
	}

	public static function catch_up( int $form_id, ?DateTimeImmutable $now = null, ?int $deadline = null ): int {
		global $wpdb;
		$due  = self::due_through( $now );
		$done = self::through( $form_id );
		if ( $done !== null ) {
			$day = ( new DateTimeImmutable( $done ) )->modify( '+1 day' )->format( 'Y-m-d' );
		} else {
			$first = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(created_at) FROM %i WHERE form_id = %d', self::table( 'events' ), $form_id ) );
			if ( ! $first ) {
				return 0;
			}
			$day = substr( (string) $first, 0, 10 );
		}
		$written = 0;
		while ( $day <= $due ) {
			if ( $deadline !== null && time() >= $deadline ) {
				break;
			}
			if ( ! self::write( $form_id, $day, self::day( $form_id, $day ), true ) ) {
				if ( class_exists( 'Emblem_Studio_Logger' ) ) {
					Emblem_Studio_Logger::error( 'Daily stats summary could not be written', [ 'form_id' => $form_id, 'day' => $day ] );
				}
				break;
			}
			$written++;
			$day = ( new DateTimeImmutable( $day ) )->modify( '+1 day' )->format( 'Y-m-d' );
		}
		return $written;
	}

	public static function run_nightly( int $budget = 120 ): int {
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$deadline = time() + max( 10, $budget );
		$ids      = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT form_id FROM %i', self::table( 'events' ) ) );
		$days     = 0;
		foreach ( (array) $ids as $id ) {
			if ( time() >= $deadline ) {
				break;
			}
			$days += self::catch_up( (int) $id, null, $deadline );
		}
		if ( self::prune_enabled() ) {
			self::prune();
		}
		return $days;
	}

	public static function prune_enabled(): bool {
		return (bool) apply_filters( 'emblem_studio_raw_prune', (bool) get_option( self::PRUNE_OPTION, false ) );
	}

	public static function prune( bool $dry = false ): int {
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$events = self::table( 'events' );
		$total  = 0;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, through_day FROM %i', self::table( 'summary_progress' ) ) ) as $p ) {
			$through = substr( (string) $p->through_day, 0, 10 );
			[ , $end ] = self::bounds( $through );
			if ( $dry ) {
				$total += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE form_id = %d AND created_at IS NOT NULL AND created_at < %s AND event_type <> 'honeypot_blocked'", $events, (int) $p->form_id, $end ) );
				continue;
			}
			do {
				$n      = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE form_id = %d AND created_at IS NOT NULL AND created_at < %s AND event_type <> 'honeypot_blocked' LIMIT 5000", $events, (int) $p->form_id, $end ) );
				$total += $n;
			} while ( $n === 5000 );
			$wpdb->update( self::table( 'summary_progress' ), [ 'raw_deleted_through' => $through ], [ 'form_id' => (int) $p->form_id ] );
		}
		return $total;
	}

	public static function forget( ?array $form_ids = null, ?string $shell = null ): void {
		global $wpdb;
		if ( ! self::ready() ) {
			return;
		}
		$tables = [ self::table( 'daily_stats' ), self::table( 'daily_people' ), self::table( 'daily_visitors' ) ];
		$prog   = self::table( 'summary_progress' );
		if ( $form_ids === null ) {
			foreach ( array_merge( $tables, [ $prog ] ) as $t ) {
				$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $t ) );
			}
			return;
		}
		foreach ( $form_ids as $id ) {
			foreach ( $tables as $t ) {
				if ( $shell ) {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id = %d AND shell = %s', $t, $id, $shell ) );
				} else {
					$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id = %d', $t, $id ) );
				}
			}
			if ( ! $shell ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id = %d', $prog, $id ) );
			}
		}
	}

	public static function import_days( array $days, array $map ): int {
		global $wpdb;
		if ( ! self::ready() ) {
			return 0;
		}
		$taken = 0;
		foreach ( $days as $d ) {
			if ( ! is_array( $d ) ) {
				continue;
			}
			$form_id = (int) ( $map[ (int) ( $d['saas_form_id'] ?? 0 ) ] ?? 0 );
			$date    = substr( (string) ( $d['day'] ?? '' ), 0, 10 );
			if ( ! $form_id || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				continue;
			}
			self::replace_day( $form_id, $date, 'saas', (array) ( $d['stats'] ?? [] ), (array) ( $d['people'] ?? [] ), (array) ( $d['visitors'] ?? [] ) );
			$p    = self::progress( $form_id );
			$sent = $p && ! empty( $p->saas_through ) ? substr( (string) $p->saas_through, 0, 10 ) : '';
			if ( $p && $date > $sent ) {
				$wpdb->update( self::table( 'summary_progress' ), [ 'saas_through' => $date ], [ 'form_id' => $form_id ] );
			}
			++$taken;
		}
		return $taken;
	}

	public static function replace_day( int $form_id, string $date, string $origin, array $stats, array $people, array $visitors ): void {
		global $wpdb;
		$str = static function ( $v, int $max ): string {
			return substr( (string) ( $v ?? '' ), 0, $max );
		};
		$wpdb->query( 'START TRANSACTION' );
		foreach ( [ 'daily_stats', 'daily_people', 'daily_visitors' ] as $name ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE form_id = %d AND day = %s AND origin = %s', self::table( $name ), $form_id, $date, $origin ) );
		}
		$rows = [];
		foreach ( $stats as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$row         = [
				'form_id'      => $form_id,
				'day'          => $date,
				'origin'       => $origin,
				'breakdown'    => $str( $s['breakdown'] ?? '', 8 ),
				'event_type'   => $str( $s['event_type'] ?? '', 20 ),
				'shell'        => $str( $s['shell'] ?? '', 20 ),
				'variant'      => $str( $s['variant'] ?? '', 8 ),
				'post_id'      => max( 0, (int) ( $s['post_id'] ?? 0 ) ),
				'click_target' => $str( $s['click_target'] ?? '', 191 ),
				'step'         => $str( $s['step'] ?? '', 64 ),
				'device'       => $str( $s['device'] ?? '', 10 ),
				'source'       => $str( $s['source'] ?? '', 12 ),
				'labelled'     => empty( $s['labelled'] ) ? 0 : 1,
			];
			$row['dims'] = self::dims( $row );
			$n           = max( 0, (int) ( $s['events'] ?? 0 ) );
			if ( isset( $rows[ $row['dims'] ] ) ) {
				$rows[ $row['dims'] ]['events'] += $n;
			} elseif ( $n > 0 ) {
				$rows[ $row['dims'] ] = $row + [ 'events' => $n ];
			}
		}
		foreach ( $rows as $row ) {
			$wpdb->insert( self::table( 'daily_stats' ), $row );
		}
		$groups = [];
		foreach ( $people as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$key = [
				'form_id' => $form_id, 'day' => $date, 'origin' => $origin,
				'kind' => $str( $p['kind'] ?? '', 12 ), 'shell' => $str( $p['shell'] ?? '', 20 ),
				'variant' => $str( $p['variant'] ?? '', 8 ), 'device' => $str( $p['device'] ?? '', 10 ),
			];
			$k   = implode( "\x1f", $key );
			$hll = Emblem_Studio_Hll::decode( (string) ( $p['sketch'] ?? '' ) );
			if ( isset( $groups[ $k ] ) ) {
				$groups[ $k ]['hll']->merge( $hll );
				$groups[ $k ]['row']['people'] += max( 0, (int) ( $p['people'] ?? 0 ) );
				continue;
			}
			$groups[ $k ] = [ 'row' => $key + [ 'people' => max( 0, (int) ( $p['people'] ?? 0 ) ) ], 'hll' => $hll ];
		}
		foreach ( $groups as $g ) {
			$wpdb->insert( self::table( 'daily_people' ), $g['row'] + [ 'sketch' => $g['hll']->encode() ] );
		}
		$vrows = [];
		foreach ( $visitors as $v ) {
			if ( ! is_array( $v ) || ! isset( $v['visitor'] ) || ! is_numeric( $v['visitor'] ) ) {
				continue;
			}
			$row = [
				'form_id' => $form_id, 'day' => $date, 'kind' => $str( $v['kind'] ?? '', 12 ), 'shell' => $str( $v['shell'] ?? '', 20 ),
				'variant' => $str( $v['variant'] ?? '', 8 ), 'device' => $str( $v['device'] ?? '', 10 ), 'origin' => $origin,
				'visitor' => (int) $v['visitor'],
			];
			$k   = implode( "\x1f", $row );
			$n   = max( 1, (int) ( $v['n'] ?? 1 ) );
			if ( isset( $vrows[ $k ] ) ) {
				$vrows[ $k ]['n'] += $n;
			} else {
				$vrows[ $k ] = $row + [ 'n' => $n ];
			}
		}
		foreach ( $vrows as $row ) {
			$wpdb->insert( self::table( 'daily_visitors' ), $row );
		}
		if ( ! self::progress( $form_id ) ) {
			[ , $end ] = self::bounds( $date );
			$waiting = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE form_id = %d AND created_at IS NOT NULL AND created_at < %s LIMIT 1', self::table( 'events' ), $form_id, $end ) );
			if ( ! $waiting ) {
				self::set_through( $form_id, $date );
			}
		}
		$wpdb->query( 'COMMIT' );
	}

	public static function export_days( string $after, int $limit = 30 ): array {
		global $wpdb;
		$out = [ 'days' => [], 'last' => $after, 'done' => true ];
		if ( ! self::ready() ) {
			return $out;
		}
		$parts    = explode( '|', $after );
		$a_form   = (int) $parts[0];
		$a_day    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $parts[1] ?? '' ) ) ? (string) $parts[1] : '0000-00-00';
		$progress = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, raw_deleted_through FROM %i WHERE raw_deleted_through IS NOT NULL AND form_id >= %d ORDER BY form_id', self::table( 'summary_progress' ), $a_form ) );
		$days     = [];
		foreach ( $progress as $p ) {
			$fid  = (int) $p->form_id;
			$from = $fid === $a_form ? $a_day : '0000-00-00';
			$list = (array) $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT day FROM %i WHERE form_id = %d AND origin = 'wp' AND day > %s AND day <= %s ORDER BY day LIMIT %d",
				self::table( 'daily_stats' ), $fid, $from, substr( (string) $p->raw_deleted_through, 0, 10 ), $limit - count( $days )
			) );
			foreach ( $list as $d ) {
				$days[] = [ $fid, substr( (string) $d, 0, 10 ) ];
			}
			if ( count( $days ) >= $limit ) {
				break;
			}
		}
		foreach ( $days as [ $fid, $day ] ) {
			$get           = static function ( string $name, string $cols ) use ( $wpdb, $fid, $day ): array {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $cols are column names from this class.
				return (array) $wpdb->get_results( $wpdb->prepare( "SELECT $cols FROM %i WHERE form_id = %d AND day = %s AND origin = 'wp'", self::table( $name ), $fid, $day ), ARRAY_A );
			};
			$out['days'][] = [
				'wp_form_id' => $fid,
				'day'        => $day,
				'stats'      => $get( 'daily_stats', 'breakdown, event_type, shell, variant, post_id, click_target, step, device, source, labelled, events' ),
				'people'     => $get( 'daily_people', 'kind, shell, variant, device, people, sketch' ),
				'visitors'   => $get( 'daily_visitors', 'kind, shell, variant, device, CAST(visitor AS CHAR) AS visitor, n' ),
			];
		}
		$last        = end( $days );
		$out['last'] = $last ? $last[0] . '|' . $last[1] : $after;
		$out['done'] = count( $days ) < $limit;
		return $out;
	}

	public static function window( ?array $form_ids, ?string $from, ?string $to ): array {
		global $wpdb;
		if ( ! self::ready() ) {
			return [];
		}
		$sql  = 'SELECT form_id, through_day, raw_deleted_through FROM %i';
		$args = [ self::table( 'summary_progress' ) ];
		if ( $form_ids !== null ) {
			if ( ! $form_ids ) {
				return [];
			}
			$sql .= ' WHERE form_id IN (' . implode( ',', array_map( 'intval', $form_ids ) ) . ')';
		}
		$groups = [];
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- ids are integers.
			$gone = ! empty( $p->raw_deleted_through ) ? substr( (string) $p->raw_deleted_through, 0, 10 ) : null;
			if ( ! self::reads_enabled() && $gone === null ) {
				continue;
			}
			$last  = substr( (string) $p->through_day, 0, 10 );
			$first = null;
			if ( $from !== null ) {
				$first = substr( $from, 0, 10 );
				if ( substr( $from, 11 ) !== '' && substr( $from, 11 ) !== '00:00:00' && ! ( $gone !== null && $first <= $gone ) ) {
					$first = ( new DateTimeImmutable( $first ) )->modify( '+1 day' )->format( 'Y-m-d' );
				}
			}
			if ( $to !== null ) {
				$end_day = substr( $to, 0, 10 );
				$whole   = strlen( $to ) <= 10 || substr( $to, 11 ) === '23:59:59';
				$cap     = $whole || ( $gone !== null && $end_day <= $gone ) ? $end_day : ( new DateTimeImmutable( $end_day ) )->modify( '-1 day' )->format( 'Y-m-d' );
				$last    = min( $last, $cap );
			}
			if ( $first !== null && $first > $last ) {
				continue;
			}
			$k = ( $first ?? '-' ) . '|' . $last;
			$groups[ $k ] ??= [ 'ids' => [], 'from_day' => $first, 'to_day' => $last ];
			$groups[ $k ]['ids'][] = (int) $p->form_id;
		}
		return array_values( $groups );
	}

	public static function exclude_sql( array $groups ): array {
		if ( ! $groups ) {
			return [ '', [] ];
		}
		$parts  = [];
		$params = [];
		foreach ( $groups as $g ) {
			$p = 'form_id IN (' . implode( ',', array_map( 'intval', $g['ids'] ) ) . ') AND created_at < %s';
			[ , $end ] = self::bounds( $g['to_day'] );
			$params[]  = $end;
			if ( $g['from_day'] !== null ) {
				$p       .= ' AND created_at >= %s';
				$params[] = $g['from_day'] . ' 00:00:00';
			}
			$parts[] = "($p)";
		}
		return [ ' AND (created_at IS NULL OR NOT (' . implode( ' OR ', $parts ) . '))', $params ];
	}

	public static function range_sql( array $groups ): array {
		if ( ! $groups ) {
			return [ ' AND 1 = 0', [] ];
		}
		$parts  = [];
		$params = [];
		foreach ( $groups as $g ) {
			$p        = 'form_id IN (' . implode( ',', array_map( 'intval', $g['ids'] ) ) . ') AND day <= %s';
			$params[] = $g['to_day'];
			if ( $g['from_day'] !== null ) {
				$p       .= ' AND day >= %s';
				$params[] = $g['from_day'];
			}
			$parts[] = "($p)";
		}
		return [ ' AND (' . implode( ' OR ', $parts ) . ')', $params ];
	}
}
