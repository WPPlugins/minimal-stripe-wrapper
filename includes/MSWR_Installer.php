<?php
/*
 * Class MSWR_Installer
 *
 * Handle DB upgrades
 */

namespace Webworkz\MSWR;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}


class MSWR_Installer {

	const DB_VERSION = '1.1.0'; // bump when you add a new migration
	
	const VERSION_KEY = MSWR_ADMIN_PREFIX . 'db_version';

	public static function maybe_upgrade() : void {
		$installed = get_option( self::VERSION_KEY, '1.0.0' );
		
//error_log( 'maybe_upgrade DB' );		

		$migrations = [
			'1.1.0' => [ self::class, 'migration_110_user_meta_text' ],
//			'1.2.0' => [ self::class, 'migration_120_some_future_change' ],
			// add more as you go
		];

		// Ensure versions are in ascending order
		uksort( $migrations, 'version_compare' );

		foreach ( $migrations as $version => $callback ) {
			
			if ( version_compare( (string)$installed, $version, '<' ) ) {
				
				call_user_func( $callback );
				$installed = $version;
				update_option( self::VERSION_KEY, $installed );
			}
		}

		// Just in case you want DB_VERSION as a canonical “expected” value:
		if ( version_compare( (string) $installed, self::DB_VERSION, '<' ) ) {
			update_option( self::VERSION_KEY, self::DB_VERSION );
		}
	}

	/**
	 * 1.1.0 – make user_meta TEXT.
	 * Reason: user_meta was varchar(255) which is too small for typical serialized user_meta
	 */
	private static function migration_110_user_meta_text() : void {
		global $wpdb;
		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is $wpdb->prefix + hardcoded constant; LIKE value bound via %s. Migration check, not cacheable.
		$column = $wpdb->get_row(	$wpdb->prepare( "SHOW COLUMNS FROM {$table_name} LIKE %s", 'user_meta' ),	ARRAY_A	);

		if ( !$column ) {
			return; // column not found, nothing to do
		}

		// Only alter if not already TEXT-ish
		if ( stripos( $column[ 'Type' ], 'text' ) === false ) {

			$table_name = esc_sql( $wpdb->prefix . MSWR_TRANSACTIONS_TABLE );

			// Table name is built from $wpdb->prefix and a hardcoded constant; no user input. Schema change cannot be parameterised.
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Table name is prefix+constant; no user input. Schema change cannot be parameterised; one-time migration, not cacheable.
			$wpdb->query( "ALTER TABLE {$table_name} MODIFY user_meta TEXT NULL" );

			if ( !empty( $wpdb->last_error ) ) {
				mswr_error_log( 'MSWR DB migration', ' 1.1.0 error: ' . $wpdb->last_error );
			}
			else {
				mswr_log_event( 'MSWR DB migrated', '1.0.0 => 1.1.0' );
			}
		}
	}

	/**
	 * 1.2.0 – placeholder for a future change.
	 */
	private static function migration_120_some_future_change() : void {
		// Example:
		// - add an index
		// - add a new column if it doesn't exist
	}
}