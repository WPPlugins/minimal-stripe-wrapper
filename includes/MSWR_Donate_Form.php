<?php
/*
 *  
 */

namespace Webworkz\MSWR;

//use Webworkz\MSWR\Admin\MSWR_Settings;

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

if ( !defined( 'ACCEPTED_CURRENCIES' ) )
	define( 'ACCEPTED_CURRENCIES', [
		'USD' => 'USD - US Dollar',
		'EUR' => 'EUR - Euro',
		'GBP' => 'GBP - British Pound',
		'CAD' => 'CAD - Canadian Dollar',
		'AUD' => 'AUD - Australian Dollar',
		'NZD' => 'NZD - New Zealand Dollar',
		'CHF' => 'CHF - Swiss Franc',
		'JPY' => 'JPY - Japanese Yen',
		'CNY' => 'CNY - Chinese Yuan',
		'HKD' => 'HKD - Hong Kong Dollar',
		'SGD' => 'SGD - Singapore Dollar',
		'INR' => 'INR - Indian Rupee',
		'ZAR' => 'ZAR - South African Rand',
	] );


class MSWR_Donate_Form {
	
	function __construct() {
	}


	/*
	 * Get the 'button' html 
	 */
	function html( $atts ) {
		
//		error_log( 'shortcode atts = ' . print_r( $atts, true  ) );
		
//		$button_class = $atts[ 'button_class' ] ?? '';		

		// defaults. overriden is specified in shortcode attrs
    $default_atts = [	
    	'form_title'			=> 'Make a Donation',
    	'button_label'		=> 'Donate',
			'amount_label'		=> 'Amount',	
			'email_label'			=> 'Email (optional)',
			'currency_label' 	=> 'Currency',
			'amount'					=> '10',
			'currency' 				=> 'usd',
			'email' 					=> '',
			'product' 				=> 'Product',						// appears on Stripe Checkout Form
			'user_meta' 			=> '',
			'success_url'			=> '',
			'cancelled_url'		=> '',
		];
			
    $params = shortcode_atts( $default_atts, $atts );

//		error_log( 'filtered shortcode atts = ' . print_r( $params, true  ) );

    ob_start();
    ?>
		
		<div class="mswr-donate-wrap">
	    <h2 class="mswr-form-title"><?php echo esc_html( $params[ 'form_title' ] ); ?></h2>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		    <input type="hidden" name="action" value="process_payment">
		    <input type="hidden" name="product" value="<?php echo esc_attr( $params[ 'product' ] ); ?>">
		    <input type="hidden" name="user_meta" value="<?php echo esc_attr( $params[ 'user_meta' ] ); ?>">
		    <input type="hidden" name="success_url" value="<?php echo esc_attr( $params[ 'success_url' ] ); ?>">
		    <input type="hidden" name="cancelled_url" value="<?php echo esc_attr( $params[ 'cancelled_url' ] ); ?>">
    		<?php wp_nonce_field( 'payment_nonce_action', 'mswr_payment_nonce' ); ?>
  		  <table class="mswr-payment-table">
					<tr>
						<td><label for="amount" class="mswr-form-label"><?php echo esc_html( $params[ 'amount_label' ] ); ?></label></td>
						<td><input type="number" id="amount" name="amount" value="<?php echo esc_html( $params[ 'amount' ] ); ?>" class="mswr-form-input" step="1" min="1" required></td>
					</tr>
					<tr>
						<td><label for="email" class="mswr-form-label"><?php echo esc_html( $params[ 'email_label' ] ); ?></label></td>
						<td><input type="email" id="email" name="email" class="mswr-form-input"><?php echo esc_html( $params[ 'email' ] ); ?></td>
					</tr>
					<tr>
						<td><label for="currency" class="mswr-form-label"><?php echo esc_html( $params[ 'currency_label' ] ); ?></label></td>
						<td>
							<select id="currency" name="currency" class="mswr-form-input">
								<?php
								foreach( ACCEPTED_CURRENCIES as $iso => $currency ) {
									?>
									<option value="<?php 
										echo esc_attr( $iso ); 
										?>"<?php
										if ( strcasecmp( $iso, $params[ 'currency' ] ) === 0 )
											echo ' selected';
										?>><?php 
										echo esc_html( $currency ); 
										?></option>
									<?php
								} 
								?>
							</select>
						</td>
					</tr>
					<tr>
						<td colspan="2" class="mswr-form-submit">
							<button type="submit" class="mswr-submit-button"><?php echo esc_html( $params[ 'button_label' ] ); ?></button>
						</td>
					</tr>
				</table>
			</form>
		</div>
		
		<?php

		$html = ob_get_clean();		
		
		return $html;
	}
} // class MSWR_Shortcode_Button ...


function mswr_handle_donate_form_submission() {
	
//	error_log( 'handle form POST = ' . print_r( $_POST, true ) );
	
	check_admin_referer( 'payment_nonce_action', 'mswr_payment_nonce' );

//	if ( !isset( $_POST[ 'mswr_payment_nonce' ] ) || !wp_verify_nonce( $_POST[ 'mswr_payment_nonce' ], 'payment_nonce_action' ) ) {
//		wp_die( 'Security check failed' );
//	}

	$args = [];
	$args[ 'amount' ] = isset( $_POST[ 'amount' ]) ? floatval( wp_unslash( $_POST[ 'amount' ] ) ) : 0;
	$args[ 'currency' ] = isset( $_POST[ 'currency' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'currency' ] ) ) : 'USD';
	$args[ 'email' ] = isset( $_POST[ 'email' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'email' ] ) ) : '';
	$args[ 'product' ] = isset( $_POST[ 'product' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'product' ] ) ) : '';
	$args[ 'user_meta' ] = isset( $_POST[ 'user_meta' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'user_meta' ] ) ) : '';
	// suppress warnings. sanitization is sufficient
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$args[ 'success_url' ] = isset( $_POST[ 'success_url' ] ) ? esc_url( wp_unslash( $_POST[ 'success_url' ] ) ) : '';
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$args[ 'cancelled_url' ] = isset( $_POST[ 'cancelled_url' ] ) ? esc_url( wp_unslash( $_POST[ 'cancelled_url' ] ) ) : '';

//error_log( 'args = ' . print_r( $args, true ) );

	// Validate amount
	if ( $args[ 'amount' ] < 1.00 ) {
		// should never happen
		// TODO handle this better
		wp_die( 'Error: Minimum payment amount is $1.00.' );
	}
	$args[ 'amount' ] *= 100;			// amount in cents, for Stripe

	// Validate currency (optional - restrict to known values)
	if ( !array_key_exists( strtoupper( $args[ 'currency' ] ), ACCEPTED_CURRENCIES ) ) {
		wp_die( 'Invalid currency selected.' );
	}

	// do the Stripe Checkout
	$referer = apply_filters( 'mswr_initiate_stripe_payment', $args );
	
	// if there was an error, redirect to the originating url
	// under nromal condtions, the redirect to Stripe Checkout has already happened and this thread will die.
	if ( $referer instanceof WP_Error || !filter_var( $referer, FILTER_VALIDATE_URL ) ) {

    // Get the referer from the hidden field
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    $referer = isset( $_POST[ 'http_referer' ] ) ? esc_url( wp_unslash( $_POST[ 'http_referer' ] ) ) : home_url();
		wp_redirect( $referer );
	}

	exit;
}
add_action( 'admin_post_process_payment', '\Webworkz\MSWR\mswr_handle_donate_form_submission' );
add_action( 'admin_post_nopriv_process_payment', '\Webworkz\MSWR\mswr_handle_donate_form_submission' );
	
