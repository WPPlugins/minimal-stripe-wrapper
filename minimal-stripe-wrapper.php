<?php
/**
 * Plugin Name: 			Minimal Stripe Wrapper
 * Description: 			A lightweight plugin for Stripe single payments.
 * Version: 					1.1.0
 * Requires at least:	6.2
 * Requires PHP:			7.0
 * Author: 						Jerry Stewart
 * Author URI:        https://webworkz.nz
 * License: 					GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: 			minimal-stripe-wrapper
 * Copyright:         2025 Jerry Stewart
 *
 * Minimal Stripe Wrapper is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *	 
 * Minimal Stripe Wrapper is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * 	 
 * You should have received a copy of the GNU General Public License
 * along with Minimal Stripe Wrapper. If not, see http://www.gnu.org/licenses/gpl-2.0.txt
 * 
 */
 
// Prefix for global functions: mswr_
// Prefix for option names: mswr-
// Prefix for classes: MSWR_ 
// Namespace root: Webworkz\MSWR\
 

// If this file is called directly, abort.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/constants.php';

// Load Composer autoloader.
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require __DIR__ . '/vendor/autoload.php';
}

use Webworkz\MSWR\MSWR_Plugin;
use Webworkz\MSWR\MSWR_Shortcode_Button;
use Webworkz\MSWR\Admin\MSWR_Settings;
use Webworkz\MSWR\MSWR_Database;

register_activation_hook( __FILE__, function() {
	
	Webworkz\MSWR\MSWR_Database::create_tables();
});

add_action( 'init', function() {
	
	// always create instances on startup
	$plugin = new MSWR_Plugin();
	new MSWR_Settings();
	
	// add a listener so Stripe can be initated by do_action( 'mswr_initiate_stripe_payment' .. etc
	add_action( 'mswr_initiate_stripe_payment', function( $args ) use ( $plugin ) {
		try{		
			$plugin->initiate_stripe_payment( $args );
		} catch( Exception $e ) {
			// prevent the exception from propogating up and killing Wordpress
			// this is not ideal as the caller gets no direct way of knowing an error has occurred
			// maybe remove the do_action() gateway entirely in future in favour of REST
		}
	});

	// have to add the filter early as it's called early.
	// ideally it would be in the MSWR_Transactions_Table and MSWR_Logs_Table but they have to be instantiated later .. see comment in MSWR_Settings about that.
	add_filter( 'set-screen-option', function( $status, $option, $value ) {

		if ( $option === 'transactions_per_page' || $option === 'logs_per_page' ) {
			return (int)$value; // Ensure it is saved as an integer
		}
	
		return $status;
	}, 10, 3 );		


});


/*
 * Add Stripe payments shortcode button
*/
function mswr_stripe_payment_button_shortcode( $atts ) {

	return (new MSWR_Shortcode_Button())->html( $atts );
}
add_shortcode( 'mswr_stripe_button', 'mswr_stripe_payment_button_shortcode' );

/*
 * Add a cron event to delete old logs
 */
function mswr_schedule_log_cleanup_cron() {
	
	// Hook for scheduling the cron job
	if ( !wp_next_scheduled( MSWR_DELETE_LOGS_CRON ) ) {

	    // Schedule the cron event to run daily
	    wp_schedule_event(time(), 'daily', MSWR_DELETE_LOGS_CRON );
	}
}
add_action( 'wp', 'mswr_schedule_log_cleanup_cron' );

// Hook for executing the delete_logs method when the CRON event is triggered
add_action( MSWR_DELETE_LOGS_CRON, [ 'Webworkz\MSWR\MSWR_Database', 'delete_expired_logs' ] );

// add documentation link to plugins page
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function( $links ) {

	$settings_link = '<a href="' . admin_url( 'admin.php?page=mswr-settings' ) . '">Settings</a>';
	$docs_link = '<a href="https://plugins.webworkz.nz" target="_blank">Documentation</a>';

	array_unshift( $links, $settings_link ); 	// Add Settings link first
	array_push( $links, $docs_link ); 				// Add Documentation link after
	
	return $links;
} );

/*
 * for browser cache busting
 */
