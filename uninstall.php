<?php

/*
 * Do cleanup on unistall
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// If uninstall not called from WordPress exit
if ( !defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit();
}

require_once __DIR__ . '/constants.php';


global $wpdb;

// Direct database query required to delete multiple options by prefix, as no API function exists for this task.
$wpdb->query( 
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
		MSWR_ADMIN_PREFIX . '%'
	)
);

// remove admin transactions table hidden-columns per-user data
$wpdb->query( 
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
		[ 'manageminimal-stripe_page_mswr-%', MSWR_ADMIN_PREFIX . '%' ]
	)
);

// drop the transactions table
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE {$wpdb->prefix}" . MSWR_TRANSACTIONS_TABLE );

// drop the transactions table
// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE {$wpdb->prefix}" . MSWR_LOGS_TABLE );

// Flush the object cache to ensure no stale data remains.
wp_cache_flush();