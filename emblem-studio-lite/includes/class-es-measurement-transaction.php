<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control (savepoints, commit, rollback) and engine checks on the plugin's own tables; none of this can or should be cached.

final class Emblem_Studio_Measurement_Transaction {
	public static function query_failed(): bool {
		global $wpdb;
		return $wpdb->last_error !== '';
	}
	public static function tables_transactional( array $tables ): bool {
		global $wpdb;
		$tables = array_values( array_unique( $tables ) );
		if ( $tables === [] ) { return false; }
		$in = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($in)", ...$tables ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is a list of %s placeholders built with array_fill(), one per table name.
		if ( ! is_array( $rows ) || $wpdb->last_error !== '' || count( $rows ) !== count( $tables ) ) { return false; }
		foreach ( $rows as $row ) { if ( $row['ENGINE'] !== 'InnoDB' ) { return false; } }
		return true;
	}

	public static function active(): ?bool {
		global $wpdb;
		$name = 'es_measurement_probe_' . bin2hex( random_bytes( 8 ) );
		$previous = $wpdb->suppress_errors( true );
		try {
			if ( $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', $name ) ) === false ) { return null; }
			if ( $wpdb->query( $wpdb->prepare( 'ROLLBACK TO SAVEPOINT %i', $name ) ) !== false ) {
				return $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $name ) ) === false ? null : true;
			}
			$warning = $wpdb->get_row( 'SHOW WARNINGS', ARRAY_A );
			return $warning && (int) $warning['Code'] === 1305 ? false : null;
		} finally { $wpdb->suppress_errors( $previous ); }
	}

	public static function run( callable $operation ) {
		global $wpdb;
		$name = 'es_measurement_' . bin2hex( random_bytes( 8 ) );
		$previous = $wpdb->suppress_errors( true );
		$own = false;
		$opened = false;
		try {
			$state = self::active();
			if ( $state === null ) { return false; }
			if ( ! $state ) {
				if ( $wpdb->query( 'START TRANSACTION' ) === false ) { return false; }
				$own = true;
			} elseif ( $wpdb->query( $wpdb->prepare( 'SAVEPOINT %i', $name ) ) === false ) {
				return false;
			}
			$opened = true;
			$result = $operation();
			if ( $result === false ) {
				self::undo( $own, $name );
				$opened = false;
				return false;
			}
			$done = $own
				? $wpdb->query( 'COMMIT' )
				: $wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $name ) );
			if ( $done === false ) { return false; }
			$opened = false;
			return $result;
		} catch ( Throwable $error ) {
			return false;
		} finally {
			if ( $opened ) {
				self::undo( $own, $name );
			}
			$wpdb->suppress_errors( $previous );
		}
	}

	private static function undo( bool $own, string $name ): void {
		global $wpdb;
		if ( $own ) {
			$wpdb->query( 'ROLLBACK' );
			return;
		}
		$wpdb->query( $wpdb->prepare( 'ROLLBACK TO SAVEPOINT %i', $name ) );
		$wpdb->query( $wpdb->prepare( 'RELEASE SAVEPOINT %i', $name ) );
	}
}