function mswr_get_file_ver( $path ) {
	
		// cache busting - damn you google chrome - use the timestamp on the file for versioning
		$timestamp = filemtime( $path );
		// using $ver = $timestamp doesn't work.. doesnt change the js file url.. Chrome fails to load new version
		// using a shorter value.. hourminuteseconds works well.
		return gmdate( 'His', $timestamp ); 
}

/* notice no longer needed due to timestamps being handled explicitly in code - left here for reference see also [\src\js\mswr-dismiss-notice.js]
// Admin Notice for db timezone error
function mswr_check_db_timezone() {
	global $wpdb;
	
	// TODO check the page so that notice only appears on this plugin admin pages

	// Get session timezone (or global if it's set to SYSTEM)
	$db_timezone = $wpdb->get_var( "SELECT @@session.time_zone" );
	if ( $db_timezone === 'SYSTEM' ) {
		$db_timezone = $wpdb->get_var( "SELECT @@global.time_zone" );
	}

	// Check if notice was dismissed
	if ( $db_timezone !== 'UTC' && 
			 !get_user_meta( get_current_user_id(), 'mswr_dismissed_timezone_notice', true ) ) {
		?>
		<div class="notice notice-warning is-dismissible mswr-db-timezone-warning">
		<p><strong>Warning:</strong> The database timezone is <code><?php echo esc_html( $db_timezone ); ?></code> instead of UTC. This may cause timestamp issues. Please check your MySQL settings.</p>
		</div>
		<?php
	}
}
add_action( 'admin_notices', 'mswr_check_db_timezone' );

// Persist the notice-dismissed for this user
function mswr_dismiss_db_timezone_warning() {
	
	if ( check_admin_referer( 'mswr_dismiss_notice', '_wpnonce' ) ) {
		update_user_meta( get_current_user_id(), 'mswr_dismissed_timezone_notice', true );
		wp_send_json_success();
	}
	else {
		wp_send_json_error( 'Invalid nonce or request' );
	}
}
add_action( 'wp_ajax_mswr_dismiss_notice', 'mswr_dismiss_db_timezone_warning' );


function mswr_admin_notice_scripts() {
	// Enqueue the script for the dismissable notice
	wp_enqueue_script( 'mswr-dismiss-notice', plugin_dir_url( __FILE__ ) . 'src/js/mswr-dismiss-notice.js', array( 'jquery' ), null, true );

	// Pass the nonce to the JavaScript file
	wp_localize_script( 
		'mswr-dismiss-notice', 
		'mswr_context', 
		array(
			'nonce' => wp_create_nonce( 'mswr_dismiss_notice' ),  // The nonce to be passed in the request
//			'ajaxurl' => admin_url( 'admin-ajax.php' )  // The AJAX URL .. not needed, it's included automatically apparently
		) 
	);
}
add_action( 'admin_enqueue_scripts', 'mswr_admin_notice_scripts' );
*/

/* 
 * Log helper - Output to debug.log if debug option enabled (and debug is enabled in config.php)
 */
function mswr_error_log( $label, $arg = '' ) {

	if ( MSWR_Settings::is_debug() )	{
		
		$output = ( is_string( $label ) ? $label : '' );
		$output .= ': ';
		if ( is_string( $arg ) )
			$output .= $arg;
		
		$output .= json_encode( $arg );
		
		error_log( $output );
	}
}

/*
add_filter('wp_redirect', function($location, $status) {
    error_log("Redirect detected! Location: $location, Status: $status");
    error_log("Backtrace: " . print_r(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10), true));
    return $location;
}, 10, 2);
*/

/* 
 * add nonce checking to GET requests
 */
function mswr_add_nonce_to_url( $url, $action ) {
	$nonce = wp_create_nonce( $action ); // Create the nonce
	return add_query_arg( 'nonce', $nonce, $url ); // Append the nonce to the URL
}

function mswr_verify_url_nonce( $nonce, $action ) {
	if ( ! isset( $nonce ) || ! wp_verify_nonce( $nonce, $action ) ) {
		wp_die( 'Security check failed. Please try again.' ); 
	}
}

