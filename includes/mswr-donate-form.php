<?php
/**
 * Plugin Name: 			MSWR Donate Form
 * Description: 			A donate form for Stripe single payments.
 * Version: 					1.0.0
 * Requires at least:	6.2
 * Requires PHP:			7.0
 * Author: 						Jerry Stewart
 * Author URI:        https://webworkz.nz
 * License: 					GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: 			minimal-stripe-wrapper
 * Copyright:         2025 Jerry Stewart
 *
 * MSWR Donate Form is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *	 
 * MSWR Donate Form is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * 	 
 * You should have received a copy of the GNU General Public License
 * along with MSWR Donate Form. If not, see http://www.gnu.org/licenses/gpl-2.0.txt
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

// Load Composer autoloader.
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) ) {
    require __DIR__ . '/vendor/autoload.php';
}

use Webworkz\MSWR\MSWR_Donate_Form;


add_action( 'init', function() {
	
	if ( !function_exists( 'is_plugin_active' ) ) 
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		
	if ( !is_plugin_active( 'minimal-stripe-wrapper/minimal-stripe-wrapper.php' )) {
		add_action( 'admin_notices', function() {
	
	    echo '<div class="notice notice-warning"><p><strong>Donate Form Plugin:</strong> This plugin requires <strong>Minimal Stripe Wrapper</strong> to function correctly. Please install and activate it.</p></div>';
		});
	}
	
	// ensure object is created .. so form handler is registered
	new MSWR_Donate_Form();
});

add_action( 'wp_enqueue_scripts', function() {
	
	wp_enqueue_style(
		'mswr-donate-style', 
		plugin_dir_url( __FILE__ ) . 'includes/css/mswr-donate-style.css', 
		array(), 
		mswr_get_file_ver( plugin_dir_path( __FILE__ ) . 'includes/css/mswr-donate-style.css' ) 	// cache busting
	);
	
});



/*
 * Add Stripe payments shortcode button
*/
function mswr_donate_form_shortcode( $atts ) {

	return (new MSWR_Donate_Form())->html( $atts );
}
add_shortcode( 'mswr_donate_form', 'mswr_donate_form_shortcode' );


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

