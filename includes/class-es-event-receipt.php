<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Emblem_Studio_Event_Receipt {

	public const MAX_AGE = DAY_IN_SECONDS;

	public static function for_last_event(): ?string {
		global $wpdb;
		$id = (int) $wpdb->insert_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; the row was written a moment ago.
		$row = $id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT visitor, measurement_mode FROM %i WHERE id = %d', Emblem_Studio_Install::table( 'events' ), $id ) ) : null;
		return $row && (string) $row->visitor === '' && $row->measurement_mode === 'legacy' ? self::issue( $id ) : null;
	}

	public static function issue( int $event_id ): string {
		$time = time();
		return $event_id . '.' . $time . '.' . self::sign( $event_id, $time );
	}

	public static function decoy(): string {
		return random_int( 1000, 999999 ) . '.' . time() . '.' . bin2hex( random_bytes( 16 ) );
	}

	public static function event_id( string $receipt ): ?int {
		$parts = explode( '.', $receipt );
		if ( count( $parts ) !== 3 || ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) ) {
			return null;
		}
		$id   = (int) $parts[0];
		$time = (int) $parts[1];
		$age  = time() - $time;
		return hash_equals( self::sign( $id, $time ), $parts[2] ) && $age >= 0 && $age <= self::MAX_AGE ? $id : null;
	}

	private static function sign( int $event_id, int $time ): string {
		return substr( hash_hmac( 'sha256', 'es-event|' . $event_id . '|' . $time, wp_salt( 'nonce' ) ), 0, 32 );
	}
}
