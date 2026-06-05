<?php
/**
 * Plugin Name: 			Minimal Stripe Wrapper
 * Description: 			A lightweight plugin for Stripe single payments.
 * Version: 					1.2.0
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
use Webworkz\MSWR\MSWR_Donate_Form;
use Webworkz\MSWR\Admin\MSWR_Stripe_Settings_Tab;
use Webworkz\MSWR\Admin\MSWR_Settings;
use Webworkz\MSWR\MSWR_Database;
use Webworkz\MSWR\MSWR_Installer;
use Webworkz\MSWR\Admin\MSWR_Transactions_Table;


if ( !defined( 'MSWR_PLUGIN_DIR' ) ) define( 'MSWR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
if ( !defined( 'MSWR_PLUGIN_URL' ) ) define( 'MSWR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );


register_activation_hook( __FILE__, function() {
	
	Webworkz\MSWR\MSWR_Database::create_tables();
});


/*
  intercept the cancelled url in order to update the transaction status
  when Stripe redirects to the cancelled_url, it sends no webhook callbacks
  interim solution. using a custom endpoint may be more robust and prevent a long url
*/
add_action( 'template_redirect', function() {

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET[ 'mswr_reason' ] ) && $_GET[ 'mswr_reason' ] === 'stripe-checkout-cancelled' ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$session_id = isset( $_GET[ 'session_id' ] ) ? sanitize_text_field( wp_unslash( $_GET[ 'session_id' ] ) ) : '';

		// Use the Stripe API to retrieve the session details .. provides validation of the session_id
		\Stripe\Stripe::setApiKey( MSWR_Stripe_Settings_Tab::get_stripe_secret_key() );
		try {
			$session = \Stripe\Checkout\Session::retrieve( $session_id );

			// Ensure the session is valid and status is cancelled
			if ( $session && $session->payment_status === 'unpaid' ) {
				mswr_log_event( 'Stripe Checkout Cancelled', 'User navigated away from Stripe page', $session_id );
				$transaction = MSWR_Database::update_transaction( [ 'session_id' => $session_id, 'status' => 'cancelled' ] );
				
				if ( $transaction ) {
					/*
					 * The Stripe checkout has been cancelled by the user. 
					 * Probably as a result of pressing the back button
					 */
					do_action( 'mswr_transaction_complete', $transaction );
				}
			}
		} 
		catch ( Exception $e ) {
			// Handle the error, possibly log it or show an error message
			mswr_log_event( 'Stripe Checkout Error', 'Failed to retrieve session', $session_id );
		}
		
		// remove the offending query args for a cleaner url
		wp_safe_redirect( esc_url( remove_query_arg( [ 'mswr_reason', 'session_id' ] ) ) );
		exit;	
	}
});

// do DB upgrades
add_action( 'plugins_loaded', function() {
	
	MSWR_Installer::maybe_upgrade();
	MSWR_Transactions_Table::plugins_loaded();
} );


add_action( 'init', function() {

	// register the gutenberg block	
	register_block_type( __DIR__ . '/build/minimal-stripe-button' );

	// always create instances on startup
	$plugin = new MSWR_Plugin();
	
	MSWR_Settings::init();
	
	// ensure object is created .. so form handler is registered
	new MSWR_Donate_Form();
	
	if ( has_filter( 'mswr_initiate_stripe_payment' ) ) {
		_deprecated_hook( 'mswr_initiate_stripe_payment (as filter)', '1.1.0', 'mswr_initiate_stripe_payment (as action)' );		
	}

	// add a listener so Stripe can be initated by do_action( 'mswr_initiate_stripe_payment' .. etc
	add_action( 'mswr_initiate_stripe_payment', function( $args ) use ( $plugin ) {
		
		try{		

			$session = $plugin->initiate_stripe_payment( $args );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External redirect to Stripe Checkout; wp_safe_redirect would block the off-site host.	
			wp_redirect( esc_url( $session->url ) );
			exit;

		} catch( Exception $e ) {
			
			// log the error and do nothing
			mswr_error_log( 'Error initiating Stripe payment', $e->getMessage() );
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
	

	// --------------Code for testing MSWR -----------------------

	//* *** REMOVE FOR PRODUCTION ***

	// For testing the API route for Stripe payment (logged in user, no nopriv)
	add_action( 'admin_post_test_stripe_payment', function() {

		$plugin = new Webworkz\MSWR\MSWR_Plugin();		
		error_log( 'making simulated API call' );
		
		try {
			$session = $plugin->initiate_stripe_payment( [ 'amount' => '12345', 'user_meta' => 'API call test', 'email' => 'a.testing@gmail.com' ] );	

			// redirect to Stripe Checkout URL
			wp_redirect( $session->url );
			exit;
		}
		catch( \Throwable $e ) {
			
			error_log( 'exception in initiate_stripe_payment: ' . $e->getMessage() );
			exit;
		}
	} );

	// For testing the API do_action route for Stripe payment (logged in user, no nopriv)
	add_action( 'admin_post_test_hook_stripe_payment', function() {

		$plugin = new Webworkz\MSWR\MSWR_Plugin();		
		error_log( 'making simulated action call' );

		try {
			$session = $plugin->initiate_stripe_payment( [ 'amount' => '45678', 'user_meta' => 'do_action call test', 'email' => 'b.testing@gmail.com' ] );	
			// redirect to Stripe Checkout URL
			wp_redirect( $session->url );
			exit;
		}
		catch( \Throwable $e ) {
			
			error_log( 'exception in initiate_stripe_payment: ' . $e->getMessage() );
			exit;
		}
	} );	
	
//*/

});


/*
 * Add Stripe payments button shortcode
 */
function mswr_stripe_payment_button_shortcode( $atts ) {

	return (new MSWR_Shortcode_Button())->html( $atts );
}
add_shortcode( 'mswr_stripe_button', 'mswr_stripe_payment_button_shortcode' );


/*
 * Add Donate form shortcode
 */
function mswr_donate_form_shortcode( $atts ) {

	return (new MSWR_Donate_Form())->html( $atts );
}
add_shortcode( 'mswr_donate_form', 'mswr_donate_form_shortcode' );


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
if ( !function_exists( 'mswr_get_file_ver' ) ) { 
	function mswr_get_file_ver( $path ) {

		// cache busting - damn you google chrome - use the timestamp on the file for versioning
		$timestamp = filemtime( $path );
			
		// using $ver = $timestamp doesn't work.. doesnt change the js file url.. Chrome fails to load new version
		// using a shorter value.. hourminuteseconds works well.
		return gmdate( 'His', $timestamp ); 
	}
}

function mswr_log_event( $title, $data = null, $session_id = null ): void {
	
	if ( !MSWR_Stripe_Settings_Tab::is_logging() )
		return;
	
	MSWR_Database::log_event( $title, $data, $session_id );
}

/* 
 * Log helper - Output to debug.log if debug option enabled (and debug is enabled in config.php)
 */
function mswr_error_log( $label, $arg = '' ) {

	if ( MSWR_Stripe_Settings_Tab::is_debug() )	{
		
		$output = ( is_string( $label ) ? $label : '' );
		$output .= ': ';
		if ( is_string( $arg ) )
			$output .= $arg;
		
		$output .= json_encode( $arg );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Gated behind is_debug() admin setting; intentional opt-in diagnostic logging.
		error_log( $output );
	}
}

