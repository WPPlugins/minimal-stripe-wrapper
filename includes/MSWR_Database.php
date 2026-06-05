<?php
/*
 * Database methods
 */
 

namespace Webworkz\MSWR;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

use Webworkz\MSWR\Admin\MSWR_Stripe_Settings_Tab;

// weirdly dirname( __DIR__ ) gives the directory path of the dir ONE LEVEL UP from the current file
require_once dirname( __DIR__ ) . '/constants.php';


class MSWR_Database {
	
	private static $transaction_table_definition = [
		'columns' => [
			'transaction_id'		=> "BIGINT(20) UNSIGNED PRIMARY KEY AUTO_INCREMENT",
			'session_id' 				=> "VARCHAR(255) NOT NULL",
			'payment_intent_id' => "VARCHAR(255) NULL",
			'amount' 						=> "DECIMAL(10,2) NOT NULL",
			'surcharge'					=> "DECIMAL(10,2) NOT NULL",
			'currency'					=> "VARCHAR(10) NOT NULL",
			'status'						=> "VARCHAR(50) NOT NULL DEFAULT 'pending'",
			'gateway'						=> "VARCHAR(50) NOT NULL",
			'payment_method'		=> "VARCHAR(50) NULL",
			'customer_email'		=> "VARCHAR(255) NOT NULL",
			'customer_ip'				=> "VARCHAR(45) NOT NULL DEFAULT ''",
			'user_meta' 				=> "TEXT NULL",
			'created_at'				=> "DATETIME NOT NULL",
			'updated_at' 				=> "DATETIME NOT NULL",
		],
		'index' => [
			'INDEX'							=> "idx_created_at (created_at)",
		]
	];
	
	private static $logs_table_definition = [
		'columns' => [
			'id' 								=> "INT AUTO_INCREMENT PRIMARY KEY",
			'session_id' 				=> "VARCHAR(255) NULL",
			'customer_ip'				=> "VARCHAR(45) NOT NULL",
			'title'							=> "VARCHAR(255) NOT NULL",
			'data'							=> "TEXT NULL",
			'created_at'				=> "DATETIME NOT NULL",
		],
		'index' => [
			'INDEX'							=> "idx_created_at (created_at)",
		]
	];
	

	/*
	 * Create table 
	 */
	public static function create_tables() {
		
		self::create_table( MSWR_TRANSACTIONS_TABLE, self::$transaction_table_definition );

		self::create_table( MSWR_LOGS_TABLE, self::$logs_table_definition );
	}

	private static function create_table( $table_name, $table_definition ) {
		global $wpdb;

		$table_name = $wpdb->prefix . $table_name;

		$charset_collate = $wpdb->get_charset_collate();

		$first = true;
		$sql = "CREATE TABLE IF NOT EXISTS $table_name (";
		foreach( $table_definition[ 'columns' ] as $col => $def ) {
			
			if ( $first ) {
				$first = false;
				$sql .= " $col $def";
			}
			else 
				$sql .= ", $col $def";
		}
		if ( isset( $table_definition[ 'index' ] ) ) {
			foreach( $table_definition[ 'index' ] as $type => $value ) {

				$sql .= ", $type $value";
			}
		}
		$sql .= ") $charset_collate;";
		
//		error_log( 'sql = ' . $sql );
		
// dbDelta seems very buggy and causes errors if the table exists.
// TODO look at an upgrade path if the tables definition changes in future.
//		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
//		dbDelta( $sql );

		// prepare not valid for CREATE TABLE statement; $sql built from static table definitions, no user input. Schema setup on activation, not cacheable.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $sql );		

		if ( $wpdb->last_error )
			mswr_error_log( "MSWR table installation error: {$table_name}" . $wpdb->last_error );
		else {
			mswr_log_event( 'MSWR table created', $table_name );
		}
	}
	
	
	
	/*
	 * helper to generate the where clause for string search on any column
	 * $args[ 'search' ] = 'string-to-search-for'
	 *
	 * @return array( 'sql'=>'xxxx', 'params'=>array( x,x,x,x ) )
	 */
	private static function get_search_where_clause( $table_definition, $args ) {
		global $wpdb;

		$sql = '';
		$likes = [];

		if ( !empty( $args[ 'search' ] ) ) {
				
			foreach( $table_definition[ 'columns' ] as $col => $def ) {
				if( empty( $sql ) )
					$sql .= ' WHERE';
				else
					$sql .= ' OR';

				// cast non text columns to permit a text search on non-text values
				if ( strpos( $def, 'VARCHAR' ) === false )
					$sql .= " CAST( `$col` AS CHAR) LIKE %s";
				else
					$sql .= " `$col` LIKE %s";

				// add a 'like' term for each %s added			
				$likes[] = '%' . $wpdb->esc_like( $args[ 'search' ] ) . '%';
			}
		}
				
		return [ 'sql' => $sql, 'params' => $likes ];
//		return $wpdb->prepare( $sql, ...$likes );
	}
	
