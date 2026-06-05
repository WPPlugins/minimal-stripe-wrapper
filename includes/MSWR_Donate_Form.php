<?php
/*
 *  
 */

namespace Webworkz\MSWR;


if ( !defined( 'ABSPATH' ) ) {
    exit;
}

// The donate form is restricted to these major currencies. Other MSWR pathways are not restricted, relying on Stripe to fail if the currency code is wrong.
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
			'product' 				=> 'Donation',						// appears on Stripe Checkout Form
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
						<td><input type="number" id="amount" name="amount" value="<?php echo esc_attr( $params[ 'amount' ] ); ?>" class="mswr-form-input" step="1" min="1" required></td>
					</tr>
					<tr>
						<td><label for="email" class="mswr-form-label"><?php echo esc_html( $params[ 'email_label' ] ); ?></label></td>
						<td><input type="email" id="email" name="email" value="<?php echo esc_attr( $params['email'] ); ?>" class="mswr-form-input"></td>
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
	$args[ 'currency' ] = isset( $_POST[ 'currency' ] )
		? strtolower( sanitize_text_field( wp_unslash( $_POST[ 'currency' ] ) ) )
		: 'usd';

	// if any of the following fields are blank, then don't add them to the args. Let system defaults take over
	if ( !empty( $_POST[ 'email' ] ) )
		$args[ 'email' ] = sanitize_text_field( wp_unslash( $_POST[ 'email' ] ) );
	
	if ( !empty( $_POST[ 'product' ] ) )
		$args[ 'product' ] = sanitize_text_field( wp_unslash( $_POST[ 'product' ] ) );
	
	if ( !empty( $_POST[ 'user_meta' ] ) )
		$args[ 'user_meta' ] = sanitize_text_field( wp_unslash( $_POST[ 'user_meta' ] ) );

	if ( !empty( $_POST[ 'success_url' ] ) )
		$args[ 'success_url' ] = sanitize_url( wp_unslash( $_POST[ 'success_url' ] ) );

	if ( !empty( $_POST[ 'cancelled_url' ] ) )
		$args[ 'cancelled_url' ] = sanitize_url( wp_unslash( $_POST[ 'cancelled_url' ] ) );

//error_log( 'args = ' . print_r( $args, true ) );

	// convert to cents for Stripe (round to avoid float drift, e.g. 19.99 * 100)
	$args[ 'amount' ] = (int) round( $args[ 'amount' ] * 100 );

	// Validate amount (minimum $1.00 = 100 cents)
	if ( $args[ 'amount' ] < 100 ) {
		// should never happen — form enforces min="1"
		// TODO handle this better
		wp_die( 'Error: Minimum payment amount is $1.00.' );
	}

	// Validate currency against known values
	if ( !array_key_exists( strtoupper( $args[ 'currency' ] ), ACCEPTED_CURRENCIES ) ) {
		wp_die( 'Invalid currency selected.' );
	}

	// do the Stripe Checkout
	try {

		$session = (new MSWR_Plugin())->initiate_stripe_payment( $args );
		
		if ( $session ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External redirect to Stripe Checkout; wp_safe_redirect would block the off-site host.
			wp_redirect( esc_url( $session->url ) );
		}
		exit;
	}
	catch ( \Exception $e ) {
		
	// if there was an error, redirect to the originating url
    $referer = wp_get_referer() ?: home_url();
		wp_safe_redirect( esc_url( $referer ) );
		exit;
	}
}
add_action( 'admin_post_process_payment', '\Webworkz\MSWR\mswr_handle_donate_form_submission' );
add_action( 'admin_post_nopriv_process_payment', '\Webworkz\MSWR\mswr_handle_donate_form_submission' );
	