	/*
	 * Get Tx count
	 * $args[ 'search' ] = 'string-to-search-for'
	 */
	public static function get_transaction_count( $args = [] ) {
		global $wpdb;

		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		return self::get_row_count( $table_name, self::$transaction_table_definition, $args );
	}
	
	/*
	 * Fetch transactions
	 *
	 * $args[ 'search' ] = 'string-to-search-for'
	 * $args[ 'orderby' ] = 'col-name ASC|DESC'
	 * $args[ 'limit' ] = 'max rows to return'
	 * $args[ 'offset' ] = 'skip rows'
	 *
	 */
	public static function get_transactions( $args = [] ) {
		global $wpdb;
		
		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		
		return self::get_table_rows( $table_name, self::$transaction_table_definition, $args );
	}
	
	/*
	 * @param $ids_to_delete array of transaction_id
	 */
	public static function delete_transactions( $ids_to_delete ) {
		global $wpdb;

		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		
		// Ensure IDs are integers
		$ids_to_delete = array_map( 'intval', $ids_to_delete );

		// Create placeholders for each ID (e.g., "%d, %d, %d")
		$placeholders = implode( ', ', array_fill( 0, count( $ids_to_delete ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $placeholders is a %d-only token string; values are intval-cast and bound via prepare. Custom table, admin delete action, not cacheable.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table_name WHERE transaction_id IN ($placeholders)", ...array_values( $ids_to_delete ) ) );
	}
	
	/*
	 * Get the number of tx for this userIP over the last hour
	 * exclude 'unknown', 'localhost' and NULL values
	 */
	public static function get_Transaction_Rate_Count( $customer_ip ) {
		global $wpdb;
		
		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 
			"SELECT COUNT(*) FROM $table_name 
			WHERE customer_ip IS NOT NULL 
			AND LOWER(customer_ip) NOT IN ('unknown', 'localhost') 
			AND customer_ip = %s 
			AND created_at >= NOW() - INTERVAL 1 HOUR", 
			$customer_ip 
		) );
		// phpcs:enable
	}
	

	/*
	 */
	public static function insert_transaction( $args ) {
		global $wpdb;
		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		
		$valid_columns = [
			'session_id' 				=> [ 'required' => true ], 
			'payment_intent_id' => [],
			'amount' 						=> [ 'type' => 'float', 'required' => true ], 
			'surcharge' 				=> [ 'type' => 'float', 'required' => true ], 
			'currency' 					=> [ 'required' => true ],  
			'status' 						=> [], 
			'gateway' 					=> [],
			'payment_method' 		=> [], 
			'customer_email' 		=> [], 	// can be added during the checkout session if not specified
			'customer_ip' 			=> [ 'type' => 'text', 'required' => true ],
			'user_meta'					=> [ 'type' => 'mixed' ],
			'created_at' 			=> [ 'type' => 'text', 'required' => true ],
			'updated_at' 			=> [ 'type' => 'text', 'required' => true ],
		];
		
		$args[ 'created_at' ] = gmdate( 'Y-m-d H:i:s' ); // Always UTC
		$args[ 'updated_at' ] = gmdate( 'Y-m-d H:i:s' ); // Always UTC

		$args = self::sanitize_and_filter_columns( $args, $valid_columns );
		
//error_log( 'insert transaction args = ' . print_r( $args, true ) );

		// proper sanitization occurs in sanitize_and_filter_columns()
		
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table insert; data sanitized in sanitize_and_filter_columns(). Write op, not cacheable.
		$result = $wpdb->insert(
			$table_name,
			$args
		);
		
		if ( $result === false ) {
			mswr_error_log( "MSWR Database Insert Error: " . $wpdb->last_error );
			return false;
		}

		return true;
	}
	
	/*
	 * Update the transaction return the entire transaction
	 */
	public static function update_transaction( $args ) {
		global $wpdb;
		$table_name = $wpdb->prefix . MSWR_TRANSACTIONS_TABLE;
		
		// columns we are allowed to update, others will be ignored
		$valid_columns = [
			'session_id' 				=> [ 'required' => true ], 
			'payment_intent_id' => [],
			'amount' 						=> [ 'type' => 'float' ], 
			'currency'					=> [],
			'status' 						=> [], 
			'payment_method' 		=> [], 
			'updated_at' 				=> [ 'type' => 'text', 'required' => true ],
		];
		
		$args[ 'updated_at' ] = gmdate( 'Y-m-d H:i:s' ); // Always UTC
		
		$args = self::sanitize_and_filter_columns( $args, $valid_columns );

		$where = [ 'session_id' => $args[ 'session_id' ] ];

		// Attempt to update the transaction.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update; data sanitized in sanitize_and_filter_columns(). Write op, not cacheable.
		$result = $wpdb->update( 
			$table_name, 
			$args, 
			$where 
		);
//error_log( 'doing table update. result = ' . $result . ' args = ' . print_r( $args, true ) . ', where = ' . print_r( $where, true ) );

		if ( $result === false ) {
			mswr_error_log( "MSWR Database Update Error: " . $wpdb->last_error );
			return false;
		}
		
		$where_clause = implode( ' AND ', array_map( fn( $key ) => "$key = %s", array_keys( $where ) ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where_clause keys are hardcoded; values bound via prepare. Custom table read-after-write, not cacheable.
		$transaction = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table_name WHERE $where_clause", array_values( $where ) ),	ARRAY_A );
		
		if ( isset( $transaction[ 'user_meta' ] ) )
			$transaction[ 'user_meta' ] = maybe_unserialize( $transaction[ 'user_meta' ] );
		
		return ( $transaction );
	}
	
	

	/*
	 *
	 */
	private static function sanitize_and_filter_columns( array $args, array $valid_columns ) {
	
//error_log( 'sanitize args = ' . print_r( $args, true ) . ', valid = ' . print_r( $valid_columns, true ) );	
		$filtered = [];

		foreach ( $valid_columns as $column => $definition ) {
		
			// column is present in $args, do sanitization
			if ( isset( $args[ $column ] ) ) {
				
				if ( isset( $definition[ 'type' ] ) && $definition[ 'type' ] === 'float' )
					$filtered[ $column ] = (float)$args[ $column ];
					
				else if ( isset( $definition[ 'type' ] ) && $definition[ 'type' ] === 'text' )
					$filtered[ $column ] = sanitize_text_field( $args[ $column ] );
					
				else if ( isset( $definition[ 'type' ] ) && $definition[ 'type' ] === 'mixed' )
					$filtered[ $column ] = maybe_serialize( self::sanitize_mixed_value( $args[ $column ] ) );
				
				else // default, just do esc_sql
					$filtered[ $column ] = esc_sql( $args[ $column ] );
			}

			// column not present in args and is 'required', throw a wobbly
			else if ( isset( $definition[ 'required' ] ) && $definition[ 'required' ] === true ) {
				throw new \InvalidArgumentException( 
    			sprintf(
        		'Missing required field: %s, args: %s', 
    		    esc_html( $column ), 
        		esc_html( json_encode( $args ) ) 
    			) 
				);		
			}
		}
//error_log( 'sanitize args filtered = ' . print_r( $filtered, true ) );
		return $filtered;
	}

	private static function sanitize_mixed_value( $value ) {

		if ( is_array( $value ) ) {
			// Recursively sanitize each key-value pair in the array
      return array_map( [ self::class, 'sanitize_mixed_value' ], $value );
 		}

		// Sanitize scalar values using esc_sql
		return esc_sql( $value );
	}	
	
	
	/*
	 * Logger
	 */
	public static function log_event( $title, $data = null, $session_id = null  ) {
		global $wpdb;
		
		$table_name = $wpdb->prefix . MSWR_LOGS_TABLE;

		$args = [
			'session_id' 	=> sanitize_text_field( $session_id ),
			'customer_ip' => sanitize_text_field( MSWR_Plugin::get_client_ip() ),
			'title'       => sanitize_text_field( $title ),
			'created_at'	=> gmdate( 'Y-m-d H:i:s' ), // Always UTC
		];
		
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom logs table; values sanitized above and bound via format array. Write op, not cacheable.
		if ( is_null( $data ) ) {
			$wpdb->insert( $table_name, $args, [ '%s', '%s', '%s', '%s' ] );
		}
		else {
			$args[ 'data' ] = maybe_serialize( $data );
			$wpdb->insert( $table_name, $args, [ '%s', '%s', '%s', '%s', '%s' ] );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
/*
		// also dump to debug.log TEMPORARY
		$output = 'LOGGER: ';
		$output .= ( is_string( $title ) ? $title : '' );
		$output .= ' Data: ';
		if ( is_string( $data ) )
			$output .= $data;
		else
			$output .= json_encode( $data );
		
		error_log( $output );
*/
	}

	/*
	 *
 	 */
	public static function get_logs_count( $args ) {
		global $wpdb;
		
		$table_name = $wpdb->prefix . MSWR_LOGS_TABLE;
		return self::get_row_count( $table_name, self::$logs_table_definition, $args );
	}
	
	/*
	 *
 	 */
	public static function get_logs( $args ) {
		global $wpdb;

		$table_name = $wpdb->prefix . MSWR_LOGS_TABLE;
		return self::get_table_rows( $table_name, self::$logs_table_definition, $args );
	}
	
	/*
	 *
 	 */
	static function delete_expired_logs() {
		global $wpdb;

		// Get retention period from the options table (default to 30 days if not set)
		$log_retention = (int)MSWR_Stripe_Settings_Tab::get_log_retention();

		// If retention is 0 (user wants to keep all logs), exit early
		if ( $log_retention === 0 ) {
			return;
		}

		// Calculate the date threshold. 
//		$cutoff_date = date( 'Y-m-d H:i:s', strtotime( "-{$log_retention} days", strtotime( current_time( 'mysql' ) ) ) );
//error_log( 'current time mySQL = ' . current_time( 'mysql' ) );
//error_log( 'cutoff date = ' . $cutoff_date );
//		$date_threshold = gmdate( 'Y-m-d H:i:s', strtotime( "-{$log_retention} days" ) );

		$table_name = $wpdb->prefix . MSWR_LOGS_TABLE;

		// Delete logs older than retention period
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table_name is prefix+constant; retention bound via prepare. Cron cleanup, not cacheable.
		$row_count = $wpdb->query( $wpdb->prepare( "DELETE FROM $table_name WHERE created_at < NOW() - INTERVAL %d DAY", $log_retention	)	);
		
		mswr_error_log( "Deleting {$row_count} rows from " . MSWR_LOGS_TABLE );
	}
	
	/*
	 *
 	 */
	private static function get_table_rows( $table_name, $table_definition, $args ) {
		global $wpdb;
		
		$where_spec = self::get_search_where_clause( $table_definition, $args );

		// Whitelist orderby against real columns; validate direction.
		// $args['orderby'] arrives as "col DIRECTION" e.g. "created_at DESC".
		$orderby_sql = '';
		if ( isset( $args[ 'orderby' ] ) ) {

			$parts = explode( ' ', trim( (string) $args[ 'orderby' ] ) );
			$col   = $parts[ 0 ];
			$dir   = ( isset( $parts[ 1 ] ) && strtoupper( $parts[ 1 ] ) === 'ASC' ) ? 'ASC' : 'DESC';

			if ( array_key_exists( $col, $table_definition[ 'columns' ] ) ) {
				$orderby_sql = "ORDER BY `{$col}` {$dir}";
			}
		}

		// Cast limit/offset to non-negative integers.
		$limit_sql  = isset( $args[ 'limit' ] )  ? 'LIMIT '  . absint( $args[ 'limit' ] )  : '';
		$offset_sql = isset( $args[ 'offset' ] ) ? 'OFFSET ' . absint( $args[ 'offset' ] ) : '';

		$query = sprintf(
			"SELECT * FROM `%s` %s %s %s %s",
			$table_name,
			$where_spec[ 'sql' ],
			$orderby_sql,
			$limit_sql,
			$offset_sql
		);

//		error_log( 'query = ' . $query . ' where = ' . print_r( $where_spec, true ) );

		// Prepare and return the results
		if ( !empty( $where_spec[ 'params' ] ) ) {

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- search params bound via prepare below; table_name, orderby, limit, offset validated above. Custom table read, not cacheable.
			return $wpdb->get_results( $wpdb->prepare( $query, ...$where_spec['params'] ), ARRAY_A );
		}
		else {
			
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- no user-supplied data; table_name, orderby, limit, offset validated above. Custom table read, not cacheable.
			return $wpdb->get_results( $query, ARRAY_A );
		}
	}

	/*
	 *
 	 */
 	private static function get_row_count( $table_name, $table_definition, $args ) {
		global $wpdb;
 		
		$where_spec = self::get_search_where_clause( $table_definition, $args );

		$query = sprintf(
			"SELECT COUNT(*) FROM `%s` %s",
			$table_name,
			$where_spec[ 'sql' ],
		);
		
		if ( !empty( $where_spec[ 'params' ] ) ) {

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- search params bound via prepare below; table_name is prefix+constant. Custom table count, not cacheable.
			return $wpdb->get_var( $wpdb->prepare( $query, ...$where_spec[ 'params' ] ) );
		}
		else {

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- no user-supplied data; table_name is prefix+constant. Custom table count, not cacheable.
			return $wpdb->get_var( $query );
		}
 	}
	
}
